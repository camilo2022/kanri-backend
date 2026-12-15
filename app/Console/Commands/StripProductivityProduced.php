<?php

namespace App\Console\Commands;

use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Expression;

class StripProductivityProduced extends Command
{
    protected $signature = 'productivity:strip-produced
        {--dry-run : Solo reporta qué trabajos perderían settings.produced, sin escribir nada}
        {--force : Quita de verdad settings.produced (sin --dry-run no hace nada)}';

    protected $description = 'Quita settings.produced de los trabajos cuyas filas de producido ya son iguales a ese JSON. Los que difieren no se tocan y se reportan. No cambia updated_at ni el resto de settings';

    public function handle(ProductivityDetailService $service): int
    {
        $dry_run = (bool) $this->option('dry-run');

        if (! $dry_run && ! $this->option('force')) {
            $this->error('Indica --dry-run para ver el reporte o --force para quitar settings.produced.');

            return self::FAILURE;
        }

        $this->line('Base: '.config('database.connections.'.config('database.default').'.database').($dry_run ? ' (simulación, no se escribe nada)' : ''));

        $totals = ['with' => 0, 'strip' => 0, 'differ' => 0, 'rows_only' => 0];
        $differences = [];

        ProductivityDetail::whereNotNull('settings->produced')->orderBy('id')->chunkById(200, function ($details) use ($service, $dry_run, &$totals, &$differences) {
            foreach ($details as $detail) {
                $totals['with']++;

                $json = collect((array) $detail->settings->produced)->mapWithKeys(fn ($units, $id) => [(int) $id => (int) $units])->sortKeys()->all();
                $rows = $service->producedMapOf($detail);

                if ($json !== $rows) {
                    $totals['differ']++;
                    $differences[] = [$detail->id, json_encode($json), json_encode($rows)];

                    continue;
                }

                $totals['strip']++;

                if (! $dry_run) {
                    ProductivityDetail::whereKey($detail->id)->toBase()->update(['settings' => new Expression("JSON_REMOVE(settings, '$.produced')")]);
                }
            }
        });

        $remaining = ProductivityDetail::whereNotNull('settings->produced')->count();
        $totals['rows_only'] = ProductivityDetail::whereNull('settings->produced')->whereHas('produced_quantities')->count();

        $this->table(['Concepto', 'Cantidad'], [
            ['Trabajos con settings.produced', $totals['with']],
            [$dry_run ? 'Se les quitaría (sus filas son iguales al JSON)' : 'Se les quitó (sus filas eran iguales al JSON)', $totals['strip']],
            ['No se tocan: el JSON y las filas difieren', $totals['differ']],
            ['Trabajos que quedan con settings.produced', $dry_run ? $totals['with'] : $remaining],
            ['Trabajos con filas de producido y sin settings.produced', $totals['rows_only']],
        ]);

        if ($differences) {
            $this->warn('Trabajos donde el JSON y las filas difieren (no se tocan):');
            $this->table(['Trabajo', 'JSON', 'Filas'], array_slice($differences, 0, 50));
        }

        return $differences ? self::FAILURE : self::SUCCESS;
    }
}
