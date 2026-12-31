<?php

namespace App\Http\Requests\Workflow\Process;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Services\PermissionService;
use App\Traits\ValidatesProductionOrderScope;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class ProcessStoreRequest extends FormRequest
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
        return ['workflow.processes.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,NULL,id,item_id,'.Process::ITEM_ID],
            'description' => ['required', 'string', 'max:255', 'uppercase', 'unique:subitems,description,NULL,id,item_id,'.Process::ITEM_ID],
            'after_processes' => ['nullable', 'array'],
            'after_processes.*' => ['nullable', 'numeric', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
            'settings' => ['required', 'array'],
            'settings.subprocesses' => ['required', 'boolean'],
            // Cómo trabajan sus subprocesos: se pide si tiene subprocesos y pertenece a la orden de producción (withValidator)
            'settings.subprocess_flow' => ['nullable', 'in:'.implode(',', Process::FLOWS)],
            'settings.in_technical_sheet' => ['required', 'boolean'],
            'settings.in_production_order' => ['required', 'boolean'],
            'settings.color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.paragraph' => ['sometimes'],
            'settings.productivity_measurement' => ['required_if:settings.in_production_order,true'],
            'settings.any_workstation' => ['nullable', 'boolean'],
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
            // El color no se repite nunca entre procesos, subprocesos y operaciones
            if ($color = $this->input('settings.color')) {
                $taken = DB::table('subitems')
                    ->whereIn('item_id', [Process::ITEM_ID, Subprocess::ITEM_ID, Operation::ITEM_ID])
                    ->whereNull('deleted_at')
                    ->whereRaw("UPPER(JSON_UNQUOTE(JSON_EXTRACT(settings, '$.color'))) = ?", [strtoupper($color)])
                    ->value('name');

                if ($taken) {
                    $validator->errors()->add('settings.color', "Ese color ya lo tiene {$taken}: elige otro.");
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $settings = $this->input('settings');
            $in_production_order = (bool) ($settings['in_production_order'] ?? false);

            // Lo de productividad solo se configura si el proceso pertenece a la orden de producción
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

            if (! $in_production_order || ($settings['paragraph'] ?? null) !== 'production_place') {
                return;
            }

            $exists = Process::query()->where('item_id', Process::ITEM_ID)
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.in_production_order')) = 'true'")
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.paragraph')) = ?", ['production_place'])
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'settings.paragraph',
                    'Ya existe un proceso asignado al lugar de producción de la orden de producción.'
                );
            }
        });
    }
}
