<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use ReflectionMethod;

/**
 * Ordenar una lista por una columna de la tabla del frontend, aunque el dato viva en otra tabla.
 *
 * Cada modelo declara en `sortable_columns()` la clave que manda el frontend (`column`) y la ruta del dato:
 *
 *   'id'           => 'id'                                                   columna propia
 *   'trademark'    => 'production_order_detail.…product.trademark.name'     relaciones separadas por punto y, al final, la columna
 *   'process'      => 'model:Process.name'                                   MorphTo: se indica el tipo con `relación:Clase`
 *   'color_id'     => 'related:Color.name'                                   relación que recibe la clase (Supply::related($model))
 *   'width'        => 'settings->values->width'                              dato dentro de una columna JSON
 *   'code'         => 'settings->code:numeric'                               dato JSON guardado como texto de dígitos, ordenado como número
 *   'document'     => 'document:numeric'                                     columna de texto con dígitos: los que son solo dígitos van por valor y el resto (letras, guiones) al final
 *   'document'     => 'person.document:numeric'                              lo mismo con el dato en una relación
 *   'detail_955'   => 'technical_sheet.technical_sheet_details[model_type=App\Models\Process,model_id=955].status'
 *                                                                            filtros de un salto entre corchetes (columna=valor, separados por coma)
 *   'reference'    => ['…product.code', 'production_order_detail.…cut']      varias rutas: se ordena por la primera y desempata con las siguientes
 *   'group'        => 'trademark.group.name:keyed'                           el primer salto es una llave de la lista hacia un catálogo pequeño:
 *                                                                            el dato se calcula una vez por registro del catálogo (ver orderBySortKey)
 *
 * Relaciones que se pueden recorrer: BelongsTo, HasOne/HasMany, MorphTo (con tipo) y MorphToMany (directa o inversa). Se
 * resuelve en SQL con un subquery por relación, de la tabla de la lista hacia afuera, y no carga relaciones en PHP. Cada
 * tabla del subquery lleva su propio alias (sort_1, sort_2…): muchos modelos comparten tabla (subitems) y, sin alias, la
 * tabla de la relación se confundiría con la de la lista. Si la relación trae varias filas se ordena por la menor (MIN).
 */
trait SortableByRelation
{
    abstract public static function sortable_columns(): array;

    public function scopeSort(Builder $query, ?string $column, ?string $dir): Builder
    {
        $paths = static::sortable_columns()[$column] ?? null;

        if (! $paths) {
            return $query;
        }

        $dir = strtolower((string) $dir) === 'desc' ? 'desc' : 'asc';

        foreach ((array) $paths as $path) {
            if (str_contains($path, '->')) {
                $numeric = str_ends_with($path, ':numeric');
                [$json_column, $json_path] = explode('->', $numeric ? substr($path, 0, -8) : $path, 2);
                $value = 'json_extract('.$query->getQuery()->getGrammar()->wrap($this->qualifyColumn($json_column)).', ?)';
                $bindings = ['$.'.str_replace('->', '.', $json_path)];

                // Un texto numérico guardado en el JSON ("1007") se ordena como número: sin esto "99" quedaría después de "1007"
                if ($numeric) {
                    $value = 'cast(json_unquote('.$value.') as unsigned)';
                }

                // JSON_EXTRACT sin JSON_UNQUOTE: MySQL compara los números como números y los textos alfabéticamente
                $query->orderByRaw($value.' is null', $bindings)
                    ->orderByRaw($value.' '.$dir, $bindings);

                continue;
            }

            if (! str_contains($path, '.') && str_ends_with($path, ':numeric')) {
                $column_sql = $query->getQuery()->getGrammar()->wrap($this->qualifyColumn(substr($path, 0, -8)));
                $digits = $column_sql." regexp '^[0-9]+$'";

                // En texto "9716625" quedaría después de "1000090444"; los dígitos se ordenan como número y lo demás va al final
                $query->orderByRaw('case when '.$digits.' then 0 else 1 end')
                    ->orderByRaw('case when '.$digits.' then cast('.$column_sql.' as decimal(30,0)) end '.$dir)
                    ->orderByRaw($column_sql.' '.$dir);

                continue;
            }

            if (! str_contains($path, '.')) {
                $query->orderBy($this->qualifyColumn($path), $dir);

                continue;
            }

            if (str_ends_with($path, ':numeric')) {
                $path = substr($path, 0, -8);

                foreach (['flag' => 'asc', 'value' => $dir, 'text' => $dir] as $mode => $mode_dir) {
                    $subquery = $this->relationSortSubquery($path, $mode);

                    $query->orderByRaw('('.$subquery->toSql().') is null', $subquery->getBindings())
                        ->orderBy($subquery, $mode_dir);
                }

                continue;
            }

            if (str_ends_with($path, ':keyed')) {
                $this->orderBySortKey($query, substr($path, 0, -6), $dir);

                continue;
            }

            $subquery = $this->relationSortSubquery($path);

            $query->orderByRaw('('.$subquery->toSql().') is null', $subquery->getBindings())
                ->orderBy($subquery, $dir);
        }

        // Desempate por la llave primaria: sin él, las filas con el mismo valor pueden repetirse o saltarse al paginar
        if (! in_array($this->getKeyName(), (array) $paths, true)) {
            $query->orderBy($this->qualifyColumn($this->getKeyName()), $dir);
        }

        return $query;
    }

