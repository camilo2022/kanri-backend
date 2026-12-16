<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lo que la persona editó en la tarjeta de una acción de Blessi no es válido (o la tarjeta ya no sirve). Lleva los errores por
 * campo para responderlos como 422 sin gastar el ticket.
 */
class AssistantActionInvalid extends RuntimeException
{
    /**
     * @param  array<string, string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(collect($errors)->first() ?? 'La acción no es válida.');
    }
}
