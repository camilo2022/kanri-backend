<?php

namespace App\Http\Requests\Subzone;

use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SubzoneLocationAssignRequest extends FormRequest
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
        return ['subzones.location.assign'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,deleted_at,NULL,item_id,'.Subzone::ITEM_ID],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['id', 'city_id'])) {
                return;
            }

            // Una ciudad pertenece a una sola zona o subzona; la de esta subzona y su zona (donde queda también) no cuentan
            $subzone = Subzone::findOrFail($this->route('id'));
            $zone = $subzone->zone()->first();

            $taken = Zone::whereHas('cities', fn ($query) => $query->whereKey($this->integer('city_id')))
                ->when($zone, fn ($query) => $query->whereKeyNot($zone->id))->first()
                ?? Subzone::whereHas('cities', fn ($query) => $query->whereKey($this->integer('city_id')))
                    ->whereKeyNot($subzone->id)->first();

            if ($taken) {
                $validator->errors()->add('city_id', 'La ciudad ya pertenece a la zona o subzona '.$taken->name.'.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la subzona',
            'city_id' => 'Ciudad',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
