<?php

namespace App\Http\Requests\TechnicalSheet;

use App\Models\BackType;
use App\Models\BootType;
use App\Models\Collection;
use App\Models\Color;
use App\Models\File;
use App\Models\GarmentType;
use App\Models\Product;
use App\Models\Subgroup;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheetDetail;
use App\Models\Typology;
use App\Models\WaistbandType;
use App\Models\WashTone;
use App\Models\YokeType;
use App\Services\PermissionService;
use App\Services\ProductivityDetailService;
use App\Services\TechnicalSheetContentService;
use App\Services\TechnicalSheetDetailSettingsService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class TechnicalSheetStoreRequest extends FormRequest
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
        return ['technical_sheets.store'];
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:now'],
            'code' => ['required', 'string', 'uppercase', 'max:11', 'unique:technical_sheets,code'],
            'product_id' => ['required', 'integer', 'exists:products,id', 'unique:technical_sheets,product_id'],
            'collection_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Collection::ITEM_ID.',deleted_at,NULL'],
            'garment_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.GarmentType::ITEM_ID.',deleted_at,NULL'],
            'subgroup_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Subgroup::ITEM_ID.',deleted_at,NULL'],
            'wash_tone_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.WashTone::ITEM_ID.',deleted_at,NULL'],
            'color_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Color::ITEM_ID.',deleted_at,NULL'],
            'waistband_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.WaistbandType::ITEM_ID.',deleted_at,NULL'],
            'measure_of_waistband' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
            'boot_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.BootType::ITEM_ID.',deleted_at,NULL'],
            'yoke_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.YokeType::ITEM_ID.',deleted_at,NULL'],
            'back_type_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.BackType::ITEM_ID.',deleted_at,NULL'],
            'pattern_maker_id' => ['required',  'integer', 'exists:employees,id,deleted_at,NULL'],
            'physical_sample' => ['required', 'boolean'],
            'number_of_buttons' => ['required', 'integer', 'min:0', 'max:50'],
            'observation' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'photo_d' => ['required', 'array'],
            'photo_d.file' => ['required', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'photo_t' => ['required', 'array'],
            'photo_t.file' => ['required', 'image', 'max:2048', 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'technical_sheet_details' => ['nullable', 'array'],
            'technical_sheet_details.*' => ['nullable', 'array'],
            'technical_sheet_details.*.model_type' => ['required'],
            'technical_sheet_details.*.model_id' => ['required'],
            'technical_sheet_details.*.status' => ['required', 'in:'.implode(',', [TechnicalSheetDetail::PENDING, TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])],
            'technical_sheet_details.*.typology' => ['nullable', 'integer', 'exists:subitems,id,item_id,'.Typology::ITEM_ID.',deleted_at,NULL'],
            'technical_sheet_details.*.settings' => ['nullable', 'array'],
            'technical_sheet_details.*.settings.dinamic' => ['nullable', 'array'],
            'technical_sheet_details.*.settings.dinamic.values' => ['nullable', 'array'],
            'technical_sheet_details.*.settings.dinamic.insert_values' => ['required_with:technical_sheet_details.*.settings.dinamic', 'boolean'],
            'technical_sheet_details.*.settings.static' => ['nullable', 'array'],
            'technical_sheet_details.*.settings.static.values' => ['nullable', 'array'],
            'technical_sheet_details.*.settings.static.insert_values' => ['required_with:technical_sheet_details.*.settings.static', 'boolean'],
            'supplies' => ['required', 'array'],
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

    /**
     * Las tablas se guardan con la estructura del servidor: del navegador solo quedan los valores.
     */
    protected function passedValidation(): void
    {
        if (is_array($this->input('technical_sheet_details'))) {
            $this->merge(['technical_sheet_details' => app(TechnicalSheetDetailSettingsService::class)->withServerStructure($this->input('technical_sheet_details'), null)]);
        }
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Un id que llega como lista ya tiene su error de la regla integer: lo que sigue espera un solo valor
            if (collect($validator->failed())->contains(fn ($rules, $attribute) => isset($rules['Integer']) && is_array($this->input($attribute)))) {
                return;
            }

            // Procesos e insumos de la ficha: lo que dicen ser y, si están desactivados, solo los que la ficha ya tenía
            $content_errors = app(TechnicalSheetContentService::class)->errors($this->input('technical_sheet_details'), $this->input('supplies'), null);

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

            // Lo que va en secuencia (operaciones o subprocesos) necesita en la ficha alguno de sus anteriores
            $keys = collect($this->input('technical_sheet_details', []))
                ->map(fn ($detail) => ($detail['model_type'] ?? '').':'.($detail['model_id'] ?? ''))
                ->unique()
                ->values();

            foreach (app(ProductivityDetailService::class)->sheetSequenceErrors($keys, $this->integer('wash_tone_id') ?: null) as $id => $message) {
                $validator->errors()->add("technical_sheet_details.$id", $message);
            }

            $product = Product::find($this->integer('product_id'));
            $supply_types = SupplyType::with('supplies')
                ->where('settings->in_technical_sheet', true)->get();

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

            // Valores de las tablas: con las reglas de la configuración guardada en el servidor, no con las que llegan
            app(TechnicalSheetDetailSettingsService::class)->validateValues($validator, $this->input('technical_sheet_details'), null, $this->messages());
        });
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

        $this->merge(['technical_sheet_details' => $details]);
        $this->merge(['physical_sample' => $this->boolean('physical_sample')]);
    }
}
