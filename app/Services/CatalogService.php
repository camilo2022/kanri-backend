<?php

namespace App\Services;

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
}
