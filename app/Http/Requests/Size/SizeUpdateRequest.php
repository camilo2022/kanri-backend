<?php

namespace App\Http\Requests\Size;

use App\Models\Item;
use App\Models\Size;
use App\Services\PermissionService;
use App\Services\PartialUpdateService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class SizeUpdateRequest extends FormRequest
{
    private ?Size $stored_size = null;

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
        return ['sizes.update'];
    }

    public function rules(): array
    {
        // Formato de cada campo configurado en el ítem de tallas (Tallas → Configurar), solo para producto terminado;
        // sin regex no se revisa. Lo que no se envía se toma de lo guardado
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . Size::ITEM_ID],
            'name' => array_values(array_filter([
                'sometimes',
                'required',
                'string',
                'no_html',
                'min:1',
                'max:50',
                $this->regexRule('name'),
                'unique:subitems,name,' . $this->route('id') . ',id,item_id,' . Size::ITEM_ID,
            ])),
            'description' => array_values(array_filter([
                'sometimes',
                'required',
                'string',
                'no_html',
                'max:50',
                $this->regexRule('description'),
                'unique:subitems,description,'.$this->route('id').',id,item_id,'.Size::ITEM_ID,
            ])),
            'settings' => ['sometimes', 'required', 'array'],
            // El controlador guarda `settings` completo: sin el código se perdería al editar
            'settings.code' => array_values(array_filter([
                'required_with:settings',
                'string',
                'max:10',
                $this->regexRule('code'),
                Rule::unique('subitems', 'settings->code')->where('item_id', Size::ITEM_ID)->ignore($this->route('id')),
            ])),
            'settings.finished_product' => ['required_with:settings', 'boolean'],
        ];
    }

    private function storedSize(): ?Size
    {
        return $this->stored_size ??= Size::withTrashed()->find($this->route('id'));
    }

    /**
     * Nombre, descripción, código y si es de producto terminado tal como quedarían: lo enviado o, si no llegó, lo guardado.
     */
    private function effective(): array
    {
        $size = $this->storedSize();

        return [
            'name' => $this->has('name') ? $this->input('name') : $size?->name,
            'description' => $this->has('description') ? $this->input('description') : $size?->description,
            'code' => $this->has('settings') ? $this->input('settings.code') : ($size->settings->code ?? null),
            'finished' => $this->has('settings') ? $this->boolean('settings.finished_product') : (bool) ($size->settings->finished_product ?? false),
        ];
    }

    /**
     * Regex del formato de un campo, o null si no aplica. Al editar solo se revisa lo que cambió, para que una talla
     * antigua siga editable si cambia la nomenclatura; también se revisa todo si la talla pasa a ser de producto
     * terminado, y nombre y descripción si su regex usa `{talla}` (se reemplaza por el código, escapado) y el código cambió.
     */
    private function formatRegex(string $field): ?string
    {
        $effective = $this->effective();

        if (! $effective['finished']) {
            return null;
        }

        $pattern = Item::find(Size::ITEM_ID)?->settings?->formats->{$field}->regex ?? null;

        if (blank($pattern)) {
            return null;
        }

        $size = $this->storedSize();
        $stored = ['name' => $size?->name, 'description' => $size?->description, 'code' => $size->settings->code ?? null];
        $was_finished = (bool) ($size->settings->finished_product ?? false);
        $uses_code = str_contains($pattern, '{talla}');

        $check = ! $size
            || $stored[$field] !== $effective[$field]
            || ! $was_finished
            || ($uses_code && $stored['code'] !== $effective['code']);

        return $check ? str_replace('{talla}', preg_quote((string) $effective['code'], $pattern[0]), $pattern) : null;
    }
    private function regexRule(string $field): ?string
    {
        $pattern = $this->formatRegex($field);

        return $pattern ? 'regex:'.$pattern : null;
    }
    public function messages(): array
    {
        // El mensaje del regex lo escribe quien configura el formato (Tallas → Configurar)
        $formats = Item::find(Size::ITEM_ID)?->settings?->formats;

        return array_filter([
            'name.regex' => $formats->name->message ?? null,
            'description.regex' => $formats->description->message ?? null,
            'settings.code.regex' => $formats->code->message ?? null,
        ]);
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la talla',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
            'settings.finished_product' => 'Es producto terminado'
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (! $this->hasAny(['name', 'description', 'settings'])) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $record = \App\Models\Size::find($this->route('id'));

            if (app(PartialUpdateService::class)->unchanged($record, $this->only(['name', 'description', 'settings']))) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            $formats = Item::find(Size::ITEM_ID)?->settings?->formats;
            $size = $this->storedSize();

            // Lo que no se envía pero depende del código o del producto terminado se revisa contra lo guardado
            foreach (['name' => $size?->name, 'description' => $size?->description] as $field => $value) {
                if ($this->has($field) || ! $size) {
                    continue;
                }

                $pattern = $this->formatRegex($field);

                if ($pattern && @preg_match($pattern, (string) $value) !== 1) {
                    $validator->errors()->add($field, $formats->{$field}->message ?? 'No cumple el formato configurado.');
                }
            }
        });
    }
    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);

        // Nombre, descripción y código se normalizan: sin espacios de más y en mayúsculas
        if (is_string($this->input('name'))) {
            $this->merge(['name' => mb_strtoupper(trim($this->input('name')), 'UTF-8')]);
        }
        if (is_string($this->input('description'))) {
            $this->merge(['description' => mb_strtoupper(preg_replace('/\s+/', ' ', trim($this->input('description'))), 'UTF-8')]);
        }

        $settings = $this->input('settings');
        if (is_array($settings) && isset($settings['code']) && is_string($settings['code'])) {
            $settings['code'] = mb_strtoupper(trim($settings['code']), 'UTF-8');
            $this->merge(['settings' => $settings]);
        }
    }
}
