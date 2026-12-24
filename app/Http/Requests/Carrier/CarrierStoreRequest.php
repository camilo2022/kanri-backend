<?php

namespace App\Http\Requests\Carrier;

use App\Models\Carrier;
use App\Models\File;
use App\Services\CarrierTrackingService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CarrierStoreRequest extends FormRequest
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
        return ['carriers.store'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'uppercase', 'string', 'min:3', 'max:100', 'unique:subitems,name,NULL,id,item_id,'.Carrier::ITEM_ID],
            'description' => ['required', 'uppercase', 'string', 'max:255'],
            'settings' => ['nullable', 'array'],
            'logo' => ['sometimes', 'mimes:jpg,jpeg,png,webp,avif', 'max:10240', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ] + CarrierTrackingService::rules();
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'logo' => 'Logo',
        ] + CarrierTrackingService::attributes();
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($error = CarrierTrackingService::placeholderError((array) $this->input('settings.tracking', []))) {
                $validator->errors()->add('settings.tracking', $error);
            }
        });
    }

    public function messages(): array
    {
        return [
            'logo.max' => 'Se permite máximo :max KB.',
        ];
    }
}
