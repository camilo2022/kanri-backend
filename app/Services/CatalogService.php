<?php

namespace App\Services;

use App\Models\TechnicalSheetDetail;
use App\Models\Typology;
use Illuminate\Database\Eloquent\SoftDeletes;

class CatalogService
{
    /**
     * Al editar, un campo de catálogo acepta lo que el registro ya tenía guardado aunque esté desactivado; otro desactivado se
     * rechaza. Los campos son [atributo => [modelo del catálogo, valor guardado]].
     */
    public function rejectDeactivated($validator, array $fields): void
    {
        foreach ($fields as $attribute => [$model, $stored]) {
            $value = data_get($validator->getData(), $attribute);

            if (blank($value) || ! is_numeric($value) || (int) $value === (int) $stored || $validator->errors()->has($attribute)) {
                continue;
            }

            $query = in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $model::withTrashed() : $model::query();

            if ($query->whereKey($value)->whereNotNull('deleted_at')->exists()) {
                $validator->errors()->add($attribute, __('validation.exists'));
            }
        }
    }

    /**
     * En una ficha existente, cada detalle acepta la tipología que ya tenía guardada aunque esté desactivada; otra desactivada se
     * rechaza.
     */
    public function rejectDeactivatedTypologies($validator, $technical_sheet_id, string $key = 'technical_sheet_details'): void
    {
        $details = data_get($validator->getData(), $key);

        if (! $technical_sheet_id || ! is_array($details)) {
            return;
        }

        $stored_details = TechnicalSheetDetail::where('technical_sheet_id', $technical_sheet_id)->get();
        $pairs = (new TechnicalSheetDetail)->typology()->newPivotStatement()
            ->where('model_type', (new TechnicalSheetDetail)->getMorphClass())
            ->whereIn('model_id', $stored_details->modelKeys())
            ->pluck('subitem_id', 'model_id');
        $stored = $stored_details->mapWithKeys(fn ($detail) => [$detail->model_type.':'.$detail->model_id => $pairs[$detail->id] ?? null]);

        $fields = [];

        foreach ($details as $i => $detail) {
            if (is_array($detail) && is_scalar($detail['model_type'] ?? null) && is_scalar($detail['model_id'] ?? null)) {
                $fields["$key.$i.typology"] = [Typology::class, $stored[$detail['model_type'].':'.$detail['model_id']] ?? null];
            }
        }

        $this->rejectDeactivated($validator, $fields);
    }
}
