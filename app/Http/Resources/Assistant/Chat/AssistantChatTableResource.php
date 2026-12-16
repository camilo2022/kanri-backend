<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatTableResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'title' => $this->resource['title'],
            'columns' => $this->resource['columns'],
            'groups' => $this->resource['groups'],
            'merge' => $this->resource['merge'] ?? [],
            'rows' => $this->resource['rows'],
            'total' => $this->resource['total'],
            'truncated' => $this->resource['truncated'],
            'original_total' => $this->resource['original_total'],
            'answered_at' => $this->resource['answered_at'],
            'loaded_at' => $this->resource['loaded_at'],
            'refreshed' => $this->resource['refreshed'],
        ];
    }
}
