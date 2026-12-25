<?php

namespace App\Http\Requests\TechnicalSheet\ProductionOrder;

use App\Models\Color;
use App\Models\Piece;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductionOrderDetailQuantities;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\Supply;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProductionOrderCurveService;
use App\Services\ProductionOrderSheetService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Editar una orden de producción enviando solo lo que cambia. Todos los campos son opcionales; la ficha técnica no se cambia
 * (se toma de lo guardado). `production_order_details` es un bloque: si no llega no se toca la curva, la tela, las piezas ni los
 * rollos, y si llega se procesa completo (lo que no llega se quita). Las revisiones que cruzan campos (lote único, lugar y
 * proveedor, tela y color) usan lo que quedaría: lo enviado o, si no llega, lo guardado.
 */
class ProductionOrderUpdateRequest extends FormRequest
{
    private ?ProductionOrder $stored_order = null;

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
        return ['technical_sheets.production_orders.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:production_orders,id'],
            'efficiency' => ['sometimes', 'required', 'numeric', 'min:1', 'max:100'],
            'cut' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]$/'],
            'fabric_id' => ['sometimes', 'required', 'integer', 'exists:subitems,id,item_id,'.Supply::ITEM_ID.',deleted_at,NULL'],
            'color_id' => ['sometimes', 'required', 'integer', 'exists:subitems,id,item_id,'.Color::ITEM_ID],
            'width' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:1', 'max:999999.99'],
            'pocket_fabric' => ['sometimes', 'required', 'boolean'],
            'observation' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', 'required', 'in:'.implode(',', [ProductionOrder::PENDING, ProductionOrder::APPROVED, ProductionOrder::CANCELLED])],
            'production_place' => ['sometimes', 'required', 'string', 'in:BLESS,SATELITE'],
            'supplier_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Supplier::ITEM_ID],
            'reasigned_curve' => ['boolean'],
            'reassigned_origins' => ['nullable', 'required_if:reasigned_curve,true', 'array', 'min:1'],
            'reassigned_origins.*.production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'reassigned_origins.*.selected_rows' => ['required', 'array', 'min:1'],
            'reassigned_origins.*.selected_rows.*' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
            'reassigned_origins.*.reassigned_details' => ['required', 'array', 'min:1'],
            'production_order_details' => ['sometimes', 'required', 'array'],
            'production_order_details.*.model_type' => ['required',  'in:'.implode(',', [Product::class, Supply::class, Color::class, Piece::class])],
            'production_order_details.*.model_id' => ['nullable', 'numeric'],
            'production_order_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
            'removed_details' => ['nullable', 'array'],
            'removed_details.*.model_type' => ['required', 'in:'.implode(',', [Product::class, Piece::class, Supply::class])],
            'removed_details.*.model_id' => ['required', 'integer'],
            'removed_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.*.large' => ['required', 'numeric', 'gt:0', 'max:100'],
            'settings.*.quantity' => ['required', 'integer', 'min:1', 'max:100000', 'distinct'],
            'strokes_file' => ['nullable', 'array'],
            'strokes_file.file' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'production_order_details.max' => 'El valor debe ser menor o igual a :min',
            'cut.regex' => 'Debe ser una sola letra de la A a la Z.',
        ];
    }

    public function attributes(): array
    {

        return [
            'id' => 'Identificador de la orden de producción',
            'efficiency' => 'Eficiencia',
            'cut' => 'Identificador de lote',
            'fabric_id' => 'Identificador de la tela',
            'color_id' => 'Identificador del color',
            'width' => 'Ancho de la tela',
            'pocket_fabric' => 'Indicador de uso de tela de bolsillo',
            'reasigned_curve' => 'Indicador de reasignación de curva',
            'production_order_id' => 'Identificador de la orden de producción de reasiganción',
            'observation' => 'Observación',
            'status' => 'Estado de la orden de producción',
            'pieces' => 'Piezas',
            'rolls' => 'Rollos',
            'production_order_details' => 'Detalles de la orden de producción',
            'settings' => 'Configuracion de la orden de producción',
        ];
    }

    private function order(): ?ProductionOrder
    {
        return $this->stored_order ??= ProductionOrder::with(['fabric', 'color'])->find($this->route('id'));
    }

    /**
     * Lista de líneas del trazo como textos «largo|cantidad» para compararla sin importar el orden ni si los números llegan como texto.
     */
    private function traceLines(mixed $lines): array
    {
        return collect(json_decode(json_encode($lines), true) ?? [])
            ->filter(fn ($line) => is_array($line) && array_key_exists('large', $line))
            ->map(fn ($line) => (float) ($line['large'] ?? 0).'|'.(int) ($line['quantity'] ?? 0))
            ->sort()
            ->values()
            ->all();
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un id que llega como lista ya tiene su error: no se revisa nada más con un valor que no es el enviado
            if (collect($validator->failed())->contains(fn ($rules, $attribute) => isset($rules['Integer']) && is_array($this->input($attribute)))) {
                return;
            }

            $order = $this->order();
            $fields = ['efficiency', 'cut', 'fabric_id', 'color_id', 'width', 'pocket_fabric', 'observation', 'status', 'production_place', 'supplier_id', 'settings', 'production_order_details'];
            $sent = collect($fields)->contains(fn ($field) => $this->has($field)) || $this->hasFile('strokes_file.file') || $this->boolean('reasigned_curve') || ! empty($this->input('removed_details'));

            if (! $sent) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($this->boolean('reasigned_curve')) {
                if ($receiver_error = app(ProductionOrderCurveService::class)->receiverError($this->has('status') ? $this->input('status') : $order->status)) {
                    $validator->errors()->add('reassigned_origins', $receiver_error);
                }

                $started_orders = app(ProductionOrderCurveService::class)->startedAmong(collect($this->input('reassigned_origins'))->pluck('production_order_id')->all());

                $reassign_origins = $this->input('reassigned_origins');

                foreach (app(ProductionOrderCurveService::class)->reassignmentErrors(is_array($reassign_origins) ? $reassign_origins : [], (int) $this->route('id')) as $index => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("reassigned_origins.$index.reassigned_details", $message);
                    }
                }

                // La reasignación es total: el lote queda exactamente con lo que recibe
                if ($curve_error = app(ProductionOrderCurveService::class)->receivedCurveError(is_array($reassign_origins) ? $reassign_origins : [], $this->input('production_order_details'), (int) $this->route('id'), $this->input('removed_details'))) {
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

            // Si los datos básicos ya fallaron no hay nada coherente que validar a fondo (evita errores 500 con datos vacíos)
            if ($validator->errors()->isNotEmpty() || ! $order) {
                return;
            }

            $has_details = $this->has('production_order_details');
            $details = $has_details && is_array($this->input('production_order_details')) ? $this->input('production_order_details') : [];

            // Lo que la orden tendría: lo enviado o, si no llega, lo guardado
            $fabric_id = $this->has('fabric_id') ? (int) $this->input('fabric_id') : (int) $order->fabric?->model_id;
            $color_id = $this->has('color_id') ? (int) $this->input('color_id') : (int) $order->color->first()?->id;
            $place = $this->has('production_place') ? $this->input('production_place') : $order->production_place;
            $supplier_id = $this->has('supplier_id') ? $this->input('supplier_id') : $order->supplier_id;

            // Un lote ya empezado no cambia de estado ni de curva, ni recibe curva reasignada
            $curve_service = app(ProductionOrderCurveService::class);

            if ($this->has('status') && $order->status === ProductionOrder::CANCELLED && $this->input('status') !== ProductionOrder::CANCELLED) {
                $validator->errors()->add('status', 'Una orden cancelada no se puede reactivar.');
            }

            // Un lote no pasa a Aprobado si su ficha técnica no está En revisión o Aprobado
            if ($this->has('status') && $this->input('status') === ProductionOrder::APPROVED && $order->status !== ProductionOrder::APPROVED
                && $sheet_error = app(ProductionOrderSheetService::class)->approvalError($order->technical_sheet_id)) {
                $validator->errors()->add('status', $sheet_error);
            }

            if ($curve_service->isStarted($order->id)) {
                foreach ($curve_service->startedChanges($order, $this->has('status') ? $this->input('status') : null, $details, $this->boolean('reasigned_curve'), $this->has('cut') ? $this->input('cut') : null) as $change) {
                    $validator->errors()->add(match ($change['field']) {
                        'status' => 'status',
                        'cut' => 'cut',
                        'curve' => 'production_order_details.'.Product::class.'.'.$change['destination'].'.model_id',
                        default => 'reassigned_origins',
                    }, $change['message']);
                }
            }

            // Las filas de tela que llegan con id deben ser de esta orden (si no, se moverían de otra)
            $row_ids = collect($details)
                ->flatMap(fn ($detail) => collect($detail['rows'] ?? [])->flatMap(fn ($row) => collect($row['sizes'] ?? [])->pluck('id')))
                ->filter()
                ->unique();
            $own_ids = ProductionOrderDetailQuantities::whereHas('production_order_detail', fn ($q) => $q->where('production_order_id', $this->route('id')))->pluck('id');
            if ($row_ids->diff($own_ids)->isNotEmpty()) {
                $validator->errors()->add('fabric_id', 'Hay cantidades de tela que no pertenecen a esta orden.');
            }

            // Quitar es explícito (removed_details): omitir un elemento no lo quita. En un lote ya empezado no se quitan destinos, piezas ni rollos
            $removed_input = is_array($this->input('removed_details')) ? $this->input('removed_details') : [];

            if ($removed_input) {
                $plan = $curve_service->removalPlan($order->id, $removed_input);

                foreach ($plan['errors'] as $index => $message) {
                    $validator->errors()->add("removed_details.$index", $message);
                }

                $sent_keys = collect($details)->map(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? '').':'.($detail['destination'] ?? ''));

                foreach ($removed_input as $index => $item) {
                    if ($sent_keys->contains(($item['model_type'] ?? '').':'.($item['model_id'] ?? '').':'.($item['destination'] ?? ''))) {
                        $validator->errors()->add("removed_details.$index", 'No se puede quitar y cambiar el mismo elemento en la misma edición.');
                    }
                }

                // Quitar destinos no deja el lote sin unidades (si además recibe curva de otro lote, esas unidades entran después)
                if ($plan['zero_products'] && ! $this->boolean('reasigned_curve') && $empty_error = $curve_service->emptyCurveError($order->id, $details, $plan['zero_products'])) {
                    foreach (ProductionOrderDetail::whereIn('id', $plan['zero_products'])->pluck('destination') as $destination) {
                        $validator->errors()->add('production_order_details.'.Product::class.".$destination.model_id", $empty_error);
                    }
                }

                if ($curve_service->isStarted($order->id)) {
                    foreach (ProductionOrderDetail::whereIn('id', $plan['zero_products'])->pluck('destination') as $destination) {
                        $validator->errors()->add('production_order_details.'.Product::class.".$destination.model_id", 'No se puede quitar este destino: el lote ya se empezó a trabajar.');
                    }

                    $deleted_types = collect($plan['types']);

                    if ($deleted_types->contains(Piece::class)) {
                        $validator->errors()->add('pieces', 'No se pueden quitar piezas: el lote ya se empezó a trabajar.');
                    }

                    if ($deleted_types->contains(Supply::class)) {
                        $validator->errors()->add('rolls', 'No se pueden quitar rollos: el lote ya se empezó a trabajar.');
                    }
                }
            }
            // La letra es parte del nombre del lote y la del lote nuevo sale de la más alta usada: no se cambia
            if ($this->has('cut') && ! $validator->errors()->has('cut') && $this->input('cut') !== mb_strtoupper(trim((string) $order->cut), 'UTF-8')) {
                $validator->errors()->add('cut', 'No se puede cambiar la letra de un lote.');
            }

            // Lugar de producción y proveedor van en pareja: el satélite exige proveedor y en BLESS no aplica
            if ($this->has('production_place') || $this->has('supplier_id')) {
                if ($place === ProductionOrder::SATELITE && empty($supplier_id)) {
                    $validator->errors()->add('supplier_id', 'Debes elegir el satélite.');
                }

                if ($place === ProductionOrder::BLESS && $this->has('supplier_id') && ! empty($this->input('supplier_id'))) {
                    $validator->errors()->add('supplier_id', 'Solo aplica a la producción en satélite.');
                }
            }

            if ($this->has('fabric_id') || $this->has('color_id')) {
                $supply = $fabric_id ? Supply::with('supply_type')->find($fabric_id) : null;
                $settings = $supply?->supply_type->first()?->settings;

                // Cambiar la tela exige mandar su detalle con las filas en el mismo envío: fabric_id solo se valida, la tela se guarda desde los detalles
                if ($this->has('fabric_id') && $fabric_id !== (int) $order->fabric?->model_id) {
                    $has_fabric_detail = collect($details)->contains(fn ($detail) => ($detail['model_type'] ?? null) === Supply::class && ! empty($detail['rows']) && (int) ($detail['model_id'] ?? 0) === $fabric_id);

                    if (! $has_fabric_detail) {
                        $validator->errors()->add('fabric_id', 'Para cambiar la tela envía también el detalle de la tela con sus filas.');
                    }
                }

                // Valido que el color este asociado con la tela; la orden que ya tenía esa tela y ese color los conserva aunque
                // después se haya quitado la relación o desactivado el color
                if ($supply && $color_id) {
                    $exists = $supply
                        ->related(Color::class)
                        ->where('id', $color_id)
                        ->exists();

                    $unchanged = (int) $order->fabric?->model_id === $fabric_id
                        && $order->color()->withTrashed()->where('subitems.id', $color_id)->exists();

                    if (! $exists && ! $unchanged) {
                        $validator->errors()->add(
                            'color_id',
                            $this->has('color_id')
                                ? 'El color seleccionado no esta asociado a la tela.'
                                : 'El color guardado no está asociado a la tela nueva: envía también el color.'
                        );
                    }
                }

                // Valido que el tipo de insumo tela este asociado con la orden de producción
                if ($this->has('fabric_id') && $settings && empty($settings->in_production_order) && $settings->paragraph !== 'fabric') {
                    $validator->errors()->add(
                        'fabric_id',
                        'El tipo de insumo no es apto para asociar una orden de producción'
                    );
                }
            }

            // Valido que las piezas existan
            foreach (array_keys($this->pieces ?? []) as $piece_id) {
                if (! Piece::where('id', $piece_id)->exists()) {
                    $validator->errors()->add(
                        "pieces.$piece_id",
                        'Pieza no registrada.'
                    );
                }
            }

            // Valido que los rollos existen
            foreach (array_keys($this->rolls ?? []) as $roll_id) {
                if (! Supply::where('id', $roll_id)->exists()) {
                    $validator->errors()->add(
                        "rolls.$roll_id",
                        'Rollo no registrado.'
                    );
                }
            }

            $empty = [];
            $model = null;

            foreach ($details as $index => $detail) {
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
                    if ($brand_error = app(ProductionOrderCurveService::class)->brandSizeError($detail['sizes'], Product::find($detail['model_id'])?->trademark_id, collect([$this->route('id')])->merge(collect($this->input('reassigned_origins'))->pluck('production_order_id'))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->all())) {
                        $validator->errors()->add("production_order_details.$model.$destination.model_id", $brand_error);

                        continue;
                    }

                    if (empty($destination)) {
                        $validator->errors()->add(
                            "production_order_details.$model.destination",
                            'El destino es obligatorio para los productos.'
                        );
                    }

                    if ($product_error = app(ProductionOrderSheetService::class)->productError($order->technical_sheet, $destination, $detail['model_id'])) {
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

                if ($model === Supply::class) {
                    if (! empty($detail['rows'])) {
                        if ((int) $detail['model_id'] !== $fabric_id) {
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

                            if (collect($detail['rows'])->flatMap(fn ($row) => $row['sizes'] ?? [])->sum('quantity') <= 0) {
                                $validator->errors()->add('production_order_details.fabric.rows', 'La tela debe tener cantidades por talla.');
                            }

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
                    } elseif ((int) $detail['model_id'] === $fabric_id) {
                        $validator->errors()->add('production_order_details.fabric.rows', 'La tela debe tener cantidades por talla.');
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

                        $available_quantity = round($supply_quantity - $supply->committedMeters($this->route('id') ? (int) $this->route('id') : null), 2);

                        if ($quantity > $available_quantity) {
                            $validator->errors()->add(
                                "production_order_details.$index.settings.quantity",
                                "La cantidad solicitada ({$quantity}) supera la cantidad disponible del rollo ({$available_quantity})."
                            );
                        }
                    }

                }

                if ($model === Piece::class && $piece_error = app(ProductionOrderSheetService::class)->pieceQuantityError($quantity)) {
                    $validator->errors()->add("production_order_details.$index.settings.quantity", $piece_error);
                }

                if ($model === Color::class) {
                    if ((int) $detail['model_id'] !== $color_id) {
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

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // ¿Lo enviado es igual a lo guardado? Quitar, el trazo y la reasignación cuentan siempre como cambio
            if ($removed_input || $this->hasFile('strokes_file.file') || $this->boolean('reasigned_curve')) {
                return;
            }

            if ($has_details && ! $curve_service->detailsUnchanged($order->id, $details)) {
                return;
            }

            $input = [];
            $stored = [];

            foreach (['efficiency', 'cut', 'width', 'pocket_fabric', 'observation', 'status', 'production_place', 'supplier_id'] as $field) {
                if ($this->has($field)) {
                    $input[$field] = $this->input($field);
                }
            }

            foreach (['efficiency', 'width'] as $number) {
                if (isset($input[$number])) {
                    $input[$number] = (string) round((float) $input[$number], 4);
                    $stored[$number] = (string) round((float) $order->{$number}, 4);
                }
            }

            if ($this->has('supplier_id') || $this->has('production_place')) {
                $input['supplier_id'] = $place === ProductionOrder::SATELITE ? $supplier_id : null;
            }

            if ($this->has('settings')) {
                $input['trace_lines'] = $this->traceLines($this->input('settings'));
                $stored['trace_lines'] = $this->traceLines($order->settings);
            }

            if ($this->has('fabric_id')) {
                $input['fabric_id'] = $fabric_id;
                $stored['fabric_id'] = (int) $order->fabric?->model_id;
            }

            if ($this->has('color_id')) {
                $input['color_id'] = $color_id;
                $stored['color_id'] = (int) $order->color->first()?->id;
            }

            if ($input === [] || app(PartialUpdateService::class)->unchanged($order, $input, $stored)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        if ($this->has('pocket_fabric')) {
            $this->merge(['pocket_fabric' => $this->boolean('pocket_fabric')]);
        }

        $this->merge(['reasigned_curve' => $this->boolean('reasigned_curve')]);
        $this->merge(['id' => $this->route('id')]);
    }
}
