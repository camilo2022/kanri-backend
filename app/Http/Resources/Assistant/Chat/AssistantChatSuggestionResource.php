<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatSuggestionResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'suggestions' => collect($this->resource)->map(fn ($suggestion) => [
                'icon' => $suggestion['icon'],
                'title' => $suggestion['title'],
                'description' => $suggestion['description'],
                'question' => $suggestion['question'],
                'flow' => $suggestion['flow'] ?? null,
            ])->values(),
        ];
    }
}
