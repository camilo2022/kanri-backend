<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Models\Audit;

class SyncRestoredAudits extends Command
{
    protected $signature = 'audits:sync-restored {--apply : Escribe las entradas; sin esta opción solo muestra los casos}';

    protected $description = 'Anota en el historial la reactivación de los registros que figuran como desactivados pero hoy están activos (reactivados fuera de la aplicación, por scripts SQL)';

    public function handle(): int
    {
        $cases = 0;

        foreach (Audit::where('event', 'deleted')->orderBy('id')->get() as $deleted) {
            $class = $deleted->auditable_type;

            if (! class_exists($class) || ! in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                continue;
            }

            $record = $class::withTrashed()->find($deleted->auditable_id);

            if (! $record || $record->deleted_at !== null) {
                continue;
            }

            $later = Audit::where('auditable_type', $class)
                ->where('auditable_id', $deleted->auditable_id)
                ->where('id', '>', $deleted->id)
                ->whereIn('event', ['restored', 'deleted'])
                ->exists();

            if ($later) {
                continue;
            }

            $cases++;
            $this->line("#{$deleted->id} {$class} #{$deleted->auditable_id}: desactivado el {$deleted->created_at} y hoy activo");

            if (! $this->option('apply')) {
                continue;
            }

            Audit::create([
                'user_type' => null,
                'user_id' => null,
                'auditable_type' => $class,
                'auditable_id' => $deleted->auditable_id,
                'event' => 'restored',
                'old_values' => [],
                'new_values' => $deleted->old_values,
                'url' => 'artisan audits:sync-restored',
                'origin' => 'system',
            ]);
        }

        $this->info($cases === 0
            ? 'Todos los registros activos tienen su historial al día.'
            : ($this->option('apply') ? "Se anotaron {$cases} reactivaciones." : "{$cases} casos. Usa --apply para anotarlos."));

        return self::SUCCESS;
    }
}
