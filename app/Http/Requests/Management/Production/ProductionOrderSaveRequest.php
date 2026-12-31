<?php

namespace App\Http\Requests\Management\Production;

use App\Models\Color;
use App\Models\Piece;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Supplier;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProductionOrderCurveService;
use App\Services\ProductionOrderSheetService;
use App\Services\ProductionPlanService;
use App\Services\ProductivityDetailService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductionOrderSaveRequest extends FormRequest
{
    private const HEADER_FIELDS = ['technical_sheet_id', 'cut', 'status', 'production_place', 'supplier_id', 'priority', 'color_id', 'settings'];

    private ?ProductionOrder $stored_order = null;

    private bool $stored_order_loaded = false;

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
        return ['management.production.save'];
    }

    public function rules(): array
    {
        $editing = $this->editing();
        $required = $editing ? ['sometimes', 'required'] : ['required'];

        return [
            'id' => ['nullable', 'integer', 'exists:production_orders,id'],
            'technical_sheet_id' => [...$required, 'integer', 'exists:technical_sheets,id'],
            'cut' => [...$required, 'string', 'regex:/^[A-Z]$/'],
            'status' => [...$required, 'in:'.implode(',', [ProductionOrder::PENDING, ProductionOrder::APPROVED, ProductionOrder::CANCELLED])],
            'production_place' => [...$required, 'string', 'in:BLESS,SATELITE'],
            'supplier_id' => array_merge(['nullable'], $editing ? [] : ['required_if:production_place,SATELITE'], ['integer', 'exists:subitems,id,item_id,'.Supplier::ITEM_ID]),
            'priority' => [...$required, 'in:'.implode(',', ProductionOrder::priorities())],
            'color_id' => [...$required, 'integer', 'exists:subitems,id,item_id,'.Color::ITEM_ID],
            'settings' => ['nullable', 'array'],
            'reasigned_curve' => ['boolean'],
            'reassigned_origins' => ['nullable', 'required_if:reasigned_curve,true', 'array', 'min:1'],
            'reassigned_origins.*.production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'reassigned_origins.*.selected_rows' => ['required', 'array', 'min:1'],
            'reassigned_origins.*.selected_rows.*' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
            'reassigned_origins.*.reassigned_details' => ['required', 'array', 'min:1'],
            'production_order_details' => $editing ? ['sometimes', 'array'] : ['required', 'array', 'min:1'],
            // ProductionOrder (el vínculo con el lote de origen de una reasignación) no se acepta: solo lo crea la reasignación
            'production_order_details.*.model_type' => ['required',  'in:'.implode(',', [Product::class, Supply::class, Color::class, Process::class, Piece::class])],
            'production_order_details.*.model_id' => ['nullable', 'numeric'],
            'production_order_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'No puede ser posterior a :date.',
            'cut.regex' => 'Debe ser una sola letra de la A a la Z.',
            'supplier_id.required_if' => 'Debes elegir el satélite.',
            'production_order_details.required' => 'Debes ingresar la tela y la curva del lote.',
            'production_order_details.min' => 'Debes ingresar la tela y la curva del lote.',
        ];
    }

    public function attributes(): array
    {
        return [
            'technical_sheet_id' => 'Identificador de la ficha técnica',
            'efficiency' => 'Eficiencia',
            'cut' => 'Identificador de lote',
            'fabric_id' => 'Identificador de la tela',
            'color_id' => 'Color',
            'width' => 'Ancho de la tela',
            'pocket_fabric' => 'Indicador de uso de tela de bolsillo',
            'observation' => 'Observación',
            'status' => 'Estado de la orden de producción',
        ];
    }

    /**
     * Con `id` es una edición: solo llega lo que cambió.
     */
    private function editing(): bool
    {
        return $this->filled('id');
    }

    private function order(): ?ProductionOrder
    {
        if (! $this->stored_order_loaded) {
            $this->stored_order_loaded = true;
            $this->stored_order = $this->editing() ? ProductionOrder::with(['fabric', 'color'])->find((int) $this->input('id')) : null;
        }

        return $this->stored_order;
    }

    /**
     * Por qué el lote no pasa por el proceso según su lugar de producción (lo enviado o lo guardado), o null. Un lote nuevo todavía no
     * existe: se evalúa con sus datos.
     */
    private function branchError(?string $place, int $sheet_id, ?string $cut, Process $process): ?string
    {
        $probe = (new ProductionOrder)->forceFill(['production_place' => $place, 'technical_sheet_id' => $sheet_id, 'cut' => $cut]);

        return app(ProductivityDetailService::class)->branchError($probe, $process);
    }

    /**
     * Fechas guardadas de los procesos del lote: [id del proceso => fecha o null].
     *
     * @return array<int, ?string>
     */
    private function storedDates(?ProductionOrder $order): array
    {
        if (! $order) {
            return [];
        }

        return ProductionOrderDetail::where('production_order_id', $order->id)
            ->where('model_type', Process::class)
            ->whereNull('destination')
            ->get()
            ->mapWithKeys(fn ($detail) => [(int) $detail->model_id => $detail->settings->date ?? null])
            ->all();
    }

    /**
     * La curva que el lote tendría: por cada producto enviado de un destino que ya existe, las tallas guardadas con las enviadas encima
     * (la edición manda solo las tallas que cambiaron).
     *
     * @param  array<int, mixed>  $details
     * @return array<int, mixed>
     */
    private function effectiveDetails(array $details, ProductionOrder $order): array
    {
        $stored = ProductionOrderDetail::with('production_order_detail_quantities')
            ->where('production_order_id', $order->id)
            ->where('model_type', Product::class)
            ->get()
            ->keyBy(fn ($detail) => (string) $detail->destination);

        return array_map(function ($detail) use ($stored) {
            if (! is_array($detail) || ($detail['model_type'] ?? null) !== Product::class || ! ($current = $stored->get((string) ($detail['destination'] ?? '')))) {
                return $detail;
            }

            $sizes = $current->production_order_detail_quantities
                ->mapWithKeys(fn ($row) => [(int) $row->size_id => ['size_id' => (int) $row->size_id, 'quantity' => (int) $row->quantity]])
                ->all();

            foreach ((array) ($detail['sizes'] ?? []) as $size) {
                if (is_array($size) && isset($size['size_id'])) {
                    $sizes[(int) $size['size_id']] = ['size_id' => (int) $size['size_id'], 'quantity' => (int) ($size['quantity'] ?? 0)];
                }
            }

            return ['sizes' => array_values($sizes)] + $detail;
        }, $details);
    }

    /**
     * Si lo que llegó cambia algo del lote guardado: cabecera, color, tela, tallas por destino, fechas de proceso o reasignación.
     *
     * @param  array<int, mixed>  $details
     */
    private function changesAnything(ProductionOrder $order, array $details, ?string $place): bool
    {
        if ($this->boolean('reasigned_curve')) {
            return true;
        }

        $header = [];

        foreach (['technical_sheet_id', 'cut', 'status', 'production_place', 'supplier_id', 'priority', 'settings'] as $field) {
            // En BLESS el proveedor no aplica: se guarda vacío aunque llegue
            if ($this->has($field) && ! ($field === 'supplier_id' && $place === ProductionOrder::BLESS)) {
                $header[$field] = $field === 'cut' ? mb_strtoupper(trim((string) $this->input($field)), 'UTF-8') : $this->input($field);
            }
        }

        $stored = [];

        if ($this->has('color_id')) {
            $header['color_id'] = $this->input('color_id');
            $stored['color_id'] = $order->color->first()?->id;
        }

        if ($header && ! app(PartialUpdateService::class)->unchanged($order, $header, $stored)) {
            return true;
        }

        $stored_dates = $this->storedDates($order);
        $stored_details = ProductionOrderDetail::with('production_order_detail_quantities')->where('production_order_id', $order->id)->get();

        foreach ($details as $detail) {
            if (! is_array($detail)) {
                continue;
            }

            $type = $detail['model_type'] ?? null;

            if ($type === Process::class) {
                if ((data_get($detail, 'settings.date') ?: null) !== ($stored_dates[(int) ($detail['model_id'] ?? 0)] ?? null)) {
                    return true;
                }

                continue;
            }

            if ($type === Product::class) {
                $current = $stored_details->first(fn ($row) => $row->model_type === Product::class && (string) $row->destination === (string) ($detail['destination'] ?? ''));
                $sent = collect($detail['sizes'] ?? [])->filter(fn ($size) => is_array($size))->mapWithKeys(fn ($size) => [(int) ($size['size_id'] ?? 0) => (int) ($size['quantity'] ?? 0)]);

                if (! $current) {
                    if ($sent->sum() > 0) {
                        return true;
                    }

                    continue;
                }

                if ((int) $current->model_id !== (int) ($detail['model_id'] ?? 0)) {
                    return true;
                }

                $saved = $current->production_order_detail_quantities->mapWithKeys(fn ($row) => [(int) $row->size_id => (int) $row->quantity]);

                if ($sent->contains(fn ($quantity, $size_id) => (int) $saved->get($size_id, 0) !== $quantity)) {
                    return true;
                }

                continue;
            }

            $current = filled($detail['id'] ?? null) ? $stored_details->firstWhere('id', (int) $detail['id']) : null;

            if (! $current || $current->model_type !== $type || (int) $current->model_id !== (int) ($detail['model_id'] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un id que llega como lista ya tiene su error: no se revisa nada más con un valor que no es el enviado
            if (collect($validator->failed())->contains(fn ($rules, $attribute) => isset($rules['Integer']) && is_array($this->input($attribute)))) {
                return;
            }

            $editing = $this->editing();
            $order = $this->order();

            // Aquí settings solo lleva la prioridad: las líneas del trazo (largo y cantidad) tienen sus reglas en la orden de producción
            if (collect($this->input('settings'))->contains(fn ($item) => is_array($item) && array_key_exists('large', $item))) {
                $validator->errors()->add('settings', 'Las líneas del trazo se editan desde la orden de producción.');
            }

            // Un id que no existe (o de un lote eliminado) no se edita
            if ($editing && ! $order) {
                if (! $validator->errors()->has('id')) {
                    $validator->errors()->add('id', 'La orden de producción no existe.');
                }

                return;
            }

            $input_details = $this->input('production_order_details', []);
            $details = is_array($input_details) ? $input_details : [];

            if ($editing) {
                $sent_anything = collect(self::HEADER_FIELDS)->contains(fn ($field) => $this->has($field)) || $this->has('production_order_details') || $this->boolean('reasigned_curve');

                if (! $sent_anything) {
                    $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                    return;
                }

                // La ficha es la guardada: un lote no cambia de ficha
                if ($this->has('technical_sheet_id') && $this->integer('technical_sheet_id') !== (int) $order->technical_sheet_id) {
                    $validator->errors()->add('technical_sheet_id', 'No se puede cambiar la ficha de un lote.');
                }
            }

            // Lo que el lote tendría: lo enviado o, si no llega, lo guardado
            $sheet_id = $editing ? (int) $order->technical_sheet_id : $this->integer('technical_sheet_id');
            $status = $this->has('status') ? $this->input('status') : $order?->status;
            $place = $this->has('production_place') ? $this->input('production_place') : $order?->production_place;
            $supplier_id = $this->has('supplier_id') ? $this->input('supplier_id') : $order?->supplier_id;
            $color_id = $this->has('color_id') ? (int) $this->input('color_id') : (int) $order?->color->first()?->id;
            $stored_dates = $this->storedDates($order);

            if ($this->boolean('reasigned_curve')) {
                if ($receiver_error = app(ProductionOrderCurveService::class)->receiverError($status)) {
                    $validator->errors()->add('reassigned_origins', $receiver_error);
                }

                $started_orders = app(ProductionOrderCurveService::class)->startedAmong(collect($this->input('reassigned_origins'))->pluck('production_order_id')->all());

                $reassign_origins = $this->input('reassigned_origins');

                foreach (app(ProductionOrderCurveService::class)->reassignmentErrors(is_array($reassign_origins) ? $reassign_origins : [], $this->id ? (int) $this->id : null) as $index => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("reassigned_origins.$index.reassigned_details", $message);
                    }
                }

                // La reasignación es total: el lote queda exactamente con lo que recibe (esta ruta no quita destinos: removed_details no cuenta)
                if ($curve_error = app(ProductionOrderCurveService::class)->receivedCurveError(is_array($reassign_origins) ? $reassign_origins : [], $this->input('production_order_details'), $this->id ? (int) $this->id : null)) {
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

            // Cada detalle que llega con id debe ser de esta orden; una orden nueva no trae ninguno
            $sent_ids = [];

            foreach ($details as $index => $item) {
                if (is_array($item) && filled($item['id'] ?? null)) {
                    $sent_ids[$index] = $item['id'];
                }
            }

            if ($sent_ids) {
                $own_details = $this->id
                    ? ProductionOrderDetail::where('production_order_id', (int) $this->id)->whereIn('id', array_filter($sent_ids, 'is_numeric'))->get()->keyBy('id')
                    : collect();

                foreach ($sent_ids as $index => $detail_id) {
                    $own_detail = is_numeric($detail_id) ? $own_details->get((int) $detail_id) : null;

                    if (! $own_detail) {
                        $validator->errors()->add("production_order_details.$index.id", 'El detalle no pertenece a esta orden.');

                        continue;
                    }

                    // Una fila guardada no cambia de tipo, ni una curva de destino, ni una fecha de proceso: con su id solo se
                    // editan sus datos (la tela sí se cambia por otra tela en su misma fila)
                    $sent_detail = $details[$index];
                    $other_type = ($sent_detail['model_type'] ?? null) !== $own_detail->model_type;
                    $other_destination = $own_detail->model_type === Product::class && array_key_exists('destination', $sent_detail) && $sent_detail['destination'] !== $own_detail->destination;
                    $other_process = $own_detail->model_type === Process::class && (int) ($sent_detail['model_id'] ?? 0) !== (int) $own_detail->model_id;

                    if ($other_type || $other_destination || $other_process) {
                        $validator->errors()->add("production_order_details.$index.id", match (true) {
                            $other_type => 'El detalle es de otro tipo: no se puede cambiar.',
                            $other_destination => "El detalle es la curva del destino {$own_detail->destination}: no se puede pasar a otro destino.",
                            default => 'El detalle es la fecha de otro proceso: no se puede cambiar de proceso.',
                        });
                    }
                }
            }

            // Un lote cancelado no se reactiva; uno ya empezado no cambia de estado ni de curva, ni recibe curva reasignada
            $curve_service = app(ProductionOrderCurveService::class);

            if ($order?->status === ProductionOrder::CANCELLED && $this->has('status') && $this->input('status') !== ProductionOrder::CANCELLED) {
                $validator->errors()->add('status', 'Una orden cancelada no se puede reactivar.');
            }

            // Solo una ficha En revisión o Aprobado admite lotes nuevos, y un lote no pasa a Aprobado si su ficha no lo está
            $sheets = app(ProductionOrderSheetService::class);

            if (! $editing && $sheet_error = $sheets->creationError($sheet_id)) {
                $validator->errors()->add('technical_sheet_id', $sheet_error);
            } elseif ($this->has('status') && $this->input('status') === ProductionOrder::APPROVED && $order?->status !== ProductionOrder::APPROVED
                && $sheet_error = $sheets->approvalError($sheet_id)) {
                $validator->errors()->add('status', $sheet_error);
            }

            if ($order && $curve_service->isStarted($order->id)) {
                foreach ($curve_service->startedChanges($order, $this->has('status') ? $this->input('status') : null, $this->effectiveDetails($details, $order), $this->boolean('reasigned_curve'), $this->has('cut') ? $this->input('cut') : null) as $change) {
                    $validator->errors()->add(match ($change['field']) {
                        'status' => 'status',
                        'cut' => 'cut',
                        'curve' => $change['destination'] ? 'curve.'.$change['destination'] : 'curve',
                        default => 'reassigned_origins',
                    }, $change['message']);
                }
            }

            $current_cut = $this->has('cut') ? mb_strtoupper(trim((string) $this->cut), 'UTF-8') : '';

            if ($sheet_id && $current_cut && ! $validator->errors()->has('cut')) {
                // Los lotes borrados conservan su letra: cuentan igual que los demás. Uno nuevo además es consecutivo
                if ($this->id === null) {
                    if ($cut_error = $sheets->newCutError($sheet_id, $current_cut)) {
                        $validator->errors()->add('cut', $cut_error);
                    }
                } elseif ($current_cut !== mb_strtoupper(trim((string) $order->cut), 'UTF-8')) {
                    // La letra es parte del nombre del lote y la del lote nuevo sale de la más alta usada: no se cambia
                    $validator->errors()->add('cut', 'No se puede cambiar la letra de un lote.');
                }
            }

            // Un lote nuevo necesita tela y curva; al editar se conservan las guardadas
            if (! $editing) {
                if (! collect($details)->contains(fn ($detail) => ($detail['model_type'] ?? null) === Supply::class)) {
                    $validator->errors()->add('fabric_id', __('validation.required'));
                }

                if (! collect($details)->contains(fn ($detail) => ($detail['model_type'] ?? null) === Product::class)) {
                    $validator->errors()->add('curve', __('validation.required'));
                }
            }

            // Editar la curva no deja el lote sin unidades (si además recibe curva de otro lote, esas unidades entran después)
            if ($editing && ! $this->boolean('reasigned_curve') && ! $validator->errors()->has('curve')
                && collect($details)->contains(fn ($detail) => is_array($detail) && ($detail['model_type'] ?? null) === Product::class)
                && $empty_error = $curve_service->emptyCurveError($order->id, $details)) {
                $validator->errors()->add('curve', $empty_error);
            }

            // Lugar y proveedor van en pareja: el satélite exige proveedor
            if ($editing && $place === ProductionOrder::SATELITE && empty($supplier_id)) {
                $validator->errors()->add('supplier_id', 'Debes elegir el satélite.');
            }

            $technical_sheet = TechnicalSheet::with(['products'])->find($sheet_id);
            $stored_details = $editing ? ProductionOrderDetail::where('production_order_id', $order->id)->get() : collect();
            $fabric_id = (int) $order?->fabric?->model_id;

            // Dentro del mismo envío no se repite el id de un detalle, el destino de una curva, un insumo ni un proceso: lo guardado
            // solo se compara con lo guardado, y el segundo chocaría al escribir con el primero ya escrito
            $sent = [];
            $repeated = false;

            foreach ($details as $index => $detail) {
                if (! is_array($detail)) {
                    continue;
                }

                $type = is_string($detail['model_type'] ?? null) ? $detail['model_type'] : '';
                $sent_destination = is_string($detail['destination'] ?? null) ? $detail['destination'] : '';
                $cell = match ($type) {
                    Product::class => $sent_destination ? "curve.$sent_destination" : 'curve',
                    Supply::class => 'fabric_id',
                    // La celda de la fecha de un proceso se busca por el id del proceso
                    Process::class => 'production_order_details.'.(is_scalar($detail['model_id'] ?? null) ? $detail['model_id'] : $index).'.settings.date',
                    default => "production_order_details.$index.model_id",
                };
                $keys = [];

                if (is_scalar($detail['id'] ?? null) && filled($detail['id'])) {
                    $keys['id:'.$detail['id']] = ["production_order_details.$index.id", 'El detalle está repetido en el envío.'];
                }

                if ($type === Product::class && $sent_destination) {
                    $keys['curve:'.$sent_destination] = [$cell, "La curva del destino $sent_destination está repetida en el envío."];
                } elseif (in_array($type, [Supply::class, Process::class], true) && is_scalar($detail['model_id'] ?? null)) {
                    $keys[$type.':'.$detail['model_id']] = [$cell, 'Está repetido en el envío.'];
                }

                foreach ($keys as $key => [$field, $message]) {
                    if (isset($sent[$key])) {
                        $validator->errors()->add($field, $message);
                        $repeated = true;
                    }

                    $sent[$key] = true;
                }
            }

            if ($repeated) {
                return;
            }

            $sent_fabric = false;

            foreach ($details as $index => $detail) {
                $model = $detail['model_type'] ?? null;
                $destination = $detail['destination'] ?? null;

                // Cada error va a la celda que lo muestra en Gestión de producción
                $cell = match ($model) {
                    Product::class => $destination ? "curve.$destination" : 'curve',
                    Supply::class => 'fabric_id',
                    Color::class => 'color_id',
                    default => "production_order_details.$index.model_id",
                };

                if (! $model || ! class_exists($model)) {
                    $validator->errors()->add($cell, 'El tipo de modelo no es válido.');

                    continue;
                }

                if (! isset($detail['model_id']) || ! is_scalar($detail['model_id'])) {
                    $validator->errors()->add($cell, 'No hay identificador del detalle.');

                    continue;
                }

                if (! $model::whereKey($detail['model_id'])->exists()) {
                    $validator->errors()->add($cell, 'El modelo seleccionado no existe.');

                    continue;
                }

                if ($model === Piece::class && $piece_error = $sheets->pieceQuantityError(data_get($detail, 'settings.quantity'))) {
                    $validator->errors()->add("production_order_details.$index.settings.quantity", $piece_error);

                    continue;
                }

                if ($model === Product::class) {
                    $size_errors = app(ProductionOrderCurveService::class)->sizeErrors($detail['sizes'] ?? null);

                    foreach ($size_errors as $size_error) {
                        $validator->errors()->add($cell, $size_error);
                    }

                    if ($size_errors) {
                        continue;
                    }

                    // Solo tallas de la marca del producto, más las que ya tengan este lote o los lotes de origen
                    if ($brand_error = app(ProductionOrderCurveService::class)->brandSizeError($detail['sizes'], Product::find($detail['model_id'])?->trademark_id, collect([$this->input('id')])->merge(collect($this->input('reassigned_origins'))->pluck('production_order_id'))->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->all())) {
                        $validator->errors()->add($cell, $brand_error);

                        continue;
                    }

                    if (empty($destination)) {
                        $validator->errors()->add($cell, 'El destino es obligatorio para los productos.');
                    }

                    // NACIONAL y MEDELLIN llevan el producto de la ficha; STARA, uno de sus productos STARA
                    if ($product_error = $sheets->productError($technical_sheet, $destination, $detail['model_id'])) {
                        $validator->errors()->add($cell, $product_error);
                    }

                    // Al editar, la curva de un destino que ya existe se cambia con su id: sin id se duplicaría la fila
                    if ($editing && $destination && empty($detail['id']) && $stored_details->contains(fn ($row) => $row->model_type === Product::class && $row->destination === $destination)) {
                        $validator->errors()->add($cell, "Ya existe la curva del destino $destination: envía su id para cambiarla.");

                        continue;
                    }

                    if ((array_sum(array_column($detail['sizes'], 'quantity')) === 0) && ($detail['id'] ?? null) === null) {
                        $validator->errors()->add(
                            "curve.$destination",
                            'Es obligatorio ingresar curva.'
                        );

                        continue;
                    }
                }

                if ($model === Supply::class) {
                    if (! empty($detail['model_id'])) {
                        $supply = Supply::with('supply_type')->find($detail['model_id']);
                        $supply_type = $supply->supply_type->first();

                        if (! $supply_type) {
                            $validator->errors()->add('fabric_id', 'El insumo seleccionado no tiene tipo de insumo.');

                            continue;
                        }

                        $settings = $supply_type->settings;

                        if (empty($settings->in_production_order) && ($settings->paragraph ?? null) !== 'fabric') {
                            $validator->errors()->add(
                                'fabric_id',
                                'El tipo de insumo no es apto para asociar una orden de producción'
                            );
                        }

                        // Al editar, la tela que ya tiene el lote se cambia con el id de su detalle: sin id se duplicaría la fila
                        if ($editing && ($settings->paragraph ?? null) === 'fabric' && empty($detail['id']) && $order->fabric) {
                            $validator->errors()->add('fabric_id', 'El lote ya tiene tela: envía el id de su detalle para cambiarla.');

                            continue;
                        }

                        if (($settings->paragraph ?? null) === 'fabric') {
                            // El lote lleva una sola tela
                            if ($sent_fabric) {
                                $validator->errors()->add('fabric_id', 'El lote lleva una sola tela: envía solo una.');

                                continue;
                            }

                            $sent_fabric = true;
                            $fabric_id = (int) $detail['model_id'];
                        }
                    }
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

                if ($model === Process::class) {
                    $process = Process::with(['before_processes', 'after_processes'])->find($detail['model_id']);

                    if (! $process) {
                        continue;
                    }

                    $current_date = data_get($detail, 'settings.date');
                    $saved_date = $stored_dates[(int) $process->id] ?? null;

                    // Con trabajo hecho en el proceso (completo o a medias), la fecha que tenía no se cambia ni se quita
                    if ($saved_date && $current_date !== $saved_date && $editing
                        && app(ProductionPlanService::class)->workedInProcess($this->integer('id'), $process->id)) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", "Esta referencia ya se trabajó en {$process->name}: su fecha no se puede cambiar.");

                        continue;
                    }

                    // Una orden cancelada no se programa: no admite fecha nueva ni cambiada en ningún proceso (quitarla sí se puede)
                    if ($current_date && $current_date !== $saved_date && $status === ProductionOrder::CANCELLED) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", 'Una orden cancelada no se puede programar: no admite fecha en ningún proceso.');

                        continue;
                    }

                    if (! $current_date) {
                        continue;
                    }

                    // Un lote cuyas unidades ya están todas en procesos posteriores pasó de largo: no se le pone fecha aquí
                    if ($editing && $current_date !== $saved_date) {
                        $standing = app(ProductionPlanService::class)->standing($order, $process);

                        if ($standing['status'] === ProductionPlanService::AHEAD) {
                            $validator->errors()->add("production_order_details.$process->id.settings.date", "Este lote ya pasó de {$process->name}: sus unidades están en ".implode(', ', $standing['processes']).'.');

                            continue;
                        }
                    }

                    // Solo se revisa la fecha nueva o cambiada: las que ya estaban no impiden guardar otros datos

                    // El lote solo pasa por los procesos de su lugar de producción (la rama de satélite o la de la empresa)
                    if ($current_date !== $saved_date
                        && ($error = $this->branchError($place, $sheet_id, $this->has('cut') ? (string) $this->input('cut') : $order?->cut, $process))) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", $error);

                        continue;
                    }

                    if ($current_date !== $saved_date
                        && ($error = ProductionOrder::planningError($sheet_id, $process))) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", $error);

                        continue;
                    }

                    // Una fecha nueva o cambiada no puede haber pasado; hoy, solo antes o durante el turno del proceso
                    if ($current_date !== $saved_date
                        && ($error = app(ProductionPlanService::class)->dateError($process, $current_date))) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", $error);

                        continue;
                    }

                    // La fecha de un proceso vecino es la enviada o, si no viene en el envío, la guardada.
                    // Varios procesos del lote pueden ir el mismo día (p. ej. Corte rápido y Alistamiento urgente)
                    $sent_dates = collect($details)
                        ->filter(fn ($other_detail) => is_array($other_detail) && ($other_detail['model_type'] ?? null) === Process::class)
                        ->mapWithKeys(fn ($other_detail) => [(int) ($other_detail['model_id'] ?? 0) => data_get($other_detail, 'settings.date')])
                        ->all();
                    $dates = $sent_dates + $stored_dates;

                    foreach ($process->before_processes ?? [] as $before_process) {
                        $before_date = $dates[(int) $before_process->id] ?? null;

                        if ($before_date && $current_date < $before_date) {
                            $validator->errors()->add(
                                "production_order_details.$process->id.settings.date",
                                "La fecha de programación del proceso {$process->name} no puede ser anterior a la fecha de programación del proceso {$before_process->name}."
                            );
                        }
                    }

                    foreach ($process->after_processes ?? [] as $after_process) {
                        $after_date = $dates[(int) $after_process->id] ?? null;

                        if ($after_date && $current_date > $after_date) {
                            $validator->errors()->add(
                                "production_order_details.$process->id.settings.date",
                                "La fecha de programación del proceso {$process->name} no puede ser posterior a la fecha de programación del proceso {$after_process->name}."
                            );
                        }
                    }
                }
            }

            // El color es de la tela del lote: la enviada o, si no llega, la guardada (y al revés)
            if (($this->has('color_id') || $fabric_id !== (int) $order?->fabric?->model_id) && $fabric_id && $color_id) {
                $fabric = Supply::find($fabric_id);

                if ($fabric && ! $fabric->related(Color::class)->where('id', $color_id)->exists()) {
                    $validator->errors()->add('color_id', 'El color seleccionado no esta asociado a la tela.');
                }
            }

            if ($editing && $validator->errors()->isEmpty() && ! $this->changesAnything($order, $details, $place)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['pocket_fabric' => $this->boolean('pocket_fabric')]);
        $this->merge(['reasigned_curve' => $this->boolean('reasigned_curve')]);
    }
}
