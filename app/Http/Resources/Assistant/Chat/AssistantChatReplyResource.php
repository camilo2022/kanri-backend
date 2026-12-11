<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatReplyResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'conversation_id' => $this->resource['conversation_id'],
            'reply' => [
                'type' => $this->resource['reply']['type'],
                'text' => $this->resource['reply']['text'],
                'resets_at' => $this->resource['reply']['resets_at'] ?? null,
            ],
            'usage' => $this->resource['usage'] ?? null,
        ];
    }
}
