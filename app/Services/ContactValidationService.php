<?php

namespace App\Services;

use App\Models\Country;
use App\Models\DocumentType;

/**
 * Validación del documento según las reglas de su tipo y del teléfono según las reglas de su país, para las entidades
 * que los llevan (empresas, sedes).
 */
class ContactValidationService
{
    public const PHONE_COUNTRY_REQUIRED = 'Falta el indicativo.';

    public const PHONE_REQUIRED = 'Falta el número.';

    public const PHONE_BOTH_REQUIRED = 'Falta el indicativo y el número.';

    /**
     * Si faltan indicativo y número, deja un solo mensaje (en la clave del número) en lugar de uno por cada campo.
     */
    public function mergePhoneRequired($errors, string $country_key, string $phone_key): void
    {
        if ($errors->first($country_key) === self::PHONE_COUNTRY_REQUIRED && $errors->first($phone_key) === self::PHONE_REQUIRED) {
            $errors->forget($country_key);
            $errors->forget($phone_key);
            $errors->add($phone_key, self::PHONE_BOTH_REQUIRED);
        }
    }

    /**
     * Mensaje de error del documento según las reglas activas de su tipo, o null si cumple alguna. Un tipo sin reglas
     * no se puede usar.
     */
    public function documentError(int $document_type_id, string $document): ?string
    {
        $validations = $this->activeValidations(data_get(DocumentType::withTrashed()->find($document_type_id)?->settings, 'validations'));

        if ($validations->isEmpty()) {
            return 'El tipo de documento no tiene reglas de validación configuradas.';
        }

        return $this->firstMatchError($validations, $document);
    }

    /**
     * Mensaje de error del teléfono según las reglas activas de su país, o null si cumple alguna. Un país sin reglas
     * no se puede usar.
     */
    public function phoneError(int $country_id, string $phone): ?string
    {
        $validations = $this->activeValidations(data_get(Country::find($country_id)?->settings, 'validations'));

        if ($validations->isEmpty()) {
            return 'El país no tiene reglas de validación de teléfono configuradas.';
        }

        return $this->firstMatchError($validations, $phone);
    }

    private function activeValidations($validations)
    {
        return collect($validations ?? [])->filter(fn ($item) => empty($item->deleted_at ?? null) && filled($item->regex ?? null));
    }

    private function firstMatchError($validations, string $value): ?string
    {
        foreach ($validations as $item) {
            if (@preg_match($item->regex, $value) === 1) {
                return null;
            }
        }

        return $validations->pluck('message')->filter()->implode("\n") ?: 'Formato inválido.';
    }
}
