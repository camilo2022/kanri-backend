<?php

namespace App\Services;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductivityDetail;
use Illuminate\Database\Eloquent\Collection;

class MovementDetailService
{
    /**
     * Estado del movimiento de origen de un traslado: Ingreso si no ha enviado nada; Salida si envió todo y se lo
     * aceptaron; Movimiento si envió una parte o lo enviado espera que el otro proceso lo acepte. Se llama al crear o
     * editar un traslado (después de guardar sus cantidades) y al aprobarlo o rechazarlo.
     */
    public function refreshOriginStatus(MovementDetail $movement_detail): void
    {
        if ($movement_detail->model_type !== Movement::class) {
            return;
        }

        $origin_movement = Movement::find($movement_detail->model_id);

        if (! $origin_movement) {
            return;
        }

        // Sin el contador de producción (fila sin talla): solo unidades por talla
        $total_input = MovementDetailQuantity::whereNotNull('size_id')->whereHas('movement_detail', function ($query) use ($origin_movement) {
            $query->where('movement_id', $origin_movement->id)
                ->where('status', MovementDetail::APPROVED);
        })->sum('quantity');

        $output = fn (string $status) => (int) MovementDetailQuantity::whereNotNull('size_id')->whereHas('movement_detail', function ($query) use ($origin_movement, $status) {
            $query->where('model_type', Movement::class)
                ->where('model_id', $origin_movement->id)
                ->where('status', $status);
        })->sum('quantity');

        $approved_output = $output(MovementDetail::APPROVED);
        $pending_output = $output(MovementDetail::PENDING);

        // Ingreso: no ha enviado nada. Salida: envió todo y se lo aceptaron. Movimiento: envió una parte o lo enviado
        // espera que el otro proceso lo acepte (los rechazados no cuentan como enviados)
        $origin_movement->update([
            'status' => match (true) {
                $approved_output + $pending_output === 0 => 'Ingreso',
                $pending_output === 0 && $approved_output >= (int) $total_input => 'Salida',
                default => 'Movimiento',
            },
        ]);
    }

    /**
     * Un rechazo o una cancelación de un ingreso creado por productividad reabre el lote: los registros que lo habían dado
     * por completo (`settings.lot_complete`) dejan de valer y solo cuenta la marca de un registro finalizado después.
     */
    public function reopenLot(MovementDetail $movement_detail): void
    {
        if ($movement_detail->model_type !== ProductivityDetail::class || ! in_array($movement_detail->status, [MovementDetail::DECLINED, MovementDetail::CANCELLED], true)) {
            return;
        }

        $productivity_detail = ProductivityDetail::find($movement_detail->model_id);

        if (! $productivity_detail || ! array_key_exists('lot_complete', (array) $productivity_detail->settings)) {
            return;
        }

        ProductivityDetail::where('production_order_id', $productivity_detail->production_order_id)
            ->where('settings->lot_complete', true)
            ->get()
            ->each(function (ProductivityDetail $complete) {
                $complete->settings = array_merge((array) $complete->settings, ['lot_complete' => false]);
                $complete->save();
            });
    }

    /**
     * Recalcula la curva de los destinos del lote que ya tienen movimientos (cierre del lote sin unidades: no hay ingreso
     * cuya aprobación la recalcule).
     */
    public function reconstructLot(ProductionOrder $production_order): void
    {
        ProductionOrderDetail::where('production_order_id', $production_order->id)
            ->where('model_type', Product::class)
            ->has('movements')
            ->get()
            ->each(fn (ProductionOrderDetail $production_order_detail) => $this->reconstruct_production_order_detail($production_order_detail));
    }

    /**
     * ¿La curva del lote se conserva como la planeada? Mientras el puesto que registra la curva (Revisión de Corte) no dé
     * el lote por completo, o alguno de sus ingresos siga pendiente, la curva guardada es el plan y de ella sale lo que
     * falta por registrar: si se recalculara con lo aprobado, un ingreso parcial o rechazado la borraría. Solo aplica a
     * los lotes cuyos registros guardan la marca (`settings.lot_complete`, sea true o false); los que no la tienen (lo
     * migrado) se recalculan como siempre.
     */
    private function curveHeld(ProductionOrderDetail $production_order_detail): bool
    {
        $marked = ProductivityDetail::where('production_order_id', $production_order_detail->production_order_id)
            ->whereNotNull('settings->lot_complete')
            ->get(['id', 'settings']);

        if ($marked->isEmpty()) {
            return false;
        }

        if (! $marked->contains(fn (ProductivityDetail $productivity_detail) => $productivity_detail->settings->lot_complete === true)) {
            return true;
        }

        return MovementDetail::where('model_type', ProductivityDetail::class)
            ->whereIn('model_id', $marked->pluck('id'))
            ->where('status', MovementDetail::PENDING)
            ->exists();
    }

