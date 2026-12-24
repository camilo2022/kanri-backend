<?php

namespace App\Services;

use App\Models\Trademark;

/**
 * Formato de la referencia de un producto: debe cumplir alguna de las validaciones activas de su marca. Una marca sin
 * validaciones no recibe referencias hasta que se le configuren.
 */
class ReferenceFormatService
{
    /**
     * Mensaje de error de la referencia, o null si cumple alguna validación de la marca.
     */
    public function error(mixed $trademark_id, mixed $code): ?string
    {
        $code = is_string($code) ? $code : '';
        $messages = [];

        foreach (Trademark::find($trademark_id)?->settings?->validations ?? [] as $item) {
            if (! empty($item->deleted_at)) {
                continue;
            }

            if (@preg_match($item->regex, $code) === 1) {
                return null;
            }

            $messages[] = $item->message;
        }

        return $messages
            ? "No cumple con ninguna de las validaciones:\n• ".implode("\n• ", $messages)
            : 'No cumple con ninguna de las validaciones.';
    }
}
