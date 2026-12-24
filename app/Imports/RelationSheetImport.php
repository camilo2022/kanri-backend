<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class RelationSheetImport implements ToCollection, WithHeadingRow
{
    public function __construct(protected SupplyImportBuilder $builder, protected object $field) {}

    public function collection(Collection $rows): void
    {
        $value_keys = $this->builder->valueKeys($this->field);
        $first = $rows->first(fn ($row) => $row->some(fn ($value) => ! blank($value)));

        if (! $first) {
            return;
        }

        $supply_key = collect(SupplyImportBuilder::SUPPLY_KEYS)->first(fn ($key) => $first->has($key));
        $value_key = collect($value_keys)->first(fn ($key) => $first->has($key));

        if (! $supply_key) {
            $this->builder->relationColumnMissing($this->field, 'INSUMO');
        }

        if (! $value_key) {
            $this->builder->relationColumnMissing($this->field, mb_strtoupper($this->field->label ?? $this->field->field));
        }

        if (! $supply_key || ! $value_key) {
            return;
        }

        foreach ($rows as $index => $row) {
            $value = $row[$value_key] === '-' ? null : $row[$value_key];

            if (blank($row[$supply_key]) && blank($value)) {
                continue;
            }

            $this->builder->addRelation(
                $this->field->field,
                $row[$supply_key],
                $value,
                $index + 2,
            );
        }
    }
}
