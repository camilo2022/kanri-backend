<?php

namespace App\Http\Requests\Person;

use App\Models\Person;
use App\Services\PermissionService;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class PersonAllRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['people.all', 'employees.store', 'employees.update'];
    }

    public function rules(): array
    {
        $filters = [];

        foreach (array_keys(Person::filterable_columns()) as $key) {
            $filters['filters.'.$key] = ['nullable', 'array'];
            $filters['filters.'.$key.'.*'] = ['integer'];
        }

        return $filters + [
            'filters' => ['nullable', 'array:'.implode(',', array_keys(Person::filterable_columns()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Person::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'with_trashed' => ['required', 'boolean'],
            'with_employee' => ['nullable', 'boolean'],
            'for_employee' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'filters' => 'Filtros',
            'filters.gender' => 'Género',
            'filters.gender.*' => 'Género',
            'filters.blood_type' => 'Tipo de sangre',
            'filters.blood_type.*' => 'Tipo de sangre',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_trashed' => 'Registros inactivos',
            'with_employee' => 'Empleado asociado',
            'for_employee' => 'Candidatas a empleado',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['with_trashed' => $this->boolean('with_trashed')]);
        if ($this->has('with_employee')) {
            $this->merge(['with_employee' => $this->boolean('with_employee')]);
        }
        if ($this->has('for_employee')) {
            $this->merge(['for_employee' => $this->boolean('for_employee')]);
        }
    }
}
