<?php

namespace App\Services;

use App\Models\Operation;
use App\Models\Subprocess;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Illuminate\Support\Collection;

/**
 * Estados de la ficha técnica. Pendiente es una muestra (sus procesos no se mueven y no admite lotes); En revisión es que
 * gerencia admitió la referencia (los procesos avanzan uno por uno); Aprobado es que todos sus procesos están Aprobado.
 * El estado se cambia a mano, siguiendo los pasos permitidos.
 */
class TechnicalSheetStatusService
{
    /** Desde cada estado, a cuáles puede pasar la ficha. */
    private const NEXT = [
        TechnicalSheet::PENDING => [TechnicalSheet::REVIEW, TechnicalSheet::CANCELLED],
        TechnicalSheet::REVIEW => [TechnicalSheet::APPROVED, TechnicalSheet::CANCELLED],
        TechnicalSheet::APPROVED => [TechnicalSheet::REVIEW, TechnicalSheet::CANCELLED],
        TechnicalSheet::CANCELLED => [TechnicalSheet::PENDING],
    ];

    private const LABELS = [
        TechnicalSheet::PENDING => 'Pendiente',
        TechnicalSheet::REVIEW => 'En revisión',
        TechnicalSheet::APPROVED => 'Aprobado',
        TechnicalSheet::CANCELLED => 'Cancelado',
    ];

    /**
     * Error al pasar la ficha de su estado guardado a otro, o null si el paso se permite. Una ficha con lotes (no cancelados)
     * no se cancela: primero se cancelan sus lotes.
     */
    public function transitionError(TechnicalSheet $sheet, mixed $status): ?string
    {
        if (! is_string($status) || $status === $sheet->status || ! isset(self::NEXT[$sheet->status])) {
            return null;
        }

        if (! in_array($status, self::NEXT[$sheet->status], true)) {
            return sprintf(
                'Una ficha %s no puede pasar a %s: solo a %s.',
                self::LABELS[$sheet->status],
                self::LABELS[$status] ?? $status,
                collect(self::NEXT[$sheet->status])->map(fn ($next) => self::LABELS[$next])->implode(' o ')
            );
        }

        if ($status === TechnicalSheet::CANCELLED && app(LotLockService::class)->hasLots($sheet)) {
            return 'No se puede cancelar la ficha: tiene lotes. Cancela primero sus lotes.';
        }

        return null;
    }

    /**
     * Mensaje del candado, o null si la ficha admite cambios. Una ficha Aprobado o Cancelado que sigue en uno de esos dos
     * estados solo cambia de estado: para modificarla primero se devuelve (a En revisión o a Pendiente).
     */
    public function lockedMessage(TechnicalSheet $sheet, mixed $status): ?string
    {
        $locked = [TechnicalSheet::APPROVED => TechnicalSheet::REVIEW, TechnicalSheet::CANCELLED => TechnicalSheet::PENDING];

        if (! isset($locked[$sheet->status]) || ! is_string($status) || ! isset($locked[$status])) {
            return null;
        }

        return sprintf(
            'La ficha está %s: no admite cambios. Pásala primero a %s.',
            self::LABELS[$sheet->status],
            self::LABELS[$locked[$sheet->status]]
        );
    }

    /**
     * Procesos que cambian en una ficha con candado: [índice => true]. Cambia el que no estaba (salvo los automáticos, que
     * se asocian siempre), el que llega con otro estado o reabierto y el que trae otra tipología u otros valores en sus
     * tablas. Con $approved_kept, lo Aprobado que sigue Aprobado no se compara: al guardar se conserva lo que tenía.
     */
    public function lockedDetailChanges(TechnicalSheet $sheet, mixed $details, bool $approved_kept): array
    {
        $stored = TechnicalSheetDetail::with(['typology'])->where('technical_sheet_id', $sheet->id)->get()
            ->keyBy(fn ($detail) => $detail->model_type.':'.$detail->model_id);
        $settings_service = app(TechnicalSheetDetailSettingsService::class);
        $changes = [];

        foreach (is_array($details) ? $details : [] as $index => $detail) {
            if (! is_array($detail) || ! is_string($detail['model_type'] ?? null) || ! is_scalar($detail['model_id'] ?? null)) {
                continue;
            }

            $saved = $stored->get($detail['model_type'].':'.$detail['model_id']);

            if (! $saved) {
                $automatic = in_array($detail['model_type'], [Subprocess::class, Operation::class], true)
                    && ! ($detail['model_type']::find($detail['model_id'])?->settings->in_technical_sheet ?? false);

                if (! $automatic) {
                    $changes[$index] = true;
                }

                continue;
            }

            if (($detail['status'] ?? null) !== $saved->status || filter_var($detail['reopened'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $changes[$index] = true;

                continue;
            }

            if ($approved_kept && $saved->status === TechnicalSheetDetail::APPROVED) {
                continue;
            }

            if ((array_key_exists('typology', $detail) && (int) $detail['typology'] !== (int) $saved->typology->first()?->id)
                || (array_key_exists('settings', $detail) && $settings_service->comparable($detail['settings']) !== $settings_service->comparable($saved->settings))) {
                $changes[$index] = true;
            }
        }

        return $changes;
    }

    /**
     * Error si la ficha queda Aprobado sin que todos sus procesos lo estén. $statuses son los estados de sus procesos
     * (los que llegan y los que ya tenía).
     */
    public function approvedError(Collection $statuses): ?string
    {
        return $statuses->contains(fn ($status) => $status !== TechnicalSheetDetail::APPROVED)
            ? 'La ficha solo puede quedar Aprobado si todos sus procesos están Aprobado.'
            : null;
    }

    /**
     * Procesos que cambian de estado con la ficha Pendiente (una muestra): [id del proceso, subproceso u operación =>
     * mensaje], la misma clave de los demás errores por proceso, que es la que la pantalla marca. Uno nuevo entra
     * Pendiente y uno guardado conserva su estado. $stored es [tipo:id => estado] de lo guardado.
     */
    public function pendingErrors(Collection $stored, mixed $details): array
    {
        $errors = [];

        foreach (is_array($details) ? $details : [] as $index => $detail) {
            $expected = $stored->get(($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''), TechnicalSheetDetail::PENDING);

            if (($detail['status'] ?? null) !== $expected) {
                $errors[$detail['model_id'] ?? $index] = 'El proceso no puede cambiar de estado mientras la ficha esté Pendiente.';
            }
        }

        return $errors;
    }
}
