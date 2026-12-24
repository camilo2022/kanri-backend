<?php

namespace App\Http\Requests\Subzone;

use App\Models\Subzone;
use App\Models\Zone;
use App\Models\User;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubzoneUpdateRequest extends FormRequest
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
        return ['subzones.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,'.Subzone::ITEM_ID],
            'zone_id' => ['sometimes', 'required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Zone::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:3', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Subzone::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id,deleted_at,NULL'],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la subzona',
            'zone_id' => 'Zona',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'user_id' => 'Usuario a cargo',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['zone_id', 'name', 'description', 'user_id'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $subzone = Subzone::find($this->route('id'));

            // Solo se pasa a una zona que admite subzonas
            if ($this->has('zone_id') && ! Zone::findOrFail($this->integer('zone_id'))->settings?->subzones) {
                $validator->errors()->add('zone_id', 'La zona no admite subzonas.');

                return;
            }

            // El usuario a cargo es de un empleado que atiende la subzona
            if ($this->filled('user_id') && ! User::findOrFail($this->integer('user_id'))->employee?->subzones()->whereKey($this->route('id'))->exists()) {
                $validator->errors()->add('user_id', 'El empleado del usuario no tiene asignada la subzona.');

                return;
            }

            $userChanged = $this->has('user_id') && $this->input('user_id') != $subzone?->users()->value('users.id');

            if (! $userChanged && (! $this->hasAny(['zone_id', 'name', 'description']) || app(PartialUpdateService::class)->unchanged($subzone, $this->only(['name', 'description', 'zone_id']), ['zone_id' => $subzone?->zone()->value('subitems.id')]))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
