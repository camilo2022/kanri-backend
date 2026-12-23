<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;
use Illuminate\Database\Eloquent\Model;

/**
 * Datos que no cambian cuando ya hay lotes: la marca, la subcategoría y la referencia del producto, y el tipo de prenda de la
 * ficha. Cambiarlos cambia la regla de tiempo de lo que falta por trabajar. Solo cuentan los lotes no cancelados.
 */
class LotLockService
{
    /**
     * Rechaza los campos que cambian cuando el producto o la ficha ya tienen lotes. Los campos son
     * [llave del error => [nombre con artículo (la marca), valor nuevo, valor guardado]]; solo se compara lo que llega.
     */
    public function rejectChanges($validator, Model $record, array $fields): void
    {
        $changed = collect($fields)
            ->filter(fn ($field, $key) => ! $validator->errors()->has($key) && (string) $field[1] !== (string) $field[2]);

        if ($changed->isEmpty() || ! $this->hasLots($record)) {
            return;
        }

        $owner = $record instanceof Product ? 'el producto' : 'la ficha';

        foreach ($changed as $key => [$label]) {
            $validator->errors()->add($key, "No se puede cambiar $label: $owner ya tiene lotes.");
        }
    }

    /**
     * El producto (en cualquiera de sus fichas) o la ficha tienen lotes que no están cancelados.
     */
    public function hasLots(Model $record): bool
    {
        $sheets = $record instanceof Product ? TechnicalSheet::where('product_id', $record->id)->select('id') : [$record->id];

        return ProductionOrder::whereIn('technical_sheet_id', $sheets)->where('status', '<>', ProductionOrder::CANCELLED)->exists();
    }
}
