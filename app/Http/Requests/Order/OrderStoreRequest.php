<?php

namespace App\Http\Requests\Order;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Order;
use App\Models\Product;
use App\Models\Trademark;
use App\Models\Visit;
use App\Models\Size;
use App\Models\Warehouse;
use App\Services\BranchZoningService;
use App\Services\CollectionService;
use App\Services\InventoryService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OrderStoreRequest extends FormRequest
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
        return ['orders.store'];
    }

    public function rules(): array
    {
        return [
            'headquarter_id' => ['required', 'integer', 'exists:headquarters,id,deleted_at,NULL', 'exists:model_has_headquarters,headquarter_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'branch_id' => ['required', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'visit_id' => ['nullable', 'integer', 'exists:visits,id,deleted_at,NULL'],
            'dispatch_type' => ['required', 'string', 'in:'.implode(',', Order::dispatch_types())],
            'dispatch_date' => ['required_unless:dispatch_type,'.Order::IMMEDIATE, 'prohibited_if:dispatch_type,'.Order::IMMEDIATE, 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'observation_seller' => ['nullable', 'string', 'max:1000'],
            'details' => ['required', 'array', 'min:1'],
            'details.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id,deleted_at,NULL'],
            'details.*.warehouse_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL', 'exists:model_has_headquarters,model_id,model_type,'.Warehouse::class.',headquarter_id,'.$this->integer('headquarter_id'), 'exists:model_has_subitems,subitem_id,model_type,'.Employee::class.',model_id,'.$this->user()->employee_id],
            'details.*.quantities' => ['required', 'array', 'min:1'],
            'details.*.quantities.*.size_id' => ['required', 'integer', 'exists:subitems,id,deleted_at,NULL'],
            'details.*.quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'headquarter_id' => 'Sede',
            'branch_id' => 'Sucursal',
            'visit_id' => 'Visita',
            'dispatch_type' => 'Tipo de despacho',
            'dispatch_date' => 'Fecha de despacho',
            'observation_seller' => 'Observación',
            'details' => 'Referencias',
            'details.*.product_id' => 'Referencia',
            'details.*.warehouse_id' => 'Bodega',
            'details.*.quantities' => 'Tallas',
            'details.*.quantities.*.size_id' => 'Talla',
            'details.*.quantities.*.quantity' => 'Cantidad',
        ];
    }

    public function messages(): array
    {
        return [
            'headquarter_id.exists' => 'No tienes acceso a la sede indicada.',
            'details.*.warehouse_id.exists' => 'La bodega no es de la sede o no la tienes asignada.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $employee = $this->user()->employee;

            if (! app(CollectionService::class)->current()) {
                $validator->errors()->add('headquarter_id', 'No hay una colección vigente para la fecha de hoy.');

                return;
            }

            // La sucursal debe estar en las zonas del empleado del usuario
            if (! $employee?->zones()->exists()) {
                $validator->errors()->add('branch_id', 'Tu empleado no tiene zonas asignadas.');

                return;
            }

            if (! app(BranchZoningService::class)->visibleTo(Branch::whereKey($this->integer('branch_id')), $employee)->exists()) {
                $validator->errors()->add('branch_id', 'La sucursal no está en tus zonas.');

                return;
            }

            // La visita es del empleado y de este cliente: se puede pedir para cualquiera de sus razones sociales y sucursales
            if ($this->filled('visit_id')) {
                $visit = Visit::with('visited')->findOrFail($this->integer('visit_id'));
                $branch = Branch::findOrFail($this->integer('branch_id'));

                if ($visit->employee_id !== $employee->id) {
                    $validator->errors()->add('visit_id', 'La visita es de otro empleado.');
                } elseif (! in_array($visit->status, [Visit::IN_PROGRESS, Visit::EFFECTIVE], true) || $visit->ended_at) {
                    $validator->errors()->add('visit_id', 'La visita no está en curso.');
                } elseif ($branch->company->customer_id !== match ($visit->visited_type) {
                    Branch::class => $visit->visited->company->customer_id,
                    Company::class => $visit->visited->customer_id,
                    default => $visit->visited_id,
                }) {
                    $validator->errors()->add('visit_id', 'La visita no es de este cliente.');
                }
            }

            // Las tallas de cada referencia son las de su marca
            $inventory = app(InventoryService::class);

            foreach ($this->input('details') as $index => $detail) {
                // Las tallas se crean aunque sean 0, pero entre todas deben sumar como mínimo 1 unidad
                if (collect($detail['quantities'])->sum('quantity') < 1) {
                    $validator->errors()->add("details.{$index}.quantities", 'La suma de las unidades de todas las tallas de la referencia debe ser como mínimo 1.');

                    continue;
                }

                $sizes = collect($detail['quantities'])->pluck('size_id');

                if ($sizes->unique()->count() !== $sizes->count()) {
                    $validator->errors()->add("details.{$index}.quantities", 'Una talla se repite en la referencia.');

                    continue;
                }

                $trademark = Trademark::find(Product::findOrFail($detail['product_id'])->trademark_id);

                if ($trademark?->sizes()->whereIn('subitems.id', $sizes)->count() !== $sizes->count()) {
                    $validator->errors()->add("details.{$index}.quantities", 'Las tallas deben ser las de la marca de la referencia.');

                    continue;
                }

                // La bodega debe tener unidades disponibles
                $requested = collect($detail['quantities'])->pluck('quantity', 'size_id')->all();
                $short = $inventory->shortSizes($this->integer('headquarter_id'), (int) $detail['warehouse_id'], (int) $detail['product_id'], $requested);

                if ($short) {
                    $validator->errors()->add("details.{$index}.quantities", 'No hay unidades disponibles en las tallas: '.Size::whereIn('id', $short)->pluck('name')->implode(', ').'.');
                } elseif ($broken = $inventory->brokenCurve($this->integer('headquarter_id'), (int) $detail['warehouse_id'], (int) $detail['product_id'], $requested)) {
                    $validator->errors()->add("details.{$index}.quantities", $broken);
                }
            }
        });
    }
}
