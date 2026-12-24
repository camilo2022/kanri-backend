<?php

namespace App\Http\Requests\Collection;

use App\Models\Collection;
use App\Models\Item;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CollectionUpdateRequest extends FormRequest
{
    private ?Collection $stored_collection = null;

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
        return ['collections.update'];
    }

    public function rules(): array
    {
        // Al editar solo se revisa lo que cambió, para que una colección antigua siga editable si cambia la nomenclatura;
        // la descripción y el código también se revisan si usan partes del nombre y el nombre cambió. Lo que no se envía
        // se toma de lo guardado, así que la comparación siempre es contra el valor efectivo de cada campo
        return [
            'id' => ['required', 'numeric', 'exists:subitems,id,item_id,'.Collection::ITEM_ID],
            'name' => array_values(array_filter(['sometimes', 'required', 'string', $this->regexRule('name'), 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Collection::ITEM_ID])),
            'description' => array_values(array_filter(['sometimes', 'required', 'string', 'max:255', 'uppercase', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Collection::ITEM_ID, $this->regexRule('description')])),
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => array_values(array_filter(['required_with:settings', 'string', $this->regexRule('code')])),
            'settings.start_date' => ['required_with:settings', 'date', 'date_format:Y-m-d'],
            'settings.end_date' => ['required_with:settings', 'date', 'date_format:Y-m-d', 'after:settings.start_date'],
        ];
    }

    private function storedCollection(): ?Collection
    {
        return $this->stored_collection ??= Collection::withTrashed()->find($this->route('id'));
    }

    /**
     * Nombre, descripción y código tal como quedarían: lo enviado o, si no llegó, lo guardado.
     */
    private function effective(): array
    {
        $collection = $this->storedCollection();

        return [
            'name' => $this->has('name') ? $this->input('name') : $collection?->name,
            'description' => $this->has('description') ? $this->input('description') : $collection?->description,
            'code' => $this->has('settings') ? $this->input('settings.code') : ($collection?->settings->code ?? null),
        ];
    }

    /**
     * Regex del formato configurado en el ítem de colecciones (Colecciones → Configurar) para un campo, con las partes
     * del nombre (?<numero>…) ya reemplazadas en {numero}, {anio}. Es null si no hay formato, si el nombre no cumple su
     * propio formato (ya sale el error del nombre) o si el campo no cambió y nada de lo que usa cambió.
     */
    private function formatRegex(string $field): ?string
    {
        $formats = Item::find(Collection::ITEM_ID)?->settings?->formats;
        $effective = $this->effective();
        $parts = [];

        if (filled($formats->name->regex ?? null) && @preg_match($formats->name->regex, (string) $effective['name'], $matches) === 1) {
            $parts = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
        }

        $pattern = $formats->{$field}->regex ?? null;

        if (blank($pattern)) {
            return null;
        }

        preg_match_all('/\{([A-Za-z_]\w*)\}/', $pattern, $used);

        $collection = $this->storedCollection();

        if (array_diff($used[1], array_keys($parts))) {
            return ! $collection || $collection->name !== $effective['name'] ? '/(?!)/' : null;
        }

        $stored = ['name' => $collection?->name, 'description' => $collection?->description, 'code' => $collection->settings->code ?? null];

        $check = ! $collection || $stored[$field] !== $effective[$field] || ($used[1] && $stored['name'] !== $effective['name']);

        return $check ? preg_replace_callback('/\{([A-Za-z_]\w*)\}/', fn ($m) => preg_quote($parts[$m[1]], $pattern[0]), $pattern) : null;
    }

    private function regexRule(string $field): ?string
    {
        $pattern = $this->formatRegex($field);

        return $pattern ? 'regex:'.$pattern : null;
    }

    public function messages(): array
    {
        $formats = Item::find(Collection::ITEM_ID)?->settings?->formats;

        return array_filter([
            'name.regex' => $formats->name->message ?? null,
            'description.regex' => $formats->description->message ?? null,
            'settings.code.regex' => $formats->code->message ?? null,
        ]);
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la colección',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings.code' => 'Código',
            'settings.start_date' => 'Fecha de Inicio',
            'settings.end_date' => 'Fecha de Fin',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($this->filled('settings.code') && ! $validator->errors()->has('settings.code')) {
                $existsCode = Collection::withTrashed()
                    ->where('item_id', Collection::ITEM_ID)
                    ->where('id', '!=', $this->route('id'))
                    ->where('settings->code', $this->input('settings.code'))
                    ->exists();

                if ($existsCode) {
                    $validator->errors()->add('settings.code', __('validation.unique'));
                }
            }

            $formats = Item::find(Collection::ITEM_ID)?->settings?->formats;
            $collection = $this->storedCollection();

            foreach ([['description', 'description', $collection?->description], ['code', 'settings', $collection->settings->code ?? null]] as [$field, $key, $value]) {
                if ($this->has($key) || ! $collection) {
                    continue;
                }

                $pattern = $this->formatRegex($field);

                if ($pattern && @preg_match($pattern, (string) $value) !== 1) {
                    $validator->errors()->add($field === 'code' ? 'settings.code' : $field, $formats->{$field}->message ?? 'No cumple el formato configurado.');
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = Collection::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            if ($this->has('settings')) {
                $settings = $this->input('settings', []);
                $code = $settings['code'] ?? null;
                $startDate = $settings['start_date'] ?? null;
                $endDate = $settings['end_date'] ?? null;

                if ($startDate && $endDate) {
                    $crossingCollection = Collection::withTrashed()
                        ->where('id', '!=', $this->route('id'))
                        ->where(function ($query) use ($startDate, $endDate) {
                            $query->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start_date')) <= ?", [$endDate])
                                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end_date')) >= ?", [$startDate]);
                        })
                        ->exists();

                    if ($crossingCollection) {
                        $validator->errors()->add('settings.start_date', 'Ya existe una colección en ese rango de fechas.');
                    }
                }
            }

            // El número de la colección es consecutivo dentro de su año (C1…, C2…): si el nombre cambia, debe seguir al
            // último de su año, contando las desactivadas y sin contarse a sí misma. Se lee de las partes `numero` y
            // `anio` del regex del nombre; sin ellas no se revisa
            $name_regex = $formats->name->regex ?? null;

            if ($this->has('name') && $collection && $collection->name !== $this->input('name') && filled($name_regex)
                && @preg_match($name_regex, (string) $this->input('name'), $sent) === 1 && isset($sent['numero'], $sent['anio'])) {
                $last = Collection::withTrashed()->where('id', '!=', $collection->id)->pluck('name')
                    ->map(fn ($name) => @preg_match($name_regex, (string) $name, $found) === 1 && ($found['anio'] ?? null) === $sent['anio'] ? (int) ($found['numero'] ?? -1) : null)
                    ->filter(fn ($numero) => $numero !== null)
                    ->max();
                $next = $last === null ? 1 : $last + 1;

                if ((int) $sent['numero'] !== $next) {
                    $validator->errors()->add('name', "El número de la colección es consecutivo: para {$sent['anio']} el siguiente es {$next}.");
                }
            }
        });
    }
}
