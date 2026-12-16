<?php

namespace App\Console\Commands;

use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Rule;
use App\Services\ProductivityDetailService;
use App\Services\ProductivityStandardService;
use Illuminate\Console\Command;

class CheckProductivityEquivalence extends Command
{
    protected $signature = 'productivity:check-equivalence
        {--limit-differences=25 : Cuántas diferencias de cada tipo se listan}';

    protected $description = 'Solo lectura: compara lo producido del JSON con las filas, por traslado y por paso y lote; la eficiencia de hoy con la calculada con settings.standard (el guardado o, si falta, el que se escribiría); lista filas huérfanas, reglas con base_time distinto de time y cuántos trabajos quedan reconstructed';

    public function handle(ProductivityDetailService $service, ProductivityStandardService $standards): int
    {
        $limit = (int) $this->option('limit-differences');
        $this->line('Base: '.config('database.connections.'.config('database.default').'.database').' (solo lectura)');

        $problems = 0;
        $problems += $this->produced($limit);
        $problems += $this->steps($limit);
        $problems += $this->efficiency($service, $standards, $limit);
        $problems += $this->orphans($limit);
        $this->baseTime($service);

        $this->newLine();
        $problems ? $this->error("Diferencias que impiden quitar produced del JSON: {$problems}") : $this->info('Sin diferencias.');

        return $problems ? self::FAILURE : self::SUCCESS;
    }

    /**
     * 1. Producido por traslado: el JSON de cada trabajo contra sus filas.
     */
    private function produced(int $limit): int
    {
        $this->newLine();
        $this->info('1. Producido por trabajo y traslado (JSON contra filas)');

        $rows = $this->rowsByDetail();
        $pairs = 0;
        $differences = [];
        $without_json = 0;
        $with_json = 0;

        ProductivityDetail::orderBy('id')->chunkById(500, function ($details) use ($rows, &$pairs, &$differences, &$without_json, &$with_json) {
            foreach ($details as $detail) {
                // Desde la etapa 5 el JSON ya no trae produced: esos trabajos no tienen contra qué compararse
                if (! isset($detail->settings->produced)) {
                    $without_json += isset($rows[$detail->id]) ? 1 : 0;

                    continue;
                }

                $with_json++;
                $json = collect((array) ($detail->settings->produced ?? []))->mapWithKeys(fn ($units, $id) => [(int) $id => (int) $units]);
                $stored = collect($rows[$detail->id] ?? []);

                foreach ($json->keys()->merge($stored->keys())->unique() as $movement_detail_id) {
                    $pairs++;

                    if (($json[$movement_detail_id] ?? null) !== ($stored[$movement_detail_id] ?? null)) {
                        $differences[] = [$detail->id, $movement_detail_id, $json[$movement_detail_id] ?? '—', $stored[$movement_detail_id] ?? '—'];
                    }
                }
            }
        });

        $this->line("Trabajos con settings.produced: {$with_json} | pares comparados: {$pairs} | con diferencia: ".count($differences));
        $this->line("Trabajos con filas de producido y sin settings.produced (ya en la etapa 5): {$without_json}");
        $this->listDifferences(['Trabajo', 'Traslado', 'JSON', 'Fila'], $differences, $limit);

        return count($differences);
    }

    /**
     * 2. Totales por paso y lote: el JSON contra las filas, por orden, puesto y traslado.
     */
    private function steps(int $limit): int
    {
        $this->newLine();
        $this->info('2. Producido por paso y lote (orden + puesto + traslado)');

        $rows = $this->rowsByDetail();
        $json = [];
        $stored = [];

        ProductivityDetail::orderBy('id')->chunkById(500, function ($details) use ($rows, &$json, &$stored) {
            foreach ($details as $detail) {
                if (! isset($detail->settings->produced)) {
                    continue;
                }

                $step = "{$detail->production_order_id}|".class_basename($detail->model_type)."|{$detail->model_id}";

                foreach ((array) ($detail->settings->produced ?? []) as $movement_detail_id => $units) {
                    $json["{$step}|{$movement_detail_id}"] = ($json["{$step}|{$movement_detail_id}"] ?? 0) + (int) $units;
                }

                foreach ($rows[$detail->id] ?? [] as $movement_detail_id => $units) {
                    $stored["{$step}|{$movement_detail_id}"] = ($stored["{$step}|{$movement_detail_id}"] ?? 0) + $units;
                }
            }
        });

        $differences = [];
        foreach (array_unique([...array_keys($json), ...array_keys($stored)]) as $key) {
            if (($json[$key] ?? null) !== ($stored[$key] ?? null)) {
                $differences[] = [...explode('|', $key), $json[$key] ?? '—', $stored[$key] ?? '—'];
            }
        }

        $lots = collect(array_keys($json))->map(fn ($key) => implode('|', array_slice(explode('|', $key), 0, 3)))->unique()->count();
        $this->line("Pasos por lote comparados: {$lots} | filas de totales: ".count(array_unique([...array_keys($json), ...array_keys($stored)])).' | con diferencia: '.count($differences));
        $this->line('Total producido en el JSON: '.array_sum($json).' | en las filas: '.array_sum($stored));
        $this->listDifferences(['Orden', 'Puesto', 'Id puesto', 'Traslado', 'JSON', 'Filas'], $differences, $limit);

        return count($differences);
    }

