<?php

namespace App\Http\Resources\Management\Production;

use App\Models\ProductionOrder;
use App\Traits\LevelsPriority;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class CollectionResource extends JsonResource
{
    use LevelsPriority;

    public function toArray($request)
    {
        return [
            'collection' => [
                'id' => $this->id,
                'item_id' => $this->item_id,
                'name' => $this->name,
                'description' => $this->description,
                'settings' => $this->settings,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'item' => $this->item,
                'tree' => $this->tree,
                'technical_sheets' => $this->technical_sheets,
            ],
            'unworked_dates' => $this->unworked_dates ?? [],
            // Procesos donde el lote ya tiene trabajo: su fecha queda bloqueada
            'worked_processes' => $this->worked_processes ?? [],
            // Lotes de la colección listos para ponerles fecha en el primer proceso (no dependen de la búsqueda)
            'ready_references' => $this->ready_references ?? [],
            'status_production_order' => ProductionOrder::statuses(),
            'checks' => $this->getPriorityChecks(),
            'rules' => $this->getPriorityRules(),
            'levels' => $this->getLevelsPriority(),
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
