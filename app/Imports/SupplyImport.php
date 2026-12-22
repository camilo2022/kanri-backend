<?php

namespace App\Imports;

use App\Exports\RelationSheet;
use App\Models\SupplyType;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SupplyImport implements SkipsUnknownSheets, WithMultipleSheets
{
    protected SupplyImportBuilder $builder;

    public function __construct(protected SupplyType $supply_type)
    {
        $this->builder = new SupplyImportBuilder($supply_type);
    }

    public function sheets(): array
    {
        $sheets = [
            'INSUMOS' => new SupplySheetImport($this->builder),
            'SUPPLIES' => new SupplySheetImport($this->builder),
        ];

        foreach ($this->multipleRelations() as $field) {

            $sheetName = str($field->model)
                ->classBasename()
                ->plural()
                ->upper()
                ->toString();

            $sheets[$sheetName] = new RelationSheetImport(
                $this->builder,
                $field
            );
            $sheets[RelationSheet::titleFor($field)] = new RelationSheetImport(
                $this->builder,
                $field
            );
        }

        return $sheets;
    }

    public function onUnknownSheet($sheetName): void {}

    public function builder(): SupplyImportBuilder
    {
        return $this->builder;
    }

    protected function multipleRelations(): Collection
    {
        return collect($this->supply_type->settings->form ?? [])
            ->where('type', 'selectdinamic')
            ->where('cardinality', 'multiple');
    }
}