    /**
     * 3. Eficiencia de hoy contra la calculada solo con settings.standard.
     */
    private function efficiency(ProductivityDetailService $service, ProductivityStandardService $standards, int $limit): int
    {
        $this->newLine();
        $this->info('3. Estándar y eficiencia: hoy (regla y factor en vivo) contra settings.standard');

        $counts = ['seen' => 0, 'stored' => 0, 'simulated' => 0, 'equal' => 0, 'finished' => 0, 'no_standard' => 0, 'frontend_factor' => 0, 'rounding' => 0];
        $reasons = [];
        $differences = [];
        $people_changed = [];
        $frontend = [];

        ProductivityDetail::with(['rule', 'model', 'production_order' => ['technical_sheet']])->orderBy('id')->chunkById(200, function ($details) use ($service, $standards, &$counts, &$reasons, &$differences, &$people_changed, &$frontend) {
            foreach ($details as $detail) {
                $counts['seen']++;
                $standard = isset($detail->settings->standard) ? json_decode(json_encode($detail->settings->standard), true) : null;

                if ($standard) {
                    $counts['stored']++;
                    $reconstructed = (bool) ($standard['reconstructed'] ?? false);
                } else {
                    $built = $standards->build($detail);

                    if (isset($built['error'])) {
                        $counts['no_standard']++;
                        $differences[] = [$detail->id, 'sin standard', $built['error'], ''];

                        continue;
                    }

                    $counts['simulated']++;
                    $standard = $built['standard'];
                    $reconstructed = $built['reconstructed'];
                    foreach ($built['reasons'] as $reason) {
                        $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                    }
                }

                $end = $detail->end ?? now();
                $registered = (int) MovementDetailQuantity::whereNotNull('size_id')
                    ->whereHas('movement_detail', fn ($query) => $query->where('model_type', ProductivityDetail::class)->where('model_id', $detail->id))
                    ->sum('quantity');
                $summary = $service->summary($detail, $end, $registered ?: null);
                $people = (int) $summary['people'];

                $today = $this->legacyStandardMinutes($service, $detail, $people);
                $frozen = $service->standardMinutesFrom($standard, $people);

                if ($frozen === null) {
                    $counts['no_standard']++;
                    $differences[] = [$detail->id, 'sin estándar', 'la regla no tiene capacidades', ''];

                    continue;
                }

                $by_units = $detail->model && $service->measuredByUnits($detail->model);
                $efficiency = fn (float $minutes) => $summary['worked_minutes'] > 0
                    ? round(($by_units ? $minutes * $summary['units'] : $minutes * $people) / $summary['worked_minutes'] * 100, 2)
                    : null;

                if ($detail->end) {
                    $counts['finished']++;

                    // El resumen del sistema ya sale de settings.standard: solo es comparable cuando está guardado
                    if (isset($detail->settings->standard) && $efficiency($frozen) !== $summary['efficiency']) {
                        $counts['rounding']++;
                    }
                }

                if (abs($today - $frozen) > 1e-9 || $efficiency($today) !== $efficiency($frozen)) {
                    $copy = $detail->settings->capacity->people ?? null;
                    $row = [$detail->id, $reconstructed ? 'reconstructed' : 'exacto', round($today, 6).' → '.round($frozen, 6), 'eficiencia '.($efficiency($today) ?? '—').' → '.($efficiency($frozen) ?? '—')];

                    if ($copy !== null && (int) $copy !== $people) {
                        $people_changed[] = [...$row, "se copió para {$copy} personas, hoy hay {$people}"];
                    } else {
                        $differences[] = $row;
                    }

                    continue;
                }

                $counts['equal']++;

                $multiplier = (float) ($detail->settings->multiplier ?? 0);
                $front = $multiplier > 0 ? $multiplier : (($standard['factor']['mode'] ?? null) === 'buttons' ? max(1, (int) ($detail->production_order?->technical_sheet?->number_of_buttons ?: 1)) : 1);
                if (abs($front - (float) ($standard['factor']['value'] ?? 1)) > 1e-9) {
                    $counts['frontend_factor']++;
                    $frontend[] = [$detail->id, $front, $standard['factor']['value'] ?? 1];
                }
            }
        });

        $this->table(['Concepto', 'Cantidad'], [
            ['Trabajos revisados', $counts['seen']],
            ['  con standard guardado', $counts['stored']],
            ['  con standard simulado (aún no escrito)', $counts['simulated']],
            ['Estándar y eficiencia idénticos a hoy', $counts['equal']],
            ['Trabajos finalizados con eficiencia comparada', $counts['finished']],
            ['  de ellos, eficiencia calculada ≠ resumen del sistema (con standard guardado)', $counts['rounding']],
            ['Diferencia: la capacidad copiada era de otra cantidad de personas', count($people_changed)],
            ['Diferencia sin explicación (impide quitar produced)', count($differences)],
            ['Factor del frontend distinto del congelado', $counts['frontend_factor']],
        ]);

        if ($reasons) {
            $this->warn('Trabajos que quedarían con "reconstructed": '.collect($reasons)->sum().' motivos (un trabajo puede sumar más de uno)');
            $this->table(['Motivo', 'Trabajos'], collect($reasons)->map(fn ($count, $reason) => [$reason, $count])->values()->all());
        }

        $this->listDifferences(['Trabajo', 'Standard', 'Minutos', 'Eficiencia'], $differences, $limit);

        if ($people_changed) {
            $this->warn('Cambia a propósito (se corrigieron los empleados): con standard la capacidad es la de las personas de ahora');
            $this->listDifferences(['Trabajo', 'Standard', 'Minutos', 'Eficiencia', 'Por qué'], $people_changed, $limit);
        }

        if ($frontend) {
            $this->listDifferences(['Trabajo', 'Factor del frontend', 'Factor congelado'], $frontend, $limit);
        }

        return count($differences) + count($frontend);
    }

