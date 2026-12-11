<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\ResourceCollection;

class AssistantChatConversationCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'conversations' => $this->collection->map(fn ($conversation) => [
                'id' => $conversation->id,
                'title' => $conversation->title,
                'updated_at' => $conversation->updated_at,
            ]),
            'pagination' => [
                'total' => $this->total(),
                'per_page' => $this->perPage(),
                'current_page' => $this->currentPage(),
                'total_pages' => $this->lastPage(),
            ],
        ];
    }
}
