<?php

namespace App\Http\Requests\Movement;

use App\Models\Movement;
use App\Models\Process;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MovementAllRequest extends FormRequest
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
        return ['movements.all'];
    }

    public function rules(): array
    {
        $filters = [];

        foreach (array_keys(Movement::filterable_columns()) as $key) {
            $filters['filters.'.$key] = ['nullable', 'array'];
            $filters['filters.'.$key.'.*'] = match ($key) {
                'destination' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
                'status' => ['string', 'in:Ingreso,Salida,Movimiento'],
                default => ['integer'],
            };
        }

        return $filters + [
            'filters' => ['nullable', 'array:'.implode(',', array_keys(Movement::filterable_columns()))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'numeric'],
            'search' => ['nullable', 'string', 'max:100'],
            'with_stock' => ['nullable', 'boolean'],
            'process_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Process::ITEM_ID, 'in:'.(app(ProcessAccessService::class)->assigned($this->user())->implode(',') ?: '0')],
            'production_order_detail_id' => ['nullable', 'integer', 'exists:production_order_details,id'],
            'column' => ['nullable', 'string', 'in:'.implode(',', array_keys(Movement::sortable_columns()))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
        ];
    }

    public function attributes(): array
    {
        return [
            'filters' => 'Filtros',
            'filters.process' => 'Proceso',
            'filters.process.*' => 'Proceso',
            'filters.trademark' => 'Marca',
            'filters.trademark.*' => 'Marca',
            'filters.category' => 'Categoría',
            'filters.category.*' => 'Categoría',
            'filters.collection' => 'Colección',
            'filters.collection.*' => 'Colección',
            'filters.garment_type' => 'Tipo de prenda',
            'filters.garment_type.*' => 'Tipo de prenda',
            'filters.color' => 'Color',
            'filters.color.*' => 'Color',
            'filters.destination' => 'Destino',
            'filters.destination.*' => 'Destino',
            'filters.status' => 'Estado',
            'filters.status.*' => 'Estado',
            'per_page' => 'Registros por pagina.',
            'page' => 'N° de pagina.',
            'search' => 'Filtro de Busqueda.',
            'column' => 'Columna a ordenar.',
            'dir' => 'Sentido del orden.',
            'with_stock' => 'Solo con inventario',
            'process_id' => 'Proceso',
            'production_order_detail_id' => 'Detalle de la orden de producción',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['with_stock' => $this->boolean('with_stock')]);
    }
}
