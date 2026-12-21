<?php

namespace App\Console\Commands;

use App\Models\Role;
use Illuminate\Console\Command;
use OwenIt\Auditing\Models\Audit;

class SyncRolePermissionAudits extends Command
{
    protected $signature = 'audits:sync-role-permissions {--apply : Escribe las entradas; sin esta opción solo muestra las diferencias}';

    protected $description = 'Anota en el historial de cada rol los permisos que se asignaron o quitaron fuera de la aplicación (scripts SQL), comparando sus permisos actuales con el último registro';

    public function handle(): int
    {
        $differences = 0;

        foreach (Role::orderBy('id')->get() as $role) {
            $current = $role->permissions()->orderBy('permissions.id')->get(['permissions.name', 'permissions.title', 'permissions.description'])->makeHidden('pivot');

            $last = Audit::where('auditable_type', Role::class)
                ->where('auditable_id', $role->id)
                ->where('tags', 'permission')
                ->latest('id')
                ->first();

            $before = collect($last?->new_values['permissions'] ?? []);

            $added = $current->pluck('name')->diff($before->pluck('name'));
            $removed = $before->pluck('name')->diff($current->pluck('name'));

            if ($added->isEmpty() && $removed->isEmpty()) {
                continue;
            }

            $differences++;
            $this->line("{$role->name}: +{$added->count()} −{$removed->count()} (antes {$before->count()}, ahora {$current->count()})");

            if (! $this->option('apply')) {
                continue;
            }

            Audit::create([
                'user_type' => null,
                'user_id' => null,
                'auditable_type' => Role::class,
                'auditable_id' => $role->id,
                'event' => $added->isNotEmpty() ? 'attach' : 'detach',
                'tags' => 'permission',
                'old_values' => ['permissions' => $before->values()],
                'new_values' => ['permissions' => $current],
                'ip_address' => null,
                'url' => 'artisan audits:sync-role-permissions',
                'user_agent' => null,
                'origin' => 'system',
            ]);
        }

        $this->info($differences === 0
            ? 'Todos los roles tienen su historial al día.'
            : ($this->option('apply') ? "Se anotaron {$differences} roles." : "{$differences} roles con diferencias. Usa --apply para anotarlas."));

        return self::SUCCESS;
    }
}
