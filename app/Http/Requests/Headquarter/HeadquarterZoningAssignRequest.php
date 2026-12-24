<?php

namespace App\Http\Requests\Headquarter;

use App\Models\Headquarter;
use App\Models\Subzone;
use App\Models\Zone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Exceptions\HttpResponseException;

class HeadquarterZoningAssignRequest extends FormRequest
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
        return ['headquarters.zoning.assign'];
    }

    public function rules(): array
    {
        $item_id = match ($this->input('model_type')) {
            Zone::class => Zone::ITEM_ID,
            Subzone::class => Subzone::ITEM_ID,
            default => null,
        };

        return [
            'id' => ['required', 'numeric', 'exists:headquarters,id,deleted_at,NULL'],
            'model_type' => ['required', 'string', 'in:'.implode(',', [Zone::class, Subzone::class])],
            'model_id' => ['required', 'integer', ...($item_id ? ['exists:subitems,id,item_id,'.$item_id.',deleted_at,NULL'] : [])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Una zona o subzona la atiende una sola sede
            $ids = [$this->integer('model_id')];

            if ($this->input('model_type') === Subzone::class) {
                $ids[] = Subzone::findOrFail($this->integer('model_id'))->zone()->value('subitems.id');
            }

            $other = DB::table('model_has_headquarters')
                ->whereIn('model_id', array_filter($ids))
                ->whereIn('model_type', [Zone::class, Subzone::class])
                ->where('headquarter_id', '!=', $this->route('id'))
                ->exists();

            if ($other) {
                $validator->errors()->add('model_id', 'Otra sede ya atiende esta zona.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'model_id.exists' => 'El elemento seleccionado no existe.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la sede',
            'model_type' => 'Tipo de modelo',
            'model_id' => 'Identificador del elemento',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
