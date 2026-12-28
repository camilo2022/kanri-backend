<?php

namespace App\Http\Requests\Productivity;

use App\Models\Process;
use App\Models\Productivity;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use App\Services\ProductivityDetailService;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Editar un turno, enviando solo lo que cambia. Valida lo mismo que crearlo (horario, meta por hora y que no se cruce
 * con otro turno del proceso, sin contar este), pero cada revisión solo corre si el campo que la origina llega; lo que
 * no llega se toma del turno guardado. Según su estado:
 * - Por iniciar: se puede cambiar todo.
 * - En curso: solo la hora de fin (fecha, inicio y meta que lleguen se descartan), que no puede quedar antes de la hora actual.
 * - Terminado o desactivado: no se puede editar.
 * El proceso del turno no cambia.
 */
class ProductivityUpdateRequest extends FormRequest
{
    private ?Productivity $stored_shift = null;

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['productivity.update'];
    }

    private function shift(): ?Productivity
    {
        return $this->stored_shift ??= Productivity::find($this->route('id'));
    }

    /**
     * Campos que se pueden cambiar según el estado del turno.
     *
     * @return array<int, string>
     */
    private function editable(): array
    {
        return $this->shift()?->status === Productivity::IN_PROGRESS ? ['end_time'] : ['date', 'start_time', 'end_time', 'settings'];
    }

    public function rules(): array
    {
        // La hora de fin se compara con la de inicio que quedaría: la enviada o, si no llega, la guardada
        $start_time = $this->has('start_time') ? $this->input('start_time') : substr((string) $this->shift()?->start_time, 0, 5);

        return [
            'model_type' => ['required', 'string', 'in:'.Process::class],
            'model_id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
            'date' => ['sometimes', 'required', 'date'],
            'start_time' => ['sometimes', 'required', 'date_format:H:i'],
            'end_time' => array_values(array_filter(['sometimes', 'required', 'date_format:H:i', $start_time ? 'after:'.$start_time : null])),
            'settings' => ['sometimes', 'required', 'array'],
            'settings.goal_hour' => ['nullable', 'numeric', 'min:1'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $shift = $this->shift();

            if (! $shift) {
                $validator->errors()->add('id', 'El turno no existe o está desactivado.');

                return;
            }

            $access = app(ProcessAccessService::class);
            $access->check($validator, $this->user(), $access->processesOfShift($shift), 'id');

            if ($validator->errors()->has('id')) {
                return;
            }

            if ($shift->status === Productivity::FINISHED) {
                $validator->errors()->add('id', 'El turno ya terminó; no se puede editar.');

                return;
            }

            $editable = $this->editable();

            if (! $this->hasAny($editable)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (app(PartialUpdateService::class)->unchanged($shift, $this->only($editable))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            $time_changes = $this->hasAny(['date', 'start_time', 'end_time']);
            $date = $this->has('date') ? $this->date('date') : $shift->date;
            $start_time = $this->has('start_time') ? $this->input('start_time') : substr((string) $shift->start_time, 0, 5);
            $end_time = $this->has('end_time') ? $this->input('end_time') : substr((string) $shift->end_time, 0, 5);

            // En curso: lo primero es que la hora de fin no quede en el pasado
            if ($shift->status === Productivity::IN_PROGRESS
                && $this->has('end_time')
                && ! $validator->errors()->has('end_time')
                && $end_time <= now()->format('H:i')
            ) {
                $validator->errors()->add('end_time', 'El turno está en curso: la hora de fin debe ser posterior a la hora actual.');
            }

            if ($this->has('date') && ! $validator->errors()->has('date') && $date->lt(today())) {
                $validator->errors()->add('date', 'No se pueden mover turnos a fechas anteriores a hoy.');
            }

            if (($this->has('date') || $this->has('end_time'))
                && ! $validator->errors()->has('date') && ! $validator->errors()->has('end_time')
                && $date->isToday() && $end_time <= now()->format('H:i')) {
                $validator->errors()->add('end_time', 'La hora de fin ya pasó: elige una hora posterior a la actual.');
            }

            // Si solo cambia el inicio, la hora de fin guardada tiene que seguir siendo posterior
            if ($this->has('start_time') && ! $this->has('end_time') && ! $validator->errors()->has('start_time') && $end_time <= $start_time) {
                $validator->errors()->add('end_time', 'La hora de fin guardada debe ser posterior a la de inicio: envía también la hora de fin.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($time_changes) {
                $this->validateSchedule($validator, $shift, $date, $start_time, $end_time);
            }

            if ($this->has('settings') && ! $this->filled('settings.goal_hour') && (Process::find($shift->model_id)?->settings->productivity_measurement ?? null) === 'lots') {
                $validator->errors()->add('settings.goal_hour', 'Es obligatorio cuando el proceso se mide por lotes.');
            }
        });
    }

    /**
     * Cruces con otros turnos y con las filas programadas, con la fecha y las horas que quedarían.
     */
    private function validateSchedule($validator, Productivity $shift, $date, string $start_time, string $end_time): void
    {
        if (Productivity::where('model_type', $shift->model_type)
            ->where('model_id', $shift->model_id)
            ->whereDate('date', $date)
            ->where('start_time', '<', $end_time)
            ->where('end_time', '>', $start_time)
            ->where('id', '!=', $shift->id)
            ->exists()
        ) {
            $validator->errors()->add('start_time', 'Ya existe un turno para este elemento que se cruza con este horario.');
        }

        // Las filas programadas se corren lo mismo que el inicio del turno: tienen que seguir dentro del turno y con su gente libre
        $delta = (int) round($shift->startsAt()->diffInSeconds(Carbon::parse($date->format('Y-m-d').' '.$start_time), false));
        $shift_end = Carbon::parse($date->format('Y-m-d').' '.$end_time);
        $service = app(ProductivityDetailService::class);
        $outside = 0;
        $busy_message = null;

        foreach ($shift->productivity_details()->scheduled()->with('employees')->get() as $row) {
            if (! isset($row->settings->scheduled->start)) {
                continue;
            }

            $start = Carbon::parse($row->settings->scheduled->start)->addSeconds($delta);
            $end = isset($row->settings->scheduled->end) ? Carbon::parse($row->settings->scheduled->end)->addSeconds($delta) : $start->copy()->addMinute();

            if ($end->gt($shift_end)) {
                $outside++;

                continue;
            }

            $others = $service->overlappingRows($start, $end)
                ->reject(fn ($other) => $other->productivity_id === $shift->id && ! isset($other->settings->scanned_at));

            foreach ($row->employees as $employee) {
                $other = $others->first(fn ($other) => $other->employees->contains('id', $employee->id));

                if ($other && ! $busy_message) {
                    $busy_message = $service->busyMessage($other, $shift, $employee->id);
                }
            }
        }

        if ($outside) {
            $validator->errors()->add('end_time', 'Con ese horario '.($outside === 1 ? 'una fila programada queda' : "{$outside} filas programadas quedan").' fuera del turno: reprograma antes de cambiar las horas.');
        }

        if ($busy_message) {
            $validator->errors()->add('start_time', $busy_message);
        }
    }

    public function messages(): array
    {
        return [
            'end_time.after' => 'La hora de fin debe ser posterior a la hora de inicio.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Turno.',
            'model_type' => 'Tipo de elemento.',
            'model_id' => 'Identificador del elemento.',
            'date' => 'Fecha del turno.',
            'goal' => 'Meta por hora.',
            'start_time' => 'Hora de inicio.',
            'end_time' => 'Hora de fin.',
        ];
    }

    protected function passedValidation(): void
    {
        if (! $this->has('settings')) {
            return;
        }

        $stored = json_decode(json_encode($this->shift()?->settings), true) ?? [];
        $settings = array_intersect_key((array) $this->input('settings'), ['goal_hour' => true]);

        // El descanso ya no se captura, pero el de un turno migrado se conserva: sus tiempos dependen de él
        if (isset($stored['break'])) {
            $settings['break'] = $stored['break'];
        }

        $this->merge(['settings' => $settings]);
    }

    protected function prepareForValidation()
    {
        // El proceso no cambia (de un turno desactivado también se toma, para que solo se vea el error del turno)
        $stored = $this->shift() ?? Productivity::onlyTrashed()->find($this->route('id'));

        if (! $stored) {
            return;
        }

        $this->merge([
            'model_type' => $stored->model_type,
            'model_id' => $stored->model_id,
        ]);

        // En curso solo cambia la hora de fin: lo demás que llegue se descarta
        if ($this->shift()?->status === Productivity::IN_PROGRESS) {
            $this->replace($this->except(['date', 'start_time', 'settings']));
        }
    }
}