    /**
     * Ruta marcada con `:keyed`: el primer salto es una llave de la propia lista (BelongsTo: la marca del producto) y el dato
     * depende solo de ella (el grupo de esa marca). Se calcula una vez por cada registro relacionado y se une a la lista, en
     * vez de repetir el subquery por cada fila: 18.000 productos tienen 34 marcas. Solo conviene si la tabla relacionada es
     * pequeña frente a la lista (un catálogo); con una tabla grande es más lento que el subquery por fila.
     */
    protected function orderBySortKey(Builder $query, string $path, string $dir): void
    {
        $segments = explode('.', $path);
        $first = $segments[0];
        $relation = count($segments) > 2 && method_exists($this, $first) ? $this->{$first}() : null;

        if (! $relation instanceof BelongsTo || $relation instanceof MorphTo) {
            throw new InvalidArgumentException("La ruta [{$path}:keyed] debe empezar por una relación BelongsTo y seguir con otra relación.");
        }

        $mode = 'text';

        $related = $relation->getRelated();
        $join = 'sort_join_'.(count($query->getQuery()->joins ?? []) + 1);

        $values = (clone $related)->setTable('sort_base')->newQuery()
            ->withoutGlobalScopes($relation->getQuery()->removedScopes())
            ->from($related->getTable(), 'sort_base')
            ->select('sort_base.'.$relation->getOwnerKeyName().' as sort_key')
            ->selectSub($this->relationSortSubquery(implode('.', array_slice($segments, 1)), $mode, $related, 'sort_base'), 'sort_value');

        if ($query->getQuery()->columns === null) {
            $query->select($this->getTable().'.*');
        }

        $query->leftJoinSub($values, $join, $join.'.sort_key', '=', $this->qualifyColumn($relation->getForeignKeyName()))
            ->orderByRaw($query->getQuery()->getGrammar()->wrap($join.'.sort_value').' is null')
            ->orderBy($join.'.sort_value', $dir);
    }

    protected function relationSortSubquery(string $path, string $mode = 'text', ?Model $base = null, ?string $base_table = null): Builder
    {
        $segments = explode('.', $path);
        $column = array_pop($segments);

        $parent = $base ?? $this;
        $parent_table = $base_table ?? $this->getTable();
        $subquery = null;

        foreach ($segments as $hop => $segment) {
            $filters = [];
            if (preg_match('/^(.+)\[(.+)\]$/', $segment, $match)) {
                $segment = $match[1];
                foreach (explode(',', $match[2]) as $filter) {
                    [$filter_column, $filter_value] = array_pad(explode('=', $filter, 2), 2, null);
                    $filters[trim($filter_column)] = trim((string) $filter_value);
                }
            }

            [$name, $type] = array_pad(explode(':', $segment, 2), 2, null);

            if (! method_exists($parent, $name)) {
                throw new InvalidArgumentException("La relación [{$name}] no existe en ".$parent::class);
            }

            $class = $type ? $this->sortClass($type) : null;
            $relation = $class && (new ReflectionMethod($parent, $name))->getNumberOfParameters() > 0
                ? $parent->{$name}($class)
                : $parent->{$name}();
            $related = $this->sortRelatedModel($relation, $name, $class, $parent);
            $alias = 'sort_'.($hop + 1);

            // El modelo toma el alias como tabla para que sus scopes globales (borrados) apunten al alias
            $query = (clone $related)->setTable($alias)->newQuery()
                ->withoutGlobalScopes(method_exists($relation, 'getQuery') ? $relation->getQuery()->removedScopes() : [])
                ->from($related->getTable(), $alias);

            $this->linkSortRelation($query, $subquery, $relation, $parent_table, $alias, $related);

            foreach ($filters as $filter_column => $filter_value) {
                $query->where($alias.'.'.$filter_column, $filter_value);
            }

            $subquery = $query;
            $parent = $related;
            $parent_table = $alias;
        }

        $column_sql = $subquery->getQuery()->getGrammar()->wrap($parent_table.'.'.$column);
        $digits = $column_sql." regexp '^[0-9]+$'";

        return $subquery->selectRaw(match ($mode) {
            'flag' => 'min(case when '.$digits.' then 0 else 1 end)',
            'value' => 'min(case when '.$digits.' then cast('.$column_sql.' as decimal(30,0)) end)',
            default => 'min('.$column_sql.')',
        });
    }

