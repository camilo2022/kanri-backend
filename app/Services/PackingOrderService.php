<?php

namespace App\Services;

use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Models\PackingOrderPackageDetail;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Orden de empaque: una sola viva por orden de despacho y un solo paquete abierto a la vez (índices únicos sobre columnas
 * generadas). Empaca las líneas Empacado en paquetes; una referencia puede repartirse en varios paquetes por talla. Al
 * finalizar (todo en paquetes y todos cerrados) queda Aprobada y la orden de despacho pasa a Facturando.
 */
class PackingOrderService
{
    public function store(int $dispatch_order_id): PackingOrder
    {
        $order = DispatchOrder::findOrFail($dispatch_order_id);

        $packing = new PackingOrder;
        $packing->uuid = (string) Str::uuid();
        $packing->dispatch_order_id = $order->id;
        $packing->status = PackingOrder::PENDING;
        $packing->save();

        return $packing;
    }

    /** Abre un paquete nuevo (número siguiente) del tipo indicado; solo puede haber uno abierto. */
    public function openPackage(PackingOrder $packing, int $package_type_id): PackingOrderPackage
    {
        $package = new PackingOrderPackage;
        $package->packing_order_id = $packing->id;
        $package->package_type_id = $package_type_id;
        $package->number = ((int) $packing->packages()->max('number')) + 1;
        $package->status = PackingOrderPackage::OPEN;
        $package->save();

        return $package;
    }

    /** Vuelve a abrir un paquete cerrado (mientras el empaque esté pendiente y no haya otro abierto); el peso se pide de nuevo al cerrar. */
    public function reopenPackage(PackingOrderPackage $package): PackingOrderPackage
    {
        $package = PackingOrderPackage::findOrFail($package->id);

        $package->status = PackingOrderPackage::OPEN;
        $package->weight = null;
        $package->save();

        return $package;
    }

    /** Cierra el paquete abierto con su peso en kilogramos; un paquete vacío no se cierra. */
    public function closePackage(PackingOrderPackage $package, float $weight): PackingOrderPackage
    {
        $package = PackingOrderPackage::findOrFail($package->id);

        $package->weight = $weight;
        $package->status = PackingOrderPackage::CLOSED;
        $package->save();

        return $package;
    }

    /**
     * Mete una referencia (línea Empacado) en el paquete abierto con sus unidades por talla (absolutas: reemplazan lo que la
     * referencia tenía en ese paquete; 0 u omitida la saca). Entre todos los paquetes no se empacan más unidades de las
     * alistadas.
     *
     * @param  array<int, array{size_id: int, quantity: int}>  $quantities
     */
    public function fill(PackingOrderPackage $package, int $dispatch_order_detail_id, array $quantities): PackingOrderPackage
    {
        $packing = PackingOrder::findOrFail($package->packing_order_id);
        $package = PackingOrderPackage::findOrFail($package->id);

        $line = DispatchOrderDetail::with(['quantities' => ['size'], 'order_detail' => ['product']])->findOrFail($dispatch_order_detail_id);

        $sent = collect($quantities)->mapWithKeys(fn ($row) => [(int) $row['size_id'] => (int) $row['quantity']]);

        $rows = $package->details()->where('dispatch_order_detail_id', $line->id)->get();

        foreach ($rows as $row) {
            if (($sent->get($row->size_id) ?? 0) === 0) {
                $row->delete();
            }
        }

        foreach ($sent->filter(fn ($quantity) => $quantity > 0) as $size_id => $quantity) {
            $row = $rows->firstWhere('size_id', $size_id) ?? new PackingOrderPackageDetail;
            $row->packing_order_package_id = $package->id;
            $row->dispatch_order_detail_id = $line->id;
            $row->size_id = $size_id;
            $row->quantity = $quantity;
            $row->save();
        }

        return $package;
    }

