<?php

namespace App\Console\Commands;

use App\Models\File;
use App\Services\FileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Mueve los archivos que ya existen a la estructura nueva `{tipo}/{id del registro}/{archivo}` (la que FileService usa
 * para los archivos nuevos) y actualiza la columna `path`.
 *
 * Es repetible: lo que ya está en su carpeta se salta. Si varios registros comparten el mismo archivo físico, cada uno
 * recibe su propia copia y el original se borra solo después de copiar y actualizar a TODOS. Siempre se corre primero con
 * --dry-run. La auditoría de `files` se desactiva mientras corre: son cambios técnicos, no del negocio.
 */
class ReorganizeFiles extends Command
{
    protected $signature = 'files:reorganize
        {--dry-run : Solo muestra qué movería, sin mover nada}
        {--disk=public : Disco donde están los archivos}';

    protected $description = 'Mueve los archivos existentes a una carpeta por registro ({tipo}/{id}/archivo)';

    public function handle(FileService $files): int
    {
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk($this->option('disk'));
        $moved = 0;
        $skipped = 0;
        $missing = [];
        $without_model = [];
        $shared = 0;

        File::disableAuditing();

        $groups = File::query()
            ->get(['id', 'model_id', 'path'])
            ->map(fn (File $file) => ['id' => $file->id, 'model_id' => $file->model_id, 'path' => $file->getRawOriginal('path')])
            ->filter(fn (array $file) => $file['path'] !== null && $file['path'] !== '')
            ->groupBy('path');

        foreach ($groups as $path => $group) {
            $parts = explode('/', $path);

            if (count($parts) !== 2) {
                $skipped += $group->count();

                continue;
            }

            if (! $disk->exists($path)) {
                array_push($missing, ...$group->pluck('id')->all());

                continue;
            }

            $group->count() > 1 && $shared++;
            $copied = true;

            foreach ($group as $file) {
                if (empty($file['model_id'])) {
                    $without_model[] = $file['id'];
                    $copied = false;

                    continue;
                }

                $target = $files->record_folder((object) ['id' => $file['model_id']], $parts[0]).'/'.$parts[1];

                if ($dry) {
                    $this->line("{$path} -> {$target}");
                    $moved++;

                    continue;
                }

                if (! $disk->exists($target) && ! $disk->copy($path, $target)) {
                    $copied = false;
                    $this->error("No se pudo copiar {$path} -> {$target}");

                    continue;
                }

                File::query()->whereKey($file['id'])->toBase()->update(['path' => $target]);
                $moved++;
            }

            if (! $dry && $copied) {
                $disk->delete($path);
            }
        }

        File::enableAuditing();

        $this->info(($dry ? 'PRUEBA (no se movió nada). ' : '')."Movidos: {$moved} · Saltados (ya organizados u otra estructura): {$skipped} · Compartidos con copia por registro: {$shared} · Archivo físico no encontrado: ".count($missing).' · Sin registro dueño (model_id vacío, no se tocaron): '.count($without_model));

        if ($without_model) {
            $this->warn('Ids de files sin model_id (se dejaron donde estaban): '.implode(', ', array_slice($without_model, 0, 50)).(count($without_model) > 50 ? ' …' : ''));
        }

        if ($missing) {
            $this->warn('Ids de files sin archivo físico: '.implode(', ', array_slice($missing, 0, 50)).(count($missing) > 50 ? ' …' : ''));
        }

        return self::SUCCESS;
    }
}
