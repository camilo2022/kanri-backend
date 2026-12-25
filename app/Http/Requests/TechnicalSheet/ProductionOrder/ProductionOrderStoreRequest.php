<?php

namespace App\Http\Requests\TechnicalSheet\ProductionOrder;

use App\Models\Color;
use App\Models\Piece;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Services\PermissionService;
use App\Services\ProductionOrderCurveService;
use App\Services\ProductionOrderSheetService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductionOrderStoreRequest extends FormRequest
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
        return ['technical_sheets.production_orders.store'];
    }

    public function rules(): array
    {
        return [
            'technical_sheet_id' => ['required', 'integer', 'exists:technical_sheets,id'],
            'efficiency' => ['required', 'numeric', 'min:1', 'max:100'],
            'cut' => ['required', 'string', 'regex:/^[A-Z]$/'],
            'fabric_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Supply::ITEM_ID.',deleted_at,NULL'],
            'color_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Color::ITEM_ID.',deleted_at,NULL'],
            'width' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:999999.99'],
            'pocket_fabric' => ['required', 'boolean'],
            'observation' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:'.implode(',', [ProductionOrder::PENDING, ProductionOrder::APPROVED, ProductionOrder::CANCELLED])],
            'production_place' => ['required', 'string', 'in:BLESS,SATELITE'],
            'supplier_id' => ['nullable', 'required_if:production_place,SATELITE', 'integer', 'exists:subitems,id,item_id,'.Supplier::ITEM_ID],
            'reasigned_curve' => ['boolean'],
            'reassigned_origins' => ['nullable', 'required_if:reasigned_curve,true', 'array', 'min:1'],
            'reassigned_origins.*.production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'reassigned_origins.*.selected_rows' => ['required', 'array', 'min:1'],
            'reassigned_origins.*.selected_rows.*' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
            'reassigned_origins.*.reassigned_details' => ['required', 'array', 'min:1'],
            'production_order_details' => ['required', 'array'],
            'production_order_details.*.model_type' => ['required',  'in:'.implode(',', [Product::class, Supply::class, Color::class, Piece::class])],
            'production_order_details.*.model_id' => ['nullable', 'numeric'],
            'production_order_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
            'settings' => ['required', 'array'],
            'settings.*.large' => ['required', 'numeric', 'gt:0', 'max:100'],
            'settings.*.quantity' => ['required', 'integer', 'min:1', 'max:100000', 'distinct'],
            'strokes_file' => ['nullable', 'array'],
            'strokes_file.file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'strokes_file.strokes_file_id' => ['nullable', 'exists:files,id,model_type,'.ProductionOrder::class],
        ];
    }

    public function messages(): array
    {
        return [
            'production_order_details.max' => 'El valor debe ser menor o igual a :min',
            'cut.regex' => 'Debe ser una sola letra de la A a la Z.',
            'supplier_id.required_if' => 'Debes elegir el satélite.',
        ];
    }

    public function attributes(): array
    {

        return [
            'date' => 'Fecha de aprobación de la orden de producción',
            'technical_sheet_id' => 'Identificador de la ficha técnica',
            'efficiency' => 'Eficiencia',
            'cut' => 'Identificador de lote',
            'fabric_id' => 'Identificador de la tela',
            'width' => 'Ancho de la tela',
            'pocket_fabric' => 'Indicador de uso de tela de bolsillo',
            'observation' => 'Observación',
            'status' => 'Estado de la orden de producción',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un id que llega como lista ya tiene su error: no se revisa nada más con un valor que no es el enviado
            if (collect($validator->failed())->contains(fn ($rules, $attribute) => isset($rules['Integer']) && is_array($this->input($attribute)))) {
                return;
            }

            if ($this->boolean('reasigned_curve')) {
                if ($receiver_error = app(ProductionOrderCurveService::class)->receiverError($this->input('status'))) {
                    $validator->errors()->add('reassigned_origins', $receiver_error);
                }

                $started_orders = app(ProductionOrderCurveService::class)->startedAmong(collect($this->input('reassigned_origins'))->pluck('production_order_id')->all());

                $reassign_origins = $this->input('reassigned_origins');

                foreach (app(ProductionOrderCurveService::class)->reassignmentErrors(is_array($reassign_origins) ? $reassign_origins : [], null) as $index => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("reassigned_origins.$index.reassigned_details", $message);
                    }
                }

                // La reasignación es total: el lote queda exactamente con lo que recibe
                if ($curve_error = app(ProductionOrderCurveService::class)->receivedCurveError(is_array($reassign_origins) ? $reassign_origins : [], $this->input('production_order_details'), null)) {
                    $validator->errors()->add('reassigned_origins', $curve_error);
                }

                foreach ($this->input('reassigned_origins') ?? [] as $index => $origin) {
                    if (in_array((int) ($origin['production_order_id'] ?? 0), $started_orders, true)) {
                        $validator->errors()->add(
                            "reassigned_origins.$index.production_order_id",
                            'No se puede reasignar curva de un lote que ya se empezó a trabajar o está programado.'
                        );
                    }
                }
            }

            // Solo una ficha En revisión o Aprobado admite órdenes de producción
            if ($sheet_error = app(ProductionOrderSheetService::class)->creationError($this->input('technical_sheet_id'))) {
                $validator->errors()->add('technical_sheet_id', $sheet_error);
            }

            // Si los datos básicos ya fallaron no hay nada coherente que validar a fondo (evita errores 500 con datos vacíos)
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $technical_sheet = TechnicalSheet::find($this->input('technical_sheet_id'));
            $product = Product::find($technical_sheet->product_id);

            // Corte único por ficha y consecutivo: el primero es A y cada lote nuevo sigue al último
            if (! $validator->errors()->has('cut') && $cut_error = app(ProductionOrderSheetService::class)->newCutError($this->input('technical_sheet_id'), $this->input('cut'))) {
                $validator->errors()->add('cut', $cut_error);
            }

            // Las filas de tela que llegan con id deben ser de esta orden (si no, se moverían de otra)
            $row_ids = collect($this->input('production_order_details', []))
                ->flatMap(fn ($detail) => collect($detail['rows'] ?? [])->flatMap(fn ($row) => collect($row['sizes'] ?? [])->pluck('id')))
                ->filter()
                ->unique();
            $own_ids = collect();
            if ($row_ids->diff($own_ids)->isNotEmpty()) {
                $validator->errors()->add('fabric_id', 'Hay cantidades de tela que no pertenecen a esta orden.');
            }
            // El trazo es opcional (como en Gestión de producción); si llega, se valida su nombre más abajo

            if (! empty($this->fabric_id)) {
                $supply = Supply::with('supply_type')->find($this->fabric_id);
                $settings = $supply->supply_type->first()->settings;

                // Valido que el color este asociado con la tela
                if (! empty($this->color_id)) {
                    $exists = $supply
                        ->related(Color::class)
                        ->where('id', $this->color_id)
                        ->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            'color_id',
                            'El color seleccionado no esta asociado a la tela.'
                        );
                    }
                }

                // Valido que el tipo de insumo tela este asociado con la orden de producción
                if (empty($settings->in_production_order) && $settings->paragraph !== 'fabric') {
                    $validator->errors()->add(
                        'fabric_id',
                        'El tipo de insumo no es apto para asociar una orden de producción'
                    );
                }
            }

            $strokes = $this->file('strokes_file.file');

            if ($this->hasFile('strokes_file.file')) {
                $expected_name = $product->code.'-'.$this->input('cut');

                $filename = pathinfo(
                    $strokes->getClientOriginalName(),
                    PATHINFO_FILENAME
                );

                if ($filename !== $expected_name) {
                    $validator->errors()->add(
                        'strokes',
                        'El nombre del archivo debe contener el código de referencia seguido del lote.'
                    );
                }
            }

            $empty = [];

            foreach ($this->production_order_details as $index => $detail) {
                $model = $detail['model_type'];
                $destination = $detail['destination'] ?? null;
                $quantity = data_get($detail, 'settings.quantity', null);

                if (! class_exists($model)) {
                    $validator->errors()->add(
                        "production_order_details.$model.model_type",
                        'El tipo de modelo no es válido.'
                    );

                    continue;
                }

                if (! isset($detail['model_id'])) {
                    $validator->errors()->add(
                        "production_order_details.$model.$destination.model_id",
                        'No hay identificador del detalle.'
                    );

                    continue;
                }

                if (! $model::whereKey($detail['model_id'])->exists()) {
                    $validator->errors()->add(
                        "production_order_details.$model.model_id",
                        'El modelo seleccionado no existe.'
                    );
                }

                if ($model === Product::class) {
                    $size_errors = app(ProductionOrderCurveService::class)->sizeErrors($detail['sizes'] ?? null);

                    foreach ($size_errors as $size_error) {
                        $validator->errors()->add("production_order_details.$model.$destination.model_id", $size_error);
                    }

                    if ($size_errors) {
                        continue;
                    }

                    // Solo tallas de la marca del producto, más las que ya tengan este lote o los lotes de origen
                    if ($brand_error = app(ProductionOrderCurveService::class)->brandSizeError($detail['sizes'], Product::find($detail['model_id'])?->trademark_id, collect([])->merge(collect($this->input('reassigned_origins'))->pluck('production_order_id'))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->all())) {
                        $validator->errors()->add("production_order_details.$model.$destination.model_id", $brand_error);

                        continue;
                    }

                    if (empty($destination)) {
                        $validator->errors()->add(
                            "production_order_details.$model.destination",
                            'El destino es obligatorio para los productos.'
                        );
                    }

                    if ($product_error = app(ProductionOrderSheetService::class)->productError($technical_sheet, $destination, $detail['model_id'])) {
                        $validator->errors()->add("production_order_details.$model.$destination.model_id", $product_error);
                    }

                    if (array_sum(array_column($detail['sizes'], 'quantity')) === 0) {
                        $validator->errors()->add(
                            "production_order_details.$model.$destination.model_id",
                            'Es obligatorio ingresar curva.'
                        );

                        continue;
                    }

                    if ($destination !== 'STARA') {
                        if (empty($detail['sizes'])) {
                            $empty[] = $destination;
                        }
                    }
                }

                if ($model === Piece::class) {
                    if ($quantity === null || $quantity === '') {
                        $validator->errors()->add(
                            "production_order_details.$index.settings.quantity",
                            'La cantidad de la pieza es obligatoria.'
                        );

                        continue;
                    }

                    if ($piece_error = app(ProductionOrderSheetService::class)->pieceQuantityError($quantity)) {
                        $validator->errors()->add("production_order_details.$index.settings.quantity", $piece_error);

                        continue;
                    }
                }

                if ($model === Supply::class) {
                    if (! empty($detail['rows'])) {
                        if ($detail['model_id'] !== $this->fabric_id) {
                            $validator->errors()->add(
                                "production_order_details.$model.model_id",
                                'El modelo seleccionado no corresponde con la tela seleccionada.'
                            );

                            continue;
                        }

                        if (empty($detail['rows'])) {
                            $validator->errors()->add(
                                "production_order_details.$model.$destination.rows",
                                'El detalle no cuenta con distribución por filas.'
                            );
                        } else {
                            $rows = [];

                            foreach ($detail['rows'] as $i => $row) {
                                if (empty($row['sizes']) || ! is_array($row['sizes'])) {
                                    $rows[] = $i;

                                    continue;
                                }

                                $size_errors = app(ProductionOrderCurveService::class)->sizeErrors($row['sizes'], false);

                                foreach ($size_errors as $size_error) {
                                    $validator->errors()->add("production_order_details.$index.rows.$i.sizes", $size_error);
                                }

                                if ($size_errors) {
                                    continue;
                                }
                                foreach ($row['sizes'] as $a => $size) {
                                    if (empty($size['size_id']) || ! Size::whereKey($size['size_id'])->exists()) {
                                        $validator->errors()->add(
                                            "production_order_details.$index.rows.$i.sizes.$a",
                                            'La talla ingresada no existe.'
                                        );
                                    }
                                }
                            }

                            if (count($rows) === count($detail['rows'])) {
                                foreach ($rows as $item) {
                                    $validator->errors()->add(
                                        "production_order_details.fabric.rows.$item.sizes",
                                        'El detalle no cuenta con distribución por tallas.'
                                    );
                                }
                            }
                        }
                    } else {
                        $supply = Supply::find($detail['model_id']);

                        if (! $supply) {
                            continue;
                        }

                        if ($quantity === null || $quantity === '') {
                            $validator->errors()->add(
                                "production_order_details.$index.settings.quantity",
                                'La cantidad del rollo es obligatoria.'
                            );

                            continue;
                        }

                        if (! is_numeric($quantity) || $quantity <= 0) {
                            $validator->errors()->add(
                                "production_order_details.$index.settings.quantity",
                                'La cantidad del rollo debe ser un valor numérico mayor que cero.'
                            );

                            continue;
                        }

                        $quantity = (float) $quantity;

                        $supply_quantity = (float) data_get($supply, 'settings.values.meters', 0);

                        $available_quantity = round($supply_quantity - $supply->committedMeters(), 2);

                        if ($quantity > $available_quantity) {
                            $validator->errors()->add(
                                "production_order_details.$index.settings.quantity",
                                "La cantidad solicitada ({$quantity}) supera la cantidad disponible del rollo ({$available_quantity})."
                            );
                        }
                    }
                }

                if ($model === Color::class) {
                    if ($detail['model_id'] !== $this->color_id) {
                        $validator->errors()->add(
                            "production_order_details.$index.model_id",
                            'El modelo seleccionado no corresponde con el color de la tela seleccionada.'
                        );

                        continue;
                    }
                }
            }

            if (count($empty) > 1) {
                foreach ($empty as $item) {
                    $validator->errors()->add(
                        "production_order_details.$model.$item",
                        'Es obligatorio definir la especificación de curva por talla.'
                    );
                }
            }

            /*
            if (empty($this->settings['in_production_order'])) {
                return;
            }

            $exist = SupplyType::all()->first(function ($supplyType) {
                $settings = $supplyType->settings;

                return !empty($settings->in_production_order)
                    && $settings->paragraph === $this->settings['paragraph'];
            });

            if ($exist) {
                $validator->errors()->add(
                    'paragraph',
                    "Ya existe un tipo de insumo configurado con este apartado. Solo puede existir uno por apartado."
                );
            }*/
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['pocket_fabric' => $this->boolean('pocket_fabric')]);
        $this->merge(['reasigned_curve' => $this->boolean('reasigned_curve')]);
    }
}
