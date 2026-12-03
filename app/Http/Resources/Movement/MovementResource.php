<?php

namespace App\Http\Resources\Movement;

use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Size;
use App\Services\ProductivityDetailService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class MovementResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'movement' => [
                'id' => $this->id,
                'model_id' => $this->model_id,
                'model_type' => $this->model_type,
                'model' => $this->model,
                'production_order_detail_id' => $this->production_order_detail_id,
                'status' => $this->status,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'production_order_detail' => $this->production_order_detail,
                'movement_details_input' => $this->movement_details_input,
                'movement_details_output' => $this->movement_details_output,
            ],
            'statuses' => MovementDetail::statuses(),
            'holding_processes' => Process::holding()->get(),
            'free_processes' => $this->model?->isHolding() ? Process::where('settings->in_production_order', true)->whereHas('before_processes')->get()->reject->isHolding()->values() : [],
            'sizes' => $this->visibleSizes(),
        ];
    }

    // Tallas de la marca más las que tienen unidades en la curva o en los movimientos, aunque la marca ya no las maneje
    protected function visibleSizes()
    {
        $used = collect($this->production_order_detail?->production_order_detail_quantities ?? [])
            ->merge($this->movement_details_input->flatMap->movement_detail_quantities)
            ->merge($this->movement_details_output->flatMap->movement_detail_quantities)
            ->where('quantity', '!=', 0)
            ->pluck('size_id');
        $trademark = collect($this->production_order_detail?->model?->trademark?->sizes ?? [])->pluck('id');

        return Size::whereIn('id', $used->merge($trademark)->unique()->values())->orderBy('id')->get();
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }

    protected function formatDateMovement($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d') : null;
    }
}
