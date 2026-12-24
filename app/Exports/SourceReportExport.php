<?php

namespace App\Exports;

use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;

/**
 * Excel de los reportes con filas calculadas (settings.service: trazabilidad, productividad, inventario): el mismo formato de
 * ReportExport (no se modifica) más la agrupación de filas de Excel (+ / −): los renglones de cada proceso en el nivel 2,
 * el subtotal del proceso en el 1 y la franja de la referencia y su total sin agrupar, con el resumen debajo.
 */
class SourceReportExport extends ReportExport
{
    /**
     * Estilo de cada fila de datos (background y color), o null.
     *
     * @var array<int, array|null>
     */
    protected array $styles = [];

    /**
     * @param  array<int, int>  $levels  Nivel de agrupación de cada fila de datos (0 = sin agrupar)
     * @param  bool  $summary_below  El botón +/− va en la fila de resumen de abajo (true) o de arriba (false)
     */
    public function __construct(array $data, array $fields, protected array $levels, protected bool $summary_below = true)
    {
        // Las filas calculadas llevan el mismo estilo en todas sus celdas: se guarda uno por fila y a ReportExport le llegan
        // sin estilo, para pintarlas aquí por rangos. Celda por celda, un Excel de miles de filas pasaba de los 300 segundos.
        foreach ($data as $index => $row) {
            $this->styles[$index] = collect($row)->pluck('style')->first(fn ($style) => ! empty($style));
            $data[$index] = array_map(fn ($cell) => ['value' => data_get($cell, 'value'), 'style' => null], $row);
        }

        parent::__construct($data, $fields);
    }

    public function registerEvents(): array
    {
        $events = parent::registerEvents();
        $format = $events[AfterSheet::class];

        $events[AfterSheet::class] = function (AfterSheet $event) use ($format) {
            $format($event);

            $sheet = $event->sheet->getDelegate();
            $last_column = Coordinate::stringFromColumnIndex(count($this->fields));
            $from = null;
            $formats = [];

            // Un rango por cada tramo de filas seguidas con el mismo estilo
            foreach ([...array_values($this->styles), false] as $index => $style) {
                if ($from !== null && $style !== $this->styles[$from]) {
                    if (! empty($this->styles[$from])) {
                        // duplicateStyle con un estilo ya armado por color: applyFromArray recalcula el estilo de cada celda
                        $key = json_encode($this->styles[$from]);
                        $formats[$key] ??= (new Style)->applyFromArray($this->rowStyle($this->styles[$from]));
                        $sheet->duplicateStyle($formats[$key], 'A'.($from + 2).":{$last_column}".($index + 1));
                    }

                    $from = null;
                }

                $from ??= $style === false ? null : $index;
            }

            foreach ($this->levels as $index => $level) {
                if ($level > 0) {
                    $sheet->getRowDimension($index + 2)->setOutlineLevel($level);
                }
            }

            $sheet->setShowSummaryBelow($this->summary_below);
        };

        return $events;
    }

    /**
     * El mismo formato de celda de ReportExport: centrado y con borde (el de todas las filas de datos), más el fondo y el
     * color del texto de la fila.
     */
    protected function rowStyle(array $style): array
    {
        return array_filter([
            'fill' => empty($style['background']) ? null : ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ltrim($style['background'], '#')]],
            'font' => empty($style['color']) ? null : ['color' => ['rgb' => ltrim($style['color'], '#')]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
    }
}
