<?php

namespace App\Services;

use App\Models\BloodType;
use App\Models\DocumentType;
use App\Models\Gender;
use App\Models\Person;

/**
 * Personas jurídicas: su tipo sale del tipo de documento (NIT es JURÍDICA). No tienen apellidos, fecha de nacimiento,
 * género ni tipo de sangre; la razón social va en `names`. Las columnas de género y sangre son obligatorias en la base,
 * así que se guarda el valor «NO APLICA» de cada catálogo.
 */
class LegalPersonService
{
    public const LEGAL = 'JURÍDICA';

    public const NATURAL = 'NATURAL';

    public const NOT_APPLICABLE = 'NO APLICA';

    public const NAME_REGEX = '/^[A-Za-zÁÉÍÓÚáéíóúÑñ0-9\s.,&\-()\/]+$/';

    public const NAME_MAX = 120;

    /** Nombres y apellidos de toda persona se guardan en mayúsculas y sin espacios (ni invisibles) al inicio o al final: sin esto un nombre con espacio inicial se ordenaba antes que todos. */
    public function uppercased(array $data): array
    {
        foreach (['names', 'last_names'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = mb_strtoupper(preg_replace('/^[\s\x{00A0}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{200B}\x{FEFF}]+$/u', '', $data[$field]));
            }
        }

        return $data;
    }

    public function isLegal(?int $document_type_id): bool
    {
        if (! $document_type_id) {
            return false;
        }

        return mb_strtoupper((string) DocumentType::withTrashed()->find($document_type_id)?->person_type()->first()?->name) === self::LEGAL;
    }

    /** Qué guardar en una persona jurídica; `$complete` agrega los datos que no aplican (al crearla o al pasar de natural a jurídica). */
    public function apply(Person $person, bool $complete): void
    {
        $person->names = mb_strtoupper((string) $person->names);
        $person->last_names = '';

        if ($complete) {
            $person->birth_date = null;
            $person->gender_id = Gender::where('name', self::NOT_APPLICABLE)->value('id');
            $person->blood_type_id = BloodType::where('name', self::NOT_APPLICABLE)->value('id');
        }
    }
}
