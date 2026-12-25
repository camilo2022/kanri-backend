<?php

namespace App\Http\Requests\Cache\Builder;

use App\Models\Category;
use App\Models\Size;
use App\Models\Subcategory;
use App\Models\Trademark;
use App\Services\BuilderService;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;

/**
 * Editar un constructor de curvas enviando solo lo que cambia. Las marcas y los porcentajes no se pueden vaciar; las
 * categorías y subcategorías sí (una lista vacía enviada las vacía). Lo que no llega se toma del constructor guardado en
 * caché, y las revisiones que dependen de varios campos (porcentajes que suman 100, tallas de las marcas, subcategorías de
 * las categorías, combinaciones repetidas) se hacen con la combinación que quedaría.
 */
class BuilderUpdateRequest extends FormRequest
{
    private const FIELDS = ['trademark_id', 'category_id', 'subcategory_id', 'percentages'];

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
        return ['cache.builders.update'];
    }

    public function rules(): array
    {
        return [
            'uuid' => ['required'],
            'trademark_id' => ['sometimes', 'required', 'array', 'min:1'],
            'trademark_id.*' => ['integer', 'exists:subitems,id,item_id,'.Trademark::ITEM_ID.',deleted_at,NULL'],
            'category_id' => ['sometimes', 'nullable', 'array'],
            'category_id.*' => ['integer', 'exists:subitems,id,item_id,'.Category::ITEM_ID.',deleted_at,NULL'],
            'subcategory_id' => ['sometimes', 'nullable', 'array'],
            'subcategory_id.*' => ['integer', 'exists:subitems,id,item_id,'.Subcategory::ITEM_ID.',deleted_at,NULL'],
            'percentages' => ['sometimes', 'required', 'array'],
            'percentages.*' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'trademark_id' => 'Marcas',
            'category_id' => 'Categorías',
            'subcategory_id' => 'Subcategorías',
            'percentages' => 'Porcentajes',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $builder_id = $this->route('uuid');
            $stored = Cache::get("curve_builder:{$builder_id}");

            if (! $stored) {
                $validator->errors()->add(
                    'builder',
                    'El constructor no existe.'
                );

                return;
            }

            if (! $this->hasAny(self::FIELDS)) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $stored_values = [
                'trademark_id' => $stored['trademark_ids'] ?? [],
                'category_id' => $stored['category_ids'] ?? [],
                'subcategory_id' => $stored['subcategory_ids'] ?? [],
                'percentages' => $stored['percentages'] ?? [],
            ];

            $sent = $this->only(self::FIELDS);
            $sent = array_map(fn ($value) => $value ?? [], $sent);

            if (app(PartialUpdateService::class)->unchanged(null, $sent, $stored_values)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            // Lo que quedaría: lo enviado o, si no llega, lo guardado
            $trademark_ids = array_key_exists('trademark_id', $sent) ? $sent['trademark_id'] : $stored_values['trademark_id'];
            $category_ids = array_key_exists('category_id', $sent) ? $sent['category_id'] : $stored_values['category_id'];
            $subcategory_ids = array_key_exists('subcategory_id', $sent) ? $sent['subcategory_id'] : $stored_values['subcategory_id'];
            $percentages = array_key_exists('percentages', $sent) ? $sent['percentages'] : $stored_values['percentages'];

            if (array_key_exists('percentages', $sent)) {
                $total = collect($percentages)
                    ->sum(fn ($percentage) => (float) $percentage);

                if ($total != 100) {
                    $validator->errors()->add(
                        'percentages',
                        'La suma de los porcentajes debe ser exactamente 100%.'
                    );
                }
            }

            if ($this->hasAny(['category_id', 'subcategory_id'])) {
                if (! empty($subcategory_ids) && empty($category_ids)) {
                    $validator->errors()->add(
                        'subcategory_ids',
                        'No puedes seleccionar subcategorías sin seleccionar al menos una categoría.'
                    );
                }

                if (! empty($subcategory_ids) && ! empty($category_ids)) {
                    foreach ($subcategory_ids as $subcategory_id) {
                        $subcategory = Subcategory::with('category')->find($subcategory_id);

                        if (! $subcategory || ! in_array($subcategory->category->first()?->id, $category_ids)) {
                            $validator->errors()->add(
                                'subcategory_ids',
                                'Una o más subcategorías no pertenecen a las categorías seleccionadas.'
                            );
                            break;
                        }
                    }
                }
            }

            if ($this->hasAny(['trademark_id', 'percentages'])) {
                foreach ($percentages as $key => $value) {

                    $size = Size::with('trademark')->find($key);

                    if (! $size) {
                        $validator->errors()->add(
                            'percentages',
                            "La talla con ID {$key} no existe."
                        );

                        break;
                    }

                    $size_trademark_ids = $size->trademark
                        ->pluck('id')
                        ->map(fn ($id) => (string) $id)
                        ->toArray();

                    $selected_trademark_ids = array_map(
                        'strval',
                        $trademark_ids
                    );

                    $has_valid_trademark = ! empty(array_intersect(
                        $size_trademark_ids,
                        $selected_trademark_ids
                    ));

                    if (! $has_valid_trademark) {
                        $validator->errors()->add(
                            'percentages',
                            array_key_exists('percentages', $sent)
                                ? 'Una o más tallas no pertenecen a las marcas seleccionadas.'
                                : 'Una o más tallas guardadas no pertenecen a las marcas seleccionadas: envía también los porcentajes.'
                        );

                        break;
                    }
                }
            }

            if (! $this->hasAny(['trademark_id', 'category_id', 'subcategory_id'])) {
                return;
            }

            // Claves que tendría el constructor: ninguna puede ser ya de otro (si no, lo sobrescribiría)
            $index_keys = app(BuilderService::class)->indexKeys([
                'trademark_ids' => $trademark_ids,
                'category_ids' => $category_ids,
                'subcategory_ids' => $subcategory_ids,
            ]);

            foreach ($index_keys as $index_key) {
                $owner_id = Cache::get($index_key);

                if (! $owner_id || $owner_id === $builder_id) {
                    continue;
                }

                [$field, $message] = match (substr_count($index_key, ':')) {
                    2 => ['trademark_ids', 'Ya existe un constructor para una de las marcas seleccionadas.'],
                    3 => ['category_ids', 'Ya existe un constructor para una de las combinaciones de marca y categoría seleccionadas.'],
                    default => ['subcategory_ids', 'Ya existe un constructor para una de las combinaciones seleccionadas.'],
                };

                $validator->errors()->add($field, $message);

                break;
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['uuid' => $this->route('uuid')]);
    }
}
