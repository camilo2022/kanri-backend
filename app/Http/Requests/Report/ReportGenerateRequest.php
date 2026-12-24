<?php

namespace App\Http\Requests\Report;

use App\Models\Report;
use App\Services\ReportDateRangeService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReportGenerateRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    protected function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'message' => 'No tienes permisos para generar este reporte.',
            'errors' => [
                'authorization' => 'No tienes permisos para generar este reporte.',
            ],
        ], 403));
    }

    public function authorize(): bool
    {
        $report = Report::find($this->route('id'));

        if (! $report) {
            return false;
        }

        return $this->user()->can('generate', $report);
    }

    public function rules(): array
    {

        return [
            'model' => ['required', 'string'],
            'id' => ['required', 'exists:subitems,id,item_id,'.Report::ITEM_ID],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*' => ['required'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array'],
            'filters.*.*' => ['nullable'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'fields.required' => 'Debe seleccionar al menos una columna.',
            'fields.array' => 'Las columnas deben enviarse como una lista.',
            'fields.min' => 'Debe seleccionar al menos una columna.',
            'fields.*.required' => 'La columna es obligatoria.',
            'filters.required' => 'Debe seleccionar al menos un filtro.',
            'filters.array' => 'Los filtros deben enviarse como una lista.',
            'filters.*.array' => 'Los valores del filtro deben enviarse como una lista.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del reporte',
            'fields' => 'columnas',
            'fields.*' => 'columna',
            'filters' => 'filtros',
            'filters.*' => 'filtro',
            'filters.*.*' => 'valor del filtro',
            'page' => 'página',
            'per_page' => 'lotes por página',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {

            if ($report = Report::find($this->route('id'))) {
                foreach (app(ReportDateRangeService::class)->errors($report, (array) $this->input('filters', [])) as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            }

            // Solo se aceptan los filtros configurados en el reporte
            $configured = array_keys((array) (Report::find($this->route('id'))?->settings?->filters ?? []));

            foreach (array_keys((array) $this->input('filters', [])) as $filter_key) {
                if (! in_array($filter_key, $configured, true)) {
                    $validator->errors()->add("filters.$filter_key", 'Este filtro no existe en el reporte.');
                }
            }

            // Filtros que el reporte marca con required (obligatorios en pantalla) y own_headquarters (solo las sedes del empleado del usuario)
            foreach ((array) (Report::find($this->route('id'))?->settings?->filters ?? []) as $filter_key => $config) {
                $chosen_values = array_filter((array) data_get($this->input('filters', []), $filter_key, []), fn ($value) => filled($value));

                if (data_get($config, 'required') && ! $chosen_values) {
                    $validator->errors()->add("filters.$filter_key", 'Es obligatorio');
                }

                if (data_get($config, 'own_headquarters') && $chosen_values && array_diff(array_map('intval', $chosen_values), $this->user()->employee?->headquarters()->pluck('headquarters.id')->all() ?? [])) {
                    $validator->errors()->add("filters.$filter_key", 'No tienes acceso a la sede indicada.');
                }
            }

            $model_class = $this->input('model');

            if (! str_starts_with($model_class, 'App\\Models\\')) {
                $validator->errors()->add(
                    'model',
                    'El modelo debe pertenecer al espacio de nombres App\\Models.'
                );
            } elseif (! class_exists($model_class)) {
                $validator->errors()->add(
                    'model',
                    "El modelo {$model_class} no existe."
                );
            } elseif (! is_subclass_of($model_class, Model::class)) {
                $validator->errors()->add(
                    'model',
                    "La clase {$model_class} no es un modelo válido."
                );
            }

            $filters = $this->input('filters', []);

            foreach ($filters as $key => $value) {

                if (str_starts_with($key, 'App\\Models\\')) {

                    if (! class_exists($key)) {
                        $validator->errors()->add(
                            "filters.$key",
                            "El modelo {$key} no existe."
                        );

                        continue;
                    }

                    if (! is_subclass_of($key, Model::class)) {
                        $validator->errors()->add(
                            "filters.$key",
                            "La clase {$key} no es un modelo válido."
                        );

                        continue;
                    }

                    if (! is_array($value)) {
                        $validator->errors()->add(
                            "filters.$key",
                            'Los valores del filtro deben ser un array.'
                        );

                        continue;
                    }

                    $model = new $key;

                    if ($key === 'App\\Models\\Process') {

                        $process_ids = collect($value)
                            ->map(function ($item) {
                                return explode('_', $item, 2)[0];
                            })
                            ->filter()
                            ->values()
                            ->all();

                        $existing_ids = $model
                            ->newQuery()
                            ->whereKey($process_ids)
                            ->pluck($model->getKeyName())
                            ->all();

                        $invalid_ids = array_diff(
                            $process_ids,
                            $existing_ids
                        );

                        if (! empty($invalid_ids)) {
                            $validator->errors()->add(
                                "filters.$key",
                                'Los siguientes procesos no existen: '
                                .implode(', ', $invalid_ids)
                            );
                        }

                        continue;
                    }

                    $existing_ids = $model
                        ->newQuery()
                        ->whereKey($value)
                        ->pluck($model->getKeyName())
                        ->all();

                    $invalid_ids = array_diff($value, $existing_ids);

                    if (! empty($invalid_ids)) {
                        $validator->errors()->add(
                            "filters.$key",
                            'Los siguientes valores no existen: '
                            .implode(', ', $invalid_ids)
                        );
                    }
                }
            }
            /*
                        foreach ($this->input('fields', []) as $index => $field) {

                            $format = data_get($field, 'format');

                            if (blank($format)) {
                                continue;
                            }

                            $valid_formats = [
                                'd/m/Y',
                                'm/d/Y',
                                'Y-m-d',
                                'd-m-Y',
                                'Y-m-d H:i',
                                'd/m/Y H:i',
                                'yes_no',
                                'true_false',
                            ];

                            if (! in_array($format, $valid_formats, true)) {
                                $validator->errors()->add(
                                    "fields.$index.format",
                                    "El formato '{$format}' no es válido."
                                );
                            }
                        }*/
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}
