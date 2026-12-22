<?php

namespace App\Exports;

use App\Models\SupplyType;
use App\Services\SupplyService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RelationSheet implements FromCollection, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    protected $supply_type;

    protected $field;

    protected $supplies;

    public function __construct(SupplyType $supply_type, $field, $supplies)
    {
        $this->supply_type = $supply_type;
        $this->field = $field;
        $this->supplies = $supplies;
    }

    /**
     * Nombre de la hoja de una lista: el nombre visible del campo, sin los caracteres que Excel no admite y de máximo 31.
     */
    public static function titleFor(object $field): string
    {
        return mb_substr(trim(preg_replace('/[\[\]:*?\/\\\\]/', '', mb_strtoupper($field->label ?? $field->field))), 0, 31);
    }

    public function collection()
    {
        $related = app(SupplyService::class)->relatedBySupply($this->field->model, $this->supplies->pluck('id'));
        $rows = collect();

        foreach ($this->supplies as $supply) {
            foreach ($related->get($supply->id, []) as $relation) {
                $rows->push(['supply' => $supply, 'relation' => $relation]);
            }
        }

        return $rows;
    }

    protected function optionValue($model): ?string
    {
        return collect($this->field->path ?? ['name'])
            ->map(fn ($path) => data_get($model, $path))
            ->filter()
            ->first();
    }

    public function map($row): array
    {
        return [$row['supply']->name, $this->optionValue($row['relation'])];
    }

    public function headings(): array
    {
        return ['INSUMO', $this->field->label ?? $this->field->field];
    }

    public function columnWidths(): array
    {
        return ['A' => 30, 'B' => 30];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:B1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => SupplySheet::HEADER_COLOR]],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:B1');

        return [];
    }

    public function title(): string
    {
        return self::titleFor($this->field);
    }
}