    /**
     * 4. Filas de producido sin vínculo, vínculos sin fila y filas repetidas.
     */
    private function orphans(int $limit): int
    {
        $this->newLine();
        $this->info('4. Filas huérfanas');

        $links = ProductivityDetailModel::where('model_type', MovementDetailQuantity::class)->get(['id', 'productivity_detail_id', 'model_id']);
        $produced = MovementDetailQuantity::produced()->get(['id', 'movement_detail_id']);
        $linked = $links->pluck('model_id')->flip();
        $existing = $produced->pluck('id')->flip();

        $without_link = $produced->reject(fn ($row) => $linked->has($row->id));
        $without_row = $links->reject(fn ($link) => $existing->has($link->model_id));
        $duplicated = $links->groupBy(fn ($link) => $link->productivity_detail_id.'|'.($produced->firstWhere('id', $link->model_id)?->movement_detail_id))->filter(fn ($group) => $group->count() > 1);
        $shared = $links->groupBy('model_id')->filter(fn ($group) => $group->count() > 1);

        $this->table(['Concepto', 'Cantidad'], [
            ['Filas de producido (sin talla)', $produced->count()],
            ['Vínculos a filas de producido', $links->count()],
            ['Filas sin vínculo (huérfanas)', $without_link->count()],
            ['Vínculos sin fila', $without_row->count()],
            ['Trabajo + traslado con más de una fila', $duplicated->count()],
            ['Filas vinculadas a más de un trabajo', $shared->count()],
        ]);

        $this->listDifferences(['Fila sin vínculo', 'Traslado'], $without_link->map(fn ($row) => [$row->id, $row->movement_detail_id])->all(), $limit);
        $this->listDifferences(['Vínculo sin fila', 'Trabajo', 'Fila'], $without_row->map(fn ($link) => [$link->id, $link->productivity_detail_id, $link->model_id])->all(), $limit);

        return $without_link->count() + $without_row->count() + $duplicated->count() + $shared->count();
    }

