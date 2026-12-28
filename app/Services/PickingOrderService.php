<?php

namespace App\Services;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\DispatchOrderDetailQuantity;
use App\Models\OrderDetail;
use App\Models\PickingOrder;
use App\Models\PickingOrderDetail;
use App\Models\PickingOrderDetailQuantity;
use Illuminate\Support\Str;

/**
 * Orden de alistamiento: una sola viva por orden de despacho (índice único sobre la columna generada). Trabaja las líneas
 * Alistado; el conteo guarda lo esperado (filtrado) y lo contado por talla, y permite contar de más. Al aprobarse, lo
 * alistado sobrescribe las unidades de las líneas de la orden de despacho y la orden pasa a Empacando.
 */
class PickingOrderService
{
    public function store(int $dispatch_order_id): PickingOrder
    {
        $order = DispatchOrder::findOrFail($dispatch_order_id);

        $lines = $order->details()->where('status', DispatchOrderDetail::PICKED)->with('quantities')->get();

        $picking = new PickingOrder;
        $picking->uuid = (string) Str::uuid();
        $picking->dispatch_order_id = $order->id;
        $picking->status = PickingOrder::PENDING;
        $picking->save();

        foreach ($lines as $line) {
            $detail = new PickingOrderDetail;
            $detail->picking_order_id = $picking->id;
            $detail->dispatch_order_detail_id = $line->id;
            $detail->save();

            foreach ($line->quantities as $quantity) {
                $row = new PickingOrderDetailQuantity;
                $row->picking_order_detail_id = $detail->id;
                $row->size_id = $quantity->size_id;
                $row->expected = $quantity->quantity;
                $row->quantity = 0;
                $row->save();
            }
        }

        return $picking;
    }

    /**
     * Conteo del alistamiento (cantidades absolutas por talla; se puede contar más de lo filtrado).
     *
     * @param  array<int, array{picking_order_detail_id: int, quantities: array<int, array{size_id: int, quantity: int}>}>  $details
     */
    public function count(PickingOrder $picking, array $details): PickingOrder
    {
        $picking = PickingOrder::findOrFail($picking->id);

        foreach ($details as $item) {
            $detail = $picking->details()->findOrFail($item['picking_order_detail_id']);

            foreach ($item['quantities'] as $quantity) {
                $row = $detail->quantities()->where('size_id', $quantity['size_id'])->firstOrFail();
                $row->quantity = $quantity['quantity'];
                $row->save();
            }
        }

        return $picking;
    }

    /**
     * Guarda la cantidad de una talla de una referencia en el alistamiento: si la referencia (línea de la orden de despacho)
     * no está en el alistamiento la agrega con sus tallas filtradas en cero contadas, y si la talla no existe la crea (lo
     * esperado de una talla no filtrada es 0). Cantidad absoluta; no valida disponibilidad ni curva: es lo que físicamente
     * se alistó. Pendiente (quien alista) o En revisión (el líder).
     */
    public function save(PickingOrder $picking, int $dispatch_order_detail_id, int $size_id, int $quantity): PickingOrder
    {
        $picking = PickingOrder::findOrFail($picking->id);

        $line = DispatchOrderDetail::with('quantities')->findOrFail($dispatch_order_detail_id);

        $detail = $picking->details()->where('dispatch_order_detail_id', $line->id)->first();

        if (! $detail) {
            $detail = new PickingOrderDetail;
            $detail->picking_order_id = $picking->id;
            $detail->dispatch_order_detail_id = $line->id;
            $detail->save();

            foreach ($line->quantities as $filtered) {
                $row = new PickingOrderDetailQuantity;
                $row->picking_order_detail_id = $detail->id;
                $row->size_id = $filtered->size_id;
                $row->expected = $filtered->quantity;
                $row->quantity = 0;
                $row->save();
            }
        }

        $row = $detail->quantities()->where('size_id', $size_id)->first();

        if (! $row) {
            $row = new PickingOrderDetailQuantity;
            $row->picking_order_detail_id = $detail->id;
            $row->size_id = $size_id;
            $row->expected = 0;
        }

        $row->quantity = $quantity;
        $row->save();

        return $picking;
    }

