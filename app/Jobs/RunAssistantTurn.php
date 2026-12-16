<?php

namespace App\Jobs;

use App\Ai\Agents\KanriAssistant;
use App\Events\AssistantReplyReady;
use App\Exceptions\AssistantAttachmentException;
use App\Exceptions\AssistantTurnCancelledException;
use App\Exceptions\AssistantTurnTimeoutException;
use App\Models\User;
use App\Services\AssistantActionService;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use App\Services\AssistantClarificationService;
use App\Services\AssistantLinkService;
use App\Services\AssistantTableService;
use App\Services\AssistantTraceService;
use App\Services\AssistantTransferService;
use App\Services\AssistantTurnClock;
use App\Support\AuditOrigin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Throwable;

class RunAssistantTurn implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 110;

    public bool $failOnTimeout = true;

    public function __construct(
        public string $run_id,
        public int $user_id,
        public string $conversation_id,
        public string $message,
        public bool $is_new,
        public ?string $model = null,
        public array $attachments = [],
        public ?string $context = null,
        public bool $free = false,
        public ?array $clarification_answers = null
    ) {
        $this->onConnection(config('assistant_chat.queue_connection'));
        $this->onQueue(config('assistant_chat.queue'));
        $this->timeout = config('assistant_chat.job_timeout_seconds');
    }

    public function handle(): void
    {
        app(AssistantTurnClock::class)->start();
        app(AssistantTurnClock::class)->forRun($this->run_id);
        Log::shareContext(['turno' => $this->run_id]);

        $service = new AssistantChatService;
        $user = User::find($this->user_id);

        if (! $user) {
            app(AssistantAttachmentService::class)->delete($this->attachments);

            return;
        }

        $run = $service->findRun($this->run_id) ?? ['user_id' => $this->user_id, 'conversation_id' => $this->conversation_id];

        if (app(AssistantTurnClock::class)->cancelled()) {
            $this->abandon($service);
            $this->finish($user, $service);

            return;
        }

        $service->putRun($this->run_id, array_merge($run, ['status' => 'running']));

        app()->instance(AuditOrigin::CHAT, true);

        $attachments = app(AssistantAttachmentService::class);

        try {
            if ($error = $attachments->limitsError($this->attachments)) {
                $attachments->delete($this->attachments);

                throw new AssistantAttachmentException($error);
            }

            $files = collect($this->attachments)
                ->map(fn (array $item) => match (true) {
                    $item['kind'] === 'image' => Image::fromPath($item['path'])->as($item['name']),
                    $item['kind'] === 'excel' => Document::fromPath($attachments->excelTextFile($item))->as($item['name'].'.txt'),
                    default => Document::fromPath($item['path'])->as($item['name']),
                })
                ->all();
            $with_files = $files !== [];

            $answers = app(AssistantClarificationService::class)->resolveAnswers($this->conversation_id, $this->clarification_answers);

            // Con adjuntos (imágenes o archivos) siempre se usa el modelo fijo de config (Sonnet), aunque la persona haya elegido otro
            $response = (new KanriAssistant($user, $with_files ? config('assistant_chat.image_model') : $this->model, $with_files, $this->conversation_id, $this->run_id))
                ->continue($this->conversation_id, $user)
                ->prompt($this->prompt($answers), attachments: $files);

            if (app(AssistantTurnClock::class)->cancelled()) {
                throw new AssistantTurnCancelledException('La persona detuvo la respuesta.');
            }

            $service->cleanUserMessage($this->conversation_id, $this->message);

            if ($answers) {
                app(AssistantClarificationService::class)->saveAnswers($this->conversation_id, $answers, $this->clarification_answers ?? []);
            }

            $service->logResponse($user, $response, ['segundos' => round(app(AssistantTurnClock::class)->elapsed(), 1), 'pasos' => $response->steps->count()] + ($with_files
                ? ['adjuntos' => collect($this->attachments)->map(fn (array $item) => array_filter(['tipo' => $item['kind'], 'kb' => (int) round($item['size'] / 1024), 'paginas' => $item['pages'] ?? null, 'hojas' => $item['sheets'] ?? null, 'filas' => $item['rows'] ?? null]))->all()]
                : []));
            $this->free || $service->countMessage($user);
            $attachments->link($this->conversation_id, $this->attachments);

            $text = trim((string) $response->text);

            if ($text === '') {
                $service->logFailure($user, new \RuntimeException('Claude terminó sin texto de respuesta (pasos agotados o sin contenido)'));
                $text = $service->emptyReplyText();
            }

            $tables = app(AssistantTableService::class)->attach($this->run_id, $this->conversation_id);
            $links = app(AssistantLinkService::class)->attach($this->run_id, $this->conversation_id);
            $clarification = app(AssistantClarificationService::class)->attach($this->run_id, $this->conversation_id);
            $action = app(AssistantActionService::class)->attach($this->run_id, $this->conversation_id);
            $transfers = app(AssistantTransferService::class)->attach($this->run_id, $this->conversation_id);
            app(AssistantTraceService::class)->attach($this->run_id, $this->conversation_id);

            $service->putRun($this->run_id, array_merge($run, [
                'status' => 'done',
                'reply' => ['type' => 'text', 'text' => $text]
                    + ($tables || $links || $clarification || $action || $transfers ? ['message_id' => ($tables ?? $links ?? $clarification ?? $action ?? $transfers)['message_id']] : [])
                    + ($transfers ? ['transfers' => $transfers['transfers']] : [])
                    + ($clarification ? ['clarification' => $clarification['clarification']] : [])
                    + ($action ? ['action' => $action['action']] : [])
                    + ($tables ? ['tables' => $tables['tables']] : [])
                    + ($links ? ['links' => $links['links']] : []),
                'usage' => $service->usage($user),
            ]));
        } catch (AssistantTurnCancelledException) {
            $this->abandon($service);
        } catch (Throwable $e) {
            $this->markFailed($e, $service, $user);
        } finally {
            app()->forgetInstance(AuditOrigin::CHAT);
        }

        $this->finish($user, $service);
    }

    /**
     * Mensaje de la persona más, si la pantalla los mandó, los datos internos (ids, fechas ISO) que ayudan a consultar sin
     * errores, y, si respondió una tarjeta de aclaración, lo que eligió (etiqueta y descripción) marcado como dato del sistema.
     * Claude no debe nombrarlos: quien pregunta nunca ve ids.
     */
    private function prompt(?array $answers = null): string
    {
        $note = app(AssistantClarificationService::class)->systemNote($answers);

        return $this->message
            .($this->context ? "\n\n[Datos de la pantalla para consultar con precisión; no los menciones ni los repitas: {$this->context}]" : '')
            .($note ? "\n\n{$note}" : '');
    }

    public function failed(?Throwable $exception): void
    {
        $service = new AssistantChatService;

        if ($user = User::find($this->user_id)) {
            if ($exception && ! in_array($service->findRun($this->run_id)['status'] ?? null, ['done', 'failed'], true)) {
                $this->markFailed($exception, $service, $user);
            }

            $this->finish($user, $service);
        }
    }

    /**
     * La persona detuvo la respuesta: no se guarda nada de este turno (ni la pregunta ni lo que Claude alcanzó a contestar), no
     * cuenta en su límite y los adjuntos se borran.
     */
    private function abandon(AssistantChatService $service): void
    {
        app(AssistantAttachmentService::class)->delete($this->attachments);
        app(AssistantTableService::class)->discard($this->run_id);
        app(AssistantLinkService::class)->discard($this->run_id);
        app(AssistantClarificationService::class)->discard($this->run_id);
        app(AssistantActionService::class)->discard($this->run_id);
        app(AssistantTransferService::class)->discard($this->run_id);
        app(AssistantTraceService::class)->discard($this->run_id);

        $service->discardTurn($this->conversation_id, $this->message);

        $run = $service->findRun($this->run_id) ?? ['user_id' => $this->user_id, 'conversation_id' => $this->conversation_id];
        $service->putRun($this->run_id, array_merge($run, ['status' => 'cancelled']));
    }

    private function markFailed(Throwable $e, AssistantChatService $service, User $user): void
    {
        $service->logFailure($user, $e);

        if ($e instanceof AssistantTurnTimeoutException) {
            Log::channel('ai')->warning('turno_cortado', ['segundos' => round(app(AssistantTurnClock::class)->elapsed(), 1)]);
        }

        app(AssistantTableService::class)->discard($this->run_id);
        app(AssistantLinkService::class)->discard($this->run_id);
        app(AssistantClarificationService::class)->discard($this->run_id);
        app(AssistantActionService::class)->discard($this->run_id);
        app(AssistantTransferService::class)->discard($this->run_id);
        app(AssistantTraceService::class)->discard($this->run_id);

        [$text, $code] = $service->apiError($e);
        $run = $service->findRun($this->run_id) ?? ['user_id' => $this->user_id, 'conversation_id' => $this->conversation_id];

        $service->putRun($this->run_id, array_merge($run, ['status' => 'failed', 'error' => ['message' => $text, 'code' => $code]]));
    }

    private function finish(User $user, AssistantChatService $service): void
    {
        $service->releaseRun($user, $this->run_id);
        Log::flushSharedContext();

        $status = $service->findRun($this->run_id)['status'] ?? 'failed';

        // Si Reverb está apagado el aviso se pierde, pero la respuesta ya quedó guardada y el frontend la trae por polling
        try {
            AssistantReplyReady::dispatch($this->user_id, $this->run_id, $status);
        } catch (Throwable $e) {
            Log::warning('Blessi: no se pudo avisar por Reverb', ['error' => $e->getMessage()]);
        }
    }
}
