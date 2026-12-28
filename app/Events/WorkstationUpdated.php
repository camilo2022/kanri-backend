<?php

namespace App\Events;

use App\Models\ProductivityDetail;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Avisa a las pantallas de los puestos de un proceso que algo cambió (inicio, parada, +1, finalizar, aprobación de un
 * movimiento, programación o turnos), para que consulten el puesto en vez de preguntar cada 15 segundos. Solo lleva ids:
 * el puesto (tipo e id), la orden de producción y el registro de trabajo; sin puesto es un cambio de todo el proceso
 * (programación en cadena, turnos). Va por su propia cola (ProductivityDetail::QUEUE).
 */
class WorkstationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public string $broadcastQueue = ProductivityDetail::QUEUE;

    public function __construct(
        public int $process_id,
        public ?string $model_type = null,
        public ?int $model_id = null,
        public ?int $production_order_id = null,
        public ?int $productivity_detail_id = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('productivity.process.'.$this->process_id)];
    }

    public function broadcastAs(): string
    {
        return 'workstation.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'model_type' => $this->model_type,
            'model_id' => $this->model_id,
            'production_order_id' => $this->production_order_id,
            'productivity_detail_id' => $this->productivity_detail_id,
        ];
    }
}
