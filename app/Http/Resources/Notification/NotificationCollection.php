<?php

namespace App\Http\Resources\Notification;

use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class NotificationCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'notifications' => $this->collection->map(function ($notification) {
                return [
                    'id' => $notification->id,
                    'notification_type_id' => $notification->notification_type_id,
                    'user_id' => $notification->user_id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'path' => $notification->path,
                    'model_type' => $notification->model_type,
                    'model_id' => $notification->model_id,
                    'status' => $notification->status,
                    'sent_at' => $this->formatDate($notification->sent_at),
                    'read_at' => $this->formatDate($notification->read_at),
                    'created_at' => $this->formatDate($notification->created_at),
                    'updated_at' => $this->formatDate($notification->updated_at),
                    'notification_type' => $notification->notification_type,
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
                'unread' => Notification::where('user_id', $request->user()->id)
                    ->where('status', Notification::SENT)
                    ->whereNull('read_at')
                    ->count(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
