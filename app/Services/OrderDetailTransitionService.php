<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Support\Collection;

/**
 * Valida el cambio de estado de una referencia del pedido (cada ruta pide un estado). Agotado solo lo marca el vendedor al
 * aprobar el pedido, así que ninguna ruta de referencia lo pide. Comprometido lo pone el filtro; de Comprometido vuelve a
 * Aprobado (la línea de la orden de despacho queda pendiente) o pasa a Despachado (la orden de despacho se despacha) sin
 * ruta propia: lo hace el módulo de órdenes de despacho.
 */
class OrderDetailTransitionService
{
    /** Cambios que se piden a una referencia según su estado actual. */
    private const TRANSITIONS = [
        OrderDetail::PENDING => [OrderDetail::APPROVED, OrderDetail::CANCELLED, OrderDetail::REJECTED],
        OrderDetail::APPROVED => [OrderDetail::SUSPENDED, OrderDetail::CANCELLED, OrderDetail::REJECTED, OrderDetail::COMMITTED, OrderDetail::DISPATCHED],
        OrderDetail::SUSPENDED => [OrderDetail::APPROVED, OrderDetail::CANCELLED, OrderDetail::REJECTED],
        OrderDetail::CANCELLED => [OrderDetail::APPROVED],
        OrderDetail::REJECTED => [OrderDetail::APPROVED],
        OrderDetail::COMMITTED => [OrderDetail::SUSPENDED, OrderDetail::CANCELLED, OrderDetail::REJECTED],
    ];

    /**
     * Referencias que quedan aprobadas al aprobar o autorizar el pedido: las pendientes y, si estaba suspendido, rechazado o
     * cancelado, las que quedaron así con él. Las que se suspendieron, rechazaron o cancelaron aparte se aprueban una a una.
     *
     * @return Collection<int, OrderDetail>
     */
    public function approvable(Order $order): Collection
    {
        $closed = in_array($order->status_managed, [Order::SUSPENDED, Order::REJECTED, Order::CANCELLED], true) ? $order->status_managed_audit : null;

        return $order->details()->with('status_audit')->get()->filter(function (OrderDetail $detail) use ($order, $closed) {
            if ($detail->status === OrderDetail::PENDING) {
                return true;
            }

            return $closed && $detail->status === $order->status_managed && $detail->status_audit?->id > $closed->id
                && ! in_array($detail->status_audit->old_values['status'] ?? null, [OrderDetail::REJECTED, OrderDetail::CANCELLED], true);
        });
    }

    /**
     * Mensaje de por qué la referencia no puede pasar a `$to`, o null si puede.
     */
    public function check(OrderDetail $detail, string $to): ?string
    {
        $order = $detail->order;

        if ($order->status_seller === Order::CANCELLED) {
            return 'El pedido está cancelado.';
        }

        if (! in_array($to, self::TRANSITIONS[$detail->status] ?? [], true)) {
            return "Una referencia {$detail->status} no pasa a {$to}.";
        }

        // Todo lo de cartera es de un pedido aprobado por el vendedor; cancelar una pendiente no
        if ($detail->status !== OrderDetail::PENDING || in_array($to, [OrderDetail::APPROVED, OrderDetail::REJECTED], true)) {
            if ($order->status_seller !== Order::APPROVED) {
                return 'El pedido debe estar aprobado por el vendedor.';
            }
        }

        if ($to === OrderDetail::APPROVED && ! in_array($order->status_managed, [Order::PENDING, Order::APPROVED, Order::AUTHORIZED], true)) {
            return 'El pedido ya fue gestionado por cartera.';
        }

        if ($detail->status !== OrderDetail::PENDING && $order->status_managed !== Order::APPROVED && $order->status_managed !== Order::AUTHORIZED) {
            return 'Cartera debe haber aprobado el pedido.';
        }

        // Despachar: la referencia debe estar aprobada y el pedido autorizado por cartera
        if ($to === OrderDetail::DISPATCHED && $order->status_managed !== Order::AUTHORIZED) {
            return 'Para despachar, cartera debe haber autorizado el pedido.';
        }

        // Regla de cartera: una referencia comprometida se cancela, suspende o rechaza mientras su orden de despacho no tenga facturas
        if ($detail->status === OrderDetail::COMMITTED && in_array($to, [OrderDetail::SUSPENDED, OrderDetail::CANCELLED, OrderDetail::REJECTED], true)) {
            return app(DispatchOrderTransitionService::class)->invoicedLineError($detail);
        }

        return null;
    }
}
