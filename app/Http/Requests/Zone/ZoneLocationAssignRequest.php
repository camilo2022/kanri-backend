<?php

namespace App\Http\Requests\Zone;

use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ZoneLocationAssignRequest extends FormRequest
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
        return ['zones.location.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Zone::ITEM_ID],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'city_id'])) {
                return;
            }

            // Si la zona admite subzonas, sus ciudades se asignan a una subzona
            if (Zone::findOrFail($this->route('id'))->settings?->subzones) {
                $validator->errors()->add('id', 'La zona tiene subzonas: asigna la ciudad a una de sus subzonas.');

                return;
            }

            // Una ciudad pertenece a una sola zona o subzona
            $taken = Zone::whereHas('cities', fn ($query) => $query->whereKey($this->integer('city_id')))->first()
                ?? Subzone::whereHas('cities', fn ($query) => $query->whereKey($this->integer('city_id')))->first();

            if ($taken && ! ($taken instanceof Zone && $taken->id === (int) $this->route('id'))) {
                $validator->errors()->add('city_id', 'La ciudad ya pertenece a la zona o subzona '.$taken->name.'.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la zona',
            'city_id' => 'Ciudad',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
