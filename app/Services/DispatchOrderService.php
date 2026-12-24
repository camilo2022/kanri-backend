<?php

namespace App\Services;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\DispatchOrderDetailQuantity;
use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DispatchOrderService
{
    public const ATTEMPTS = 3;

    /**
     * Filtra referencias de pedidos: cada una pasa de «Aprobado» a «Comprometido» y entra, con las unidades que se van a
     * despachar, a la orden de despacho de la sucursal del pedido que esté «Preparando»; si no hay, se crea.
     * El consecutivo lo da generate_dispatch_order_consecutive; si otra persona guardó el mismo número (índice único) se
     * reintenta.
     *
     * @param  array<int, array{order_detail_id: int, quantities: array<int, array{size_id: int, quantity: int}>}>  $items
     * @return Collection<int, DispatchOrder>
     */
    public function filter(int $headquarter_id, array $items): Collection
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $orders = collect();

                foreach ($items as $item) {
                    $detail = OrderDetail::with('order')->findOrFail($item['order_detail_id']);

                    $dispatch_order = DispatchOrder::where('headquarter_id', $headquarter_id)
                        ->where('branch_id', $detail->order->branch_id)
                        ->where('status', DispatchOrder::PREPARING)
                        ->first();

                    if (! $dispatch_order) {
                        $dispatch_order = new DispatchOrder;
                        $dispatch_order->uuid = (string) Str::uuid();
                        $dispatch_order->headquarter_id = $headquarter_id;
                        $dispatch_order->branch_id = $detail->order->branch_id;
                        $dispatch_order->collection_id = app(CollectionService::class)->current()->id;
                        $dispatch_order->consecutive = DB::selectOne('CALL generate_dispatch_order_consecutive()')->consecutive;
                        $dispatch_order->status = DispatchOrder::PREPARING;
                        $dispatch_order->save();
                    }

                    // Una referencia que vuelve a filtrarse (la línea quedó pendiente) no duplica el registro: se reutiliza
                    $line = DispatchOrderDetail::where('dispatch_order_id', $dispatch_order->id)->where('order_detail_id', $detail->id)->first() ?? new DispatchOrderDetail;
                    $line->dispatch_order_id = $dispatch_order->id;
                    $line->order_detail_id = $detail->id;
                    $line->status = DispatchOrderDetail::PREPARED;
                    $line->save();

                    $sent = collect($item['quantities'])->pluck('quantity', 'size_id');

                    $line->quantities()->whereNotIn('size_id', $sent->keys())->get()->each->delete();

                    $sent->each(function (int $quantity, int $size_id) use ($line) {
                        $row = $line->quantities()->where('size_id', $size_id)->first() ?? new DispatchOrderDetailQuantity;
                        $row->dispatch_order_detail_id = $line->id;
                        $row->size_id = $size_id;
                        $row->quantity = $quantity;
                        $row->save();
                    });

                    $detail->status = OrderDetail::COMMITTED;
                    $detail->save();

                    $orders->put($dispatch_order->id, $dispatch_order);
                }

                return $orders->values();
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::ATTEMPTS || ! str_contains($e->getMessage(), 'dispatch_orders_consecutive_unique')) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Despacho que gestiona el vendedor de un pedido «Autorizado», sin pasar por bodega: crea la orden de despacho ya
     * «Despachado» con las referencias indicadas, las unidades pedidas y las facturas verificadas, y deja las referencias
     * del pedido en «Despachado». Sin alistamiento ni empaque: así se distingue de lo que despachó bodega.
     */
    public function dispatchAuthorized(Order $order, Collection $details, array $invoices): DispatchOrder
    {
        $details = $details->map(fn (OrderDetail $detail) => OrderDetail::with('quantities')->where('status', OrderDetail::APPROVED)->findOrFail($detail->id));

        for ($attempt = 1; ; $attempt++) {
            try {
                $dispatch_order = new DispatchOrder;
                $dispatch_order->uuid = (string) Str::uuid();
                $dispatch_order->headquarter_id = $order->headquarter_id;
                $dispatch_order->branch_id = $order->branch_id;
                $dispatch_order->collection_id = app(CollectionService::class)->current()->id;
                $dispatch_order->consecutive = DB::selectOne('CALL generate_dispatch_order_consecutive()')->consecutive;
                $dispatch_order->status = DispatchOrder::DISPATCHED;
                $dispatch_order->settings = ['invoices' => $invoices];
                $dispatch_order->save();

                foreach ($details as $detail) {
                    $detail->status = OrderDetail::DISPATCHED;
                    $detail->save();

                    $line = new DispatchOrderDetail;
                    $line->dispatch_order_id = $dispatch_order->id;
                    $line->order_detail_id = $detail->id;
                    $line->status = DispatchOrderDetail::DISPATCHED;
                    $line->save();

                    foreach ($detail->quantities as $quantity) {
                        $row = new DispatchOrderDetailQuantity;
                        $row->dispatch_order_detail_id = $line->id;
                        $row->size_id = $quantity->size_id;
                        $row->quantity = $quantity->quantity;
                        $row->save();
                    }
                }

                return $dispatch_order;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::ATTEMPTS || ! str_contains($e->getMessage(), 'dispatch_orders_consecutive_unique')) {
                    throw $e;
                }
            }
        }
    }
}
