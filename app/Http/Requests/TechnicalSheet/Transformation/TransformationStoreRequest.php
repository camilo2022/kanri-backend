<?php

namespace App\Http\Requests\TechnicalSheet\Transformation;

use App\Models\BackType;
use App\Models\BootType;
use App\Models\Collection;
use App\Models\Color;
use App\Models\File;
use App\Models\GarmentType;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\Subcategory;
use App\Models\Subgroup;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Models\Typology;
use App\Models\WaistbandType;
use App\Models\WashTone;
use App\Models\YokeType;
use App\Services\PermissionService;
use App\Services\ProductionOrderSheetService;
use App\Services\ProductivityDetailService;
use App\Services\TechnicalSheetContentService;
use App\Services\TechnicalSheetDetailSettingsService;
use App\Services\TechnicalSheetStatusService;
use App\Services\ProductionOrderCurveService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Validator as Valid;
use Override;

class TransformationStoreRequest extends FormRequest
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
        return ['technical_sheets.transformations.store'];
    }

    public function rules(): array
    {
        return [
            'technical_sheet_id' => ['required', 'exists:technical_sheets,id'],
            'reasigned_curve' => ['nullable', 'boolean'],
            'reassigned_origins' => ['nullable', 'required_if:reasigned_curve,true', 'array', 'min:1'],
            'reassigned_origins.*.production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'reassigned_origins.*.selected_rows' => ['required', 'array', 'min:1'],
            'reassigned_origins.*.selected_rows.*' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
            'reassigned_origins.*.reassigned_details' => ['required', 'array', 'min:1'],
            'product' => ['required', 'array'],
            'product.code' => ['required', 'string', 'max:20', 'unique:products,code'],
            'product.trademark_id' => ['required', 'exists:subitems,id,item_id,' . Trademark::ITEM_ID . ',deleted_at,NULL'],
            'product.subcategory_id' => ['required', 'exists:subitems,id,item_id,' . Subcategory::ITEM_ID . ',deleted_at,NULL'],
            'product_stara' => ['nullable', 'array'],
            'product_stara.code' => ['required_with:product_stara', 'string', 'max:20', 'unique:products,code'],
            'product_stara.trademark_id' => ['required_with:product_stara', 'exists:subitems,id,item_id,' . Trademark::ITEM_ID . ',deleted_at,NULL'],
            'product_stara.subcategory_id' => ['required_with:product_stara', 'same:product.subcategory_id', 'exists:subitems,id,item_id,' . Subcategory::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet' => ['required', 'array'],
            'technical_sheet.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:now'],
            'technical_sheet.status' =>  ['required', 'in:' . implode(',', [TechnicalSheet::PENDING, TechnicalSheet::REVIEW, TechnicalSheet::APPROVED, TechnicalSheet::CANCELLED])],
            'technical_sheet.code' => ['required', 'string', 'uppercase', 'max:11', 'unique:technical_sheets,code,' . $this->input('id') . ',id'],
            'technical_sheet.collection_id' => ['required', 'exists:subitems,id,item_id,' . Collection::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.garment_type_id' => ['required', 'exists:subitems,id,item_id,' . GarmentType::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.subgroup_id' => ['required', 'exists:subitems,id,item_id,' . Subgroup::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.wash_tone_id' => ['required', 'exists:subitems,id,item_id,' . WashTone::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.color_id' => ['required', 'exists:subitems,id,item_id,' . Color::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.waistband_type_id' => ['required', 'exists:subitems,id,item_id,' . WaistbandType::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.measure_of_waistband' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
            'technical_sheet.boot_type_id' => ['required', 'exists:subitems,id,item_id,' . BootType::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.yoke_type_id' => ['required', 'exists:subitems,id,item_id,' . YokeType::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.back_type_id' => ['required', 'exists:subitems,id,item_id,' . BackType::ITEM_ID . ',deleted_at,NULL'],
            'technical_sheet.pattern_maker_id' => ['required',  'exists:employees,id,deleted_at,NULL'],
            'technical_sheet.physical_sample' => ['required', 'boolean'],
            'technical_sheet.number_of_buttons' => ['required', 'integer', 'min:0', 'max:50'],
            'technical_sheet.observation' =>  ['nullable', 'string', 'max:1000'],
            'technical_sheet.description' =>  ['nullable', 'string', 'max:1000'],
            'technical_sheet.photo_d' => ['required', 'array'],
            'technical_sheet.photo_d.file' => ['sometimes', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'technical_sheet.photo_t' => ['required', 'array'],
            'technical_sheet.photo_t.file' => ['sometimes', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'technical_sheet.supplies' => ['required', 'array'],
            'technical_sheet.technical_sheet_details' => ['required', 'array'],
            'technical_sheet.technical_sheet_details.*' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.status' => ['required', 'in:'.implode(',', [TechnicalSheetDetail::PENDING, TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])],
            'technical_sheet.technical_sheet_details.*.typology' => ['nullable', 'exists:subitems,id,item_id,'.Typology::ITEM_ID.',deleted_at,NULL'],
            'technical_sheet.technical_sheet_details.*.settings' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.settings.dinamic' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.settings.dinamic.values' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.settings.dinamic.insert_values' => ['required_with:technical_sheet_details.*.settings.dinamic', 'boolean'],
            'technical_sheet.technical_sheet_details.*.settings.static' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.settings.static.values' => ['sometimes', 'array'],
            'technical_sheet.technical_sheet_details.*.settings.static.insert_values' => ['required_with:technical_sheet_details.*.settings.static', 'boolean'],
            'production_order.cut' => ['required', 'string', 'regex:/^[A-Z]$/'],
            'production_order.status' =>  ['required', 'in:' . implode(',', [ProductionOrder::PENDING, ProductionOrder::APPROVED])],
            'production_order.production_order_details' => ['required', 'array', 'min:1', 'max:5'],
            'production_order.production_order_details.*.model_type' => ['required',  'in:' . Product::class],
            'production_order.production_order_details.*.model_id' => ['nullable', 'numeric'],
            'production_order.production_order_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
        ];
    }

    public function messages(): array
    {
        return [
            'production_order.cut.regex' => 'Debe ser una sola letra de la A a la Z.',
        ];
    }

    public function attributes(): array
    {
        return [
            'product.code' => 'Código de la Referencia del Producto',
            'product.trademark_id' => 'Marca',
            'product.subcategory_id' => 'Subcategoría',
            'technical_sheet.date' => 'Fecha de aprobación del producto',
            'technical_sheet.collection_id' => 'Identificador de la colección',
            'technical_sheet.garment_type_id' => 'Identificador del tipo de prenda',
            'technical_sheet.subgroup_id' => 'Identificador del subgrupo',
            'technical_sheet.wash_tone_id' => 'Identificador del tono de lavado',
            'technical_sheet.color_id' => 'Identificador del color',
            'technical_sheet.waistband_type_id' => 'Identificador del tipo de pretina',
            'technical_sheet.measure_of_waistband' => 'Medida de la pretina',
            'technical_sheet.boot_type_id' => 'Identificador del tipo de bota',
            'technical_sheet.yoke_type_id' => 'Identificador del tipo de cotilla',
            'technical_sheet.back_type_id' => 'Identificador del tipo de trasero',
            'technical_sheet.pattern_maker_id' => 'Identificador del patronista',
            'technical_sheet.physical_sample' => 'Indicador de muestra física',
            'technical_sheet.number_of_buttons' => 'Número de botones',
            'technical_sheet.observation' =>  'Observación',
            'technical_sheet.description' =>  'Descripción',
            'technical_sheet.photo_d' => 'Foto delantera',
            'technical_sheet.photo_t' => 'Foto trasera'
        ];
    }

    protected function resolveRule(string $rule): string
    {
        if (!is_string($rule)) {
            return $rule;
        }

        preg_match_all(
            '/([A-Za-z\\\\]+)::([A-Z_]+)/',
            $rule,
            $matches,
            PREG_SET_ORDER
        );

        foreach ($matches as $match) {

            $fullConstant = "{$match[1]}::{$match[2]}";

            if (defined($fullConstant)) {

                $rule = str_replace(
                    $fullConstant,
                    constant($fullConstant),
                    $rule
                );
            }
        }

        return $rule;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // La ficha nace con su lote: queda En revisión o Aprobado, y Aprobado solo con todos sus procesos Aprobado
            if (! $validator->errors()->has('technical_sheet.status')) {
                $status_error = app(ProductionOrderSheetService::class)->newSheetError($this->input('technical_sheet.status'));

                if (! $status_error && $this->input('technical_sheet.status') === TechnicalSheet::APPROVED) {
                    $status_error = app(TechnicalSheetStatusService::class)->approvedError(
                        collect($this->input('technical_sheet.technical_sheet_details'))->map(fn ($detail) => is_array($detail) ? ($detail['status'] ?? null) : null)
                    );
                }

                if ($status_error) {
                    $validator->errors()->add('technical_sheet.status', $status_error);
                }
            }

            // Una foto que llega por su id (sin archivo nuevo) se copia a la ficha nueva: solo puede ser la de la ficha de origen
            $origin = TechnicalSheet::with(['photo_d', 'photo_t'])->find($this->input('technical_sheet_id'));

            foreach (['photo_d', 'photo_t'] as $photo) {
                $photo_id = $this->input("technical_sheet.$photo.id");

                if (! $this->hasFile("technical_sheet.$photo.file") && filled($photo_id) && (int) $photo_id !== (int) $origin?->{$photo}?->id) {
                    $validator->errors()->add("technical_sheet.$photo.file", 'La foto no es de la ficha de origen.');
                }
            }

            // Procesos e insumos de la ficha: lo que dicen ser y, si están desactivados, solo los que la ficha ya tenía
            $content_errors = app(TechnicalSheetContentService::class)->errors($this->input('technical_sheet.technical_sheet_details'), $this->input('technical_sheet.supplies'), TechnicalSheet::find($this->input('technical_sheet_id')), 'technical_sheet.');

            foreach ($content_errors as $key => $message) {
                $validator->errors()->add($key, $message);
            }

            if ($content_errors) {
                return;
            }

            if (app(TechnicalSheetDetailSettingsService::class)->validate($validator, $this->input('technical_sheet.technical_sheet_details'), 'technical_sheet.technical_sheet_details')) {
                return;
            }

            if ($this->boolean('reasigned_curve')) {
                $started_orders = app(ProductionOrderCurveService::class)->startedAmong(collect($this->input('reassigned_origins'))->pluck('production_order_id')->all());

                $reassign_origins = $this->input('reassigned_origins');

                foreach (app(ProductionOrderCurveService::class)->reassignmentErrors(is_array($reassign_origins) ? $reassign_origins : [], null) as $index => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("reassigned_origins.$index.reassigned_details", $message);
                    }
                }

                $cancelled_orders = ProductionOrder::whereIn('id', collect($this->input('reassigned_origins'))->pluck('production_order_id')->filter(fn ($id) => is_numeric($id)))
                    ->where('status', ProductionOrder::CANCELLED)
                    ->pluck('id')
                    ->all();

                foreach ($this->input('reassigned_origins') ?? [] as $index => $origin) {
                    if (in_array((int) ($origin['production_order_id'] ?? 0), $cancelled_orders, true)) {
                        $validator->errors()->add("reassigned_origins.$index.production_order_id", 'No se puede transformar un lote Cancelado.');
                    } elseif (in_array((int) ($origin['production_order_id'] ?? 0), $started_orders, true)) {
                        $validator->errors()->add(
                            "reassigned_origins.$index.production_order_id",
                            'No se puede reasignar curva de un lote que ya se empezó a trabajar o está programado.'
                        );
                    }
                }
            }

            // Lo que va en secuencia (operaciones o subprocesos) necesita en la ficha alguno de sus anteriores
            $keys = collect($this->input('technical_sheet.technical_sheet_details', []))
                ->map(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''))
                ->unique()
                ->values();

            foreach (app(ProductivityDetailService::class)->sheetSequenceErrors($keys, $this->integer('technical_sheet.wash_tone_id') ?: null) as $id => $message) {
                $validator->errors()->add("technical_sheet.technical_sheet_details.$id", $message);
            }

            $trademark_id = $this->input('product.trademark_id');
            $code = $this->input('product.code');

            if (filled($trademark_id) && filled($code) && is_string($code)) {
                $trademark = Trademark::find($trademark_id);

                $is_valid = false;
                $messages = [];
                $expected_code = null;

                foreach ($trademark?->settings?->validations ?? [] as $item) {
                    if (! empty($item->deleted_at)) {
                        continue;
                    }

                    // En transformaciones no hay muestras: la referencia es la real, sin guion
                    if (! str_contains($code, '-') && @preg_match($item->regex, $code) === 1) {
                        $is_valid = true;

                        // El formato de la marca dice el prefijo y los números: el guion va entre los dos
                        preg_match_all('/([A-Za-z0-9]+)(?:\[0-9\]|\\\\d)\{(\d+)\}/', $item->regex, $formats, PREG_SET_ORDER);

                        foreach ($formats as [, $prefix, $digits]) {
                            if (str_starts_with($code, $prefix) && strlen($code) === strlen($prefix) + (int) $digits) {
                                $expected_code = $prefix.'-'.substr($code, strlen($prefix));
                                break;
                            }
                        }

                        break;
                    }

                    $messages[] = $item->message;
                }

                if (! $is_valid) {
                    $validator->errors()->add(
                        'product.code',
                        "No cumple con ninguna de las validaciones:\n• " .
                            implode("\n• ", $messages)
                    );
                } elseif ($expected_code && $this->input('technical_sheet.code') !== $expected_code) {
                    $validator->errors()->add(
                        'technical_sheet.code',
                        "El código de la ficha técnica debe ser {$expected_code}."
                    );
                }
            }

            $product_stara = is_array($this->input('product_stara')) ? $this->input('product_stara') : [];

            if (!empty($product_stara) && filled($product_stara['code'] ?? null) && is_string($product_stara['code'])) {
                $validations = collect(Trademark::find($product_stara['trademark_id'] ?? null)?->settings?->validations ?? [])->reject(fn ($item) => ! empty($item->deleted_at));

                if (!$validations->contains(fn ($item) => @preg_match($item->regex, $product_stara['code']) === 1)) {
                    $validator->errors()->add(
                        'product_stara.code',
                        "No cumple con ninguna de las validaciones:\n• " . $validations->pluck('message')->implode("\n• ")
                    );
                }
            }

            if (!empty($product_stara)) {

                if (
                    Product::where('code', $product_stara['code'] ?? null)->exists()
                ) {
                    $validator->errors()->add(
                        "production_order_details..Product.STARA.model_id",
                        __('validation.unique')
                    );
                }
            }

            if (!empty($product_stara)) {
                if (
                    isset($code, $product_stara['code']) &&
                    $code === $product_stara['code']
                ) {
                    $validator->errors()->add(
                        "production_order_details." . Product::class . ".STARA.model_id",
                        'El código del producto STARA no puede ser igual al código del producto principal.'
                    );
                }

                if (
                    Product::where('code', $product_stara['code'] ?? null)->exists()
                ) {
                    $validator->errors()->add(
                        "production_order_details." . Product::class . ".STARA.model_id",
                        __('validation.unique')
                    );
                }
            }

            $supply_types = SupplyType::with('supplies')->where('settings->in_technical_sheet', true)->get();

            foreach ($supply_types as $supply_type) {
                $has_supplies = $supply_type->supplies
                    ->pluck('id')
                    ->intersect($this->input('technical_sheet.supplies', []))
                    ->isNotEmpty();

                if (!$has_supplies) {
                    $validator->errors()->add("supply.$supply_type->id", "Debe seleccionar un insumo de tipo {$supply_type->name}.");
                }
            }

            $supply_type_ids = [];

            foreach (is_array($this->input('technical_sheet.supplies')) ? $this->input('technical_sheet.supplies') : [] as $key => $supply_id) {
                if (! is_scalar($supply_id)) {
                    continue;
                }

                $supply_type_id = Supply::with('supply_type')->find($supply_id)?->supply_type->first()?->id;

                if ($supply_type_id && in_array($supply_type_id, $supply_type_ids)) {
                    $validator->errors()->add("supply.$supply_type_id", 'Solo se permite un insumo por tipo de insumo.');
                }

                $supply_type_ids[] = $supply_type_id;
            }

            $aux = [
                'D' => 'technical_sheet.photo_d.file',
                'T' => 'technical_sheet.photo_t.file',
            ];

            foreach ($aux as $suffix => $field) {
                $photo = $this->file($field);

                if ($this->hasFile($field)) {
                    $expectedName = $code . '-' . $suffix;

                    $filename = pathinfo(
                        $photo->getClientOriginalName(),
                        PATHINFO_FILENAME
                    );

                    if ($filename !== $expectedName) {
                        $validator->errors()->add(
                            $field,
                            "El archivo debe llamarse {$expectedName}."
                        );
                    }
                }
            }

            foreach (is_array($this->input('technical_sheet.technical_sheet_details')) ? $this->input('technical_sheet.technical_sheet_details') : [] as $detail) {

                $settings = $detail['settings'] ?? [];
                $id = $detail['model_id'] ?? null;

                if (!isset($settings['dinamic'])) {
                    continue;
                }

                $body = $settings['dinamic']['body'] ?? [];
                $values = $settings['dinamic']['values'] ?? [];
                $insertValues = $settings['dinamic']['insert_values'] ??  false;

                if ($insertValues && empty($values)) {
                    $validator->errors()->add(
                        "technical_sheet_details.$id.settings.dinamic.values",
                        'Si la tabla va a recibir informacion, debe agregar al menos una fila.'
                    );
                }

                foreach ($values as $in => $row) {

                    $rules = [];
                    $uniqueFields = [];

                    foreach ($body as $column) {

                        $field = $column['field'] ?? null;

                        if (!$field) {
                            continue;
                        }

                        $fieldRules = [];


                        foreach ($column['rules'] ?? [] as $rule) {

                            $rule = $this->resolveRule($rule);

                            if (is_string($rule) && str_starts_with($rule, 'unique')) {

                                $uniqueFields[] = $field;
                                continue;
                            }

                            $fieldRules[] = $rule;
                        }

                        $rules[$field] = $fieldRules;
                    }

                    $rules = collect($rules)
                        ->map(function ($fieldRules) {
                            return collect($fieldRules)
                                ->filter()
                                ->values()
                                ->map(function ($rule) {
                                    $rule = is_string($rule) ? $this->resolveRule($rule) : $rule;

                                    return $rule;
                                })
                                ->filter()
                                ->values()
                                ->toArray();
                        })
                        ->toArray();

                    $rowValidator = Valid::make(
                        $row,
                        $rules,
                        $this->messages()
                    );

                    if ($rowValidator->fails()) {

                        foreach ($rowValidator->errors()->messages() as $field => $messages) {

                            foreach ($messages as $message) {
                                if (isset($row['id'])) {
                                    $id_row = $row['id'];
                                    $validator->errors()->add(
                                        "technical_sheet_details.$id.settings.dinamic.values.$id_row.$field",
                                        $message
                                    );
                                } else {
                                    $validator->errors()->add(
                                        "technical_sheet_details.$id.settings.dinamic.values.$in.$field",
                                        $message
                                    );
                                }
                            }
                        }
                    }

                    foreach ($uniqueFields as $field) {

                        $seen = [];

                        foreach ($values as $in => $row) {

                            if (!array_key_exists($field, $row)) {
                                continue;
                            }

                            $value = $row[$field];

                            if ($value === null) {
                                continue;
                            }

                            if (isset($seen[$value])) {

                                if (isset($row['id'])) {
                                    $id_row = $row['id'];
                                    $validator->errors()->add(
                                        "technical_sheet_details.$id.settings.dinamic.values.$id_row.$field",
                                        __('validation.unique')
                                    );
                                } else {
                                    $validator->errors()->add(
                                        "technical_sheet_details.$id.settings.dinamic.values.$in.$field",
                                        __('validation.unique')
                                    );
                                }

                                continue;
                            }

                            $seen[$value] = true;
                        }
                    }
                }

                if (!isset($settings['static'])) {
                    continue;
                }

                $body = $settings['static']['body'] ?? [];
                $values = $settings['static']['values'] ?? [];
                $insertValues = $settings['static']['insert_values'] ?? false;

                if ($insertValues && empty($values)) {
                    $validator->errors()->add(
                        "technical_sheet_details.$id.settings.static.values",
                        'Si la tabla va a recibir informacion, debe rellenar los campos'
                    );
                }

                if (empty($values)) {
                    continue;
                }

                $rules = [];
                $uniqueFields = [];

                foreach ($body as $column) {

                    foreach ($column as $cell) {

                        if ($cell['cell'] === 'th') {
                            continue;
                        }

                        $field = $cell['field'] ?? null;

                        if (!$field) {
                            continue;
                        }

                        $fieldRules = [];

                        foreach ($cell['rules'] ?? [] as $rule) {

                            $rule = $this->resolveRule($rule);

                            if (is_string($rule) && str_starts_with($rule, 'unique')) {
                                $uniqueFields[] = $field;
                                continue;
                            }

                            $fieldRules[] = $rule;
                        }

                        $rules[$field] = $fieldRules;
                    }
                }

                $rules = collect($rules)
                    ->map(function ($fieldRules) {
                        return collect($fieldRules)
                            ->map(
                                fn($rule) =>
                                is_string($rule)
                                    ? $this->resolveRule($rule)
                                    : $rule
                            )
                            ->toArray();
                    })
                    ->toArray();

                $valueValidator = Valid::make(
                    $values,
                    $rules,
                    $this->messages()
                );

                if ($valueValidator->fails()) {

                    foreach ($valueValidator->errors()->messages() as $field => $messages) {

                        foreach ($messages as $message) {
                            $validator->errors()->add(
                                "technical_sheet_details.$id.settings.static.values.$field",
                                $message
                            );
                        }
                    }
                }

                foreach ($uniqueFields as $field) {

                    if (!array_key_exists($field, $row)) {
                        continue;
                    }

                    $duplicates = collect($values)
                        ->pluck($field)
                        ->filter(fn($value) => $value !== null)
                        ->duplicates();

                    if ($duplicates->contains($row[$field])) {
                        if (isset($row['id'])) {
                            $id_row = $row['id'];
                            $validator->errors()->add(
                                "technical_sheet_details.$id.settings.dinamic.values.$id_row.$field",
                                __('validation.unique')
                            );
                        } else {
                            $validator->errors()->add(
                                "technical_sheet_details.$id.settings.dinamic.values.$in.$field",
                                __('validation.unique')
                            );
                        }
                    }
                }
            }

            $empty = [];
            $without_units = [];
            $with_units = false;

            foreach (is_array($this->input('production_order.production_order_details')) ? $this->input('production_order.production_order_details') : [] as $index => $detail) {
                // Lo que no es un detalle con su tipo en texto lo responden las reglas (array, required, in)
                if (! is_array($detail) || ! is_string($detail['model_type'] ?? null)) {
                    continue;
                }

                $model = $detail['model_type'];
                $destination = $detail['destination'] ?? null;

                if (!class_exists($model)) {
                    $validator->errors()->add(
                        "production_order_details.$model.model_type",
                        'El tipo de modelo no es válido.'
                    );
                    continue;
                }

                if ($model === Product::class) {
                    $size_errors = app(ProductionOrderCurveService::class)->sizeErrors($detail['sizes'] ?? null);

                    foreach ($size_errors as $size_error) {
                        $validator->errors()->add("production_order_details.$model.$destination.model_id", $size_error);
                    }

                    if ($size_errors) {
                        continue;
                    }

                    if (empty($destination)) {
                        $validator->errors()->add(
                            "production_order_details.$model.destination",
                            'El destino es obligatorio para los productos.'
                        );
                    }

                    if (array_sum(array_column($detail['sizes'], 'quantity')) === 0) {
                        $without_units[] = $destination;
                        continue;
                    }

                    $with_units = true;

                    if ($destination === 'STARA' && empty($product_stara)) {
                        $validator->errors()->add(
                            "production_order_details.$model.STARA.model_id",
                            'Hay unidades para STARA, pero falta el producto STARA.'
                        );
                    }
                }
            }

            if (! $with_units) {
                foreach ($without_units ?: [null] as $destination) {
                    $validator->errors()->add(
                        'production_order_details.'.Product::class.'.'.$destination.'.model_id',
                        'Debe ingresar unidades en al menos un destino.'
                    );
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
        });
    }

    protected function prepareForValidation()
    {
        $technical_sheet = $this->input('technical_sheet');

        foreach (is_array($technical_sheet['technical_sheet_details'] ?? null) ? $technical_sheet['technical_sheet_details'] : [] as $index => $detail) {
            if (isset($detail['settings']['dinamic']['insert_values'])) {
                $technical_sheet['technical_sheet_details'][$index]['settings']['dinamic']['insert_values']
                    = filter_var(
                        $detail['settings']['dinamic']['insert_values'],
                        FILTER_VALIDATE_BOOLEAN
                    );
            }
            if (isset($detail['settings']['static']['insert_values'])) {
                $technical_sheet['technical_sheet_details'][$index]['settings']['static']['insert_values']
                    = filter_var(
                        $detail['settings']['static']['insert_values'],
                        FILTER_VALIDATE_BOOLEAN
                    );
            }
        }

        $this->merge(['technical_sheet' => $technical_sheet]);
        $this->merge(['technical_sheet.physical_sample' => $this->boolean('technical_sheet.physical_sample')]);
        $this->merge(['reasigned_curve' => $this->boolean('reasigned_curve')]);

        // El producto STARA de una transformación siempre es de la marca STARA DENIM
        if (is_array($this->input('product_stara')) && filled($this->input('product_stara'))) {
            $this->merge(['product_stara' => array_merge($this->input('product_stara'), [
                'trademark_id' => Trademark::where('name', 'STARA DENIM')->value('id'),
            ])]);
        }
    }
}
