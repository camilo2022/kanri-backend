<?php

namespace App\Services;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\TechnicalSheetDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class WorkflowDeactivationService
{
    /**
     * Mensaje de por qué no se puede desactivar el proceso, subproceso u operación, o null si se puede: el proceso tiene un
     * turno en curso o por iniciar, o el nivel o alguno de sus hijos tiene trabajo en curso o programación en un turno
     * que no ha terminado.
     */
    public function blocker(Model $node): ?string
    {
        if ($node instanceof Process && $this->unfinishedShifts($node)->exists()) {
            return 'No se puede desactivar: este proceso tiene un turno en curso o por iniciar.';
        }

        if ($node instanceof Process) {
            $following = $node->after_processes()->pluck('name');

            if ($following->isNotEmpty()) {
                return 'No se puede desactivar: este proceso tiene procesos posteriores en la cadena ('.$following->implode(', ').'). Quita primero esos enlaces.';
            }
        }

        $nodes = $this->tree($node);

        if ($node instanceof Process && $this->hasHistory($node, $nodes)) {
            return 'No se puede desactivar: este proceso ya tiene turnos, trabajos o fichas técnicas registradas.';
        }

        $busy = ProductivityDetail::query()
            ->where(function ($query) use ($nodes) {
                foreach ($nodes as $class => $ids) {
                    $query->orWhere(fn ($query) => $query->where('model_type', $class)->whereIn('model_id', $ids));
                }
            })
            ->where(fn ($query) => $query
                ->inProgress()
                ->orWhereIn('productivity_id', $this->unfinishedShifts()->pluck('id')))
            ->exists();

        return $busy ? 'No se puede desactivar: hay trabajo en curso o programación en un turno que no ha terminado.' : null;
    }

    /**
     * Mensaje si guardar el proceso con esas conexiones posteriores y ese valor de «aplica a la orden» cambiaría cuál es
     * el proceso de inicio de la cadena (isFirst), o null si no lo cambia.
     *
     * @param  array<int, mixed>  $after_ids
     */
    public function startChange(Process $process, array $after_ids, bool $in_production_order): ?string
    {
        $after_ids = array_map('intval', array_filter($after_ids, 'is_numeric'));
        $processes = Process::with('before_processes')->get();

        $in_order = $processes->mapWithKeys(fn (Process $item) => [$item->id => (bool) ($item->settings->in_production_order ?? false)])->all();
        $befores = $processes->mapWithKeys(fn (Process $item) => [$item->id => $item->before_processes->pluck('id')->all()])->all();

        $starts = function () use (&$in_order, &$befores) {
            return collect(array_keys($in_order))->filter(fn ($id) => $in_order[$id] && ! $befores[$id])->values()->all();
        };

        $before_starts = $starts();

        foreach ($befores as $id => $ids) {
            $befores[$id] = array_values(array_diff($ids, [$process->id]));
        }

        foreach ($after_ids as $id) {
            if (isset($befores[$id])) {
                $befores[$id][] = $process->id;
            }
        }

        $in_order[$process->id] = $in_production_order;
        $after_starts = $starts();

        if ($before_starts == $after_starts) {
            return null;
        }

        $names = fn (array $ids) => $processes->whereIn('id', $ids)->pluck('name')->implode(', ') ?: 'ninguno';

        return 'No se puede guardar: cambiaría el proceso de inicio de la cadena (hoy: '.$names($before_starts).'; quedaría: '.$names($after_starts).').';
    }

    /**
     * Si el proceso ya tiene turnos, trabajos o fichas técnicas registradas (él, sus subprocesos u operaciones).
     */
    public function hasRecords(Process $process): bool
    {
        return $this->hasHistory($process, $this->tree($process));
    }

    protected function hasHistory(Process $process, array $nodes): bool
    {
        return Productivity::where('model_type', Process::class)->where('model_id', $process->id)->exists()
            || ProductivityDetail::query()->where(function ($query) use ($nodes) {
                foreach ($nodes as $class => $ids) {
                    $query->orWhere(fn ($query) => $query->where('model_type', $class)->whereIn('model_id', $ids));
                }
            })->exists()
            || TechnicalSheetDetail::query()->where(function ($query) use ($nodes) {
                foreach ($nodes as $class => $ids) {
                    $query->orWhere(fn ($query) => $query->where('model_type', $class)->whereIn('model_id', $ids));
                }
            })->exists();
    }

    /**
     * Desactiva el nodo y, en cadena, sus subprocesos y operaciones, y se los retira a los usuarios que los tenían
     * asignados.
     */
    public function deactivate(Model $node): void
    {
        $nodes = $this->tree($node);

        foreach ([Process::class => 'processes', Subprocess::class => 'subprocesses', Operation::class => 'operations'] as $class => $relation) {
            $ids = $nodes[$class] ?? [];

            if (! $ids) {
                continue;
            }

            User::query()
                ->whereHas($relation, fn ($query) => $query->whereIn('subitems.id', $ids))
                ->get()
                ->each(fn (User $user) => $user->auditDetach($relation, $ids));
        }

        foreach ([Operation::class, Subprocess::class, Process::class] as $class) {
            $class::whereIn('id', $nodes[$class] ?? [])->get()->each(fn (Model $model) => $model->delete());
        }
    }

    /**
     * Ids activos del nodo y de sus descendientes, por clase.
     */
    protected function tree(Model $node): array
    {
        $nodes = [Process::class => [], Subprocess::class => [], Operation::class => []];

        if ($node instanceof Process) {
            $nodes[Process::class][] = $node->id;
            $subprocesses = $node->subprocesses()->get();
        } elseif ($node instanceof Subprocess) {
            $subprocesses = collect([$node]);
        } else {
            $nodes[Operation::class][] = $node->id;
            $subprocesses = collect();
        }

        $nodes[Subprocess::class] = $subprocesses->pluck('id')->all();
        $nodes[Operation::class] = [
            ...$nodes[Operation::class],
            ...$subprocesses->flatMap(fn (Subprocess $subprocess) => $subprocess->operations()->pluck('subitems.id'))->all(),
        ];

        return array_filter($nodes);
    }

    /**
     * Turnos que no han terminado (en curso o por iniciar), de un proceso o de todos.
     */
    protected function unfinishedShifts(?Process $process = null)
    {
        return Productivity::query()
            ->when($process, fn ($query) => $query->where('model_type', Process::class)->where('model_id', $process->id))
            ->whereRaw('TIMESTAMP(`date`, `end_time`) > ?', [now()->format('Y-m-d H:i:s')]);
    }
}
