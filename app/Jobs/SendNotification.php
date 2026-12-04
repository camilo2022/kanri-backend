<?php

namespace App\Jobs;

use App\Events\NotificationSent;
use App\Models\Notification;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $notification_id)
    {
        $this->onQueue(Notification::QUEUE);
    }

    public function handle(): void
    {
        $notification = Notification::find($this->notification_id);

        if (! $notification || $notification->status !== Notification::PENDING) {
            return;
        }

        $notification->status = Notification::SENT;
        $notification->sent_at = now();
        $notification->save();

        NotificationSent::dispatch($notification);

        app(ExpoPushService::class)->send($notification);
    }

    public function failed(?Throwable $exception): void
    {
        Notification::where('id', $this->notification_id)
            ->where('status', Notification::PENDING)
            ->update(['status' => Notification::FAILED]);
    }
}
