<?php

namespace App\Http\Requests\Zone;

use App\Models\Zone;
use App\Models\User;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ZoneUpdateRequest extends FormRequest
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
        return ['zones.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Zone::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Zone::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id,deleted_at,NULL'],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.subzones' => ['required_with:settings', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la zona',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'user_id' => 'Usuario a cargo',
            'settings' => 'Configuraciones',
            'settings.subzones' => 'Subzonas',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings', 'user_id'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $zone = Zone::find($this->route('id'));

            // Una zona con subzonas activas no puede dejar de admitirlas
            if ($this->has('settings') && ! $this->boolean('settings.subzones') && $zone?->subzones()->exists()) {
                $validator->errors()->add('settings.subzones', 'La zona tiene subzonas activas: desactívalas antes de quitar las subzonas.');

                return;
            }

            // El usuario a cargo es de un empleado que atiende la zona
            if ($this->filled('user_id') && ! User::findOrFail($this->integer('user_id'))->employee?->zones()->whereKey($this->route('id'))->exists()) {
                $validator->errors()->add('user_id', 'El empleado del usuario no tiene asignada la zona.');

                return;
            }

            $userChanged = $this->has('user_id') && $this->input('user_id') != $zone?->users()->value('users.id');

            if (! $userChanged && (! $this->hasAny(['name', 'description', 'settings']) || app(PartialUpdateService::class)->unchanged($zone, $this->only(['name', 'description', 'settings'])))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
