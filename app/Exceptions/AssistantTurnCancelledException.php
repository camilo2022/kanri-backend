<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * La persona detuvo la respuesta: el turno termina sin error, sin guardar nada y sin contar en su límite.
 */
class AssistantTurnCancelledException extends RuntimeException {}
