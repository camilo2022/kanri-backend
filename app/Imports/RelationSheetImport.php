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
        foreach ($rows as $index => $row) {

            if ($row->every(fn ($value) => blank($value) || $value === '-')) {
                continue;
            }

            $this->builder->addRelation(
                $this->field->field,
                $row['supply'] ?? $row['insumo'] ?? null,
                $row->last(),
                $index + 2,
            );
        }
    }
}
