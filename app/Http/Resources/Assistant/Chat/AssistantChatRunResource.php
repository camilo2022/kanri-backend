<?php

namespace App\Http\Resources\Assistant\Chat;

use App\Services\AssistantLinkService;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistantChatRunResource extends JsonResource
{
    public function toArray($request)
    {
        $reply = $this->resource['reply'] ?? null;

        if (isset($reply['links'])) {
            $reply['links'] = app(AssistantLinkService::class)->summaryOf(['links' => $reply['links']], $request->user());
        }

        return [
            'run_id' => $this->resource['run_id'],
            'conversation_id' => $this->resource['conversation_id'],
            'status' => $this->resource['status'],
            'reply' => $reply,
            'usage' => $this->resource['usage'] ?? null,
            'error' => isset($this->resource['error']) ? ['message' => $this->resource['error']['message']] : null,
        ];
    }
}
