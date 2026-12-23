<?php

namespace App\Http\Requests\TechnicalSheet;

use App\Models\BackType;
use App\Models\BootType;
use App\Models\Collection;
use App\Models\Color;
use App\Models\File;
use App\Models\GarmentType;
use App\Models\Operation;
use App\Models\Product;
use App\Models\Subgroup;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Typology;
use App\Models\WaistbandType;
use App\Models\WashTone;
use App\Models\YokeType;
use App\Services\LotLockService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProductivityDetailService;
use App\Services\TechnicalSheetContentService;
use App\Services\TechnicalSheetDetailSettingsService;
use App\Services\TechnicalSheetStatusService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Validator as Valid;

class TechnicalSheetUpdateRequest extends FormRequest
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
        return ['technical_sheets.update', 'technical_sheets.transformations.update'];
    }

    public function rules(): array
    {
        return [
            // Se pueden enviar solo los campos que cambian: cada uno se valida únicamente si llega
            'id' => ['required', 'exists:technical_sheets,id'],
            'date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:now'],
            'status' => ['sometimes', 'required', 'in:'.implode(',', [TechnicalSheet::PENDING, TechnicalSheet::REVIEW, TechnicalSheet::APPROVED, TechnicalSheet::CANCELLED])],
            'code' => ['sometimes', 'required', 'string', 'uppercase', 'max:11', 'unique:technical_sheets,code,'.$this->input('id').',id'],
            'product_id' => ['sometimes', 'required', 'exists:products,id', 'unique:technical_sheets,product_id,'.$this->route('id').',id'],
            'collection_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.Collection::ITEM_ID.',deleted_at,NULL'],
            'garment_type_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.GarmentType::ITEM_ID.',deleted_at,NULL'],
            'subgroup_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.Subgroup::ITEM_ID.',deleted_at,NULL'],
            'wash_tone_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.WashTone::ITEM_ID.',deleted_at,NULL'],
            'color_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.Color::ITEM_ID.',deleted_at,NULL'],
            'waistband_type_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.WaistbandType::ITEM_ID.',deleted_at,NULL'],
            'measure_of_waistband' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
            'boot_type_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.BootType::ITEM_ID.',deleted_at,NULL'],
            'yoke_type_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.YokeType::ITEM_ID.',deleted_at,NULL'],
            'back_type_id' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.BackType::ITEM_ID.',deleted_at,NULL'],
            'pattern_maker_id' => ['sometimes', 'required', 'exists:employees,id,deleted_at,NULL'],
            'physical_sample' => ['sometimes', 'required', 'boolean'],
            'number_of_buttons' => ['sometimes', 'required', 'integer', 'min:0', 'max:50'],
            'observation' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'photo_d' => ['sometimes', 'required', 'array'],
            'photo_d.file' => ['sometimes', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'photo_t' => ['sometimes', 'required', 'array'],
            'photo_t.file' => ['sometimes', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'technical_sheet_details' => ['sometimes', 'required', 'array'],
            'technical_sheet_details.*' => ['sometimes', 'array'],
            'technical_sheet_details.*.model_type' => ['required'],
            'technical_sheet_details.*.model_id' => ['required'],
            'technical_sheet_details.*.status' => ['required', 'in:'.implode(',', [TechnicalSheetDetail::PENDING, TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])],
            'technical_sheet_details.*.typology' => ['nullable', 'exists:subitems,id,item_id,'.Typology::ITEM_ID],
            'technical_sheet_details.*.settings' => ['sometimes', 'array'],
            'technical_sheet_details.*.settings.dinamic' => ['sometimes', 'array'],
            'technical_sheet_details.*.settings.dinamic.values' => ['sometimes', 'array'],
            'technical_sheet_details.*.settings.dinamic.insert_values' => ['required_with:technical_sheet_details.*.settings.dinamic', 'boolean'],
            'technical_sheet_details.*.settings.static' => ['sometimes', 'array'],
            'technical_sheet_details.*.settings.static.values' => ['sometimes', 'array'],
            'technical_sheet_details.*.settings.static.insert_values' => ['required_with:technical_sheet_details.*.settings.static', 'boolean'],
            'supplies' => ['sometimes', 'required', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'No puede ser posterior a '.now()->format('Y-m-d').'.',
            'photo.max' => 'Se permite máximo :max KB.',
        ];
    }

    protected function validationMessages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'numeric' => 'Debe ser un número.',
            'min' => 'Debe tener al menos :min.',
            'max' => 'No puede superar :max.',
            'exists' => 'El valor seleccionado no existe.',
            'string' => 'Debe ser texto.',
            'in' => 'Seleccione una opción válida.',
            'nullable' => '',
        ];
    }

    public function attributes(): array
    {
        return [
            'date' => 'Fecha de aprobación del producto',
            'product_id' => 'Identificador del producto',
            'collection_id' => 'Identificador de la colección',
            'garment_type_id' => 'Identificador del tipo de prenda',
            'subgroup_id' => 'Identificador del subgrupo',
            'wash_tone_id' => 'Identificador del tono de lavado',
            'color_id' => 'Identificador del color',
            'waistband_type_id' => 'Identificador del tipo de pretina',
            'measure_of_waistband' => 'Medida de la pretina',
            'boot_type_id' => 'Identificador del tipo de bota',
            'yoke_type_id' => 'Identificador del tipo de cotilla',
            'back_type_id' => 'Identificador del tipo de trasero',
            'pattern_maker_id' => 'Identificador del patronista',
            'physical_sample' => 'Indicador de muestra física',
            'number_of_buttons' => 'Número de botones',
            'observation' => 'Observación',
            'description' => 'Descripción',
            'photo_d' => 'Foto delantera',
            'photo_t' => 'Foto trasera',
            'technical_sheet_details' => 'Detalles de la ficha tecnica',
        ];
    }

    protected function resolveRule(string $rule): string
    {
        if (! is_string($rule)) {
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
            // La edición es parcial, pero debe llegar al menos un campo de la ficha (el id lo pone la ruta)
            $fields = collect($this->rules())->keys()->reject(fn ($field) => $field === 'id' || str_contains($field, '.'))->all();

            if (! $this->hasAny($fields) && ! $this->hasFile('photo_d') && ! $this->hasFile('photo_t')) {
                $validator->errors()->add('data', 'No se envió ningún dato para actualizar.');

                return;
            }

            $sheet = TechnicalSheet::find($this->route('id'));

            // Una ficha no se mueve a otro producto (se llevaría sus procesos, fotos y lotes)
            if ($sheet && $this->has('product_id') && ! $validator->errors()->has('product_id') && $this->integer('product_id') !== (int) $sheet->product_id) {
                $validator->errors()->add('product_id', 'No se puede cambiar el producto de una ficha técnica.');
            }

            if ($sheet && $this->has('garment_type_id')) {
                app(LotLockService::class)->rejectChanges($validator, $sheet, [
                    'garment_type_id' => ['el tipo de prenda', $this->input('garment_type_id'), $sheet->garment_type_id],
                ]);
            }

// Procesos e insumos de la ficha: lo que dicen ser y, si están desactivados, solo los que la ficha ya tenía
            $content_errors = app(TechnicalSheetContentService::class)->errors($this->input('technical_sheet_details'), $this->input('supplies'), $sheet);

            foreach ($content_errors as $key => $message) {
                $validator->errors()->add($key, $message);
            }

            if ($content_errors) {
                return;
            }

            if (app(TechnicalSheetDetailSettingsService::class)->validate($validator, $this->input('technical_sheet_details'), 'technical_sheet_details')) {
                return;
            }

            // Estado de cada puesto en la ficha: el que llega y, si no llega, el guardado
            $stored = $this->route('id')
                ? TechnicalSheetDetail::where('technical_sheet_id', $this->route('id'))->get()->mapWithKeys(fn ($detail) => [$detail->model_type.':'.$detail->model_id => $detail->status])
                : collect();
            $statuses = $stored->merge(collect($this->input('technical_sheet_details', []))
                ->mapWithKeys(fn ($detail) => [($detail['model_type'] ?? '').':'.($detail['model_id'] ?? '') => $detail['status'] ?? null])
                ->filter());

            // Si llegan los detalles, son la ficha completa: lo guardado que no llega se quitó. No se quita lo Aprobado ni lo que
            // algún lote ya trabajó; quitar un subproceso quita sus operaciones. La edición de transformaciones no quita nada
            $removed = collect();

            if ($this->has('technical_sheet_details') && $this->is('api/technical_sheets/update/*')) {
                foreach (app(ProductivityDetailService::class)->sheetRemovals((int) $this->route('id'), $this->input('technical_sheet_details', [])) as $model) {
                    if ($statuses->get($model::class.':'.$model->id) === TechnicalSheetDetail::APPROVED) {
                        $validator->errors()->add("technical_sheet_details.{$model->id}", "No se puede quitar {$model->name} de la ficha: está Aprobado.");

                        continue;
                    }

                    if ($error = app(ProductivityDetailService::class)->sheetRemovalError($model, (int) $this->route('id'))) {
                        $validator->errors()->add("technical_sheet_details.{$model->id}", $error);

                        continue;
                    }

                    $removed = $removed->push($model::class.':'.$model->id)
                        ->merge($model instanceof Subprocess ? $model->operations->map(fn ($operation) => Operation::class.':'.$operation->id) : []);
                }
            }

            // A un proceso o subproceso Aprobado no se le agregan subprocesos ni operaciones
            foreach ($this->input('technical_sheet_details', []) as $id => $detail) {
                $type = $detail['model_type'] ?? null;

                if (! in_array($type, [Subprocess::class, Operation::class], true) || $stored->has($type.':'.($detail['model_id'] ?? ''))) {
                    continue;
                }

                $model = $type::with($type === Subprocess::class ? 'process' : 'subprocess')->find($detail['model_id'] ?? null);

                // Lo automático (fuera de la ficha por configuración) siempre se asocia, aunque el proceso ya esté Aprobado
                if (! ($model?->settings->in_technical_sheet ?? false)) {
                    continue;
                }

                $parent = collect($type === Subprocess::class ? $model?->process : $model?->subprocess)
                    ->first(fn ($parent) => $statuses->get($parent::class.':'.$parent->id) === TechnicalSheetDetail::APPROVED);

                if ($parent) {
                    $validator->errors()->add("technical_sheet_details.{$model->id}", "No se puede agregar {$model->name}: {$parent->name} está Aprobado.");
                }
            }

            // Estado de la ficha de producto: da solo los pasos permitidos, sus procesos no se mueven mientras sea una muestra
            // (Pendiente) y solo queda Aprobado con todos sus procesos Aprobado. Las transformaciones no pasan por aquí
            if ($sheet && $this->is('api/technical_sheets/update/*')) {
                $status_service = app(TechnicalSheetStatusService::class);
                $status = $this->input('status', $sheet->status);

                if ($this->has('status') && ! $validator->errors()->has('status') && $status_error = $status_service->transitionError($sheet, $status)) {
                    $validator->errors()->add('status', $status_error);
                } elseif ($status === TechnicalSheet::PENDING && $this->has('technical_sheet_details')) {
                    foreach ($status_service->pendingErrors($stored, $this->input('technical_sheet_details')) as $index => $message) {
                        $validator->errors()->add("technical_sheet_details.$index", $message);
                    }
                } elseif ($status === TechnicalSheet::APPROVED && $this->hasAny(['status', 'technical_sheet_details'])
                    && $status_error = $status_service->approvedError($statuses->except($removed->all()))) {
                    $validator->errors()->add('status', $status_error);
                }
            }

            // Lo que va en secuencia necesita en la ficha alguno de sus anteriores (contando lo que queda tras quitar)
            $keys = collect($this->input('technical_sheet_details', []))
                ->map(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''))
                ->merge($this->route('id') ? TechnicalSheetDetail::where('technical_sheet_id', $this->route('id'))->get()->map(fn ($detail) => $detail->model_type.':'.$detail->model_id) : [])
                ->unique()
                ->diff($removed)
                ->values();

            // Lo que no llega se toma de la ficha guardada
            $technical_sheet = TechnicalSheet::find($this->route('id'));

            foreach (app(ProductivityDetailService::class)->sheetSequenceErrors($keys, $this->integer('wash_tone_id') ?: $technical_sheet?->wash_tone_id) as $id => $message) {
                $validator->errors()->add("technical_sheet_details.$id", $message);
            }

            $product = Product::find($this->integer('product_id') ?: $technical_sheet?->product_id);
            $supply_types = $this->has('supplies')
                ? SupplyType::with('supplies')->where('settings->in_technical_sheet', true)->get()
                : collect();

            $messages = [];

            $aux = [
                'D' => 'photo_d.file',
                'T' => 'photo_t.file',
            ];

            foreach ($aux as $suffix => $field) {
                $photo = $this->file($field);

                if ($this->hasFile($field)) {
                    $expectedName = $product->code.'-'.$suffix;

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

            foreach ($supply_types as $supply_type) {
                $has_supplies = $supply_type->supplies
                    ->pluck('id')
                    ->intersect($this->input('supplies', []))
                    ->isNotEmpty();

                if (! $has_supplies) {
                    $validator->errors()->add("supply.$supply_type->id", "Debe seleccionar un insumo de tipo {$supply_type->name}.");
                }
            }

            $supply_type_ids = [];

            foreach ($this->input('supplies', []) as $key => $supply_id) {
                $supply = Supply::with('supply_type')->find($supply_id);

                $supply_type_id = $supply?->supply_type->first()?->id;

                if ($supply_type_id && in_array($supply_type_id, $supply_type_ids)) {
                    $validator->errors()->add("supplies.$key", 'Solo se permite un insumo por tipo de insumo.');
                }

                $supply_type_ids[] = $supply_type_id;
            }

            foreach ($this->input('technical_sheet_details', []) as $detail) {

                $settings = $detail['settings'] ?? [];
                $id = $detail['model_id'] ?? null;

                if (! isset($settings['dinamic']) && ! isset($settings['static'])) {
                    continue;
                }

                if (isset($settings['dinamic'])) {
                    $body = $settings['dinamic']['body'] ?? [];
                    $values = $settings['dinamic']['values'] ?? [];
                    $insertValues = $settings['dinamic']['insert_values'] ?? false;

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

                            if (! $field) {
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

                                if (! array_key_exists($field, $row)) {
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
                }

                if (isset($settings['static'])) {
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

                    foreach ($body as $column) {

                        foreach ($column as $cell) {

                            if ($cell['cell'] === 'th') {
                                continue;
                            }

                            $field = $cell['field'] ?? null;

                            if (! $field) {
                                continue;
                            }

                            $fieldRules = [];

                            foreach ($cell['rules'] ?? [] as $rule) {

                                $rule = $this->resolveRule($rule);

                                if (is_string($rule) && str_starts_with($rule, 'unique')) {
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
                                    fn ($rule) => is_string($rule)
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
                }
            }
        });

        // Guardar la ficha de producto sin cambiar nada se avisa, como en el producto y el lote
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->is('api/technical_sheets/update/*')) {
                return;
            }

            $sheet = TechnicalSheet::with(['supplies'])->find($this->route('id'));

            if ($sheet && $this->unchanged($sheet)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    /**
     * Lo enviado es igual a lo guardado: encabezado, insumos, fotos y procesos. Ante la duda se toma como cambio (se guarda).
     */
    private function unchanged(TechnicalSheet $sheet): bool
    {
        if ($this->hasFile('photo_d.file') || $this->hasFile('photo_t.file')) {
            return false;
        }

        $header = $this->only(['date', 'status', 'code', 'collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'measure_of_waistband', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'physical_sample', 'number_of_buttons', 'pattern_maker_id', 'description', 'observation']);

        if ($header !== [] && ! app(PartialUpdateService::class)->unchanged($sheet, $header)) {
            return false;
        }

        if ($this->has('supplies')) {
            $sent = collect($this->input('supplies', []))->map(fn ($id) => (int) $id)->sort()->values()->all();

            if ($sent !== $sheet->supplies->pluck('id')->sort()->values()->all()) {
                return false;
            }
        }

        return ! $this->has('technical_sheet_details') || $this->detailsUnchanged($sheet->id, $this->input('technical_sheet_details', []));
    }

    /**
     * Los procesos que llegan son los mismos guardados, con el mismo estado, tipología y valores de sus tablas.
     */
    private function detailsUnchanged(int $sheet_id, array $details): bool
    {
        $stored = TechnicalSheetDetail::with(['typology'])->where('technical_sheet_id', $sheet_id)->get()
            ->keyBy(fn ($detail) => $detail->model_type.':'.$detail->model_id);
        $sent = collect($details)->keyBy(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''));

        if ($sent->count() !== count($details) || $sent->keys()->sort()->values()->all() !== $stored->keys()->sort()->values()->all()) {
            return false;
        }

        foreach ($sent as $key => $detail) {
            $saved = $stored[$key];

            if (($detail['status'] ?? null) !== $saved->status || filter_var($detail['reopened'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return false;
            }

            // Lo Aprobado que sigue Aprobado no se toca al guardar
            if ($saved->status === TechnicalSheetDetail::APPROVED) {
                continue;
            }

            if (filled($detail['typology'] ?? null) && (int) $detail['typology'] !== (int) $saved->typology->first()?->id) {
                return false;
            }

            if (array_key_exists('settings', $detail) && $this->comparable($detail['settings']) !== $this->comparable($saved->settings)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Valor listo para comparar: llaves ordenadas, textos sin distinguir número de texto y sin vacíos (un formulario no envía
     * los nulos ni las listas vacías).
     */
    private function comparable(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }

        if (is_array($value)) {
            $items = [];

            foreach ($value as $key => $item) {
                $item = $this->comparable($item);

                if ($item !== null && $item !== [] && $item !== '') {
                    $items[$key] = $item;
                }
            }

            ksort($items);

            return $items;
        }

        return is_bool($value) ? ($value ? 'true' : 'false') : ($value === null ? null : (string) $value);
    }

    protected function prepareForValidation()
    {
        $details = $this->input('technical_sheet_details', []);

        foreach ($details as $id => &$detail) {
            if (isset($detail['settings']['dinamic']['insert_values'])) {
                $detail['settings']['dinamic']['insert_values'] =
                    filter_var($detail['settings']['dinamic']['insert_values'], FILTER_VALIDATE_BOOLEAN);
            }

            if (isset($detail['settings']['static']['insert_values'])) {
                $detail['settings']['static']['insert_values'] =
                    filter_var($detail['settings']['static']['insert_values'], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if ($this->has('technical_sheet_details')) {
            $this->merge(['technical_sheet_details' => $details]);
        }

        if ($this->has('physical_sample')) {
            $this->merge(['physical_sample' => $this->boolean('physical_sample')]);
        }

        $this->merge(['id' => $this->route('id')]);
    }
}
