<?php

namespace App\Console\Commands;

use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Illuminate\Console\Command;

class MigrateProductivityProduced extends Command
{
    protected $signature = 'productivity:migrate-produced
        {--dry-run : Solo cuenta lo que se crearía o se corregiría, sin escribir nada}
        {--force : Escribe de verdad (sin --dry-run no hace nada)}
        {--ignore-stage5-guard : Escribe aunque haya trabajos con filas de producido y sin settings.produced (la etapa 5 ya pasó: pisaría clics nuevos con el JSON viejo)}';

    protected $description = 'Pasa lo producido de productivity_details.settings.produced a filas sin talla de movement_detail_quantities, vinculadas al trabajo. Sincroniza: la fila queda igual al JSON, así que se puede repetir sin duplicar';

    public function handle(ProductivityDetailService $service): int
    {
        $dry_run = (bool) $this->option('dry-run');

        if (! $dry_run && ! $this->option('force')) {
            $this->error('Indica --dry-run para ver el reporte o --force para escribir.');

            return self::FAILURE;
        }

        $this->line('Base: '.config('database.connections.'.config('database.default').'.database').($dry_run ? ' (simulación, no se escribe nada)' : ''));

        // Si hay trabajos con filas y sin JSON, la etapa 5 ya corrió: el +1 ya no escribe settings.produced y este comando, que sincroniza
        // las filas con el JSON, pisaría los clics nuevos con lo que quedó en los trabajos que aún lo tienen
        $after_stage5 = ProductivityDetail::whereNull('settings->produced')->whereHas('produced_quantities')->count();

        if ($after_stage5) {
            $message = "Hay {$after_stage5} trabajos con filas de producido y sin settings.produced: la etapa 5 ya pasó en esta base.";

            if (! $dry_run && ! $this->option('ignore-stage5-guard')) {
                $this->error($message.' No se escribe nada. Si de verdad hace falta, vuelve a correrlo con --ignore-stage5-guard.');

                return self::FAILURE;
            }

            $this->warn($message);
        }

        $totals = ['details' => 0, 'pairs' => 0, 'create' => 0, 'update' => 0, 'equal' => 0, 'skipped' => 0];
        $anomalies = [];

        ProductivityDetail::whereNotNull('settings->produced')->orderBy('id')->chunkById(200, function ($details) use ($service, $dry_run, &$totals, &$anomalies) {
            foreach ($details as $detail) {
                $produced = (array) ($detail->settings->produced ?? []);

                if (! $produced) {
                    continue;
                }

                $totals['details']++;
                $existing = MovementDetail::whereIn('id', array_keys($produced))->pluck('id')->flip();

                foreach ($produced as $movement_detail_id => $units) {
                    $totals['pairs']++;
                    $movement_detail_id = (int) $movement_detail_id;
                    $units = (int) $units;

                    if ($units < 0 || ! $existing->has($movement_detail_id)) {
                        $totals['skipped']++;
                        $anomalies[] = [$detail->id, $movement_detail_id, $units, $units < 0 ? 'unidades negativas' : 'el traslado recibido no existe'];

                        continue;
                    }

                    $row = $detail->produced_quantities()->where('movement_detail_quantities.movement_detail_id', $movement_detail_id)->first();

                    if (! $row) {
                        $totals['create']++;

                        if (! $dry_run) {
                            $service->producedRow($detail, $movement_detail_id, $units);
                        }

                        continue;
                    }

                    if ((int) $row->quantity === $units) {
                        $totals['equal']++;

                        continue;
                    }

                    $totals['update']++;

                    if (! $dry_run) {
                        MovementDetailQuantity::produced()->whereKey($row->id)->update(['quantity' => $units]);
                    }
                }
            }
        });

        $this->table(['Concepto', 'Cantidad'], [
            ['Trabajos con producido en el JSON', $totals['details']],
            ['Pares trabajo + traslado', $totals['pairs']],
            [$dry_run ? 'Filas que se crearían' : 'Filas creadas', $totals['create']],
            [$dry_run ? 'Filas que se corregirían' : 'Filas corregidas', $totals['update']],
            ['Filas que ya estaban iguales', $totals['equal']],
            ['Pares omitidos (anomalías)', $totals['skipped']],
        ]);

        if ($anomalies) {
            $this->warn('Pares omitidos:');
            $this->table(['Trabajo', 'Traslado', 'Unidades', 'Motivo'], array_slice($anomalies, 0, 50));
        }

        return self::SUCCESS;
    }
}