    /** Saca una referencia (todas sus tallas) del paquete abierto. */
    public function removeLine(PackingOrderPackage $package, int $dispatch_order_detail_id): PackingOrderPackage
    {
        $package = PackingOrderPackage::findOrFail($package->id);

        $rows = $package->details()->where('dispatch_order_detail_id', $dispatch_order_detail_id)->get();

        foreach ($rows as $row) {
            $row->delete();
        }

        return $package;
    }

    /**
     * Elimina el paquete (abierto o cerrado) con todo su contenido, mientras el empaque esté Pendiente. Los paquetes que
     * quedan se vuelven a numerar de 1 a N para que el rótulo «Paquete X de N» siga siendo correcto.
     */
    public function deletePackage(PackingOrderPackage $package): PackingOrder
    {
        $packing = PackingOrder::findOrFail($package->packing_order_id);
        $package = PackingOrderPackage::findOrFail($package->id);

        foreach ($package->details()->get() as $row) {
            $row->delete();
        }

        $package->delete();

        foreach ($packing->packages()->orderBy('number')->get() as $index => $remaining) {
            if ($remaining->number !== $index + 1) {
                $remaining->number = $index + 1;
                $remaining->save();
            }
        }

        return $packing;
    }

    /** Aprueba el empaque: todas las referencias Empacado completas en paquetes y todos los paquetes cerrados; la orden de despacho pasa a Facturando. */
    public function approve(PackingOrder $packing): PackingOrder
    {
        $transitions = app(DispatchOrderTransitionService::class);
        $order = DispatchOrder::findOrFail($packing->dispatch_order_id);
        $packing->status = PackingOrder::APPROVED;
        $packing->save();

        $transitions->advance($order, DispatchOrder::PACKING, DispatchOrder::INVOICING);

        return $packing;
    }

    /** Cancela un empaque pendiente; los paquetes quedan como historial y se puede crear otro (empieza de cero). */
    public function cancel(PackingOrder $packing): PackingOrder
    {
        $packing->status = PackingOrder::CANCELLED;
        $packing->save();

        return $packing;
    }

    /**
     * Unidades ya empacadas por línea y talla en los paquetes del empaque: [línea => [talla => unidades]]. Con `$except` se
     * excluye un paquete (el que se está llenando).
     */
    public function packed(PackingOrder $packing, ?int $except = null): Collection
    {
        return PackingOrderPackageDetail::query()
            ->whereHas('package', fn ($packages) => $packages->where('packing_order_id', $packing->id)->when($except, fn ($q) => $q->whereKeyNot($except)))
            ->get()
            ->groupBy('dispatch_order_detail_id')
            ->map(fn (Collection $rows) => $rows->groupBy('size_id')->map(fn (Collection $sizes) => (int) $sizes->sum('quantity')));
    }

    /**
     * Lo que falta por empacar: por cada línea Empacado de la orden de despacho, las tallas cuyas unidades alistadas superan
     * lo empacado. Vacío cuando todo está en paquetes.
     *
     * @return Collection<int, array{dispatch_order_detail_id: int, product: string, sizes: array<int, array{size_id: int, size: string, quantity: int}>}>
     */
    public function pending(PackingOrder $packing): Collection
    {
        $packed = $this->packed($packing);

        return DispatchOrderDetail::where('dispatch_order_id', $packing->dispatch_order_id)
            ->where('status', DispatchOrderDetail::PACKED)
            ->with(['quantities' => ['size'], 'order_detail' => ['product']])
            ->get()
            ->map(function (DispatchOrderDetail $line) use ($packed) {
                $sizes = $line->quantities
                    ->filter(fn ($quantity) => $quantity->quantity - ($packed->get($line->id)?->get($quantity->size_id) ?? 0) > 0)
                    ->map(fn ($quantity) => ['size_id' => $quantity->size_id, 'size' => $quantity->size?->name, 'quantity' => $quantity->quantity - ($packed->get($line->id)?->get($quantity->size_id) ?? 0)])
                    ->values()->all();

                return ['dispatch_order_detail_id' => $line->id, 'product' => $line->order_detail->product->code, 'sizes' => $sizes];
            })
            ->filter(fn ($item) => $item['sizes'] !== [])
            ->values();
    }
}
