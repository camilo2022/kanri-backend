<?php

namespace App\Http\Resources\Notification;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'notification' => [
                'id' => $this->id,
                'notification_type_id' => $this->notification_type_id,
                'user_id' => $this->user_id,
                'title' => $this->title,
                'message' => $this->message,
                'path' => $this->path,
                'model_type' => $this->model_type,
                'model_id' => $this->model_id,
                'status' => $this->status,
                'sent_at' => $this->formatDate($this->sent_at),
                'read_at' => $this->formatDate($this->read_at),
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'notification_type' => $this->notification_type,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
