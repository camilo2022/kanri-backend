<?php

namespace App\Http\Requests\Management\TechnicalSheet;

use App\Models\BootType;
use App\Models\Collection;
use App\Models\File;
use App\Models\GarmentType;
use App\Models\Operation;
use App\Models\Process;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Models\Typology;
use App\Models\WashTone;
use App\Services\LotLockService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProductivityDetailService;
use App\Services\ReferenceFormatService;
use App\Services\TechnicalSheetContentService;
use App\Services\TechnicalSheetDetailSettingsService;
use App\Services\TechnicalSheetStatusService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TechnicalSheetSaveRequest extends FormRequest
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
        return ['management.collections.save'];
    }

    public function rules(): array
    {
        // El propio registro se ignora en unique solo si su id llega como número: una lista no se puede concatenar en la regla
        $sheet_id = is_numeric($this->input('id')) ? (int) $this->input('id') : 'NULL';
        $product_id = is_numeric($this->input('product.id')) ? (int) $this->input('product.id') : 'NULL';

        return [
            'id' => ['sometimes', 'integer', 'exists:technical_sheets,id'],
            'code' => ['nullable', 'required_unless:status,'.TechnicalSheetDetail::PENDING, 'string', 'uppercase', 'max:11', 'unique:technical_sheets,code,'.$sheet_id.',id'],
            'collection_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Collection::ITEM_ID],
            'garment_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.GarmentType::ITEM_ID],
            'wash_tone_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.WashTone::ITEM_ID],
            'boot_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.BootType::ITEM_ID],
            'observation' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:'.implode(',', [TechnicalSheet::PENDING, TechnicalSheet::REVIEW, TechnicalSheet::APPROVED, TechnicalSheet::CANCELLED])],
            'product' => ['required', 'array'],
            'product.id' => ['sometimes', 'integer', 'exists:products,id'],
            'product.code' => ['required', 'string', 'max:20', 'unique:products,code,'.$product_id.',id'],
            'product.trademark_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Trademark::ITEM_ID],
            'product.subcategory_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Subcategory::ITEM_ID],
            'technical_sheet_details' => ['required', 'array'],
            'technical_sheet_details.*' => ['required', 'array'],
            'technical_sheet_details.*.id' => ['sometimes', 'integer', 'exists:technical_sheet_details,id'],
            'technical_sheet_details.*.model_type' => ['required', 'in:'.implode(',', [Process::class, Subprocess::class, Operation::class])],
            'technical_sheet_details.*.model_id' => ['required', 'integer', 'exists:subitems,id'],
            'technical_sheet_details.*.typology' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Typology::ITEM_ID],
            'technical_sheet_details.*.status' => ['required', 'in:'.implode(',', [TechnicalSheetDetail::PENDING, TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])],
            'supplies' => ['required', 'array'],
            'supplies.*' => ['sometimes', 'numeric', 'exists:subitems,id,item_id,'.Supply::ITEM_ID],
            'photo_d' => ['required', 'array'],
            'photo_d.name' => ['nullable', 'string'],
            'photo_d.file' => ['required_without:id', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'photo_t' => ['required', 'array'],
            'photo_t.name' => ['nullable', 'string'],
            'photo_t.file' => ['required_without:id', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
        ];
    }

    public function messages(): array
    {
        return [
            'photo_d.max' => 'Se permite máximo :max KB.',
            'photo_t.max' => 'Se permite máximo :max KB.',
        ];
    }

    public function attributes(): array
    {
        $attributes = [];

        $details = $this->input('technical_sheet_details');

        foreach (is_array($details) ? $details : [] as $i => $v) {
            if (! is_array($v) || ! isset($v['model_id']) || ! is_scalar($v['model_id'])) {
                continue;
            }

            $n = (int) $i + 1;
            $base = "technical_sheet_details.{$v['model_id']}";
            $attributes["$base.id"] = "Id (Detalle n° $n)";
            $attributes["$base.model_type"] = "Modelo (Detalle n° $n)";
            $attributes["$base.model_id"] = "Identificador del model (Detalle n° $n)";
            $attributes["$base.status"] = "Estado (Detalle n° $n)";
        }

        $supplies = $this->input('supplies');

        foreach (is_array($supplies) ? $supplies : [] as $i => $v) {
            $n = (int) $i + 1;
            $base = "supplies.$i";
            $attributes["$base.id"] = "Id (Supplye n° $n)";
        }

        return [
            'id' => 'Identificador de la ficha técnica',
            'code' => 'Código de la ficha técnica',
            'collection_id' => 'Identificador de la colección',
            'garment_type_id' => 'Identificador del tipo de prendas',
            'wash_tone_id' => 'Identificador del tono de lavado',
            'boot_type_id' => 'Identificador del tipo de bota',
            'observation' => 'Observación',
            'status' => 'Estado de la ficha técnica',
            'product' => 'Producto asociado',
            'product.id' => 'Identificador del producto',
            'product.code' => 'Referencia del producto',
            'product.trademark_id' => 'Identificador de la marca del producto',
            'product.subcategory_id' => 'Identificador de la subcategoría del producto',
            ...$attributes,
            'photo_d' => 'Foto delantera',
            'photo_t' => 'Foto trasera',

        ];
    }

    /**
     * Las tablas se guardan con la estructura del servidor: del navegador solo quedan los valores.
     */
    protected function passedValidation(): void
    {
        if (is_array($this->input('technical_sheet_details'))) {
            $this->merge(['technical_sheet_details' => app(TechnicalSheetDetailSettingsService::class)->withServerStructure($this->input('technical_sheet_details'), $this->integer('id') ?: null)]);
        }
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un id que llega como lista ya tiene su error de la regla integer: lo que sigue espera un solo valor
            if (collect($validator->failed())->contains(fn ($rules, $attribute) => isset($rules['Integer']) && is_array($this->input($attribute)))) {
                return;
            }

            if (! is_array($this->input('technical_sheet_details', [])) || ! is_array($this->input('supplies', []))
                || is_array($this->input('id')) || is_array($this->input('product.id'))) {
                return;
            }

            // Procesos e insumos de la ficha: lo que dicen ser y, si están desactivados, solo los que la ficha ya tenía
            $content_errors = app(TechnicalSheetContentService::class)->errors($this->input('technical_sheet_details'), $this->input('supplies'), $this->filled('id') ? TechnicalSheet::find($this->input('id')) : null);

            foreach ($content_errors as $key => $message) {
                if (! $validator->errors()->has($key)) {
                    $validator->errors()->add($key, $message);
                }
            }

            if ($content_errors) {
                return;
            }

            if (app(TechnicalSheetDetailSettingsService::class)->validate($validator, $this->input('technical_sheet_details'), 'technical_sheet_details')) {
                return;
            }

            // Gestión reenvía las tablas tal como las recibió: sus valores se validan solo si cambian (o si el detalle es nuevo)
            app(TechnicalSheetDetailSettingsService::class)->validateValues($validator, $this->input('technical_sheet_details'), $this->integer('id') ?: null, $this->messages(), true);

            $details = collect($this->input('technical_sheet_details', []))
                ->filter(fn ($detail) => is_array($detail) && is_scalar($detail['model_type'] ?? '') && is_scalar($detail['model_id'] ?? ''));
            $supplies = array_filter((array) $this->input('supplies', []), 'is_scalar');

            // Lo que va en secuencia (operaciones o subprocesos) necesita en la ficha alguno de sus anteriores
            $keys = $details
                ->map(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''))
                ->merge($this->input('id') ? TechnicalSheetDetail::where('technical_sheet_id', $this->input('id'))->get()->map(fn ($detail) => $detail->model_type.':'.$detail->model_id) : [])
                ->unique()
                ->values();

            foreach (app(ProductivityDetailService::class)->sheetSequenceErrors($keys, $this->integer('wash_tone_id') ?: null) as $id => $message) {
                $validator->errors()->add("technical_sheet_details.$id", $message);
            }

            // El producto es el de la ficha: una ficha nueva crea el suyo y una existente no puede editar ni quitarle el producto a otra
            $sheet = $this->filled('id') ? TechnicalSheet::find($this->input('id')) : null;

            // Un catálogo desactivado solo se acepta si la ficha (o su producto) ya lo tenía; la tipología la revisa el servicio de contenido
            $stored_product = $sheet ? Product::find($sheet->product_id) : null;
            $catalogs = [
                'collection_id' => [Collection::class, $sheet?->collection_id],
                'garment_type_id' => [GarmentType::class, $sheet?->garment_type_id],
                'wash_tone_id' => [WashTone::class, $sheet?->wash_tone_id],
                'boot_type_id' => [BootType::class, $sheet?->boot_type_id],
                'product.trademark_id' => [Trademark::class, $stored_product?->trademark_id],
                'product.subcategory_id' => [Subcategory::class, $stored_product?->subcategory_id],
            ];
            foreach ($catalogs as $field => [$catalog, $stored_id]) {
                $catalog_id = $this->input($field);

                if (is_numeric($catalog_id) && (int) $catalog_id !== (int) $stored_id && ! $validator->errors()->has($field)
                    && $catalog::onlyTrashed()->whereKey($catalog_id)->exists()) {
                    $validator->errors()->add($field, __('validation.exists'));
                }
            }

            if (! $sheet && ! $validator->errors()->has('id') && $this->input('status') !== TechnicalSheet::PENDING) {
                $validator->errors()->add('status', 'Una ficha técnica nueva siempre se crea en estado Pendiente.');
            }

            // El estado de una ficha existente solo da los pasos permitidos
            $status_service = app(TechnicalSheetStatusService::class);
            $stored_statuses = TechnicalSheetDetail::where('technical_sheet_id', $this->input('id'))->get()->toBase()
                ->mapWithKeys(fn ($detail) => [$detail->model_type.':'.$detail->model_id => $detail->status]);

            if ($sheet && ! $validator->errors()->has('status') && $status_error = $status_service->transitionError($sheet, $this->input('status'))) {
                $validator->errors()->add('status', $status_error);
            }

            // Candado: una ficha Aprobado o Cancelado que sigue así solo cambia de estado
            if ($sheet && $locked_message = $status_service->lockedMessage($sheet, $this->input('status'))) {
                $partial = app(PartialUpdateService::class);

                foreach (['code', 'collection_id', 'garment_type_id', 'wash_tone_id', 'boot_type_id', 'observation'] as $field) {
                    if ($this->has($field) && ! $partial->unchanged($sheet, [$field => $this->input($field)])) {
                        $validator->errors()->add($field, $locked_message);
                    }
                }

                $locked_product = Product::find($sheet->product_id);

                foreach (['code', 'trademark_id', 'subcategory_id'] as $field) {
                    if ($locked_product && ! $partial->unchanged($locked_product, [$field => $this->input("product.$field")])) {
                        $validator->errors()->add("product.$field", $locked_message);
                    }
                }

                foreach ($status_service->lockedDetailChanges($sheet, $this->input('technical_sheet_details'), false) as $index => $changed) {
                    $validator->errors()->add("technical_sheet_details.$index", $locked_message);
                }

                if (collect($supplies)->map(fn ($id) => (int) $id)->sort()->values()->all() !== $sheet->supplies->pluck('id')->sort()->values()->all()) {
                    $validator->errors()->add('supplies', $locked_message);
                }

                foreach (['photo_d.file', 'photo_t.file'] as $field) {
                    if ($this->hasFile($field)) {
                        $validator->errors()->add($field, $locked_message);
                    }
                }
            }

            if (! $validator->errors()->hasAny(['id', 'product.id'])) {
                if ($sheet && (int) $this->input('product.id') !== (int) $sheet->product_id) {
                    $validator->errors()->add('product.id', 'El producto no corresponde a esta ficha.');
                } elseif (! $sheet && $this->filled('product.id')) {
                    $validator->errors()->add('product.id', 'Una ficha nueva no puede usar un producto existente.');
                }
            }

            // Con lotes (no cancelados) el producto no cambia de marca (cambiarían las tallas), de subcategoría ni de referencia, ni la
            // ficha de tipo de prenda
            if ($sheet && ! $validator->errors()->has('product.id')) {
                $lots = app(LotLockService::class);
                $sheet_product = Product::find($sheet->product_id);

                if ($sheet_product) {
                    $locked = [];
                    foreach (['trademark_id' => 'la marca', 'subcategory_id' => 'la subcategoría', 'code' => 'la referencia'] as $field => $label) {
                        $locked["product.$field"] = [$label, $this->input("product.$field"), $sheet_product->{$field}];
                    }
                    $lots->rejectChanges($validator, $sheet_product, $locked);
                }

                $lots->rejectChanges($validator, $sheet, [
                    'garment_type_id' => ['el tipo de prenda', $this->input('garment_type_id'), $sheet->garment_type_id],
                ]);
            }

            $trademark = Trademark::find($this->input('product.trademark_id'));
            $code = $this->input('product.code');
            $code = is_string($code) ? $code : '';

            // El formato se exige al crear o cambiar la referencia; las que ya existen y no cambian (las antiguas del Siver) se conservan
            $product = Product::find($this->input('product.id'));
            $code_unchanged = $product
                && $product->code === $code
                && (int) $product->trademark_id === $this->integer('product.trademark_id');

            if ($this->input('status') === TechnicalSheet::PENDING) {
                // Una ficha Pendiente es una muestra: sus procesos no cambian de estado hasta que gerencia la pase a En revisión
                foreach ($status_service->pendingErrors($stored_statuses, $this->input('technical_sheet_details', [])) as $model_id => $message) {
                    $validator->errors()->add("technical_sheet_details.$model_id", $message);
                }

                $trademark_code = data_get($trademark, 'settings.code');

                if (! $code_unchanged && ! $trademark_code) {
                    $validator->errors()->add(
                        'product.trademark_id',
                        'La marca seleccionada no tiene un código configurado.'
                    );
                } elseif (! $code_unchanged && (! $code || ! preg_match(
                    '/^'.preg_quote($trademark_code, '/').'-\d{6}$/',
                    $code
                ))) {
                    $validator->errors()->add(
                        'product.code',
                        "El código debe tener el formato {$trademark_code}- seguido de 6 números."
                    );
                }
            } elseif (! $code_unchanged) {
                $format_error = app(ReferenceFormatService::class)->error($this->input('product.trademark_id'), $code);

                if ($format_error) {
                    $validator->errors()->add('product.code', $format_error);
                }
            }

            $supply_types = SupplyType::with('supplies')
                ->where('settings->in_technical_sheet', true)->get();

            foreach ($supply_types as $supply_type) {
                $has_supplies = $supply_type->supplies
                    ->pluck('id')
                    ->intersect($supplies)
                    ->isNotEmpty();

                if (! $has_supplies) {
                    $validator->errors()->add("supply.$supply_type->id", 'Debe seleccionar un insumo');
                }
            }

            $supply_type_ids = [];

            foreach ($supplies as $supply_id) {
                $supply_type_id = Supply::with('supply_type')->find($supply_id)?->supply_type->first()?->id;

                if ($supply_type_id && in_array($supply_type_id, $supply_type_ids)) {
                    $validator->errors()->add("supply.$supply_type_id", 'Solo se permite un insumo de este tipo.');
                }

                $supply_type_ids[] = $supply_type_id;
            }

            // Una ficha solo queda Aprobado si todos sus procesos están Aprobado (los que llegan y los que ya tenía)
            if ($this->input('status') === TechnicalSheet::APPROVED) {
                $statuses = $stored_statuses->merge($details
                    ->mapWithKeys(fn ($detail) => [($detail['model_type'] ?? '').':'.($detail['model_id'] ?? '') => $detail['status'] ?? null]));

                if ($approved_error = $status_service->approvedError($statuses)) {
                    $validator->errors()->add('status', $approved_error);
                }
            }

            $photos = [
                'D' => 'photo_d',
                'T' => 'photo_t',
            ];

            // El nombre de las fotos se compara solo si la referencia y el nombre son texto; si no, su regla ya lo dice
            foreach ($photos as $suffix => $photo_field) {
                $file_field = "{$photo_field}.file";

                if ($this->hasFile($file_field) && $code !== '') {
                    $photo = $this->file($file_field);

                    $expected_name = $code.'-'.$suffix;

                    $filename = pathinfo(
                        $photo->getClientOriginalName(),
                        PATHINFO_FILENAME
                    );

                    if ($filename !== $expected_name) {
                        $validator->errors()->add(
                            $file_field,
                            "El nombre del archivo debe ser {$expected_name}."
                        );
                    }

                    continue;
                }

                $photo_name = $this->input("{$photo_field}.name", '');

                if ($this->filled($photo_field) && $code !== '' && (is_string($photo_name) || $photo_name === null)) {
                    $expected_name = $code.'-'.$suffix;

                    $filename = pathinfo(
                        (string) $photo_name,
                        PATHINFO_FILENAME
                    );

                    if ($filename !== $expected_name) {
                        $validator->errors()->add(
                            $photo_field,
                            "El nombre del archivo debe ser {$expected_name}."
                        );
                    }
                }
            }

        });
    }
}
