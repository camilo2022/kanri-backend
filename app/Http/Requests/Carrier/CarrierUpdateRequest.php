<?php

namespace App\Http\Requests\Carrier;

use App\Models\Carrier;
use App\Models\File;
use App\Services\PartialUpdateService;
use App\Services\CarrierTrackingService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CarrierUpdateRequest extends FormRequest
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
        return ['carriers.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Carrier::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:3', 'max:100', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Carrier::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
            'settings' => ['sometimes', 'nullable', 'array'],
            'logo' => ['sometimes', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ] + CarrierTrackingService::rules();
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la transportadora',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'logo' => 'Logo',
        ] + CarrierTrackingService::attributes();
    }

    public function messages(): array
    {
        return [
            'logo.max' => 'Se permite máximo :max KB.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings']) && ! $this->hasFile('logo')) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty() || $this->hasFile('logo')) {
                return;
            }

            if ($error = CarrierTrackingService::placeholderError((array) $this->input('settings.tracking', []))) {
                $validator->errors()->add('settings.tracking', $error);

                return;
            }

            $record = Carrier::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
