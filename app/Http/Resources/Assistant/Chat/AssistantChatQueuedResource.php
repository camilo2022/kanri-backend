<?php

namespace App\Http\Resources\Assistant\Chat;

use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatQueuedResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'conversation_id' => $this->resource['conversation_id'],
            'run_id' => $this->resource['run_id'],
            'channel' => $this->resource['channel'],
        ];
    }
}
