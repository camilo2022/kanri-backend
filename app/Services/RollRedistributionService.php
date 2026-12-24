<?php

namespace App\Services;

use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Supply;
use Illuminate\Support\Collection;

/**
 * Lo que sobra de un rollo al registrar la tela utilizada (asignado menos utilizado) se puede pasar, ahí mismo, a otras
 * órdenes de la misma tela. Lo que no se pasa queda libre en el rollo.
 */
class RollRedistributionService
{
    /**
     * Órdenes que pueden recibir lo que sobró del rollo: las de la misma tela, Pendiente o Aprobado, que todavía no han
     * registrado su curva (sin traslados), distintas de la que lo entrega.
     */
    public function targets(ProductionOrderDetail $roll): Collection
    {
        $fabric_ids = $roll->model?->related(Supply::class)->pluck('subitems.id') ?? collect();

        if ($fabric_ids->isEmpty()) {
            return collect();
        }

        return ProductionOrder::with(['technical_sheet' => ['product']])
            ->where('id', '<>', $roll->production_order_id)
            ->whereIn('status', [ProductionOrder::PENDING, ProductionOrder::APPROVED])
            ->whereHas('fabric', fn ($query) => $query->whereIn('model_id', $fabric_ids))
            ->whereDoesntHave('production_order_details', fn ($query) => $query->whereHas('movements'))
            ->get();
    }

    /**
     * Errores de lo que se quiere redistribuir de un rollo: [llave => mensaje], con la llave relativa al rollo.
     */
    public function errors(ProductionOrderDetail $roll, float $used, mixed $redistribute): array
    {
        $redistribute = collect(is_array($redistribute) ? $redistribute : [])->filter(fn ($item) => is_array($item));

        if ($redistribute->isEmpty()) {
            return [];
        }

        $errors = [];
        $left = max(0, round((float) ($roll->settings->quantity ?? 0) - $used, 2));

        if (round($redistribute->sum(fn ($item) => (float) ($item['quantity'] ?? 0)), 2) > $left) {
            $errors['redistribute'] = sprintf('Del rollo %s solo sobran %s m para redistribuir.', $roll->model->name ?? '', $left);
        }

        $targets = $this->targets($roll)->pluck('id')->all();

        foreach ($redistribute as $index => $item) {
            if (! in_array((int) ($item['production_order_id'] ?? 0), $targets, true)) {
                $errors["redistribute.$index.production_order_id"] = 'Esta orden no puede recibir tela de este rollo.';
            }
        }

        return $errors;
    }

    /**
     * Pasa los metros a cada orden destino (se suman si ya tenía el rollo), deja en el destino de qué orden vinieron y los
     * descuenta de lo asignado a la orden que los entrega.
     */
    public function apply(ProductionOrderDetail $roll, mixed $redistribute): void
    {
        $given = 0.0;

        foreach (is_array($redistribute) ? $redistribute : [] as $item) {
            $quantity = round((float) $item['quantity'], 2);

            $target = ProductionOrderDetail::firstOrNew([
                'production_order_id' => (int) $item['production_order_id'],
                'model_type' => Supply::class,
                'model_id' => $roll->model_id,
                'destination' => null,
            ]);

            $settings = json_decode(json_encode($target->settings ?? []), true) ?: [];
            $settings['quantity'] = round((float) ($settings['quantity'] ?? 0) + $quantity, 2);
            $settings['from'] = array_merge($settings['from'] ?? [], [['production_order_id' => $roll->production_order_id, 'quantity' => $quantity]]);

            $target->settings = $settings;
            $target->save();

            $given += $quantity;
        }

        if ($given > 0) {
            $roll->settings = array_merge((array) $roll->settings, ['quantity' => round((float) ($roll->settings->quantity ?? 0) - $given, 2)]);
            $roll->save();
        }
    }
}
