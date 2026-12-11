<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatUsageResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'used' => $this->resource['used'],
            'limit' => $this->resource['limit'],
            'resets_at' => $this->resource['resets_at'],
        ];
    }
}
