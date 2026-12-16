<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use ZipArchive;

/**
 * Convierte los Excel y CSV que la persona adjunta en texto compacto (una sección CSV por hoja) para que Claude los lea como un
 * documento de texto. Lee todas las hojas con datos; los valores salen como se ven en pantalla (fechas legibles, códigos con ceros a
 * la izquierda) y las fórmulas, con su resultado.
 */
class AssistantSpreadsheetService
{
    private const MAX_UNCOMPRESSED_MB = 60;

    /**
     * @return array{text: string, sheets: array<int, array{name: string, rows: int, columns: int}>, rows: int}
     *
     * @throws \InvalidArgumentException con un mensaje listo para mostrar a la persona
     */
    public function convert(string $path, string $name, ?string $extension = null): array
    {
        $extension = $extension ?: strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $sheets = $extension === 'csv' ? $this->readCsv($path) : $this->readWorkbook($path, $extension);

        $sheets = array_values(array_filter($sheets, fn (array $sheet) => $sheet['data'] !== []));

        if (! $sheets) {
            throw new \InvalidArgumentException("«{$name}» no tiene datos para leer.");
        }

        $max_rows = config('assistant_chat.excel_max_rows');
        $max_columns = config('assistant_chat.excel_max_columns');
        $total = array_sum(array_map(fn (array $sheet) => count($sheet['data']), $sheets));

        if ($total > $max_rows) {
            throw new \InvalidArgumentException("«{$name}» tiene {$total} filas con datos y el máximo es ".number_format($max_rows, 0, ',', '.').' en total.');
        }

        foreach ($sheets as $sheet) {
            if ($sheet['columns'] > $max_columns) {
                throw new \InvalidArgumentException("La hoja «{$sheet['name']}» de «{$name}» tiene {$sheet['columns']} columnas y el máximo es {$max_columns}.");
            }
        }

        $summary = array_map(fn (array $sheet) => ['name' => $sheet['name'], 'rows' => count($sheet['data']), 'columns' => $sheet['columns']], $sheets);

        $text = "Archivo: {$name}\nHojas leídas: ".implode('; ', array_map(
            fn (array $sheet) => "{$sheet['name']} ({$sheet['rows']} filas en total, la primera suele ser el encabezado; {$sheet['columns']} columnas)",
            $summary
        ))."\n";

        foreach ($sheets as $sheet) {
            $text .= "\n=== Hoja: {$sheet['name']} ===\n";

            foreach ($sheet['data'] as $row) {
                $text .= $this->line(array_slice(array_pad($row, $sheet['columns'], ''), 0, $sheet['columns']))."\n";
            }
        }

        return ['text' => $text, 'sheets' => $summary, 'rows' => $total];
    }

    /**
     * @return array<int, array{name: string, columns: int, data: array<int, array<int, string>>}>
     */
    private function readWorkbook(string $path, string $extension): array
    {
        if ($extension === 'xlsx') {
            $this->guardZip($path);
        }

        /** @var IReader $reader */
        $reader = IOFactory::createReader($extension === 'xls' ? 'Xls' : 'Xlsx');
        $reader->setReadDataOnly(false);
        $reader->setReadEmptyCells(false);

        try {
            $spreadsheet = $reader->load($path);
        } catch (\Throwable) {
            throw new \InvalidArgumentException('No pude abrir el archivo de Excel: puede estar dañado o protegido con contraseña.');
        }

        $sheets = [];

        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
            $data = [];
            $columns = 0;
            $max = config('assistant_chat.excel_max_rows') + 1;

            foreach ($worksheet->getRowIterator() as $row) {
                $values = [];
                $cells = $row->getCellIterator();
                $cells->setIterateOnlyExistingCells(true);

                foreach ($cells as $cell) {
                    $values[Coordinate::columnIndexFromString($cell->getColumn()) - 1] = $this->display($cell);
                }

                if ($values === [] || trim(implode('', $values)) === '') {
                    continue;
                }

                $width = max(array_keys($values)) + 1;
                $columns = max($columns, $width);
                $line = array_fill(0, $width, '');

                foreach ($values as $index => $value) {
                    $line[$index] = $value;
                }

                $data[] = $line;

                if (count($data) > $max) {
                    break;
                }
            }

            $label = $worksheet->getTitle().($worksheet->getSheetState() === 'visible' ? '' : ' (oculta)');
            $sheets[] = ['name' => $label, 'columns' => $columns, 'data' => $data];
        }

        $spreadsheet->disconnectWorksheets();

        return $sheets;
    }

    /**
     * El valor como se ve en Excel: con su formato de número o fecha y, en las fórmulas, el resultado que Excel dejó guardado en
     * el archivo. Solo se recalcula si falta; si la función no está soportada la celda queda con «(fórmula sin valor)» y el
     * archivo se lee igual.
     */
    private function display(Cell $cell): string
    {
        if ($cell->isFormula()) {
            $cached = $cell->getOldCalculatedValue();

            if ($cached !== null) {
                $value = NumberFormat::toFormattedString($cached, $cell->getStyle()->getNumberFormat()->getFormatCode());

                return trim(preg_replace('/\s+/', ' ', (string) $value));
            }
        }

        try {
            $value = $cell->getFormattedValue();
        } catch (\Throwable) {
            $value = '(fórmula sin valor)';
        }

        return trim(preg_replace('/\s+/', ' ', (string) $value));
    }

    /**
     * Los CSV se leen como texto para no perder ceros a la izquierda ni cambiar fechas.
     *
     * @return array<int, array{name: string, columns: int, data: array<int, array<int, string>>}>
     */
    private function readCsv(string $path): array
    {
        $raw = (string) file_get_contents($path);

        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }

        $first = strtok($raw, "\n") ?: '';
        $delimiters = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t"), '|' => substr_count($first, '|')];
        arsort($delimiters);
        $delimiter = array_key_first($delimiters);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $raw);
        rewind($stream);

        $data = [];
        $columns = 0;
        $max = config('assistant_chat.excel_max_rows') + 1;

        while (($row = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            $row = array_map(fn ($value) => trim(preg_replace('/\s+/', ' ', (string) $value)), $row);

            if (trim(implode('', $row)) === '') {
                continue;
            }

            $columns = max($columns, count($row));
            $data[] = $row;

            if (count($data) > $max) {
                break;
            }
        }

        fclose($stream);

        return [['name' => 'CSV', 'columns' => $columns, 'data' => $data]];
    }

    /**
     * Un .xlsx es un zip: se rechaza si descomprimido pesa demasiado (archivos que se expanden de forma abusiva).
     */
    private function guardZip(string $path): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new \InvalidArgumentException('No pude abrir el archivo de Excel: puede estar dañado.');
        }

        $size = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }

        $zip->close();

        if ($size > self::MAX_UNCOMPRESSED_MB * 1024 * 1024) {
            throw new \InvalidArgumentException('El archivo de Excel es demasiado grande por dentro. Quita hojas o datos que no necesites.');
        }
    }

    /**
     * @param  array<int, string>  $values
     */
    private function line(array $values): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $values, ',', '"', '');
        rewind($stream);
        $line = rtrim((string) stream_get_contents($stream), "\n");
        fclose($stream);

        return $line;
    }
}
