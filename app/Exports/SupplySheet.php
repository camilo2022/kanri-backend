<?php

namespace App\Exports;

use App\Models\SupplyType;
use App\Services\SupplyService;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SupplySheet implements FromCollection, WithColumnFormatting, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public const HEADER_COLOR = '23227F';

    protected $supply_type;

    protected $supplies;

    protected array $related = [];

    public function __construct(SupplyType $supply_type, $supplies)
    {
        $this->supply_type = $supply_type;
        $this->supplies = $supplies;
    }

    /**
     * Campos del formulario que van como columna: las listas (varios valores) tienen su propia hoja y las fotos no se exportan.
     */
    protected function columns(): array
    {
        return collect($this->supply_type->settings->form ?? [])
            ->reject(fn ($field) => ($field->cardinality ?? '') === 'multiple' || in_array($field->type, SupplyService::SPECIAL_TYPES))
            ->values()
            ->all();
    }

    public function collection()
    {
        $service = app(SupplyService::class);
        $ids = $this->supplies->pluck('id');

        foreach ($this->columns() as $field) {
            if ($field->type === 'selectdinamic' && isset($field->model)) {
                $this->related[$field->model] ??= $service->relatedBySupply($field->model, $ids, [$service->exportPath($field)]);
            }
        }

        return $this->supplies;
    }

    public function map($supply): array
    {
        $row = [$supply->name, $supply->description];

        foreach ($this->columns() as $field) {
            if ($field->type === 'selectdinamic') {
                $row[] = data_get($this->related[$field->model]->get($supply->id)?->first(), app(SupplyService::class)->exportPath($field));

                continue;
            }

            $value = $supply->settings->values->{$field->field} ?? null;
            $row[] = $field->type === 'number' && is_numeric($value) ? $value + 0 : $value;
        }

        return $row;
    }

    public function headings(): array
    {
        return array_merge(['NOMBRE', 'DESCRIPCIÓN'], array_map(fn ($field) => $field->label ?? $field->field, $this->columns()));
    }

    public function columnWidths(): array
    {
        $widths = ['A' => 30, 'B' => 45];

        foreach ($this->columns() as $index => $field) {
            $widths[Coordinate::stringFromColumnIndex($index + 3)] = $field->type === 'number' ? 16 : 28;
        }

        return $widths;
    }

    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->columns() as $index => $field) {
            if ($field->type === 'number') {
                $formats[Coordinate::stringFromColumnIndex($index + 3)] = NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1;
            }
        }

        return $formats;
    }

    public function styles(Worksheet $sheet): array
    {
        $range = 'A1:'.Coordinate::stringFromColumnIndex(count($this->headings())).'1';

        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => self::HEADER_COLOR]],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($range);

        return [];
    }

    public function title(): string
    {
        return 'INSUMOS';
    }
}
