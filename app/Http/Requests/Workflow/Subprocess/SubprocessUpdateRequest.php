<?php

namespace App\Http\Requests\Workflow\Subprocess;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\WashTone;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Traits\ValidatesProductionOrderScope;
use App\Traits\ValidatesWorkflowChain;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class SubprocessUpdateRequest extends FormRequest
{
    use ValidatesProductionOrderScope, ValidatesWorkflowChain;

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
        return ['workflow.processes.subprocesses.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Subprocess::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Subprocess::ITEM_ID],
            'description' => ['sometimes', 'required', 'string', 'max:255', 'uppercase', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Subprocess::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.operations' => ['required_with:settings', 'boolean'],
            // Cómo trabajan sus operaciones: se pide si tiene operaciones y pertenece a la orden de producción (withValidator)
            'settings.operation_flow' => ['nullable', 'in:'.implode(',', Process::FLOWS)],
            'after_subprocesses' => ['sometimes', 'nullable', 'array'],
            'after_subprocesses.*' => ['numeric', 'distinct', 'exists:subitems,id,item_id,'.Subprocess::ITEM_ID.',deleted_at,NULL'],
            'settings.in_technical_sheet' => ['required_with:settings', 'boolean'],
            'settings.in_production_order' => ['required_with:settings', 'boolean'],
            // Color con el que se reconoce en tablas y botones (#RRGGBB); no se repite entre procesos, subprocesos ni operaciones
            'settings.color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            // Cómo se mide en productividad; si no se envía, se hereda la del subproceso o la del proceso
            'settings.productivity_measurement' => ['nullable', 'in:lots,units'],
            // Por qué se multiplica el tiempo de la regla: nada, botones de la ficha o una cantidad que se digita al
            // programar (con su nombre); sin elegir, el de su subproceso
            'settings.time_multiplier' => ['nullable', 'in:none,buttons,manual'],
            // Por unidades: con un +1 por prenda o digitando el total al finalizar (SANDBLAST); sin elegir, el del subproceso
            'settings.units_entry' => ['nullable', 'in:plus,finish'],
            // Unidades al programar: reparto automático del lote o las digita quien programa (tandas); sin elegir, la del
            // subproceso
            'settings.schedule_units' => ['nullable', 'in:auto,typed'],
            // Una persona puede hacer varias de sus operaciones a la vez (bisturí y motor del mismo lote)
            // Solo si el lote hace alguno de sus subprocesos anteriores (CENTRIFUGADO 2 solo si hizo LAVADO 2)
            'settings.only_after_previous' => ['nullable', 'boolean'],
            // Condición de cada siguiente: solo con estos tonos de lavado de la ficha (PLANCHA → SEDA solo en NEGRO) o, con
            // except, con todos menos estos (SECADO 2 → SEDA menos NEGRO); con returns, el lote regresa a ese paso y vuelve
            // a pasar por él (LAVADO ADICIONAL ↩ CENTRIFUGADO 1)
            'settings.next_conditions' => ['nullable', 'array'],
            'settings.next_conditions.*.wash_tone_ids' => ['nullable', 'array'],
            'settings.next_conditions.*.except' => ['nullable', 'boolean'],
            'settings.next_conditions.*.returns' => ['nullable', 'boolean'],
            'settings.next_conditions.*.wash_tone_ids.*' => ['integer', 'distinct', 'exists:subitems,id,item_id,'.WashTone::ITEM_ID.',deleted_at,NULL'],
            'settings.time_multiplier_label' => ['nullable', 'required_if:settings.time_multiplier,manual', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'settings.color.regex' => 'Debe ser un color en formato #RRGGBB.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $fields = ['name', 'description', 'settings', 'after_subprocesses'];

            if (! $this->hasAny($fields)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            // El color no se repite nunca entre procesos, subprocesos y operaciones
            if ($this->has('settings') && ($color = $this->input('settings.color'))) {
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

            $subprocess = Subprocess::find($this->route('id'));
            $stored_next = $subprocess ? $subprocess->after_subprocesses()->pluck('subitems.id')->map(fn ($id) => (int) $id)->all() : [];
            $stored_conditions = (array) (json_decode(json_encode($subprocess?->settings->next_conditions ?? []), true) ?: []);
            $settings_sent = $this->has('settings');
            $list_sent = $this->has('after_subprocesses');

            // Lo que quedaría: los siguientes y las condiciones enviados o, si no llegan, los guardados
            $next = collect($list_sent ? ($this->input('after_subprocesses') ?? []) : $stored_next)->map(fn ($id) => (int) $id);
            $conditions = $settings_sent ? (array) $this->input('settings.next_conditions', []) : $stored_conditions;

            // La productividad y la secuencia solo se configuran si el subproceso pertenece a la orden de producción, con lo
            // que quedaría guardado
            $settings = $settings_sent ? (array) $this->input('settings', []) : [];
            $in_production_order = (bool) ($settings_sent ? ($settings['in_production_order'] ?? false) : ($subprocess?->settings->in_production_order ?? false));

            $this->validateProductionOrderScope($validator, $in_production_order, [
                'settings.productivity_measurement' => $settings['productivity_measurement'] ?? null,
                'settings.units_entry' => $settings['units_entry'] ?? null,
                'settings.schedule_units' => $settings['schedule_units'] ?? null,
                'settings.time_multiplier' => $settings['time_multiplier'] ?? null,
                'settings.time_multiplier_label' => $settings['time_multiplier_label'] ?? null,
                'settings.operation_flow' => $settings['operation_flow'] ?? null,
                'settings.only_after_previous' => $settings['only_after_previous'] ?? null,
                'settings.next_conditions' => $conditions,
                'after_subprocesses' => $next->all(),
            ], 'El subproceso');

            if ($settings_sent && $in_production_order && ($settings['operations'] ?? false) && empty($settings['operation_flow'])) {
                $validator->errors()->add('settings.operation_flow', 'El campo Flujo de operaciones es obligatorio.');
            }

            // Las condiciones solo pueden ser de subprocesos que están en los siguientes, y tienen tonos o son un regreso
            if ($settings_sent || $list_sent) {
                foreach ($conditions as $id => $condition) {
                    if (! $next->contains((int) $id)) {
                        $validator->errors()->add(
                            'settings.next_conditions',
                            $settings_sent
                                ? 'Hay una condición para un subproceso que no está en los siguientes.'
                                : 'Hay una condición guardada para un subproceso que ya no está en los siguientes: envía también la configuración.'
                        );
                    } elseif ($settings_sent && empty($condition['wash_tone_ids']) && empty($condition['returns'])) {
                        $validator->errors()->add('settings.next_conditions', 'Cada condición debe tener tonos o ser un regreso.');
                    }
                }
            }

            // La cadena se revisa si cambian los siguientes o las condiciones, con lo que quedaría
            $normalize = fn (array $items) => json_encode(collect($items)->map(fn ($item) => is_array($item) ? $item : (array) $item)->sortKeys()->all());
            $conditions_changed = $settings_sent && $normalize($conditions) !== $normalize($stored_conditions);

            if ($validator->errors()->isEmpty() && ($list_sent || $conditions_changed)) {
                $this->validateChain($validator, $subprocess?->process()->first(), 'subprocess_flow', 'subprocesses', 'after_subprocesses', $this->integer('id'), $conditions, $next->all());
            }

            if ($validator->errors()->isNotEmpty() || ! $subprocess) {
                return;
            }

            // No se puede quitar la marca de operaciones mientras tenga operaciones activas: quedarían sin cómo gestionarse
            if ($settings_sent
                && ($subprocess->settings->operations ?? false)
                && ! $this->input('settings.operations')
                && ($active = $subprocess->operations()->count())) {
                $validator->errors()->add(
                    'settings.operations',
                    $active === 1
                        ? 'Este subproceso tiene 1 operación activa. Desactívala primero.'
                        : "Este subproceso tiene {$active} operaciones activas. Desactívalas primero."
                );

                return;
            }

            $sent = $this->only($fields);

            if (array_key_exists('after_subprocesses', $sent)) {
                $sent['after_subprocesses'] = $sent['after_subprocesses'] ?? [];
            }

            if (app(PartialUpdateService::class)->unchanged($subprocess, $sent, ['after_subprocesses' => $stored_next])) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'subprocess_id' => 'Identificador del subproceso',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.operations' => 'Operaciones',
            'settings.operation_flow' => 'Flujo de operaciones',
            'after_subprocesses' => 'Subprocesos siguientes',
            'settings.in_technical_sheet' => 'Aplica a Ficha Técnica',
            'settings.in_production_order' => 'Aplica a Orden de Producción',
            'settings.color' => 'Color asociado',
            'settings.productivity_measurement' => 'Medición de productividad',
            'settings.time_multiplier' => 'Multiplicar el tiempo por',
            'settings.units_entry' => 'Cómo registra las unidades',
            'settings.time_multiplier_label' => 'Nombre de la cantidad',
            'settings.schedule_units' => 'Unidades al programar',
            'settings.only_after_previous' => 'Solo si hace el subproceso anterior',
            'settings.next_conditions' => 'Condiciones de los siguientes',
            'settings.next_conditions.*.wash_tone_ids' => 'Tonos',
            'settings.next_conditions.*.except' => 'Todos los tonos menos estos',
            'settings.next_conditions.*.returns' => 'Regresa',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
