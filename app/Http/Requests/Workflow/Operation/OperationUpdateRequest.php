<?php

namespace App\Http\Requests\Workflow\Operation;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Traits\ValidatesProductionOrderScope;
use App\Traits\ValidatesWorkflowChain;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class OperationUpdateRequest extends FormRequest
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
        return ['workflow.processes.subprocesses.operations.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Operation::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Operation::ITEM_ID],
            'description' => ['sometimes', 'required', 'string', 'max:255', 'uppercase', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Operation::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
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
            'settings.time_multiplier_label' => ['nullable', 'required_if:settings.time_multiplier,manual', 'string', 'max:40'],
            'after_operations' => ['sometimes', 'nullable', 'array'],
            'after_operations.*' => ['numeric', 'distinct', 'exists:subitems,id,item_id,'.Operation::ITEM_ID.',deleted_at,NULL'],
            // Subproceso en paralelo: operaciones del mismo subproceso que deben estar hechas antes (RELOJERA depende de PARCHE)
            'before_operations' => ['sometimes', 'nullable', 'array'],
            'before_operations.*' => ['numeric', 'distinct', 'exists:subitems,id,item_id,'.Operation::ITEM_ID.',deleted_at,NULL'],
            // Subprocesos siguientes en la cadena del proceso: la operación sale de su subproceso y abre una línea (RESINA →
            // LAVADO RESINA)
            'after_subprocesses' => ['sometimes', 'nullable', 'array'],
            'after_subprocesses.*' => ['numeric', 'distinct', 'exists:subitems,id,item_id,'.Subprocess::ITEM_ID.',deleted_at,NULL'],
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
            $lists = ['after_operations', 'before_operations', 'after_subprocesses'];
            $fields = ['name', 'description', 'settings', ...$lists];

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

            $operation = Operation::find($this->route('id'));
            $subprocess = $operation?->subprocess()->first();

            // La productividad y la secuencia solo se configuran si la operación pertenece a la orden de producción, con lo que
            // quedaría guardado
            $settings = $this->has('settings') ? (array) $this->input('settings', []) : [];
            $in_production_order = (bool) ($this->has('settings') ? ($settings['in_production_order'] ?? false) : ($operation?->settings->in_production_order ?? false));

            $this->validateProductionOrderScope($validator, $in_production_order, [
                'settings.productivity_measurement' => $settings['productivity_measurement'] ?? null,
                'settings.units_entry' => $settings['units_entry'] ?? null,
                'settings.schedule_units' => $settings['schedule_units'] ?? null,
                'settings.time_multiplier' => $settings['time_multiplier'] ?? null,
                'settings.time_multiplier_label' => $settings['time_multiplier_label'] ?? null,
                'after_operations' => $this->has('after_operations') ? $this->input('after_operations') : $operation?->after_operations()->pluck('subitems.id')->all(),
                'before_operations' => $this->has('before_operations') ? $this->input('before_operations') : $operation?->before_operations()->pluck('subitems.id')->all(),
                'after_subprocesses' => $this->has('after_subprocesses') ? $this->input('after_subprocesses') : $operation?->after_subprocesses()->pluck('subitems.id')->all(),
            ], 'La operación');

            // Cada validación de cadena se salta sola si su lista no llega
            if ($validator->errors()->isEmpty()) {
                $this->validateChain($validator, $subprocess, 'operation_flow', 'operations', 'after_operations', $this->integer('id'));
                $this->validateOperationExits($validator, $subprocess);
                $this->validateDependencies($validator, $subprocess, $this->integer('id'));
            }

            if ($validator->errors()->isNotEmpty() || ! $operation) {
                return;
            }

            $sent = $this->only($fields);

            foreach ($lists as $list) {
                if (array_key_exists($list, $sent)) {
                    $sent[$list] = $sent[$list] ?? [];
                }
            }

            $stored = [
                'after_operations' => $operation->after_operations()->pluck('subitems.id')->all(),
                'before_operations' => $operation->before_operations()->pluck('subitems.id')->all(),
                'after_subprocesses' => $operation->after_subprocesses()->pluck('subitems.id')->all(),
            ];

            if (app(PartialUpdateService::class)->unchanged($operation, $sent, $stored)) {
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
            'after_operations' => 'Operaciones siguientes',
            'before_operations' => 'Depende de',
            'after_subprocesses' => 'Subprocesos siguientes',
            'settings.in_technical_sheet' => 'Aplica a Ficha Técnica',
            'settings.in_production_order' => 'Aplica a Orden de Producción',
            'settings.color' => 'Color asociado',
            'settings.productivity_measurement' => 'Medición de productividad',
            'settings.time_multiplier' => 'Multiplicar el tiempo por',
            'settings.units_entry' => 'Cómo registra las unidades',
            'settings.time_multiplier_label' => 'Nombre de la cantidad',
            'settings.schedule_units' => 'Unidades al programar',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
