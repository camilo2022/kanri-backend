<?php

namespace App\Http\Requests\Typification\StopType\Stop;

use App\Models\Stop;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StopUpdateRequest extends FormRequest
{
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
        return ['stop_types.stops.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Stop::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Stop::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Stop::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.range_time' => ['nullable', 'integer', 'min:1', 'max:480'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la parada',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings.range_time' => 'Rango de tiempo',
        ];
    }

    public function withValidator($validator)
    {
        // El tipo es el que la parada ya tiene: editar no lo cambia
        $stop_type = Stop::with(['stop_type'])->find($this->route('id'))?->stop_type->first();

        $has_defined_time_range = (bool) data_get($stop_type?->settings, 'has_defined_time_range', false);

        $validator->sometimes(
            'settings.range_time',
            'required',
            function () use ($has_defined_time_range) {
                return $has_defined_time_range && $this->has('settings');
            }
        );

        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\Stop::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

    protected function passedValidation()
    {
        if (! $this->has('settings')) {
            return;
        }

        // waiting_units la pone el sistema (parada de espera automática del registro de trabajo): editar no la quita ni se asigna a otra
        $settings = array_intersect_key((array) $this->input('settings'), ['range_time' => true]);

        if (data_get(Stop::find($this->route('id'))?->settings, 'waiting_units')) {
            $settings['waiting_units'] = true;
        }

        $this->merge(['settings' => $settings]);
    }
}
