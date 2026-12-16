<?php

namespace App\Console\Commands;

use App\Models\ProductivityDetail;
use App\Services\ProductivityStandardService;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Expression;

class MigrateProductivityStandard extends Command
{
    protected $signature = 'productivity:migrate-standard
        {--dry-run : Solo cuenta y reporta, sin escribir nada}
        {--force : Escribe de verdad (sin --dry-run no hace nada)}';

    protected $description = 'Llena settings.standard en los trabajos que no lo tienen, con las capacidades de la regla a la fecha del trabajo (por su auditoría) o las actuales marcadas como reconstructed. Se puede repetir: no toca los que ya lo tienen';

    public function handle(ProductivityStandardService $standards): int
    {
        $dry_run = (bool) $this->option('dry-run');

        if (! $dry_run && ! $this->option('force')) {
            $this->error('Indica --dry-run para ver el reporte o --force para escribir.');

            return self::FAILURE;
        }

        $this->line('Base: '.config('database.connections.'.config('database.default').'.database').($dry_run ? ' (simulación, no se escribe nada)' : ''));

        $totals = ['seen' => 0, 'already' => 0, 'written' => 0, 'exact' => 0, 'reconstructed' => 0, 'failed' => 0];
        $reasons = [];
        $failed = [];

        ProductivityDetail::with(['rule', 'model', 'production_order'])->orderBy('id')->chunkById(200, function ($details) use ($standards, $dry_run, &$totals, &$reasons, &$failed) {
            foreach ($details as $detail) {
                $totals['seen']++;

                if (isset($detail->settings->standard)) {
                    $totals['already']++;

                    continue;
                }

                $built = $standards->build($detail);

                if (isset($built['error'])) {
                    $totals['failed']++;
                    $failed[] = [$detail->id, $built['error']];

                    continue;
                }

                $built['reconstructed'] ? $totals['reconstructed']++ : $totals['exact']++;
                foreach ($built['reasons'] as $reason) {
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                }

                if (! $dry_run) {
                    $literal = $detail->getConnection()->getPdo()->quote(json_encode($built['standard']));
                    ProductivityDetail::whereKey($detail->id)->toBase()->update([
                        'settings' => new Expression("JSON_SET(settings, '$.standard', CAST({$literal} AS JSON))"),
                    ]);
                }

                $totals['written']++;
            }
        });

        $this->table(['Concepto', 'Cantidad'], [
            ['Trabajos revisados', $totals['seen']],
            ['Ya tenían standard (no se tocan)', $totals['already']],
            [$dry_run ? 'standard que se escribiría' : 'standard escrito', $totals['written']],
            ['  con valores exactos (probados con la auditoría de la regla)', $totals['exact']],
            ['  marcados reconstructed', $totals['reconstructed']],
            ['No se pudo armar', $totals['failed']],
        ]);

        if ($reasons) {
            $this->warn('Por qué quedan reconstructed (un trabajo puede tener varios motivos):');
            $this->table(['Motivo', 'Trabajos'], collect($reasons)->map(fn ($count, $reason) => [$reason, $count])->values()->all());
        }

        if ($failed) {
            $this->warn('Trabajos sin standard:');
            $this->table(['Trabajo', 'Motivo'], array_slice($failed, 0, 50));
        }

        return self::SUCCESS;
    }
}
