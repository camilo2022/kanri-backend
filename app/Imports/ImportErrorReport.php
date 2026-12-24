<?php

namespace App\Imports;

use App\Models\SupplyType;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reporte de una importación con errores: el mismo Excel que se subió, con cada celda con error en rojo y su motivo como
 * comentario. Lo que no tiene una celda propia va en la hoja ERRORES.
 */
class ImportErrorReport
{
    private const FILL = 'FFC7CE';

    private const FONT = '9C0006';

    /** @var array<string, array<string, string[]>> hoja => [celda => mensajes] */
    private array $notes = [];

    /** @var string[][] */
    private array $unmapped = [];

    public function generate(array $errors, SupplyType $supply_type, string $uploaded, SupplyImportBuilder $builder): string
    {
        $this->notes = $this->unmapped = [];

        $book = IOFactory::load($uploaded);
        $supplies = $book->getSheetByName('INSUMOS') ?? $book->getSheetByName('SUPPLIES') ?? $book->getSheet(0);
        $columns = $this->columns($supplies, $builder);
        $form = collect($supply_type->settings->form ?? []);

        foreach ($errors as $attribute => $messages) {
            if ($attribute === 'supplies') {
                $this->generalErrors($messages, $supplies, $columns['name'] ?? 1, $builder);

                continue;
            }

            if (! preg_match('/^supplies\.(\d+)\.(.+)$/', $attribute, $matches)) {
                $this->unmapped[] = [$attribute, implode(' ', $messages)];

                continue;
            }

            $row = $builder->supply_rows[(int) $matches[1]] ?? 0;
            $path = $matches[2];
            $column = $this->column($path, $columns);
            $list = preg_match('/^class\.([^.]+)/', $path, $found) && $form->firstWhere('field', $found[1])?->cardinality === 'multiple' ? $found[1] : null;

            foreach ($messages as $message) {
                if ($list && in_array($message, $builder->missing["supplies.{$matches[1]}.class.$list"] ?? [], true)) {
                    continue;
                }

                $this->note($supplies->getTitle(), Coordinate::stringFromColumnIndex($column ?? ($columns['name'] ?? 1)).$row, $message);
            }
        }

        foreach ($builder->cell_errors as $cell) {
            $sheet = collect($cell['sheets'])->map(fn ($name) => $book->getSheetByName($name))->filter()->first();

            if ($sheet) {
                $this->note($sheet->getTitle(), Coordinate::stringFromColumnIndex($this->headingColumn($sheet, $cell['keys'], $builder) ?? ($cell['which'] === 'supply' ? 1 : 2)).$cell['row'], $cell['message']);
            }
        }

        $this->apply($book);

        $filename = 'imports/errors_'.now()->format('Ymd_His').'.xlsx';
        Storage::disk('public')->makeDirectory('imports');
        IOFactory::createWriter($book, 'Xlsx')->save(Storage::disk('public')->path($filename));

        return $filename;
    }

    /**
     * Columna de cada llave de importación según los encabezados de la fila 1: [llave => número de columna].
     */
    private function columns(Worksheet $sheet, SupplyImportBuilder $builder): array
    {
        $columns = [];

        for ($index = 1; $index <= Coordinate::columnIndexFromString($sheet->getHighestColumn()); $index++) {
            $heading = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($index).'1')->getValue());

            if ($heading !== '') {
                $columns[$builder->headingKey($heading)] = $index;
            }
        }

        return $columns;
    }

    /**
     * Columna de una hoja cuyo encabezado (fila 1) es uno de los nombres dados.
     */
    private function headingColumn(Worksheet $sheet, array $keys, SupplyImportBuilder $builder): ?int
    {
        foreach ($this->columns($sheet, $builder) as $key => $index) {
            if (in_array($key, $keys, true)) {
                return $index;
            }
        }

        return null;
    }

    private function column(string $path, array $columns): ?int
    {
        if (in_array($path, ['name', 'description'], true)) {
            return $columns[$path] ?? null;
        }

        if (preg_match('/^settings\.values\.([^.]+)/', $path, $match)) {
            return $columns[$match[1]] ?? null;
        }

        if (preg_match('/^class\.([^.]+)/', $path, $match)) {
            foreach ($columns as $key => $index) {
                if ($key.'_id' === $match[1] || $key === $match[1]) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function generalErrors(array $messages, Worksheet $supplies, int $name_column, SupplyImportBuilder $builder): void
    {
        foreach ($messages as $message) {
            if (in_array($message, $builder->relation_errors, true)) {
                continue;
            }

            if (preg_match('/^El insumo (.+) está repetido/u', $message, $match) && ! empty($builder->duplicate_rows[$match[1]])) {
                foreach ($builder->duplicate_rows[$match[1]] as $row) {
                    $this->note($supplies->getTitle(), Coordinate::stringFromColumnIndex($name_column).$row, 'Insumo repetido en la hoja.');
                }

                continue;
            }

            $this->unmapped[] = ['Insumos', $message];
        }
    }

    private function note(string $sheet, string $cell, string $message): void
    {
        $this->notes[$sheet][$cell][] = $message;
    }

    private function apply(Spreadsheet $book): void
    {
        foreach ($this->notes as $title => $cells) {
            $sheet = $book->getSheetByName($title);

            foreach ($cells as $coordinate => $messages) {
                $sheet->getStyle($coordinate)->applyFromArray([
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => self::FILL]],
                    'font' => ['color' => ['rgb' => self::FONT]],
                ]);

                $comment = $sheet->getComment($coordinate);
                $comment->setAuthor('Kanri');
                $comment->getText()->createTextRun(implode(PHP_EOL, array_unique($messages)));
                $comment->setWidth('260pt');
                $comment->setHeight('70pt');
            }
        }

        if ($this->unmapped) {
            $sheet = $book->createSheet();
            $sheet->setTitle('ERRORES');
            $sheet->fromArray(array_merge([['DÓNDE', 'ERROR']], $this->unmapped));
            $sheet->getColumnDimension('A')->setWidth(30);
            $sheet->getColumnDimension('B')->setWidth(90);
            $sheet->getStyle('A1:B1')->getFont()->setBold(true);
        }
    }
}
