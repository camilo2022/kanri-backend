<?php

namespace App\Imports;

use App\Models\SupplyType;
use Illuminate\Support\Facades\Storage;

class ImportErrorReport
{
    private const BASE_LABELS = ['name' => 'Nombre', 'description' => 'Descripción'];

    public function generate(array $errors, array $supplies, SupplyType $supply_type): string
    {
        $lines = [];

        $fields = collect($supply_type->settings->form ?? [])
            ->keyBy('field');

        $lines[] = str_repeat('=', 80);
        $lines[] = 'REPORTE DE ERRORES DE IMPORTACIÓN';
        $lines[] = str_repeat('=', 80);
        $lines[] = '';

        /**
         * Agrupar errores por fila
         */
        $grouped = [];
        $general = [];

        foreach ($errors as $attribute => $messages) {

            if ($attribute === 'supplies') {
                $general = array_merge($general, $messages);

                continue;
            }

            if (! preg_match('/supplies\.(\d+)\.(.+)/', $attribute, $matches)) {
                continue;
            }

            $index = (int) $matches[1];
            $path = $matches[2];

            $grouped[$index][] = [
                'path' => $path,
                'messages' => $messages,
            ];
        }

        if ($general) {
            $lines[] = str_repeat('=', 80);
            $lines[] = 'HOJA SUPPLIES';
            $lines[] = str_repeat('=', 80);
            $lines[] = '';

            foreach ($general as $message) {
                $lines[] = "  • {$message}";
            }

            $lines[] = '';
        }

        /**
         * Construcción del TXT
         */
        foreach ($grouped as $index => $attributes) {

            $lines[] = str_repeat('=', 80);
            $lines[] = 'FILA '.($index + 2);
            $lines[] = str_repeat('=', 80);
            $lines[] = '';

            foreach ($attributes as $attribute) {

                $path = $attribute['path'];

                $field = explode('.', preg_replace('/^(class|settings\.values)\./', '', $path))[0];

                $label = self::BASE_LABELS[$field] ?? $fields[$field]->label ?? $field;

                $value = data_get(
                    $supplies[$index],
                    $path
                );

                if (is_array($value)) {
                    $value = implode(', ', $value);
                }

                if ($value === null || $value === '') {
                    $value = '-';
                }

                $lines[] = "Campo : {$label}";
                $lines[] = "Valor : {$value}";
                $lines[] = 'Errores:';

                foreach ($attribute['messages'] as $message) {
                    $lines[] = "  • {$message}";
                }

                $lines[] = '';
            }

            $lines[] = '';
        }

        $filename = 'imports/errors_'.now()->format('Ymd_His').'.txt';

        Storage::disk('public')->put(
            $filename,
            implode(PHP_EOL, $lines)
        );

        return $filename;
    }
}
