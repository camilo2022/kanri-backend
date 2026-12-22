<?php

namespace App\Http\Requests\Rule;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Rule;
use App\Models\Subprocess;
use App\Services\PartialUpdateService;
use App\Services\PermissionService;
use App\Services\ProductivityDetailService;
use App\Services\StandardRuleService;
use App\Traits\ModelTypes;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Editar una regla enviando solo lo que cambia. `relations` es un mapa por tipo: una llave ausente deja esa relación como
 * está, una llave presente con valor la reemplaza y una llave presente vacía (null, '' o []) la vacía; el proceso no se
 * puede vaciar. Las revisiones que dependen de varios campos (jerarquía proceso → subproceso → operación, medición de las
 * capacidades y firma única) se hacen con las relaciones que quedarían: las enviadas encima de las guardadas. Nada se vacía
 * en silencio: si lo guardado queda incoherente con lo enviado, es un 422 que dice qué enviar.
 */
class RuleUpdateRequest extends FormRequest
{
    use ModelTypes;

    private ?array $stored_relations = null;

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
        return ['rules.update'];
    }

    public function rules(): array
    {
        return [
            'rule_id' => ['required', 'exists:subitems,id,item_id,'.Rule::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:255', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Rule::ITEM_ID],
            'description' => ['sometimes', 'nullable', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Rule::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.capacities' => ['required_with:settings', 'array', 'min:1'],
            'settings.capacities.*.people' => ['required', 'integer', 'between:1,100', 'distinct'],
            'settings.capacities.*.time' => ['required', 'numeric', 'between:0.0001,100000'],
            'settings.capacities.*.time_unit' => ['required', 'string', 'in:seg,min'],
            'relations' => ['sometimes', 'nullable', 'array'],
            'relations.process' => ['sometimes', 'required', 'exists:subitems,id,item_id,'.Process::ITEM_ID],
            'signature' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.min' => 'Se permite mínimo :min caracteres.',
            'relations.process.required' => 'El proceso es obligatorio: no se puede vaciar.',
        ];
    }

    public function attributes(): array
    {
        return [
            'rule_id' => 'Identificador de la regla',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.capacities' => 'Capacidades',
            'settings.capacities.*.people' => 'Personas',
            'settings.capacities.*.time' => 'Tiempo',
            'settings.capacities.*.time_unit' => 'Unidad de tiempo',
            'settings.code' => 'Código',
        ];
    }

    /**
     * Relaciones guardadas de la regla: llave del tipo => id.
     *
     * @return array<string, int>
     */
    private function storedRelations(): array
    {
        if ($this->stored_relations !== null) {
            return $this->stored_relations;
        }

        $rule = Rule::find($this->route('id'));
        $stored = [];

        foreach ($this->getModelTypesFromRules() as $key => $config) {
            if (isset($config['model']) && $rule && ($id = $rule->related($config['model'])->pluck('id')->first())) {
                $stored[$key] = (int) $id;
            }
        }

        return $this->stored_relations = $stored;
    }

    /**
     * Las relaciones que llegan (llave => valor, con null si vienen vacías).
     *
     * @return array<string, mixed>
     */
    private function sentRelations(): array
    {
        $relations = $this->input('relations');

        return is_array($relations) ? array_map(fn ($value) => blank($value) ? null : Arr::first(Arr::wrap($value)), $relations) : [];
    }

    /**
     * Las relaciones que quedarían: las guardadas con las enviadas encima (una enviada vacía quita la guardada).
     *
     * @return array<string, mixed>
     */
    private function effectiveRelations(): array
    {
        $relations = $this->storedRelations();

        foreach ($this->sentRelations() as $key => $value) {
            if ($value === null) {
                unset($relations[$key]);
            } else {
                $relations[$key] = $value;
            }
        }

        ksort($relations);

        return $relations;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $relations_sent = $this->sentRelations() !== [];

            if (! $this->hasAny(['name', 'description', 'settings']) && ! $relations_sent) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            $this->validateRelations($validator);
            $this->validateCapacities($validator);

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $rule = Rule::find($this->route('id'));
            $input = $this->only(['name', 'description', 'settings']);

            if ($relations_sent) {
                $input['relations'] = $this->sentRelations();
            }

            $stored = $relations_sent ? ['relations' => array_replace(array_fill_keys(array_keys($this->sentRelations()), null), array_intersect_key($this->storedRelations(), $this->sentRelations()))] : [];

            if (app(PartialUpdateService::class)->unchanged($rule, $input, $stored)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');

                return;
            }

            if ($relations_sent && app(StandardRuleService::class)->activeSignatures((int) $this->route('id'))->contains($this->input('signature'))) {
                $validator->errors()->add('signature', 'Ya existe una regla con esta misma combinación de relaciones.');
            }
        });
    }

    /**
     * Relaciones enviadas y jerarquía proceso → subproceso → operación con lo que quedaría.
     */
    private function validateRelations($validator): void
    {
        $item = DB::table('items')->where('id', Rule::ITEM_ID)->first();
        $weights = (array) (json_decode($item->settings ?? '{}')->weights ?? []);
        $models = $this->getModelTypesFromRules();
        $sent = $this->sentRelations();
        $other = array_diff_key($sent, array_flip(['process', 'subprocess', 'operation']));

        foreach ($other as $key => $value) {
            if (! array_key_exists($key, $weights)) {
                $validator->errors()->add("relations.$key", 'No asociado al item.');

                continue;
            }

            if ($value === null) {
                continue;
            }

            $model_class = $models[$key]['model'] ?? null;

            if (! $model_class) {
                $validator->errors()->add("relations.$key", 'Modelo no configurado.');

                continue;
            }

            if (! $model_class::whereKey($value)->exists()) {
                $validator->errors()->add("relations.$key", 'No está registrado.');
            }
        }

        if (! array_intersect(array_keys($sent), ['process', 'subprocess', 'operation']) || $validator->errors()->has('relations.process')) {
            return;
        }

        $effective = $this->effectiveRelations();
        $hint = fn (string $key) => array_key_exists($key, $sent) ? '' : ' Envíalo también (o null para quitarlo).';

        if (! empty($effective['subprocess'])) {
            $process = Process::find($effective['process'] ?? null);

            if (! $process || ! $process->subprocesses()->whereKey($effective['subprocess'])->exists()) {
                $validator->errors()->add('relations.subprocess', 'No pertenece al proceso seleccionado.'.$hint('subprocess'));

                return;
            }
        }

        if (! empty($effective['operation'])) {
            if (empty($effective['subprocess'])) {
                $validator->errors()->add('relations.subprocess', 'Es obligatorio si eliges una operación.'.$hint('operation'));

                return;
            }

            $subprocess = Subprocess::find($effective['subprocess']);

            if (! $subprocess || ! $subprocess->operations()->whereKey($effective['operation'])->exists()) {
                $validator->errors()->add('relations.operation', 'No pertenece al subproceso seleccionado.'.$hint('operation'));
            }
        }
    }

    /**
     * Capacidades: por unidades una sola; por lotes, a más personas menos tiempo. La medición es la del alcance más específico
     * de la regla (operación, subproceso o proceso), con herencia, y se evalúa con las relaciones que quedarían.
     */
    private function validateCapacities($validator): void
    {
        $settings_sent = $this->has('settings');

        if (! $settings_sent && $this->sentRelations() === []) {
            return;
        }

        $capacities = $settings_sent ? $this->input('settings.capacities') : (json_decode(json_encode(Rule::find($this->route('id'))?->settings), true)['capacities'] ?? null);

        if (! is_array($capacities) || collect($validator->errors()->keys())->contains(fn ($key) => str_starts_with($key, 'settings.capacities') || str_starts_with($key, 'relations'))) {
            return;
        }

        $effective = $this->effectiveRelations();
        $scope = Operation::find($effective['operation'] ?? null)
            ?? Subprocess::find($effective['subprocess'] ?? null)
            ?? Process::find($effective['process'] ?? null);

        $errors = [];

        if (! $scope || app(ProductivityDetailService::class)->measurementOf($scope) !== 'lots') {
            if (count($capacities) > 1) {
                $errors['settings.capacities'] = 'Un puesto que no se mide por lotes tiene una sola capacidad.';
            }
        } else {
            $sorted = collect($capacities)
                ->map(fn ($capacity, $index) => [
                    'index' => $index,
                    'people' => (int) $capacity['people'],
                    'time' => (float) $capacity['time'],
                    'time_unit' => $capacity['time_unit'],
                    'seconds' => (float) $capacity['time'] * ($capacity['time_unit'] === 'min' ? 60 : 1),
                ])
                ->sortBy('people')
                ->values();

            foreach ($sorted as $position => $capacity) {
                $previous = $sorted[$position - 1] ?? null;

                if ($previous && $capacity['seconds'] >= $previous['seconds']) {
                    $errors["settings.capacities.{$capacity['index']}.time"] = sprintf(
                        'Con %d personas el tiempo debe ser menor que con %d personas (%s %s).',
                        $capacity['people'],
                        $previous['people'],
                        rtrim(rtrim(number_format($previous['time'], 2, ',', '.'), '0'), ','),
                        $previous['time_unit']
                    );
                }
            }
        }

        foreach ($errors as $key => $message) {
            $validator->errors()->add(
                $settings_sent ? $key : 'settings.capacities',
                $settings_sent ? $message : 'Las capacidades guardadas no cumplen la medición del nuevo alcance: envía también las capacidades. '.$message
            );
        }
    }

    protected function prepareForValidation()
    {
        $relations = collect($this->effectiveRelations())->filter(fn ($value) => filled($value));

        $this->merge([
            'rule_id' => $this->route('id'),
            'signature' => $relations->map(fn ($value, $key) => "$key:$value")->implode('|'),
        ]);
    }
}
