<?php

namespace App\Http\Requests\Ranking\Level;

use App\Models\Level;
use App\Models\OrderDetail;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LevelSettingRequest extends FormRequest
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
        return ['levels.settings'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'in:'.Level::ITEM_ID],
            'settings' => ['required', 'array'],
            'settings.period_months' => ['required', 'integer', 'min:1', 'max:60'],
            'settings.states' => ['required', 'array', 'min:1'],
            'settings.states.*' => ['required', 'string', 'distinct', 'in:'.mb_strtoupper(implode(',', OrderDetail::statuses()))],
        ];
    }

    public function messages(): array
    {
        return [
            'id.in' => 'Solo se configura el ítem de niveles.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del ítem',
            'settings' => 'Configuraciones',
            'settings.period_months' => 'Meses del periodo',
            'settings.states' => 'Estados que cuentan',
            'settings.states.*' => 'Estado',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
