<?php

namespace App\Http\Requests\Visit;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Services\BranchZoningService;
use App\Services\PermissionService;
use App\Services\VisitService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VisitStoreRequest extends FormRequest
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
        return ['visits.store', 'visits.store.seller'];
    }

    public function rules(): array
    {
        $table = match ($this->input('visited_type')) {
            Customer::class => 'customers',
            Company::class => 'companies',
            Branch::class => 'branches',
            default => null,
        };

        return [
            'visited_type' => ['required', 'string', 'in:'.implode(',', [Customer::class, Company::class, Branch::class])],
            'visited_id' => ['required', 'integer', ...($table ? ['exists:'.$table.',id,deleted_at,NULL'] : [])],
            'scheduled_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    public function attributes(): array
    {
        return [
            'visited_type' => 'Tipo de lo visitado',
            'visited_id' => 'Lo visitado',
            'scheduled_date' => 'Fecha programada',
        ];
    }

    public function messages(): array
    {
        return [
            'visited_id.exists' => 'Lo visitado no existe.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $employee = $this->user()->employee;

            if (! $employee) {
                $validator->errors()->add('visited_id', 'Tu usuario no tiene un empleado asociado para programar visitas.');

                return;
            }

            $visited_type = $this->input('visited_type');

            if (! in_array($visited_type, app(VisitService::class)->visitedTypes($employee), true)) {
                $validator->errors()->add('visited_type', 'Solo puedes programar visitas a tus sucursales.');

                return;
            }

            // Un cliente o una razón social se visita si tiene al menos una sucursal que el empleado pueda visitar
            $branches = Branch::query()
                ->when($visited_type === Branch::class, fn ($query) => $query->whereKey($this->integer('visited_id')))
                ->when($visited_type === Company::class, fn ($query) => $query->where('company_id', $this->integer('visited_id')))
                ->when($visited_type === Customer::class, fn ($query) => $query->whereHas('company', fn ($company) => $company->where('customer_id', $this->integer('visited_id'))));

            if (! app(BranchZoningService::class)->visitableBy($branches, $employee)->exists()) {
                $validator->errors()->add('visited_id', 'No está en tus zonas ni entre tus sucursales.');
            }
        });
    }
}
