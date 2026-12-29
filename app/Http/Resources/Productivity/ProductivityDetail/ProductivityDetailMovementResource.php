<?php

namespace App\Http\Resources\Productivity\ProductivityDetail;

use App\Models\MovementDetail;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductivityDetailMovementResource extends JsonResource
{
    public function toArray($request)
    {
        $movement = $this->resource['movement'];
        $inputs = $movement->movement_details_input;
        $approved = $inputs->where('status', MovementDetail::APPROVED);
        $input_ids = $approved->pluck('id')->all();
        $service = app(ProductivityDetailService::class);
        $process = $movement->model;
        $production_order = $movement->production_order_detail->production_order;
        $marked = $service->markedInSheet($production_order);

        return [
            'measurement' => $movement->model->settings->productivity_measurement ?? null,
            'received' => (int) $approved->sum(fn ($detail) => $detail->movement_detail_quantities->sum('quantity')),
            // Pasos que la ficha le exige al lote en el proceso (también los que aún no tienen trabajo): las unidades se suman
            // dentro de un paso (los módulos de Confección se reparten el lote) y no entre pasos (son las mismas prendas)
            'steps' => $service->requiredSteps($production_order, $process)
                ->map(fn ($step) => ['model_type' => $step::class, 'model_id' => $step->id, 'name' => $step->name])
                ->values(),
            'productivity_details' => $this->resource['productivity_details']->map(function (ProductivityDetail $productivity_detail) use ($inputs, $input_ids, $service, $process, $production_order, $marked) {
                $produced = $productivity_detail->producedMap();
                $step = $productivity_detail->model ? ($service->routeStep($production_order, $productivity_detail->model, $process, $marked) ?? $productivity_detail->model) : null;

                return [
                    'id' => $productivity_detail->id,
                    'productivity_id' => $productivity_detail->productivity_id,
                    'model_type' => $productivity_detail->model_type,
                    'model_id' => $productivity_detail->model_id,
                    'production_order_id' => $productivity_detail->production_order_id,
                    'rule_id' => $productivity_detail->rule_id,
                    'start' => $this->formatDate($productivity_detail->start),
                    'end' => $this->formatDate($productivity_detail->end),
                    'settings' => $productivity_detail->settings,
                    'produced' => $produced,
                    'created_at' => $this->formatDate($productivity_detail->created_at),
                    'updated_at' => $this->formatDate($productivity_detail->updated_at),
                    'productivity' => $productivity_detail->productivity,
                    'model' => $productivity_detail->model,
                    'step' => $step ? ['model_type' => $step::class, 'model_id' => $step->id] : null,
                    'production_order' => $productivity_detail->production_order,
                    'rule' => $productivity_detail->rule,
                    'employees' => $productivity_detail->employees,
                    'stops' => $productivity_detail->stops,
                    'movement_details' => $productivity_detail->movement_details,
                    // Unidades de este destino: cruza los +1 del registro con los ingresos del movimiento
                    'units' => match (true) {
                        $produced !== null => (int) collect($produced)->only($input_ids)->sum(),
                        $inputs->contains(fn ($input) => $input->model_type === ProductivityDetail::class && (int) $input->model_id === $productivity_detail->id) => (int) $inputs
                            ->where('model_type', ProductivityDetail::class)
                            ->where('model_id', $productivity_detail->id)
                            ->whereNotIn('status', [MovementDetail::DECLINED, MovementDetail::CANCELLED])
                            ->sum(fn ($input) => $input->movement_detail_quantities->sum('quantity')),
                        default => null,
                    },
                    'other_units' => $produced !== null ? (int) collect($produced)->except($input_ids)->sum() : null,
                ];
            })->values(),
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }
}
