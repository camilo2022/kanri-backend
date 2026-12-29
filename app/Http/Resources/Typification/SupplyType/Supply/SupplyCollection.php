<?php

namespace App\Http\Resources\Typification\SupplyType\Supply;

use App\Models\Supply;
use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Str;

class SupplyCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(Supply::class, $this->collection->pluck('id')->all());

        // Lo relacionado de cada campo (proveedor, colores…) se trae una vez para toda la página, no dos veces por insumo
        $supplies = $this->collection->map(fn ($supply) => $supply instanceof JsonResource ? $supply->resource : $supply)->all();

        foreach (collect($supplies)->flatMap(fn ($supply) => collect($supply->supply_type->first()?->settings?->form ?? [])->where('type', 'selectdinamic')->pluck('model'))->unique() as $model) {
            $relation = Relation::noConstraints(fn () => $supplies[0]->related($model));
            $relation->addEagerConstraints($supplies);
            $relation->match($relation->initRelation($supplies, 'related:'.$model), $relation->getEager(), 'related:'.$model);
        }

        return [
            'supplies' => $this->collection->map(function ($supply) use ($audited) {
                $relationships = collect($supply->supply_type->first()?->settings?->form ?? [])
                    ->where('type', 'selectdinamic')
                    ->mapWithKeys(function ($field) use ($supply) {
                        $key = Str::lower(Str::camel(
                            class_basename($field->model)
                        ));

                        $related = $supply->getRelation('related:'.$field->model);

                        return [
                            $key => $field->cardinality === 'single' ? $related->first() : $related,
                            $field->field => $field->cardinality === 'single' ? $related->first() : $related,
                        ];
                    })
                    ->all();

                return [
                    'id' => $supply->id,
                    'has_audits' => isset($audited[$supply->id]),
                    'item' => $supply->item,
                    'name' => $supply->name,
                    'description' => $supply->description,
                    'created_at' => $this->formatDate($supply->created_at),
                    'updated_at' => $this->formatDate($supply->updated_at),
                    'deleted_at' => $this->formatDate($supply->deleted_at),
                    'settings' => $supply->settings,
                    // Solo con los rollos (ver SupplyController::all)
                    ...($supply->relationLoaded('production_order_details') ? ['production_order_details' => $supply->production_order_details] : []),
                    ...$relationships,
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