    protected function sortClass(string $type): string
    {
        $class = str_contains($type, '\\') ? $type : 'App\\Models\\'.$type;

        if (! class_exists($class)) {
            throw new InvalidArgumentException("La clase [{$class}] no existe.");
        }

        return $class;
    }

    protected function sortRelatedModel($relation, string $name, ?string $class, Model $parent): Model
    {
        if (! $relation instanceof MorphTo) {
            return $relation->getRelated();
        }

        if (! $class) {
            throw new InvalidArgumentException("La relación polimórfica [{$name}] de ".$parent::class.' necesita el tipo: [nombre:Clase].');
        }

        return new $class;
    }

    /**
     * Une la tabla relacionada (su alias) con la anterior: con la tabla de la lista (correlacionado) si es el primer salto,
     * o con el subquery del salto anterior (que se limita a la columna que enlaza).
     */
    protected function linkSortRelation(Builder $query, ?Builder $previous, $relation, string $parent_table, string $alias, Model $related): void
    {
        if ($relation instanceof MorphTo) {
            $key = $alias.'.'.$related->getKeyName();
            $foreign_key = $parent_table.'.'.$relation->getForeignKeyName();
            $morph_type = $parent_table.'.'.$relation->getMorphType();
            $morph_class = $related->getMorphClass();

            if ($previous === null) {
                $query->whereColumn($key, $foreign_key)
                    ->whereRaw($query->getQuery()->getGrammar()->wrap($morph_type).' = ?', [$morph_class]);

                return;
            }

            $previous->where($morph_type, $morph_class)->select($foreign_key);
            $query->whereIn($key, $previous);

            return;
        }

        if ($relation instanceof BelongsTo) {
            $owner_key = $alias.'.'.$relation->getOwnerKeyName();
            $foreign_key = $parent_table.'.'.$relation->getForeignKeyName();

            if ($previous === null) {
                $query->whereColumn($owner_key, $foreign_key);

                return;
            }

            $previous->select($foreign_key);
            $query->whereIn($owner_key, $previous);

            return;
        }

        if ($relation instanceof HasOneOrMany) {
            $foreign_key = $alias.'.'.$relation->getForeignKeyName();
            $parent_key = $parent_table.'.'.$relation->getLocalKeyName();

            if ($previous === null) {
                $query->whereColumn($foreign_key, $parent_key);

                return;
            }

            $previous->select($parent_key);
            $query->whereIn($foreign_key, $previous);

            return;
        }

        if ($relation instanceof MorphToMany) {
            $pivot = $relation->getTable();
            $parent_key = $parent_table.'.'.$relation->getParentKeyName();

            $ids = DB::table($pivot)
                ->select($pivot.'.'.$relation->getRelatedPivotKeyName())
                ->where($pivot.'.'.$relation->getMorphType(), $relation->getMorphClass());

            if ($previous === null) {
                $ids->whereColumn($pivot.'.'.$relation->getForeignPivotKeyName(), $parent_key);
            } else {
                $previous->select($parent_key);
                $ids->whereIn($pivot.'.'.$relation->getForeignPivotKeyName(), $previous);
            }

            $query->whereIn($alias.'.'.$relation->getRelatedKeyName(), $ids);

            return;
        }

        throw new InvalidArgumentException('La relación ['.$relation::class.'] no se puede usar para ordenar.');
    }
}
