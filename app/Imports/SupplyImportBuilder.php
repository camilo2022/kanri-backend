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

    protected array $found = [];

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

    public function addSupply(array $supply): void
    {
        $name = $supply['name'] ?? null;

        if (isset($this->supplies[$name])) {

            $this->duplicates[] = $name;

            return;
        }

        $this->supplies[$name] = $supply;
    }

    public function addRelation(string $relation, ?string $supply, mixed $value, int $row = 0): void
    {
        $this->relations[$relation][] = ['supply' => $supply, 'value' => $value, 'row' => $row];
    }

    public function build(): array
    {
        $items = [];
        $index = 0;

        foreach ($this->supplies as $supply) {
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
            $title = RelationSheet::titleFor($this->form->firstWhere('field', $field) ?? (object) ['field' => $field]);

            foreach ($rows as $row) {
                if (blank($row['supply'])) {
                    $this->relation_errors[] = "Hoja {$title}, fila {$row['row']}: falta el insumo.";
                } elseif (! array_key_exists($row['supply'], $this->supplies)) {
                    $this->relation_errors[] = "Hoja {$title}, fila {$row['row']}: el insumo {$row['supply']} no está en la hoja INSUMOS.";
                }
            }
        }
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

        foreach ($this->relations as $field => $rows) {

            $config = $this->fieldConfig($field);
            $values = collect($rows)->where('supply', $supply['name'] ?? null)->pluck('value')->filter(fn ($value) => ! blank($value) && $value !== '-');

            if ($values->isEmpty()) {
                continue;
            }

            $ids = [];

            foreach ($values as $value) {
                [$id, $error] = $this->relationId($config, $value);

                if ($error) {
                    $this->missing["supplies.$index.class.$field"][] = $error;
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
