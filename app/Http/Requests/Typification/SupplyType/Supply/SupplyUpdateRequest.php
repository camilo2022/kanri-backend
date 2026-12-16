<?php

namespace App\Http\Requests\Typification\SupplyType\Supply;

use App\Models\Supply;
use App\Models\SupplyType;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\SupplyService;
use App\Traits\ModelTypes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator as Valid;
use Illuminate\Support\Str;

/**
 * Editar un insumo enviando solo lo que cambia. El formulario lo define el tipo de insumo del insumo (editar no lo cambia):
 * - `values` es un mapa por campo del formulario que no es de catálogo: una llave ausente no se toca, una presente reemplaza y
 *   una presente vacía (null o '') la vacía; un campo obligatorio no se puede vaciar. Las claves guardadas que no son del
 *   formulario (roll, used, entry_date… de los rollos migrados) se conservan siempre.
 * - `class` es el mismo mapa para los campos de catálogo (relaciones): una lista vacía enviada la vacía.
 * - Las fotos (`photos`) y `deleted_files` solo se procesan si llegan.
 * Las revisiones que dependen de varios campos (colores de la tela, tallas, listas asociadas a un origen) se hacen con lo que
 * quedaría: lo enviado encima de lo guardado.
 */
class SupplyUpdateRequest extends FormRequest
{
    use ModelTypes;

