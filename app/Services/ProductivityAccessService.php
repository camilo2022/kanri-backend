<?php

namespace App\Services;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\Subprocess;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Qué procesos puede usar una persona en productividad. Es la misma regla de Movimientos: solo los procesos que tiene asignados
 * (`User::processes()`); un subproceso o una operación se rige por el proceso al que pertenece. No hay atajo para nadie (tampoco el
 * superadmin: a él se le asignan los procesos como a los demás), y quien no tiene procesos no ve ni hace nada. Los FormRequest de
 * productividad la usan en `withValidator`; el mensaje es el mismo en todos para que la pantalla y Blessi lo muestren igual.
 */
class ProductivityAccessService
{
    public const MESSAGE = 'No tienes asignado el proceso de este turno.';

    /**
     * Ids de los procesos asignados a la persona.
     *
     * @return Collection<int, int>
     */
    public function assigned(User $user): Collection
    {
        return $user->processes()->pluck('subitems.id')->map(fn ($id) => (int) $id);
    }

    /**
     * ¿La persona tiene asignado alguno de estos procesos? Sin procesos asignados (o sin procesos que revisar) es que no.
     *
     * @param  array<int, int|null>  $process_ids
     */
    public function allows(User $user, array $process_ids): bool
    {
        $process_ids = array_values(array_filter(array_map('intval', $process_ids)));

        return $process_ids !== [] && $this->assigned($user)->intersect($process_ids)->isNotEmpty();
    }

    /**
     * Los procesos a los que pertenece un puesto: él mismo si es un proceso; los de su subproceso si es una operación o un subproceso.
     *
     * @return array<int, int>
     */
    public function processesOf(string $model_type, int $model_id): array
    {
        return match ($model_type) {
            Process::class => [$model_id],
            Subprocess::class => $this->ofSubprocesses([$model_id]),
            Operation::class => $this->ofSubprocesses(Operation::query()->find($model_id)?->subprocess()->pluck('subitems.id')->all() ?? []),
            default => [],
        };
    }

    /**
     * Los procesos de un turno (siempre es de un proceso) incluido un turno desactivado.
     *
     * @return array<int, int>
     */
    public function processesOfShift(?Productivity $shift): array
    {
        return $shift ? $this->processesOf($shift->model_type, (int) $shift->model_id) : [];
    }

    /**
     * Los procesos del turno de un trabajo.
     *
     * @return array<int, int>
     */
    public function processesOfWork(?ProductivityDetail $work): array
    {
        return $work ? $this->processesOfShift(Productivity::withTrashed()->find($work->productivity_id)) : [];
    }

    /**
     * Revisa que la persona tenga asignado el proceso del turno (o del trabajo); si no, agrega el error al campo.
     *
     * @param  array<int, int>  $process_ids
     */
    public function check($validator, User $user, array $process_ids, string $field, string $message = self::MESSAGE): void
    {
        if (! $this->allows($user, $process_ids)) {
            $validator->errors()->add($field, $message);
        }
    }

    /**
     * @param  array<int, int>  $subprocess_ids
     * @return array<int, int>
     */
    private function ofSubprocesses(array $subprocess_ids): array
    {
        return Subprocess::query()->whereKey($subprocess_ids)->get()
            ->flatMap(fn (Subprocess $subprocess) => $subprocess->process()->pluck('subitems.id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
