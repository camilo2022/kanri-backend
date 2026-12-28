<?php

use App\Services\ProcessAccessService;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Avisos de los puestos de trabajo de un proceso: solo para quien tiene asignado ese proceso
Broadcast::channel('productivity.process.{process_id}', function ($user, $process_id) {
    return app(ProcessAccessService::class)->allows($user, [(int) $process_id]);
});
