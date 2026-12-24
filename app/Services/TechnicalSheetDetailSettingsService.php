<?php

namespace App\Services;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\TechnicalSheetDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

class TechnicalSheetDetailSettingsService
{
    /**
     * Revisa los `settings` de cada detalle de una ficha (`dinamic` y `static`, cada uno con `body` y `values`) y agrega al
     * validador un error por cada valor con una forma que el lector de la ficha no soporta. Devuelve si encontró alguno.
     */
    public function validate($validator, mixed $details, string $prefix): bool
    {
        $found = false;

        foreach (is_array($details) ? $details : [] as $index => $detail) {
            if (! is_array($detail) || ! array_key_exists('settings', $detail)) {
                continue;
            }

            foreach ($this->errors($detail['settings']) as $path => $message) {
                $validator->errors()->add(rtrim("$prefix.$index.settings.$path", '.'), $message);
                $found = true;
            }
        }

        return $found;
    }

    /**
     * Errores de forma de unos `settings`: [ruta dentro de settings => mensaje]. Vacío o null no tienen errores.
     */
    public function errors(mixed $settings): array
    {
        $errors = [];

        if ($settings === null || $settings === []) {
            return $errors;
        }

        if (! $this->isObject($settings)) {
            return ['' => 'Debe ser un objeto.'];
        }

        foreach (['dinamic', 'static'] as $part) {
            if (! array_key_exists($part, $settings)) {
                continue;
            }

            $block = $settings[$part];

            if (! $this->isObject($block)) {
                $errors[$part] = 'Debe ser un objeto.';

                continue;
            }

            if (isset($block['body'])) {
                $errors += $part === 'dinamic'
                    ? $this->dynamicBodyErrors($block['body'])
                    : $this->staticBodyErrors($block['body']);
            }

            if (isset($block['values'])) {
                $errors += $part === 'dinamic'
                    ? $this->dynamicValuesErrors($block['values'])
                    : $this->staticValuesErrors($block['values']);
            }
        }

        return $errors;
    }

