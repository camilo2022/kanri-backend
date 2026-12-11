<?php

namespace App\Http\Resources\Assistant\Chat;

use App\Services\AssistantLinkService;
use App\Services\AssistantTableService;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatConversationResource extends JsonResource
{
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
                    ->map(fn ($attachment) => ['kind' => 'image', 'name' => $attachment['name'] ?? 'Imagen'])
                    ->values(),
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
