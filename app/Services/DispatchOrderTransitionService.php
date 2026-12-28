<?php

namespace App\Services;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Cambios de estado de la orden de despacho y de sus líneas. Las reglas de cada paso (estado, sede, alistamiento o empaque
 * aprobado, facturas…) viven en el request de cada acción; aquí solo se ejecuta el cambio. Quién y cuándo hizo cada
 * paso queda en la auditoría de la orden (relaciones picking_audit, packing_audit… de DispatchOrder).
 */
class DispatchOrderTransitionService
{
    /** Facturas registradas en la orden ({system, prefix, number, verified, message}). */
    public function invoices(DispatchOrder $order): Collection
    {
        return collect(data_get($order->settings, 'invoices', []));
    }

    public function hasInvoices(DispatchOrder $order): bool
    {
        return $this->invoices($order)->isNotEmpty();
    }

    /** La sede de la orden debe estar asignada al empleado del usuario. */
    public function hasHeadquarter(?User $user, DispatchOrder $order): bool
    {
        return (bool) $user?->employee?->headquarters()->whereKey($order->headquarter_id)->exists();
    }

    /** Mensaje si la orden no está en el estado esperado. */
    public function statusError(DispatchOrder $order, string $expected): ?string
    {
        return $order->status === $expected ? null : "La orden de despacho no está {$expected} (está {$order->status}).";
    }

    /** Regla de cartera: la referencia tiene una línea activa en una orden de despacho con facturas registradas. */
    public function invoicedLineError(OrderDetail $detail): ?string
    {
        $line = $detail->dispatch_lines()->whereIn('status', DispatchOrderDetail::committing_statuses())->with('dispatch_order')->get()
            ->first(fn (DispatchOrderDetail $line) => $this->hasInvoices($line->dispatch_order));

        return $line ? "La referencia está en la orden de despacho {$line->dispatch_order->consecutive} con facturas registradas; ya no se puede cambiar." : null;
    }

    /**
     * Avanza la orden a `$to` y mueve SOLO las líneas del estado anterior al nuevo (las pendientes y canceladas
     * no se mueven). Devuelve las líneas que se movieron.
     *
     * @return Collection<int, DispatchOrderDetail>
     */
    public function advance(DispatchOrder $order, string $from, string $to): Collection
    {
        $order->status = $to;
        $order->save();

        $lines = $order->details()->where('status', DispatchOrder::line_statuses()[$from])->get();

        foreach ($lines as $line) {
            $line->status = DispatchOrder::line_statuses()[$to];
            $line->save();
        }

        return $lines;
    }

    /** Preparando -> Alistando (la orden entra a alistar). */
    public function picking(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);
        $this->advance($order, DispatchOrder::PREPARING, DispatchOrder::PICKING);

        return $order;
    }

    /** Alistando -> Preparando: las líneas Alistado vuelven a Preparado (su request exige que no haya un alistamiento vivo). */
    public function preparing(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);
        $this->advance($order, DispatchOrder::PICKING, DispatchOrder::PREPARING);

        return $order;
    }

    /** Alistando -> Empacando a mano: las líneas Alistado pasan a Empacado con las unidades que tienen. */
    public function packing(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);
        $this->advance($order, DispatchOrder::PICKING, DispatchOrder::PACKING);

        return $order;
    }

    /** Empacando -> Facturando a mano: las líneas Empacado pasan a Facturado. */
    public function invoicing(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);
        $this->advance($order, DispatchOrder::PACKING, DispatchOrder::INVOICING);

        return $order;
    }

    /**
     * Guarda las facturas (ya verificadas por el request {system, prefix, number, verified, message}), la transportadora y la
     * guía con las que se despacha una orden Facturando. Reemplaza lo registrado antes.
     */
    public function registerInvoices(int $id, array $registered, int $carrier_id, string $guide): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);

        $order->carrier_id = $carrier_id;
        $order->guide = $guide;
        $order->settings = ['invoices' => $registered];
        $order->save();

        return $order;
    }

    /** Facturando -> Despachado: las referencias del pedido pasan a Despachado (el request exige facturas verificadas, transportadora y guía). */
    public function dispatch(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);

        $lines = $this->advance($order, DispatchOrder::INVOICING, DispatchOrder::DISPATCHED);

        foreach ($lines as $line) {
            $detail = OrderDetail::findOrFail($line->order_detail_id);

            if ($detail->status === OrderDetail::COMMITTED) {
                $detail->status = OrderDetail::DISPATCHED;
                $detail->save();
            }
        }

        return $order;
    }

    /**
     * Cancela la orden: solo las líneas del estado que corresponde al de la orden pasan a Cancelado (las pendientes no se
     * tocan) y sus referencias del pedido a Cancelado. El pedido no se cancela y el alistamiento y el empaque quedan como
     * están.
     */
    public function cancel(int $id): DispatchOrder
    {
        $order = DispatchOrder::findOrFail($id);

        $lines = $order->details()->where('status', DispatchOrder::line_statuses()[$order->status])->get();

        foreach ($lines as $line) {
            $this->moveLine($line, DispatchOrderDetail::CANCELLED);
        }

        $order->status = DispatchOrder::CANCELLED;
        $order->save();

        return $order;
    }

    /** Una línea pasa a Pendiente (la referencia vuelve a Aprobado y se puede volver a filtrar). */
    public function linePending(int $line_id): DispatchOrderDetail
    {
        return $this->changeLine($line_id, DispatchOrderDetail::PENDING);
    }

    /** Una línea pasa a Cancelado (la referencia del pedido se cancela). */
    public function lineCancel(int $line_id): DispatchOrderDetail
    {
        return $this->changeLine($line_id, DispatchOrderDetail::CANCELLED);
    }

    /** Regla de cartera: al suspender, rechazar o cancelar una referencia comprometida, su línea activa se cancela en la orden de despacho. */
    public function cancelLines(OrderDetail $detail): void
    {
        foreach ($detail->dispatch_lines()->whereIn('status', DispatchOrderDetail::committing_statuses())->get() as $line) {
            $line->status = DispatchOrderDetail::CANCELLED;
            $line->save();
        }
    }

    /** Mensaje si cartera ya no puede suspender, rechazar o cancelar el pedido: no le quedan referencias de esos estados o alguna está en una orden de despacho con facturas. */
    public function managedOrderError(Order $order, array $statuses): ?string
    {
        if (in_array($order->status_managed, [Order::APPROVED, Order::AUTHORIZED], true) && ! $order->details()->whereIn('status', $statuses)->exists()) {
            return 'El pedido no tiene referencias por gestionar.';
        }

        return $order->details()->where('status', OrderDetail::COMMITTED)->get()->map(fn (OrderDetail $detail) => $this->invoicedLineError($detail))->filter()->first();
    }

    private function changeLine(int $line_id, string $to): DispatchOrderDetail
    {
        $line = DispatchOrderDetail::findOrFail($line_id);

        $this->moveLine($line, $to);

        return $line;
    }

    /** Cambia la línea y su referencia del pedido: Pendiente -> Aprobado, Cancelado -> Cancelado. */
    private function moveLine(DispatchOrderDetail $line, string $to): void
    {
        $line->status = $to;
        $line->save();

        $detail = OrderDetail::findOrFail($line->order_detail_id);

        if ($detail->status === OrderDetail::COMMITTED) {
            $detail->status = $to === DispatchOrderDetail::PENDING ? OrderDetail::APPROVED : OrderDetail::CANCELLED;
            $detail->save();
        }
    }
}
