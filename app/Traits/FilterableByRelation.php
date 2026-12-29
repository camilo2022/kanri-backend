<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use ReflectionMethod;

/**
 * Filtrar una lista por los valores de una columna de la tabla del frontend, aunque el dato viva en otra tabla.
 *
 * Cada modelo declara en `filterable_columns()` la clave que manda el frontend (la misma de `sortable_columns()`) y la ruta
 * del dato que se compara, casi siempre un id:
 *
 *   'trademark'                  => 'trademark_id'                    columna propia
 *   'technical_sheet_collection' => 'technical_sheet.collection_id'   relaciones separadas por punto y, al final, la columna
 *   'group'                      => 'trademark.group.id'              varias relaciones
 *   'trademark'                  => 'production_order_detail.model:Product.trademark_id'
 *                                                                     MorphTo: se indica el tipo con `relación:Clase`
 *   'color_id'                   => 'related:App\Models\Color.id'    relación que recibe la clase (Supply::related($model))
 *
 * El frontend manda `filters[clave][]=valor`. Entre claves es «y»; entre los valores de una misma clave, «o».
 */
trait FilterableByRelation
{
    abstract public static function filterable_columns(): array;

    public function scopeFilter(Builder $query, ?array $filters): Builder
    {
        foreach ((array) $filters as $key => $values) {
            $path = static::filterable_columns()[$key] ?? null;
            $values = array_values(array_filter((array) $values, fn ($value) => $value !== null && $value !== ''));

            if (! $path || $values === []) {
                continue;
            }

            if (! str_contains($path, '.')) {
                $query->whereIn($this->qualifyColumn($path), $values);

                continue;
            }

            $this->filterThrough($query, explode('.', Str::beforeLast($path, '.')), Str::afterLast($path, '.'), $values);
        }

        return $query;
    }

    protected function filterThrough(Builder $query, array $relations, string $column, array $values): void
    {
        if ($relations === []) {
            $query->whereIn($query->qualifyColumn($column), $values);

            return;
        }

        [$name, $type] = array_pad(explode(':', array_shift($relations), 2), 2, null);
        $next = fn (Builder $related) => $this->filterThrough($related, $relations, $column, $values);

        $model = $query->getModel();

        if ($type && (new ReflectionMethod($model, $name))->getNumberOfParameters() > 0) {
            $class = str_contains($type, '\\') ? $type : 'App\\Models\\'.$type;

            $query->has(Relation::noConstraints(fn () => $model->newInstance()->{$name}($class)), '>=', 1, 'and', $next);

            return;
        }

        if ($type) {
            $query->whereHasMorph($name, [str_contains($type, '\\') ? $type : 'App\\Models\\'.$type], $next);

            return;
        }

        $query->whereHas($name, $next);
    }
}
