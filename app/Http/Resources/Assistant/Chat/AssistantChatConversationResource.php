<?php

namespace App\Http\Resources\Assistant\Chat;

use App\Services\AssistantActionService;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantLinkService;
use App\Services\AssistantTableService;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatConversationResource extends JsonResource
{
    /**
     * Tipo de un adjunto guardado antes de que se anotara `kind`: se deduce de la extensión de la ruta guardada (la real, no
     * la del nombre que escribió la persona).
     */
    private function kindOf(array $attachment): string
    {
        if (str_contains($attachment['type'] ?? '', 'image')) {
            return 'image';
        }

        return strtolower(pathinfo($attachment['path'] ?? '', PATHINFO_EXTENSION)) === 'pdf' ? 'pdf' : 'excel';
    }

    public function toArray($request)
    {
        return [
            'id' => $this->resource['conversation']->id,
            'title' => $this->resource['conversation']->title,
            'messages' => $this->resource['messages']->map(fn ($message) => [
                'id' => $message->id,
                'role' => $message->role,
                'text' => $message->content,
                'attachments' => collect(is_string($message->attachments) ? json_decode($message->attachments, true) : $message->attachments)
                    ->map(fn ($attachment) => [
                        'kind' => $attachment['kind'] ?? $this->kindOf($attachment),
                        'name' => $attachment['name'] ?? 'Archivo',
                        'available' => app(AssistantAttachmentService::class)->resolve($request->user()->id, $this->resource['conversation']->id, $attachment['path'] ?? null) !== null,
                        'available_until' => app(AssistantAttachmentService::class)->availableUntil($attachment['path'] ?? null),
                    ])
                    ->values(),
                'clarification' => ($message->meta ?: [])['clarification'] ?? null,
                'clarification_answers' => ($message->meta ?: [])['clarification_answers'] ?? null,
                'action' => collect(app(AssistantActionService::class)->view(app(AssistantActionService::class)->cardsOf($message->meta ?: [])[0] ?? null))->except(['history_line'])->all() ?: null,
                'actions' => collect(app(AssistantActionService::class)->cardsOf($message->meta ?: []))->map(fn ($card) => collect(app(AssistantActionService::class)->view($card))->except(['history_line'])->all())->values()->all(),
                'action_failures' => ($message->meta ?: [])['action_failures'] ?? [],
                'pending_count' => count((($message->meta ?: [])['pending_items'] ?? [])['items'] ?? []),
                'tables' => app(AssistantTableService::class)->summaryOf($message->meta),
                'links' => app(AssistantLinkService::class)->summaryOf($message->meta, $request->user()),
                'created_at' => $message->created_at,
            ]),
            'pagination' => [
                'total' => $this->resource['messages']->total(),
                'per_page' => $this->resource['messages']->perPage(),
                'current_page' => $this->resource['messages']->currentPage(),
                'total_pages' => $this->resource['messages']->lastPage(),
            ],
        ];
    }
}