    public function reconstruct(MovementDetail $movement_detail): void
    {
        $processed = [];

        // 1. Production order detail del modelo (solo si el modelo es un Movement).
        if ($movement_detail->model_type === Movement::class) {
            $model_pod = $movement_detail->model?->production_order_detail;

            if ($model_pod) {
                $this->reconstruct_production_order_detail($model_pod);
                $processed[] = $model_pod->id;
            }
        }

        // 2. Production order detail del movimiento del detalle.
        $movement_pod = $movement_detail->movement?->production_order_detail;

        if ($movement_pod && ! in_array($movement_pod->id, $processed, true)) {
            $this->reconstruct_production_order_detail($movement_pod, false);
        }
    }

    private function reconstruct_production_order_detail(ProductionOrderDetail $production_order_detail, bool $apply_redistributions = true): void
    {
        if ($this->curveHeld($production_order_detail)) {
            return;
        }

        $movements = Movement::with([
            'model',
            'movement_details_input' => [
                'movement_detail_redistributions',
                'movement_detail_quantities',
            ],
            'movement_details_output' => [
                'movement_detail_redistributions',
                'movement_detail_quantities',
            ],
        ])
            ->where('production_order_detail_id', $production_order_detail->id)
            ->get();

        // Todas las tallas parten en 0 para que no queden valores viejos.
        $accum = $production_order_detail
            ->production_order_detail_quantities()
            ->pluck('size_id')
            ->mapWithKeys(fn ($size_id) => [$size_id => 0])
            ->all();

        // IDs de detalles cuyas redistribuciones ya se aplicaron
        // (evita contarlas dos veces si el detalle aparece como entrada y salida).
        $redistributed = [];

        foreach ($movements as $movement) {

            // Sumar entradas aprobadas.
            $inputs = $movement->movement_details_input
                ->where('status', MovementDetail::APPROVED);

            foreach ($inputs as $input) {

                foreach ($input->movement_detail_quantities as $quantity) {
                    $this->accumulate($accum, $quantity->size_id, $quantity->quantity);
                }

                if ($apply_redistributions && ! isset($redistributed[$input->id])) {
                    $this->apply_redistributions($accum, $input->movement_detail_redistributions);
                    $redistributed[$input->id] = true;
                }
            }

            // Restar salidas aprobadas o pendientes.
            $outputs = $movement->movement_details_output
                ->whereIn('status', [
                    MovementDetail::APPROVED,
                    MovementDetail::PENDING,
                ]);

            foreach ($outputs as $output) {

                foreach ($output->movement_detail_quantities as $quantity) {
                    $this->accumulate($accum, $quantity->size_id, -$quantity->quantity);
                }

                if ($apply_redistributions && ! isset($redistributed[$output->id])) {
                    $this->apply_redistributions($accum, $output->movement_detail_redistributions);
                    $redistributed[$output->id] = true;
                }
            }
        }

        // Actualizar las cantidades reconstruidas. Lo migrado puede haber enviado más de lo que entró: la curva nunca baja de 0.
        foreach ($accum as $size_id => $quantity) {
            $production_order_detail
                ->production_order_detail_quantities()
                ->where('size_id', $size_id)
                ->update([
                    'quantity' => max(0, $quantity),
                ]);
        }
    }

    private function accumulate(array &$accum, ?int $size_id, int $quantity): void
    {
        // El contador de producción (sin talla) no es parte de la curva
        if ($size_id === null) {
            return;
        }

        $accum[$size_id] = ($accum[$size_id] ?? 0) + $quantity;
    }

    private function apply_redistributions(array &$accum, Collection $redistributions): void
    {
        foreach ($redistributions as $redistribution) {

            // Restar de la talla de salida.
            $this->accumulate($accum, $redistribution->output_size_id, -$redistribution->quantity);

            // Sumar a la talla de entrada.
            $this->accumulate($accum, $redistribution->input_size_id, $redistribution->quantity);
        }
    }
}