    /** Quien alista manda el alistamiento a revisión del líder: Pendiente -> En revisión. */
    public function review(PickingOrder $picking): PickingOrder
    {
        $picking = PickingOrder::findOrFail($picking->id);

        $picking->status = PickingOrder::REVIEWING;
        $picking->save();

        return $picking;
    }

    /**
     * Aprueba el alistamiento: desde Pendiente solo si lo contado es igual a lo filtrado en cada talla; desde En revisión lo
     * aprueba el líder con las cantidades que haya. Lo alistado sobrescribe las unidades de las líneas Alistado de la orden
     * de despacho (una línea en 0 en todas las tallas queda Pendiente y su referencia del pedido vuelve a Aprobado; si
     * ninguna queda con unidades, no se aprueba) y la orden pasa a Empacando. El pedido nunca se toca.
     */
    public function approve(PickingOrder $picking): PickingOrder
    {
        $transitions = app(DispatchOrderTransitionService::class);
        $order = DispatchOrder::findOrFail($picking->dispatch_order_id);
        $picking = PickingOrder::with(['details' => ['quantities', 'dispatch_order_detail' => ['quantities']]])->findOrFail($picking->id);

        // Solo las líneas que siguen Alistado (una pudo pasar a Pendiente o Cancelado mientras se alistaba)
        $details = $picking->details->filter(fn (PickingOrderDetail $detail) => $detail->dispatch_order_detail->status === DispatchOrderDetail::PICKED);

        foreach ($details as $detail) {
            $line = $detail->dispatch_order_detail;

            foreach ($detail->quantities as $counted) {
                $row = $line->quantities->firstWhere('size_id', $counted->size_id);

                if ($counted->quantity === 0) {
                    $row?->delete();

                    continue;
                }

                $row ??= new DispatchOrderDetailQuantity;
                $row->dispatch_order_detail_id = $line->id;
                $row->size_id = $counted->size_id;
                $row->quantity = $counted->quantity;
                $row->save();
            }

            if ((int) $detail->quantities->sum('quantity') === 0) {
                $line->status = DispatchOrderDetail::PENDING;
                $line->save();

                $order_detail = OrderDetail::findOrFail($line->order_detail_id);

                if ($order_detail->status === OrderDetail::COMMITTED) {
                    $order_detail->status = OrderDetail::APPROVED;
                    $order_detail->save();
                }
            }
        }

        $picking->status = PickingOrder::APPROVED;
        $picking->save();

        $transitions->advance($order, DispatchOrder::PICKING, DispatchOrder::PACKING);

        return $picking;
    }

    /** Cancela un alistamiento pendiente o en revisión; los conteos quedan como historial y se puede crear otro. */
    public function cancel(PickingOrder $picking): PickingOrder
    {
        $picking = PickingOrder::findOrFail($picking->id);

        $picking->status = PickingOrder::CANCELLED;
        $picking->save();

        return $picking;
    }

    /** ¿Lo contado es igual a lo filtrado en todas las tallas? Las líneas que salieron de la orden (Pendiente o Cancelado) no cuentan. */
    public function matches(PickingOrder $picking): bool
    {
        $picking->loadMissing(['details' => ['quantities', 'dispatch_order_detail']]);

        return $picking->details
            ->reject(fn (PickingOrderDetail $detail) => in_array($detail->dispatch_order_detail->status, [DispatchOrderDetail::PENDING, DispatchOrderDetail::CANCELLED], true))
            ->every(fn (PickingOrderDetail $detail) => $detail->quantities->every(fn ($row) => $row->quantity === $row->expected));
    }
}
