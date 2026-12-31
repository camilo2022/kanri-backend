<?php

namespace App\Http\Requests\Workflow\Process;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\WorkflowDeactivationService;
use App\Traits\ValidatesProductionOrderScope;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class ProcessUpdateRequest extends FormRequest
{
    use ValidatesProductionOrderScope;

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
        return ['workflow.processes.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Process::ITEM_ID],
            'description' => ['sometimes', 'required', 'string', 'max:255', 'uppercase', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Process::ITEM_ID],
            'after_processes' => ['sometimes', 'nullable', 'array'],
            'after_processes.*' => ['nullable', 'numeric', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.subprocesses' => ['required_with:settings', 'boolean'],
            // Cómo trabajan sus subprocesos: se pide si tiene subprocesos y pertenece a la orden de producción (withValidator)
            'settings.subprocess_flow' => ['nullable', 'in:'.implode(',', Process::FLOWS)],
            'settings.in_technical_sheet' => ['required_with:settings', 'boolean'],
            'settings.in_production_order' => ['required_with:settings', 'boolean'],
            // Color con el que se reconoce en tablas y botones (#RRGGBB); no se repite entre procesos, subprocesos ni operaciones
            'settings.color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.paragraph' => ['sometimes'],
            'settings.productivity_measurement' => ['nullable', 'required_if:settings.in_production_order,true', 'in:lots,units'],
            // Cualquier puesto del proceso trabaja la referencia (Confección: los módulos se reparten el lote); si no, solo
            // los subprocesos y operaciones que marca la ficha
            'settings.any_workstation' => ['nullable', 'boolean'],
            // Se pueden registrar reprocesos entre sus subprocesos y operaciones (Lavandería)
            'settings.reprocesses' => ['nullable', 'boolean'],
            'settings.holding' => ['nullable', 'boolean'],
            'settings.continuous' => ['nullable', 'boolean'],
            'settings.transfer_worked_only' => ['nullable', 'boolean'],
            'settings.change_schedule' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'settings.color.regex' => 'Debe ser un color en formato #RRGGBB.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del proceso',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'after_processes' => 'Procesos Posteriores',
            'settings' => 'Configuraciones',
            'settings.subprocesses' => 'Subprocesos',
            'settings.subprocess_flow' => 'Flujo de subprocesos',
            'settings.in_technical_sheet' => 'Aplica a Ficha Técnica',
            'settings.in_production_order' => 'Aplica a Orden de Producción',
            'settings.color' => 'Color asociado',
            'settings.paragraph' => 'Lugar de producción',
            'settings.productivity_measurement' => 'Medición de la productividad',
            'settings.any_workstation' => 'Cualquier puesto trabaja la referencia',
            'settings.reprocesses' => 'Permite reprocesos',
            'settings.holding' => 'Proceso de resguardo',
            'settings.continuous' => 'Proceso continuo',
            'settings.transfer_worked_only' => 'Traslados solo de lo trabajado',
            'settings.change_schedule' => 'El puesto puede cambiar lo programado',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $fields = ['name', 'description', 'settings', 'after_processes'];

            if (! $this->hasAny($fields)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $settings_sent = $this->has('settings');

            // El color no se repite nunca entre procesos, subprocesos y operaciones
            if ($settings_sent && ($color = $this->input('settings.color'))) {
                $taken = DB::table('subitems')
                    ->whereIn('item_id', [Process::ITEM_ID, Subprocess::ITEM_ID, Operation::ITEM_ID])
                    ->whereNull('deleted_at')
                    ->where('id', '<>', $this->route('id'))
                    ->whereRaw("UPPER(JSON_UNQUOTE(JSON_EXTRACT(settings, '$.color'))) = ?", [strtoupper($color)])
                    ->value('name');

                if ($taken) {
                    $validator->errors()->add('settings.color', "Ese color ya lo tiene {$taken}: elige otro.");
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $process = Process::findOrFail($this->route('id'));
            $settings = $this->input('settings');

            // Candado: con turnos, trabajos o fichas técnicas, los campos estructurales de `settings` no cambian. Como
            // `settings` es un bloque (los que no llegan cuentan como apagados), basta con que llegue para revisarlos todos
            if ($settings_sent && app(WorkflowDeactivationService::class)->hasRecords($process)) {
                $stored = json_decode(json_encode($process->settings), true) ?? [];
                $flags = ['subprocesses', 'in_production_order', 'any_workstation', 'holding'];
                $texts = ['subprocess_flow', 'paragraph', 'productivity_measurement'];
                $labels = [
                    'subprocesses' => 'los subprocesos',
                    'in_production_order' => 'si aplica a la orden de producción',
                    'any_workstation' => 'el trabajo en cualquier puesto',
                    'holding' => 'el resguardo',
                    'subprocess_flow' => 'el flujo de subprocesos',
                    'paragraph' => 'el lugar de producción',
                    'productivity_measurement' => 'la medición de productividad',
                ];
                $in_order = (bool) ($stored['in_production_order'] ?? false) || (bool) ($settings['in_production_order'] ?? false);
                $has_subprocesses = (bool) ($settings['subprocesses'] ?? false);

                foreach ([...$flags, ...$texts] as $key) {
                    if (in_array($key, ['paragraph', 'productivity_measurement']) && ! $in_order) {
                        continue;
                    }

                    if ($key === 'subprocess_flow' && ! $has_subprocesses) {
                        continue;
                    }

                    $old = in_array($key, $flags) ? (bool) ($stored[$key] ?? false) : ($stored[$key] ?? null);
                    $new = in_array($key, $flags) ? (bool) ($settings[$key] ?? false) : ($settings[$key] ?? null);

                    // Completar un dato que nunca se definió sí se permite (la pantalla lo exige al guardar)
                    $completing = $old === null && in_array($key, ['paragraph', 'productivity_measurement']);

                    if ($old !== $new && ! $completing) {
                        $validator->errors()->add("settings.$key", "No se puede cambiar {$labels[$key]}: el proceso ya tiene turnos, trabajos o fichas técnicas.");
                    }
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
            }

            // Lo de productividad solo se configura si el proceso pertenece a la orden de producción
            if ($settings_sent) {
                $in_production_order = (bool) ($settings['in_production_order'] ?? false);

                $this->validateProductionOrderScope($validator, $in_production_order, [
                    'settings.paragraph' => $settings['paragraph'] ?? null,
                    'settings.productivity_measurement' => $settings['productivity_measurement'] ?? null,
                    'settings.subprocess_flow' => $settings['subprocess_flow'] ?? null,
                    'settings.any_workstation' => $settings['any_workstation'] ?? null,
                    'settings.reprocesses' => $settings['reprocesses'] ?? null,
                    'settings.continuous' => $settings['continuous'] ?? null,
                    'settings.transfer_worked_only' => $settings['transfer_worked_only'] ?? null,
                    'settings.change_schedule' => $settings['change_schedule'] ?? null,
                ], 'El proceso');

                if ($in_production_order && ($settings['subprocesses'] ?? false) && empty($settings['subprocess_flow'])) {
                    $validator->errors()->add('settings.subprocess_flow', 'El campo Flujo de subprocesos es obligatorio.');
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
            }

            // No se puede quitar la marca de subprocesos mientras tenga subprocesos activos: quedarían sin cómo gestionarse
            if ($settings_sent
                && ($process->settings->subprocesses ?? false)
                && ! ($settings['subprocesses'] ?? false)
                && ($active = $process->subprocesses()->count())) {
                $validator->errors()->add(
                    'settings.subprocesses',
                    $active === 1
                        ? 'Este proceso tiene 1 subproceso activo. Desactívalo primero.'
                        : "Este proceso tiene {$active} subprocesos activos. Desactívalos primero."
                );

                return;
            }

            // El proceso de inicio de la cadena: depende de los siguientes y de si aplica a la orden, con lo que quedaría
            if ($settings_sent || $this->has('after_processes')) {
                $stored_after = $process->after_processes()->pluck('subitems.id')->all();
                $after = $this->has('after_processes') ? ($this->input('after_processes') ?? []) : $stored_after;
                $in_production_order = $settings_sent ? (bool) ($settings['in_production_order'] ?? false) : (bool) ($process->settings->in_production_order ?? false);

                if ($start_error = app(WorkflowDeactivationService::class)->startChange($process, is_array($after) ? $after : [], $in_production_order)) {
                    $validator->errors()->add('after_processes', $start_error);

                    return;
                }
            }

            if ($settings_sent && ($settings['in_production_order'] ?? false) && ($settings['paragraph'] ?? null) === 'production_place') {
                $exists = Process::query()->where('item_id', Process::ITEM_ID)
                    ->where('id', '!=', $this->route('id'))
                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.in_production_order')) = 'true'")
                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.paragraph')) = ?", ['production_place'])
                    ->exists();

                if ($exists) {
                    $validator->errors()->add(
                        'settings.paragraph',
                        'Ya existe otro proceso asignado al lugar de producción de la orden de producción.'
                    );

                    return;
                }
            }

            $sent = $this->only($fields);

            if (array_key_exists('after_processes', $sent)) {
                $sent['after_processes'] = $sent['after_processes'] ?? [];
            }

            if (app(PartialUpdateService::class)->unchanged($process, $sent, ['after_processes' => $process->after_processes()->pluck('subitems.id')->all()])) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function passedValidation(): void
    {
        if (! $this->has('settings')) {
            return;
        }

        $this->merge(['settings' => array_intersect_key($this->input('settings'), array_flip([
            'subprocesses', 'subprocess_flow', 'in_technical_sheet', 'in_production_order', 'color', 'paragraph',
            'productivity_measurement', 'any_workstation', 'reprocesses', 'holding', 'continuous', 'transfer_worked_only', 'change_schedule',
        ]))]);
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
