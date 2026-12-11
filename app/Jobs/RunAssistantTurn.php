<?php

namespace App\Jobs;

use App\Ai\Agents\KanriAssistant;
use App\Events\AssistantReplyReady;
use App\Models\User;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use App\Services\AssistantLinkService;
use App\Services\AssistantTableService;
use App\Support\AuditOrigin;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Models\Conversation;
use Throwable;

class RunAssistantTurn implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public bool $failOnTimeout = true;

    public function __construct(
        public string $run_id,
        public int $user_id,
        public string $conversation_id,
        public string $message,
        public bool $is_new,
        public ?string $model = null,
        public array $images = []
    ) {
        $this->onQueue(config('assistant_chat.queue'));
        $this->timeout = config('assistant_chat.job_timeout_seconds');
    }

    public function handle(): void
    {
        $service = new AssistantChatService();
        $user = User::find($this->user_id);

        if (! $user) {
            app(AssistantAttachmentService::class)->delete($this->images);

            return;
        }

        $run =$service->findRun($this->run_id) ?? ['user_id' => $this->user_id, 'conversation_id' => $this->conversation_id];

        $service->putRun($this->run_id, array_merge($run, ['status' => 'running']));

        app()->instance(AuditOrigin::CHAT, true);
        app(AssistantLinkService::class)->discard($user);
        app(AssistantTableService::class)->discard($user);

        try {
            $attachments = collect($this->images)->map(fn (array $image) => Image::fromPath($image['path'])->as($image['name']))->all();
            $with_images = $attachments !== [];

            // Con imágenes siempre se usa el modelo fijo de config (Sonnet), aunque la persona haya elegido otro
            $response = (new KanriAssistant($user, $with_images ? config('assistant_chat.image_model') : $this->model, $with_images))
                ->continue($this->conversation_id, $user)
                ->prompt($this->message, attachments: $attachments);

            $service->logResponse($user, $response, $with_images
                ? ['adjuntos' => collect($this->images)->map(fn (array $image) => ['tipo' => 'imagen', 'kb' => (int) round($image['size'] / 1024)])->all()]
                : []);
            $service->countMessage($user);

            $text = trim((string) $response->text);

            if ($text === '') {
                $service->logFailure($user, new \RuntimeException('Claude terminó sin texto de respuesta (pasos agotados o sin contenido)'));
                $text = $service->emptyReplyText();
            }

            $tables = app(AssistantTableService::class)->attach($user, $this->conversation_id);
            $links = app(AssistantLinkService::class)->attach($user, $this->conversation_id);

            $service->putRun($this->run_id, array_merge($run, [
                'status' => 'done',
                'reply' => ['type' => 'text', 'text' => $text]
                    + ($tables || $links ? ['message_id' => ($tables ?? $links)['message_id']] : [])
                    + ($tables ? ['tables' => $tables['tables']] : [])
                    + ($links ? ['links' => $links['links']] : []),
                'usage' => $service->usage($user),
            ]));
        } catch (Throwable $e) {
            $this->markFailed($e, $service, $user);
        } finally {
            app()->forgetInstance(AuditOrigin::CHAT);
            app(AssistantAttachmentService::class)->delete($this->images);
        }

        $this->finish($user, $service);
    }

    public function failed(?Throwable $exception): void
    {
        $service = new AssistantChatService();
        app(AssistantAttachmentService::class)->delete($this->images);

        if ($user = User::find($this->user_id)) {
            if ($exception && ! in_array($service->findRun($this->run_id)['status'] ?? null, ['done', 'failed'], true)) {
                $this->markFailed($exception, $service, $user);
            }

            $this->finish($user, $service);
        }
    }

    private function markFailed(Throwable $e, AssistantChatService $service, User $user): void
    {
        $service->logFailure($user, $e);

        if ($this->is_new) {
            Conversation::query()->whereKey($this->conversation_id)->doesntHave('messages')->delete();
        }

        [$text, $code] = $service->apiError($e);
        $run = $service->findRun($this->run_id) ?? ['user_id' => $this->user_id, 'conversation_id' => $this->conversation_id];

        $service->putRun($this->run_id, array_merge($run, ['status' => 'failed', 'error' => ['message' => $text, 'code' => $code]]));
    }

    private function finish(User $user, AssistantChatService $service): void
    {
        $service->releaseRun($user, $this->run_id);

        $status = $service->findRun($this->run_id)['status'] ?? 'failed';

        // Si Reverb está apagado el aviso se pierde, pero la respuesta ya quedó guardada y el frontend la trae por polling
        try {
            AssistantReplyReady::dispatch($this->user_id, $this->run_id, $status);
        } catch (Throwable $e) {
            Log::warning('Blessi: no se pudo avisar por Reverb', ['error' => $e->getMessage()]);
        }
    }
}
