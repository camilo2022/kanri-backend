<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Avisa a la persona que su respuesta de Blessi terminó. Se emite al instante desde el job (no hace fila en la cola) y
 * solo lleva el id y el estado: el texto se trae con GET /assistant/chat/runs/{run_id}.
 */
class AssistantReplyReady implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $user_id, public string $run_id, public string $status) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.'.$this->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'assistant.reply';
    }

    public function broadcastWith(): array
    {
        return ['run_id' => $this->run_id, 'status' => $this->status];
    }
}