    private ?Supply $stored_supply = null;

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
        return ['supply_types.supplies.update'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . Supply::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,' . $this->route('id') . ',id,item_id,' . Supply::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255',],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del insumo',
            'name' => 'Nombre',
            'description' => 'Descripción',
        ];
    }

    private function supply(): ?Supply
    {
        return $this->stored_supply ??= Supply::with(['supply_type', 'files'])->find($this->route('id'));
    }

    private function supplyType(): ?SupplyType
    {
        return $this->supply()?->supply_type->first();
    }

    private function form(): Collection
    {
        return collect($this->supplyType()?->settings?->form ?? []);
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

    /**
     * Valores guardados de los campos de catálogo: campo => id (uno) o lista de ids (varios).
     *
     * @return array<string, mixed>
     */
    private function storedClass(): array
    {
        $supply = $this->supply();
        $class = [];

        foreach ($this->form()->where('type', 'selectdinamic') as $column) {
            $ids = $supply ? $supply->related($column->model)->get()->modelKeys() : [];
            $class[$column->field] = ($column->cardinality ?? 'single') === 'multiple' ? $ids : ($ids[0] ?? null);
        }

        return $class;
    }

    /**
     * @return array<string, mixed>
     */
    private function storedValues(): array
    {
        return json_decode(json_encode($this->supply()?->settings?->values ?? []), true) ?? [];
    }

    /**
     * Campo de catálogo (relación, viaja en `class`). La lista asociada tiene catálogo pero viaja en `values`.
     */
    private function isCatalog(object $column): bool
    {
        return isset($column->model) && ($column->type ?? null) === 'selectdinamic';
    }

    private function sentKeys(string $group): array
    {
        $sent = $this->input($group);

        return is_array($sent) ? array_keys($sent) : [];
    }

    private function sentPhotos(): bool
    {
        return ! empty($this->allFiles()['photos'] ?? []);
    }

    private function sentDeletedFiles(): bool
    {
        return collect(Arr::wrap($this->input('deleted_files')))->filter()->isNotEmpty();
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $supply = $this->supply();
            $supply_type = $this->supplyType();
            $form = $this->form();
            $service = app(SupplyService::class);

            $values_sent = $this->sentKeys('values');
            $class_sent = $this->sentKeys('class');
            $files_sent = $this->sentPhotos() || $this->sentDeletedFiles();

            if (! $this->hasAny(['name', 'description']) && ! $values_sent && ! $class_sent && ! $files_sent) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            // Reglas de cada columna del formulario, solo de las llaves que llegan; vaciar un campo opcional se acepta
            $rules = [];

            foreach ($form as $column) {
                $field = $column->field ?? null;

                if (! $field || in_array($column->type ?? null, SupplyService::SPECIAL_TYPES)) {
                    continue;
                }

                $group = $this->isCatalog($column) ? 'class' : 'values';
                $key = "$group.$field";

                if (! $this->has($key)) {
                    continue;
                }

                $required = in_array('required', $column->rules ?? []);
                $value = $this->input($key);

                if (($value === null || $value === '') && ! $required) {
                    $rules[$key] = ['nullable'];

                    continue;
                }

                $fieldRules = array_map(fn ($rule) => $this->resolveRule($rule), $column->rules ?? []);

                if (($column->cardinality ?? 'single') === 'multiple') {
                    $rules[$key] = $required ? ['required', 'array'] : ['array'];

                    foreach ($fieldRules as $rule) {
                        $rules["$key.*"][] = $rule;
                    }
                } else {
                    $rules[$key] = $fieldRules;
                }
            }

            $row_validator = Valid::make($this->all(), $rules, $this->messages());

            if ($row_validator->fails()) {
                foreach ($row_validator->errors()->messages() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }

            $models = collect($this->getModelTypes());

            foreach ($form as $column) {
                $param = $models->firstWhere('model', $models->firstWhere('model', $column->model ?? null)['param'] ?? null);
                $param_id = $param ? ($column->{$param['field']} ?? null) : null;

                if (! $param_id || ! $this->has("class.$column->field")) {
                    continue;
                }

                foreach (Arr::wrap($this->input("class.$column->field")) as $key => $id) {
                    $belongs = $column->model::find($id)
                        ?->{Str::snake(class_basename($param['model']))}()
                        ->where('model_has_subitems.subitem_id', $param_id)
                        ->exists();

                    if (! $belongs) {
                        $validator->errors()->add(
                            ($column->cardinality ?? 'single') === 'multiple' ? "class.$column->field.$key" : "class.$column->field",
                            'No pertenece al '.Str::lower($param['label']).' configurado.'
                        );
                    }
                }
            }

            if ($validator->errors()->isNotEmpty() || ! $supply) {
                return;
            }

            // Lo que quedaría: lo enviado encima de lo guardado, para las revisiones que dependen de varios campos
            $effective_class = array_replace($this->storedClass(), array_intersect_key((array) $this->input('class', []), array_flip($class_sent)));
            $effective_values = array_replace($this->storedValues(), array_intersect_key((array) $this->input('values', []), array_flip($values_sent)));
            $effective = Request::create('/', 'POST', ['class' => $effective_class, 'values' => $effective_values, 'deleted_files' => $this->input('deleted_files')], [], $this->allFiles());

            // Solo las columnas que llegan o que dependen de algo que llegó (su origen), junto con su origen
            $relevant = $form->filter(function ($column) use ($form, $values_sent, $class_sent, $files_sent) {
                $sent = fn ($c) => isset($c->field) && in_array($c->field, $this->isCatalog($c) ? $class_sent : $values_sent, true);
                $origin = isset($column->associated_to) ? $form->firstWhere('field', $column->associated_to) : null;

                return $sent($column) || ($origin && $sent($origin)) || ($files_sent && in_array($column->type ?? null, ['photo', 'associated'], true));
            });
            $needed = $relevant->merge($relevant->map(fn ($column) => isset($column->associated_to) ? $form->firstWhere('field', $column->associated_to) : null)->filter())->unique('field')->values();

            if ($class_sent || $values_sent || $files_sent) {
                $service->validate($validator, $effective, $needed, $supply);
            }

            $color = $form->where('type', 'selectdinamic')->firstWhere('model', \App\Models\Color::class);
            $fabric = $form->where('type', 'selectdinamic')->firstWhere('model', Supply::class);

            if (($color && in_array($color->field, $class_sent, true)) || ($fabric && in_array($fabric->field, $class_sent, true))) {
                $service->validateRollColors($validator, $effective, $supply_type);
            }

            if ($validator->errors()->isNotEmpty() || $files_sent) {
                return;
            }

            // ¿Lo enviado es igual a lo guardado?
            $input = $this->only(['name', 'description']);
            $stored = [];

            foreach ($values_sent as $field) {
                $column = $form->firstWhere('field', $field);

                if (! $column || in_array($column->type ?? null, ['photo']) || $this->isCatalog($column)) {
                    continue;
                }

                $input["values.$field"] = ($column->type ?? null) === 'associated' ? $service->associatedRows($this->input("values.$field")) : $this->input("values.$field");
                $stored["values.$field"] = ($column->type ?? null) === 'associated' ? $service->associatedRows($this->storedValues()[$field] ?? []) : ($this->storedValues()[$field] ?? null);
            }

            foreach ($class_sent as $field) {
                $column = $form->firstWhere('field', $field);

                if (! $column || ! $this->isCatalog($column)) {
                    continue;
                }

                $multiple = ($column->cardinality ?? 'single') === 'multiple';
                $input["class.$field"] = $multiple ? Arr::wrap($this->input("class.$field") ?? []) : $this->input("class.$field");
                $stored["class.$field"] = $this->storedClass()[$field] ?? ($multiple ? [] : null);
            }

            if (app(PartialUpdateService::class)->unchanged($supply, $input, $stored)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);

        // Por FormData una lista vacía llega como '' (null): en los campos de varios valores se vuelve [] para vaciarla.
        // Una llave que no llega no se toca
        foreach ($this->form()->where('type', 'selectdinamic')->where('cardinality', 'multiple') as $column) {
            if ($this->has("class.$column->field") && $this->input("class.$column->field") === null) {
                $this->merge(['class' => array_merge($this->input('class', []), [$column->field => []])]);
            }
        }
    }

    protected function passedValidation()
    {
        // settings guarda los valores ya validados de los campos del formulario que no son de catálogo, encima de lo que ya
        // tenía: las claves que no son del formulario (las heredadas de los rollos migrados) se conservan
        if (! $this->sentKeys('values')) {
            return;
        }

        $form = $this->form();
        $service = app(SupplyService::class);
        $fields = $form
            ->filter(fn ($column) => ! isset($column->model) && ! in_array($column->type, SupplyService::SPECIAL_TYPES))
            ->pluck('field')
            ->all();
        $associated = collect($service->associatedListFields($form))->pluck('field')->all();

        $settings = json_decode(json_encode($this->supply()?->settings ?? []), true) ?? [];
        $values = $settings['values'] ?? [];

        foreach ($this->sentKeys('values') as $field) {
            if (in_array($field, $fields, true)) {
                $value = $this->input("values.$field");

                if ($value === null || $value === '') {
                    unset($values[$field]);
                } else {
                    $values[$field] = $value;
                }
            } elseif (in_array($field, $associated, true)) {
                $values[$field] = $service->associatedRows($this->input("values.$field"));
            }
        }

        $settings['values'] = $values;

        $this->merge(['settings' => $settings]);
    }
}
