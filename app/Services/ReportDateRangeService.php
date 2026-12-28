<?php

namespace App\Services;

use App\Models\Report;
use Carbon\Carbon;

class ReportDateRangeService
{
    public const MAX_DAYS = 366;

    /**
     * Errores del rango de fechas de un reporte de fuente calculada (trazabilidad, productividad, inventario), por clave de
     * error. Cada borde debe ser una fecha válida (AAAA-MM-DD); la inicial no puede ser mayor que la final y el rango no
     * pasa de MAX_DAYS días. Con $required (descarga a Excel) los dos bordes son obligatorios,
     * salvo en un filtro con required_export en false.
     *
     * @return array<string, string>
     */
    public function errors(Report $report, array $filters, bool $required = false): array
    {
        if (! ($report->settings->service ?? null)) {
            return [];
        }

        $errors = [];

        foreach ((array) ($report->settings->filters ?? []) as $key => $config) {
            if (($config->type ?? null) !== 'date_range') {
                continue;
            }

            $range = (array) ($filters[$key] ?? []);
            $dates = [];

            foreach (['from', 'to'] as $edge) {
                $value = $range[$edge] ?? null;

                if (blank($value)) {
                    if ($required && ($config->required_export ?? true)) {
                        $errors["filters.$key.$edge"] = 'Es obligatorio';
                    }

                    continue;
                }

                $dates[$edge] = $this->parse($value);

                if (! $dates[$edge]) {
                    $errors["filters.$key.$edge"] = 'Debe ser una fecha válida (AAAA-MM-DD).';
                }
            }

            if (count($dates) === 2 && $dates['from'] && $dates['to']) {
                if ($dates['from']->gt($dates['to'])) {
                    $errors["filters.$key.from"] = 'La fecha inicial no puede ser mayor que la final.';
                } elseif ($dates['from']->diffInDays($dates['to']) >= self::MAX_DAYS) {
                    $errors["filters.$key.to"] = 'El rango no puede pasar de '.self::MAX_DAYS.' días.';
                }
            }
        }

        return $errors;
    }

    protected function parse(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return Carbon::parse($value)->startOfDay();
    }
}
