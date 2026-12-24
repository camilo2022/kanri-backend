<?php

namespace App\Http\Requests\Company;

use App\Models\Company;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompanySettingRequest extends FormRequest
{
    private const SECTIONS = ['billing', 'dispatch', 'curve', 'visit'];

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
        return ['companies.settings'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:companies,id'],
            'settings' => ['required', 'array:'.implode(',', self::SECTIONS)],
            'settings.billing' => ['sometimes', 'nullable', 'array:document_percentage'],
            'settings.billing.document_percentage' => ['required_with:settings.billing', 'numeric', 'min:0', 'max:100'],
            'settings.dispatch' => ['sometimes', 'nullable', 'array:limit_amount,limit_days,date_rule'],
            'settings.dispatch.limit_amount' => ['required_with:settings.dispatch.limit_days', 'integer', 'min:1'],
            'settings.dispatch.limit_days' => ['required_with:settings.dispatch.limit_amount', 'integer', 'min:1', 'max:365'],
            'settings.dispatch.date_rule' => ['sometimes', 'string', 'in:Estricta,Flexible'],
            'settings.curve' => ['sometimes', 'nullable', 'array:allow_changes'],
            'settings.curve.allow_changes' => ['required_with:settings.curve', 'boolean'],
            'settings.visit' => ['sometimes', 'nullable', 'array:radius'],
            'settings.visit.radius' => ['required_with:settings.visit', 'integer', 'min:10', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'settings.array' => 'Solo se puede configurar facturación, despacho, curva o visita.',
            'settings.billing.array' => 'La facturación solo lleva el porcentaje por documento.',
            'settings.dispatch.array' => 'El despacho solo lleva el valor, los días y la regla de la fecha.',
            'settings.curve.array' => 'La curva solo lleva si permite cambios.',
            'settings.visit.array' => 'La visita solo lleva el radio en metros.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la razón social',
            'settings' => 'Configuraciones',
            'settings.billing' => 'Facturación',
            'settings.billing.document_percentage' => 'Porcentaje por documento',
            'settings.dispatch' => 'Despacho',
            'settings.dispatch.limit_amount' => 'Valor límite de despacho',
            'settings.dispatch.limit_days' => 'Días del límite de despacho',
            'settings.curve' => 'Curva',
            'settings.curve.allow_changes' => 'Permite cambiar la curva',
            'settings.visit' => 'Visita',
            'settings.visit.radius' => 'Radio de la visita (metros)',
        ];
    }

    /**
     * Lo guardado más las secciones que llegaron; una sección en null se quita.
     */
    public function mergedSettings(): array
    {
        $current = json_decode(json_encode(Company::find($this->route('id'))?->settings), true) ?: [];
        $merged = array_merge($current, $this->validated('settings'));

        return array_filter($merged, fn ($section) => $section !== null);
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('settings') === []) {
                $validator->errors()->add('settings', 'No enviaste ninguna sección para configurar.');

                return;
            }

            if (app(PartialUpdateService::class)->unchanged(Company::find($this->route('id')), ['settings' => $this->mergedSettings()])) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
