<?php

namespace App\Services;

use App\Models\Headquarter;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Visit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    private const ATTEMPTS = 3;

    /**
     * Crea el pedido con sus referencias y tallas. El consecutivo es de la empresa (no depende de la sede) y lo da
     * generate_order_consecutive; si otro usuario guardó el mismo número (índice único), se reintenta
     * para leer el último número otra vez. Si el pedido sale de una visita en curso, la visita pasa a «Efectiva».
     *
     * @param  array<string, mixed>  $data  Campos del pedido y `details`: [{product_id, warehouse_id, quantities: [{size_id, quantity}]}].
     */
    public function create(array $data, Headquarter $headquarter): Order
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                $order = new Order;
                $order->uuid = (string) Str::uuid();
                $order->fill([
                    ...collect($data)->except('details')->all(),
                    'headquarter_id' => $headquarter->id,
                    'collection_id' => app(CollectionService::class)->current()->id,
                    'consecutive' => DB::selectOne('CALL generate_order_consecutive()')->consecutive,
                ]);
                $order->save();

                foreach ($data['details'] as $item) {
                    $detail = $order->details()->create(['product_id' => $item['product_id'], 'warehouse_id' => $item['warehouse_id'], 'status' => OrderDetail::PENDING]);

                    foreach ($item['quantities'] as $quantity) {
                        $detail->quantities()->create(['size_id' => $quantity['size_id'], 'quantity' => $quantity['quantity']]);
                    }
                }

                Visit::where('id', $order->visit_id)->where('status', Visit::IN_PROGRESS)->get()->each(function (Visit $visit) {
                    $visit->status = Visit::EFFECTIVE;
                    $visit->save();
                });

                return $order;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::ATTEMPTS || ! str_contains($e->getMessage(), 'orders_consecutive_unique')) {
                    throw $e;
                }
            }
        }
    }
}