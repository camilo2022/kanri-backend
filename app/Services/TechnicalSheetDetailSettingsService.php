<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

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