    /**
     * 5. base_time: lo que `capacity()` llama base_time (el tiempo de la primera capacidad) contra el `time` de la capacidad
     * de cada cantidad de personas. Solo informa: la eficiencia nunca leyó base_time de lo guardado.
     */
    private function baseTime(ProductivityDetailService $service): void
    {
        $this->newLine();
        $this->info('5. base_time contra time en las reglas usadas');

        $with_base_time = ProductivityDetail::whereNotNull('settings->capacity->base_time')->count();
        $this->line("Trabajos con base_time guardado en settings.capacity: {$with_base_time} (la eficiencia lo leería antes que time)");

        $rules = Rule::whereIn('id', ProductivityDetail::query()->distinct()->pluck('rule_id'))->get();
        $rows = [];

        foreach ($rules as $rule) {
            $capacities = $rule->capacities();
            $base = $capacities[0] ?? null;

            if (! $base) {
                $rows[] = [$rule->id, $rule->name, 'sin capacidades', '', ''];

                continue;
            }

            foreach ($capacities as $capacity) {
                $derived = $base['time'] / max(1, $capacity['people']);

                if ($capacity['people'] === $base['people']) {
                    continue;
                }

                if (abs($capacity['time'] - $derived) > 1e-9) {
                    $rows[] = [$rule->id, $rule->name, "{$base['people']} pers. = {$base['time']} {$base['time_unit']}", "{$capacity['people']} pers. = {$capacity['time']} {$capacity['time_unit']}", 'base÷personas = '.round($derived, 4)];
                }
            }

            if ($base['people'] !== 1) {
                $rows[] = [$rule->id, $rule->name, "la primera capacidad es de {$base['people']} personas", '', 'base_time no es el de una persona'];
            }
        }

        $this->line('Reglas usadas por los trabajos: '.$rules->count().' | con base_time y time que no coinciden: '.collect($rows)->pluck(0)->unique()->count());
        $this->listDifferences(['Regla', 'Nombre', 'Base', 'Capacidad', 'Detalle'], $rows, 50);
        $this->line('Con standard la eficiencia usa la capacidad exacta para las personas del trabajo (o la primera si no hay) y nunca base_time: es lo que hace hoy standardMinutes.');
    }

    /**
     * Cómo se calculaba el estándar antes de congelarlo (la copia de la capacidad al iniciar, si no la regla de hoy, y el factor
     * de hoy): es «lo de hoy» contra lo que se compara `settings.standard`.
     */
    private function legacyStandardMinutes(ProductivityDetailService $service, ProductivityDetail $detail, int $people): float
    {
        $rule = $detail->rule;
        $capacity = (array) ($detail->settings->capacity ?? []) ?: ($rule?->capacityFor($people) ?? $rule?->capacities()[0] ?? []);
        $factor = $detail->model && $detail->production_order ? $service->factor($detail->production_order, $detail->model, $detail->settings->multiplier ?? null) : 1.0;
        $time = (float) ($capacity['base_time'] ?? $capacity['time'] ?? 0) * $factor;

        return ($capacity['time_unit'] ?? 'min') === 'seg' ? $time / 60 : $time;
    }

    /**
     * @return array<int, array<int, int>> trabajo => [traslado => unidades]
     */
    private function rowsByDetail(): array
    {
        $by_row = MovementDetailQuantity::produced()->get(['id', 'movement_detail_id', 'quantity'])->keyBy('id');
        $result = [];

        ProductivityDetailModel::where('model_type', MovementDetailQuantity::class)->get(['productivity_detail_id', 'model_id'])->each(function ($link) use ($by_row, &$result) {
            if ($row = $by_row[$link->model_id] ?? null) {
                $result[$link->productivity_detail_id][$row->movement_detail_id] = ($result[$link->productivity_detail_id][$row->movement_detail_id] ?? 0) + (int) $row->quantity;
            }
        });

        return $result;
    }

    private function listDifferences(array $headers, array $rows, int $limit): void
    {
        if (! $rows) {
            return;
        }

        $this->table($headers, array_slice($rows, 0, $limit));

        if (count($rows) > $limit) {
            $this->line('… y '.(count($rows) - $limit).' más');
        }
    }
}
