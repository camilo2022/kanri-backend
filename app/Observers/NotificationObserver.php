<?php

namespace App\Observers;

use App\Services\NotificationRecorder;
use Illuminate\Database\Eloquent\Model;

class NotificationObserver
{
    public function __construct(protected NotificationRecorder $notification_recorder) {}

    public function created(Model $model): void
    {
        $this->notification_recorder->record($model, 'created');
    }

    public function updated(Model $model): void
    {
        $this->notification_recorder->record($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->notification_recorder->record($model, 'deleted');
    }

    public function restored(Model $model): void
    {
        $this->notification_recorder->record($model, 'restored');
    }
}
