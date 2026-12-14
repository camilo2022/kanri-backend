<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Edición parcial: dice si lo que llegó en una petición de editar es igual a lo que ya está guardado, para responder
 * «no hiciste ningún cambio» en vez de un éxito falso. Los textos se comparan sin espacios de más (el middleware
 * TrimStrings ya los recorta al entrar) y un vacío es lo mismo que null.
 */
class PartialUpdateService
{
    /**
     * Claves de `settings` que pone el sistema, no la persona: al reemplazar el bloque se conservan, así que no cuentan
     * para saber si algo cambió.
     */
    private const SYSTEM_SETTINGS = ['form', 'waiting_units', 'validations', 'break', 'schema', 'simultaneous_operations'];

    /**
     * @param  array<string, mixed>  $input  Solo los campos editables que llegaron en la petición.
     * @param  array<string, mixed>  $stored  Valor guardado de los campos que no son un atributo del modelo (relaciones: lista de ids o un id).
     */
    public function unchanged(?Model $record, array $input, array $stored = []): bool
    {
        // Sin registro (por ejemplo lo guardado en caché) solo se puede comparar lo que viene en $stored
        if ($input === [] || (! $record && array_diff_key($input, $stored))) {
            return false;
        }

        foreach ($input as $field => $sent) {
            $current = array_key_exists($field, $stored) ? $stored[$field] : $record->{$field};

            if ($field === 'settings') {
                $sent = $this->withoutSystemKeys($sent);
                $current = $this->withoutSystemKeys($current);
            }

            if ($this->normalize($sent) !== $this->normalize($current)) {
                return false;
            }
        }

        return true;
    }

    private function withoutSystemKeys(mixed $settings): mixed
    {
        $settings = json_decode(json_encode($settings), true);

        return is_array($settings) ? array_filter(array_diff_key($settings, array_flip(self::SYSTEM_SETTINGS)), fn ($value) => $value !== null) : $settings;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }

        if (is_array($value)) {
            $items = array_map(fn ($item) => $this->normalize($item), $value);

            return array_is_list($items) ? $this->sorted($items) : $this->sortedByKey($items);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        // Una hora con segundos en cero (08:00:00) es la misma que sin ellos (08:00)
        if (preg_match('/^\d{2}:\d{2}:00$/', $text)) {
            $text = substr($text, 0, 5);
        }

        return $text === '' ? null : $text;
    }

    private function sorted(array $items): array
    {
        usort($items, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));

        return $items;
    }

    private function sortedByKey(array $items): array
    {
        ksort($items);

        return $items;
    }
}
