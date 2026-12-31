<?php

namespace App\Services;

use App\Exceptions\AssistantAttachmentException;
use App\Exceptions\AssistantTurnTimeoutException;
use App\Models\User;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Responses\AgentResponse;

class AssistantChatService
{
    public function putRun(string $run_id, array $data): void
    {
        Cache::put('ai_run:'.$run_id, $data, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    public function findRun(string $run_id): ?array
    {
        return Cache::get('ai_run:'.$run_id);
    }

    /**
     * Un turno activo a la vez por persona: se registra el `run_id` y dura lo que dure el turno completo, cola incluida. Si el
     * turno registrado ya terminó (`done` o `failed`) pero no soltó el bloqueo, se toma su lugar. El vencimiento (`lock_seconds`)
     * es solo la red de seguridad por si el worker se cae.
     */
    public function acquireRun(User $user, string $run_id): bool
    {
        $key = 'ai_run_active:'.$user->id;

        if (! Cache::add($key, $run_id, config('assistant_chat.lock_seconds'))) {
            $status = ($this->findRun((string) Cache::get($key)) ?? [])['status'] ?? null;

            if (! in_array($status, ['done', 'failed'], true)) {
                return false;
            }

            Cache::put($key, $run_id, config('assistant_chat.lock_seconds'));
        }

        $this->putRun($run_id, ['user_id' => $user->id, 'status' => 'queued']);

        return true;
    }

    /**
     * La conversación donde Blessi le está respondiendo ahora a la persona, o null si no tiene un turno en marcha.
     */
    public function answering(User $user): ?string
    {
        $run = $this->findRun((string) Cache::get('ai_run_active:'.$user->id));

        return $run && ! in_array($run['status'] ?? null, ['done', 'failed'], true) ? ($run['conversation_id'] ?? null) : null;
    }

    public function releaseRun(User $user, string $run_id): void
    {
        if (Cache::get('ai_run_active:'.$user->id) === $run_id) {
            Cache::forget('ai_run_active:'.$user->id);
        }
    }

    public function usage(User $user): array
    {
        return [
            'used' => min(RateLimiter::attempts($this->limiterKey($user)), config('assistant_chat.messages_per_day')),
            'limit' => config('assistant_chat.messages_per_day'),
            'resets_at' => $this->resetsAt()->toIso8601String(),
        ];
    }

    public function limitReached(User $user): bool
    {
        return RateLimiter::attempts($this->limiterKey($user)) >= config('assistant_chat.messages_per_day');
    }

    public function countMessage(User $user): void
    {
        RateLimiter::hit($this->limiterKey($user), max(now()->diffInSeconds($this->resetsAt()), 1));
    }

    public function emptyReplyText(): string
    {
        return 'Perdón, no puedo contestar esa pregunta o no tengo esa información. Intenta decirlo de otra forma o consúltalo directamente en Kanri.';
    }

    public function limitText(): string
    {
        return 'Llegaste a tu tope de '.config('assistant_chat.messages_per_day').' mensajes de hoy. Se reinicia a las 12:00 a. m.';
    }

    /**
     * Mensaje para la persona y código HTTP según el error de la API de Claude. El detalle real va al log `assistant`, nunca a la persona.
     *
     * @return array{0: string, 1: int}
     */
    public function apiError(\Throwable $e): array
    {
        return match (true) {
            $e instanceof AssistantAttachmentException => [$e->getMessage(), 422],
            $e instanceof AssistantTurnTimeoutException, $this->timedOut($e) => ['La consulta tomó demasiado tiempo. Intenta acotarla: un proceso, una fecha o menos referencias.', 504],
            $e instanceof InsufficientCreditsException => ['El asistente alcanzó el cupo de la empresa. Avísale a un administrador.', 503],
            $e instanceof ProviderOverloadedException, $e instanceof RateLimitedException, $e instanceof ProviderConnectionException => ['El asistente está ocupado, intenta en un minuto.', 503],
            $this->rejectedAttachment($e) === 'password' => ['Uno de los PDF está protegido con contraseña. Quítale la protección (o ábrelo e imprímelo como un PDF nuevo) y vuelve a enviarlo.', 422],
            $this->rejectedAttachment($e) === 'file' => ['No pude leer uno de los archivos adjuntos. Revisa que no esté protegido ni dañado.', 422],
            default => ['No pude obtener la respuesta en este momento. Intenta de nuevo.', 500],
        };
    }

    /**
     * ¿La llamada a Claude se cortó por tiempo (cURL error 28)?
     */
    private function timedOut(\Throwable $e): bool
    {
        return $e instanceof ProviderConnectionException && str_contains((string) $e->getPrevious()?->getMessage(), 'timed out');
    }

    /**
     * La API responde 400 cuando no acepta un adjunto (PDF con contraseña, imagen o documento dañado). Devuelve 'password',
     * 'file' o null si el error es otro.
     */
    private function rejectedAttachment(\Throwable $e): ?string
    {
        if (! $e instanceof RequestException || $e->response?->status() !== 400) {
            return null;
        }

        $body = $e->response->body();

        return match (true) {
            str_contains($body, 'password protected') => 'password',
            (bool) preg_match('/\b(pdf|document|image|media_type|base64)\b/i', $body) => 'file',
            default => null,
        };
    }

    private function limiterKey(User $user): string
    {
        return 'ai-chat:'.$user->id;
    }

    private function resetsAt()
    {
        return now(config('assistant_chat.timezone'))->addDay()->startOfDay();
    }

    /**
     * Borra las conversaciones que nunca tuvieron una respuesta de Blessi (el primer turno falló) y llevan más de 24 horas sin
     * movimiento, con sus mensajes a medias y sus carpetas de adjuntos. Una conversación con al menos una respuesta no se toca.
     */
    public function purgeEmptyConversations(): int
    {
        $count = 0;

        Conversation::query()
            ->where('participant_type', Conversation::participantType(new User))
            ->where('updated_at', '<', now()->subDay())
            ->whereDoesntHave('messages', fn ($messages) => $messages->where('role', 'assistant')->where('status', 'completed'))
            ->get()
            ->each(function (Conversation $conversation) use (&$count) {
                app(AssistantAttachmentService::class)->purgeConversation((int) $conversation->participant_id, $conversation->id);
                $conversation->messages()->delete();
                $conversation->delete();
                $count++;
            });

        return $count;
    }

    public function titleFrom(string $message): string
    {
        $sentence = preg_split('/(?<=[.?!])\s|\R/u', trim($message))[0];
        $sentence = ltrim($sentence, '¿¡ ');

        return Str::limit($sentence, config('assistant_chat.title_max_length'), '…', preserveWords: true);
    }

    public function startConversation(User $user, string $message): string
    {
        return resolve(ConversationStore::class)->storeConversation(
            Conversation::participantType($user),
            Conversation::participantKey($user),
            $this->titleFrom($message)
        );
    }

    /**
     * Deja el mensaje de la persona con su texto limpio: lo que se guardó incluye los datos internos de la pantalla (ver
     * RunAssistantTurn::prompt) y no deben verse ni reenviarse en el historial.
     */
    public function cleanUserMessage(string $conversation_id, string $message): void
    {
        $record = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($record && $record->content !== $message) {
            $record->content = $message;
            $record->save();
        }
    }

    public function ownsConversation(User $user, string $conversation_id): bool
    {
        return resolve(ConversationStore::class)->conversationBelongsTo(
            $conversation_id,
            Conversation::participantType($user),
            Conversation::participantKey($user)
        );
    }

    public function logResponse(User $user, AgentResponse $response, array $extra = []): void
    {
        $usage = $response->usage;
        $model = $response->meta->model ?? config('assistant_chat.model');

        Log::channel('assistant')->info('respuesta', [
            'user_id' => $user->id,
            'username' => $user->username,
            'model' => $model,
            'input_tokens' => $usage->uncachedInputTokens(),
            'output_tokens' => $usage->outputTokens,
            'cache_read_tokens' => $usage->cacheReadInputTokens ?? 0,
            'cache_write_tokens' => $usage->cacheWriteInputTokens ?? 0,
            'cost_usd' => $this->estimateCost($model, $usage),
        ] + $extra);
    }

    public function logTool(User $user, string $tool, array $parameters, ?int $rows, string $type, int $milliseconds, array $extra = []): void
    {
        Log::channel('assistant')->info('herramienta', array_merge([
            'user_id' => $user->id,
            'username' => $user->username,
            'tool' => $tool,
            'parameters' => $parameters,
            'rows' => $rows,
            'ok' => $type === 'ok',
            'type' => $type,
            'ms' => $milliseconds,
        ], $extra));
    }

    public function logFailure(User $user, \Throwable $e): void
    {
        Log::channel('assistant')->error('fallo', [
            'user_id' => $user->id,
            'username' => $user->username,
            'error' => class_basename($e).': '.$e->getMessage(),
        ]);
    }

    public function estimateCost(string $model, $usage): ?float
    {
        $prices = config("assistant_chat.prices.{$model}");

        if (! $prices) {
            return null;
        }

        $cost = ($usage->uncachedInputTokens() * $prices['in']
            + $usage->outputTokens * $prices['out']
            + ($usage->cacheReadInputTokens ?? 0) * $prices['cache_read']
            + ($usage->cacheWriteInputTokens ?? 0) * $prices['cache_write']) / 1_000_000;

        return round($cost, 6);
    }

    /**
     * Detiene una respuesta en cola o en curso: deja la marca que el trabajo revisa antes de cada llamada a Claude, libera a la
     * persona para que pregunte otra vez y devuelve el estado final (el que ya tenía si la respuesta ya terminó).
     */
    public function cancelRun(User $user, string $run_id): string
    {
        $run = $this->findRun($run_id);
        $status = $run['status'] ?? 'failed';

        if (in_array($status, ['done', 'failed', 'cancelled'], true)) {
            return $status;
        }

        Cache::put('ai_run_cancel:'.$run_id, true, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
        $this->putRun($run_id, array_merge($run, ['status' => 'cancelled']));
        $this->releaseRun($user, $run_id);

        return 'cancelled';
    }

    /**
     * Borra de la conversación lo que dejó un turno detenido: la pregunta de la persona y, si Claude alcanzó a contestar, su
     * respuesta, para que no ensucien el historial ni se le envíen a Claude después.
     */
    public function discardTurn(string $conversation_id, string $message): void
    {
        $messages = Conversation::query()->find($conversation_id)?->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get() ?? collect();

        $turn = [];

        foreach ($messages as $record) {
            $turn[] = $record->getKey();

            if ($record->role === 'user') {
                if (! str_starts_with((string) $record->content, $message)) {
                    return;
                }

                Conversation::query()->find($conversation_id)->messages()->whereKey($turn)->delete();

                return;
            }
        }
    }
}
