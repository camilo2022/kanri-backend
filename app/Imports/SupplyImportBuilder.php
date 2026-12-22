<?php

namespace App\Imports;

use App\Exports\RelationSheet;
use App\Models\Color;
use App\Models\SupplyType;
use App\Services\SupplyService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SupplyImportBuilder
{
    protected Collection $form;

    public array $supplies = [];

    public array $relations = [];

    public array $duplicates = [];

    /** Errores por insumo de lo que el Excel escribió y no existe en su catálogo: ['supplies.N.class.campo' => [mensajes]] */
    public array $missing = [];

    /** Errores de las hojas de listas que no son de un insumo en particular */
    public array $relation_errors = [];

    /** Fila del Excel (hoja INSUMOS) de cada insumo, por su posición: [indice => fila] */
    public array $supply_rows = [];

    /** Filas repetidas de la hoja INSUMOS: [nombre => [filas]] */
    public array $duplicate_rows = [];

    /** Celdas de las hojas de listas con error: [['sheets' => [nombres posibles], 'row' => n, 'col' => n, 'message' => texto]] */
    public array $cell_errors = [];

    protected array $found = [];

    protected array $rows_by_name = [];

    /** Filas de las hojas de listas agrupadas por campo e insumo, una sola vez: [campo => [insumo => filas]] */
    protected array $relations_by_supply = [];

    public function __construct(protected SupplyType $supplyType)
    {
        $this->form = collect($this->supplyType->settings->form ?? []);
    }

    /**
     * Pasa los encabezados del Excel a las llaves que usa la importación: los nuevos (NOMBRE, DESCRIPCIÓN y el nombre visible
     * de cada campo) y los anteriores (name, description, el modelo o el campo) se aceptan.
     */
    public function normalizeRow(array $row): array
    {
        $map = ['nombre' => 'name', 'descripcion' => 'description'];

        foreach ($this->form as $config) {
            if (($config->cardinality ?? null) === 'multiple' || in_array($config->type, SupplyService::SPECIAL_TYPES)) {
                continue;
            }

            $map[Str::slug($config->label ?? $config->field, '_')] = $config->type === 'selectdinamic' && isset($config->model)
                ? Str::lower(class_basename($config->model))
                : $config->field;
        }

        $normalized = [];

        foreach ($row as $key => $value) {
            $normalized[$map[$key] ?? $key] = $value;
        }

        return $normalized;
    }

    public function addSupply(array $supply, int $row = 0): void
    {
        $name = $supply['name'] ?? null;

        if (isset($this->supplies[$name])) {

            $this->duplicates[] = $name;
            $this->duplicate_rows[$name][] = $row;

            return;
        }

        $this->supplies[$name] = $supply;
        $this->rows_by_name[$name] = $row;
    }

    public function addRelation(string $relation, ?string $supply, mixed $value, int $row = 0): void
    {
        $this->relations[$relation][] = ['supply' => $supply, 'value' => $value, 'row' => $row];
    }

    public function build(): array
    {
        $items = [];
        $index = 0;

        foreach ($this->relations as $field => $rows) {
            foreach ($rows as $row) {
                if (! blank($row['supply']) && ! blank($row['value'])) {
                    $this->relations_by_supply[$field][$row['supply']][] = $row;
                }
            }
        }

        foreach ($this->supplies as $supply) {
            $this->supply_rows[$index] = $this->rows_by_name[$supply['name'] ?? null] ?? 0;
            $items[] = $this->buildSupply($supply, $index++);
        }

        $this->checkRelationSheets();

        return $items;
    }

    /**
     * Las filas de las hojas de listas deben traer un insumo que esté en la hoja INSUMOS.
     */
    private function checkRelationSheets(): void
    {
        foreach ($this->relations as $field => $rows) {
            $config = $this->form->firstWhere('field', $field) ?? (object) ['field' => $field];
            $title = RelationSheet::titleFor($config);

            foreach ($rows as $row) {
                $message = null;
                $which = 'supply';

                if (blank($row['supply'])) {
                    $message = 'falta el insumo.';
                } elseif (! array_key_exists($row['supply'], $this->supplies)) {
                    $message = "el insumo {$row['supply']} no está en la hoja INSUMOS.";
                } elseif (blank($row['value'])) {
                    $message = 'Falta '.($config->label ?? $config->field).'.';
                    $which = 'value';
                }

                if ($message) {
                    $this->relation_errors[] = "Hoja {$title}, fila {$row['row']}: {$message}";
                    $this->cell_errors[] = ['sheets' => $this->relationSheetNames($config), 'row' => $row['row'], 'which' => $which, 'keys' => $which === 'supply' ? self::SUPPLY_KEYS : $this->valueKeys($config), 'message' => ucfirst($message)];
                }
            }
        }
    }

    public const SUPPLY_KEYS = ['insumo', 'supply'];

    /**
     * Encabezados (ya como los lee la importación) de la columna del valor en la hoja de una lista: el nombre visible del
     * campo y el anterior, el nombre del modelo.
     */
    public function valueKeys(object $config): array
    {
        return array_values(array_unique(array_filter([
            Str::slug($config->label ?? $config->field, '_'),
            isset($config->model) ? Str::lower(class_basename($config->model)) : null,
        ])));
    }

    public function relationColumnMissing(object $config, string $column): void
    {
        $this->relation_errors[] = 'La hoja '.RelationSheet::titleFor($config)." no tiene la columna {$column}.";
    }

    private function relationSheetNames(object $config): array
    {
        return [RelationSheet::titleFor($config), Str::upper(Str::plural(class_basename($config->model ?? '')))];
    }

    /**
     * Llave de importación (la de normalizeRow) que corresponde a un encabezado del Excel.
     */
    public function headingKey(string $heading): string
    {
        return array_key_first($this->normalizeRow([Str::slug($heading, '_') => null]));
    }

    private function buildSupply(array $supply, int $index): array
    {
        $item = [];

        foreach ($supply as $field => $value) {

            if (blank($value) || $value === '-') {
                continue;
            }

            $config = $this->fieldConfig($field);

            if (! $config) {
                $item[$field] = $value;

                continue;
            }

            if (($config->cardinality ?? null) === 'multiple') {
                continue;
            }

            if ($config->type === 'selectdinamic') {
                [$id, $error] = $this->relationId($config, $value);

                if ($error) {
                    $this->missing["supplies.$index.class.{$field}_id"][] = $error;
                } else {
                    $item['class'][$field.'_id'] = $id;
                }
            } else {
                $item['settings']['values'][$field] = $value;
            }
        }

        foreach (array_keys($this->relations) as $field) {

            $values = $this->relations_by_supply[$field][$supply['name'] ?? null] ?? [];

            if (empty($values)) {
                continue;
            }

            $config = $this->fieldConfig($field);

            $ids = [];

            foreach ($values as $row) {
                [$id, $error] = $this->relationId($config, $row['value']);

                if ($error) {
                    $this->missing["supplies.$index.class.$field"][] = $error;
                    $this->cell_errors[] = ['sheets' => $this->relationSheetNames($config), 'row' => $row['row'], 'which' => 'value', 'keys' => $this->valueKeys($config), 'message' => $error];
                } else {
                    $ids[] = $id;
                }
            }

            $item['class'][$field] = array_values(array_unique($ids));
        }

        return $item;
    }

    private function fieldConfig(string $field): ?object
    {
        return $this->form->first(function ($config) use ($field) {

            if ($config->field === $field) {
                return true;
            }

            if (
                $config->type !== 'selectdinamic'
                || ! isset($config->model)
            ) {
                return false;
            }

            return Str::lower(class_basename($config->model)) === Str::singular($field);
        });
    }

    /**
     * Id del registro del catálogo que nombra la celda, o el mensaje de por qué no se pudo: [id, error]. El color se
     * busca por nombre y, si no hay, por código; si el nombre corresponde a varios colores se pide el código.
     */
    private function relationId(object $field, mixed $value): array
    {
        $key = $field->model.'|'.$value;

        if (! array_key_exists($key, $this->found)) {
            $this->found[$key] = $this->lookup($field, $value);
        }

        $found = $this->found[$key];

        if ($found === 'many') {
            return [null, "El nombre {$value} corresponde a varios colores en ".($field->label ?? $field->field).': escribe el código.'];
        }

        return $found ? [$found, null] : [null, 'No existe en '.($field->label ?? $field->field).": {$value}"];
    }

    private function lookup(object $field, mixed $value): int|string|null
    {
        $model = $field->model;

        if ($model === Color::class) {
            $ids = $model::query()->where('name', $value)->limit(2)->pluck('subitems.id');

            if ($ids->count() > 1) {
                return 'many';
            }

            return $ids->first() ?? $model::query()->where('settings->code', (string) $value)->value('id');
        }

        $path = $field->path ?? 'name';

        if (! str_contains($path, '.')) {
            return $model::query()
                ->where($path, $value)
                ->value('id');
        }

        $parts = explode('.', $path);

        $column = array_pop($parts);

        $relation = implode('.', $parts);

        $instance = new $model;

        $firstRelation = $parts[0];

        if (method_exists($instance, $firstRelation)) {
            return $model::query()
                ->whereRelation($relation, $column, $value)
                ->value('id');
        }

        return $model::query()
            ->where(str_replace('.', '->', $path), $value)
            ->value('id');
    }

    public function duplicateSupplies(): array
    {
        return array_unique($this->duplicates);
    }
}