    /**
     * Valida los valores de las tablas de cada detalle con las reglas guardadas en el servidor; las que llegan del navegador
     * no cuentan. Mandan las de la configuración del puesto (proceso, subproceso u operación) si la tabla que llega tiene
     * sus mismos campos; si no, las de la estructura que la ficha ya tenía guardada (una ficha sin «Actualizar estructura»).
     * Cada valor deja su error en `technical_sheet_details.{id del puesto}.settings.{tabla}.values…`. $technical_sheet_id es
     * la ficha guardada (o la de origen de una transformación). Con $only_changed solo se revisan las tablas cuyos valores
     * cambian respecto a lo guardado. La estructura que llega se revisa siempre, aunque no traiga valores: sus campos son
     * los de la configuración del puesto o los que la ficha ya tenía. Una llave de los valores que no es un campo de la
     * tabla es un error.
     */
    public function validateValues($validator, mixed $details, ?int $technical_sheet_id, array $messages = [], bool $only_changed = false): void
    {
        $stored = $technical_sheet_id
            ? TechnicalSheetDetail::where('technical_sheet_id', $technical_sheet_id)->get()->keyBy(fn ($detail) => $detail->model_type.':'.$detail->model_id)
            : collect();

        foreach (is_array($details) ? $details : [] as $detail) {
            if (! is_array($detail) || ! is_array($detail['settings'] ?? null) || ! is_string($detail['model_type'] ?? null) || ! is_scalar($detail['model_id'] ?? null)) {
                continue;
            }

            $id = $detail['model_id'];
            $saved = $stored->get($detail['model_type'].':'.$id);
            $saved_settings = json_decode(json_encode($saved?->settings), true) ?: [];
            $model = in_array($detail['model_type'], [Process::class, Subprocess::class, Operation::class], true)
                ? $detail['model_type']::withTrashed()->find($id)
                : null;
            $schema = json_decode(json_encode($model?->settings->schema ?? null), true) ?: [];

            foreach (['dinamic', 'static'] as $part) {
                $block = $detail['settings'][$part] ?? null;

                if (! is_array($block)) {
                    continue;
                }

                $values = is_array($block['values'] ?? null) ? $block['values'] : [];
                $path = "technical_sheet_details.$id.settings.$part.values";

                $server_block = $this->serverBlock($part, $block['body'] ?? null, $schema[$part] ?? null, $saved_settings[$part] ?? null);
                $definitions = $server_block === null ? null : $this->definitions($part, $server_block['body'] ?? null);

                if ($server_block === null && $this->definitions($part, $block['body'] ?? null)) {
                    $validator->errors()->add($path, 'La estructura de la tabla no corresponde a la configuración guardada.');

                    continue;
                }

                if ($only_changed && $saved && $this->comparable($values) === $this->comparable($saved_settings[$part]['values'] ?? [])) {
                    continue;
                }

                if (! $values) {
                    if (filter_var($block['insert_values'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        $validator->errors()->add($path, $part === 'dinamic'
                            ? 'Si la tabla va a recibir informacion, debe agregar al menos una fila.'
                            : 'Si la tabla va a recibir informacion, debe rellenar los campos');
                    }

                    continue;
                }

                if (! $definitions) {
                    $validator->errors()->add($path, 'La estructura de la tabla no corresponde a la configuración guardada.');

                    continue;
                }

                $rules = [];
                $unique_fields = [];

                foreach ($definitions as $field => $definition) {
                    $rules[$field] = $this->fieldRules($definition);

                    if (collect($definition['rules'] ?? [])->contains(fn ($rule) => is_string($rule) && str_starts_with($rule, 'unique'))) {
                        $unique_fields[] = $field;
                    }
                }

                if ($part === 'static') {
                    foreach (array_diff(array_keys($values), array_keys($definitions)) as $unknown) {
                        $validator->errors()->add("$path.$unknown", 'Este campo no pertenece a la tabla.');
                    }

                    foreach (Validator::make($values, $rules, $messages)->errors()->messages() as $field => $field_messages) {
                        foreach ($field_messages as $message) {
                            $validator->errors()->add("$path.$field", $message);
                        }
                    }

                    continue;
                }

                $seen = [];

                foreach ($values as $index => $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $row_path = $path.'.'.(isset($row['id']) && is_scalar($row['id']) ? $row['id'] : $index);

                    // `id` es el identificador de la fila, no un campo
                    foreach (array_diff(array_keys($row), array_keys($definitions), ['id']) as $unknown) {
                        $validator->errors()->add("$row_path.$unknown", 'Este campo no pertenece a la tabla.');
                    }

                    foreach (Validator::make($row, $rules, $messages)->errors()->messages() as $field => $field_messages) {
                        foreach ($field_messages as $message) {
                            $validator->errors()->add("$row_path.$field", $message);
                        }
                    }

                    // Un campo único no se repite entre las filas de la tabla
                    foreach ($unique_fields as $field) {
                        $value = $row[$field] ?? null;

                        if ($value === null || ! is_scalar($value)) {
                            continue;
                        }

                        if (isset($seen[$field][(string) $value])) {
                            $validator->errors()->add("$row_path.$field", __('validation.unique'));
                        }

                        $seen[$field][(string) $value] = true;
                    }
                }
            }
        }
    }

    /**
     * Valor listo para comparar: llaves ordenadas, sin distinguir número de texto y sin vacíos (un formulario no envía los
     * nulos ni las listas vacías).
     */
    public function comparable(mixed $value): mixed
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

    /**
     * Los detalles con la estructura del servidor en sus tablas: el `header` y el `body` que llegan del navegador se cambian
     * por los de la configuración del puesto (si la tabla tiene sus mismos campos) o por los que la ficha ya tenía. Del
     * navegador solo se guardan los valores. Va después de validar.
     */
    public function withServerStructure(mixed $details, ?int $technical_sheet_id): mixed
    {
        if (! is_array($details)) {
            return $details;
        }

        $stored = $technical_sheet_id
            ? TechnicalSheetDetail::where('technical_sheet_id', $technical_sheet_id)->get()->keyBy(fn ($detail) => $detail->model_type.':'.$detail->model_id)
            : collect();

        foreach ($details as $index => $detail) {
            if (! is_array($detail) || ! is_array($detail['settings'] ?? null) || ! is_string($detail['model_type'] ?? null) || ! is_scalar($detail['model_id'] ?? null)) {
                continue;
            }

            $saved_settings = json_decode(json_encode($stored->get($detail['model_type'].':'.$detail['model_id'])?->settings), true) ?: [];
            $model = in_array($detail['model_type'], [Process::class, Subprocess::class, Operation::class], true)
                ? $detail['model_type']::withTrashed()->find($detail['model_id'])
                : null;
            $schema = json_decode(json_encode($model?->settings->schema ?? null), true) ?: [];

            foreach (['dinamic', 'static'] as $part) {
                $block = $detail['settings'][$part] ?? null;

                if (! is_array($block) || ! array_key_exists('body', $block)) {
                    continue;
                }

                $server_block = $this->serverBlock($part, $block['body'], $schema[$part] ?? null, $saved_settings[$part] ?? null);

                if ($server_block === null) {
                    continue;
                }

                unset($block['header'], $block['body']);

                foreach (['header', 'body'] as $key) {
                    if (array_key_exists($key, $server_block)) {
                        $block[$key] = $server_block[$key];
                    }
                }

                $details[$index]['settings'][$part] = $block;
            }
        }

        return $details;
    }

    /**
     * Tabla del servidor (con su `header` y su `body`) que corresponde a la que llega, o null si no corresponde a ninguna:
     * la de la configuración del puesto si tiene los mismos campos y, si no, la que la ficha ya tenía. Si no llega la
     * estructura se toma la que la ficha ya tenía y, si no tenía, la del puesto.
     */
    protected function serverBlock(string $part, mixed $sent_body, mixed $schema_block, mixed $saved_block): ?array
    {
        $schema_block = is_array($schema_block) ? $schema_block : [];
        $saved_block = is_array($saved_block) ? $saved_block : [];
        $sent = array_keys($this->definitions($part, $sent_body));
        sort($sent);

        if (! $sent) {
            foreach ([$saved_block, $schema_block] as $server_block) {
                if ($this->definitions($part, $server_block['body'] ?? null)) {
                    return $server_block;
                }
            }

            return null;
        }

        foreach ([$schema_block, $saved_block] as $server_block) {
            $fields = array_keys($this->definitions($part, $server_block['body'] ?? null));
            sort($fields);

            if ($fields === $sent) {
                return $server_block;
            }
        }

        return null;
    }

    /**
     * Campos de una tabla: [campo => definición]. La dinámica es una lista de columnas y la estática, filas de celdas (las
     * de título no llevan valor).
     */
    protected function definitions(string $part, mixed $body): array
    {
        $cells = $part === 'dinamic'
            ? (is_array($body) ? $body : [])
            : collect(is_array($body) ? $body : [])->flatMap(fn ($row) => is_array($row) ? array_values($row) : [])->all();
        $definitions = [];

        foreach ($cells as $cell) {
            if (is_array($cell) && is_string($cell['field'] ?? null) && $cell['field'] !== '' && ($cell['cell'] ?? null) !== 'th') {
                $definitions[$cell['field']] = $cell;
            }
        }

        return $definitions;
    }

    /**
     * Reglas de un campo: las de su definición con las constantes resueltas (`App\Models\X::ITEM_ID`), sin `unique` (se
     * revisa entre las filas) y con `numeric` si el campo es de tipo número, para que `min` y `max` comparen el número.
     */
    protected function fieldRules(array $definition): array
    {
        $rules = [];

        foreach (is_array($definition['rules'] ?? null) ? $definition['rules'] : [] as $rule) {
            if (! is_string($rule) || $rule === '' || str_starts_with($rule, 'unique')) {
                continue;
            }

            preg_match_all('/([A-Za-z\\\\]+)::([A-Z_]+)/', $rule, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                if (defined("{$match[1]}::{$match[2]}")) {
                    $rule = str_replace("{$match[1]}::{$match[2]}", constant("{$match[1]}::{$match[2]}"), $rule);
                }
            }

            $rules[] = $rule;
        }

        if (($definition['type'] ?? null) === 'number' && ! in_array('numeric', $rules, true)) {
            $rules[] = 'numeric';
        }

        return $rules;
    }

    protected function dynamicBodyErrors(mixed $body): array
    {
        if (! is_array($body) || ! array_is_list($body)) {
            return ['dinamic.body' => 'Debe ser una lista.'];
        }

        $errors = [];

        foreach ($body as $index => $definition) {
            $errors += $this->definitionErrors($definition, "dinamic.body.$index");
        }

        return $errors;
    }

    protected function staticBodyErrors(mixed $body): array
    {
        if (! is_array($body) || ! array_is_list($body)) {
            return ['static.body' => 'Debe ser una lista.'];
        }

        $errors = [];

        foreach ($body as $row => $cells) {
            if (! is_array($cells) || ! array_is_list($cells)) {
                $errors["static.body.$row"] = 'Cada fila debe ser una lista.';

                continue;
            }

            foreach ($cells as $column => $cell) {
                if ($cell !== null) {
                    $errors += $this->definitionErrors($cell, "static.body.$row.$column");
                }
            }
        }

        return $errors;
    }

    protected function definitionErrors(mixed $definition, string $path): array
    {
        if (! $this->isObject($definition)) {
            return [$path => 'Debe ser un objeto.'];
        }

        $errors = [];

        if (isset($definition['field']) && ! is_string($definition['field'])) {
            $errors["$path.field"] = 'Debe ser texto.';
        }

        if (! empty($definition['model']) && ! $this->isAppModel($definition['model'])) {
            $errors["$path.model"] = 'El modelo no está permitido.';
        }

        return $errors;
    }

    protected function dynamicValuesErrors(mixed $values): array
    {
        if (! is_array($values) || ! array_is_list($values)) {
            return ['dinamic.values' => 'Debe ser una lista de filas.'];
        }

        $errors = [];

        foreach ($values as $index => $row) {
            if (! $this->isObject($row)) {
                $errors["dinamic.values.$index"] = 'Cada fila debe ser un objeto.';
            }
        }

        return $errors;
    }

    protected function staticValuesErrors(mixed $values): array
    {
        return $this->isObject($values) ? [] : ['static.values' => 'Debe ser un objeto.'];
    }

    protected function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    protected function isAppModel(mixed $class): bool
    {
        return is_string($class)
            && str_starts_with($class, 'App\\Models\\')
            && class_exists($class)
            && is_subclass_of($class, Model::class);
    }
}
