<?php

namespace App\Support;

use App\Models\Subitem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Validador de la API: si el único problema de un id que viene en la URL es que no existe (regla `exists`), responde 404
 * en lugar de 422, porque el recurso que se pide no existe (no es un error del formulario).
 */
class ApiValidator extends Validator
{
    public function passes()
    {
        $passes = parent::passes();

        if (! $passes && $this->failsOnlyOnMissingRouteRecord()) {
            throw new NotFoundHttpException('El registro solicitado no existe.', new ModelNotFoundException());
        }

        return $passes;
    }

    /**
     * `uppercase` de Laravel convierte el valor sin revisar su tipo y con una lista lanza TypeError (500). Si no es texto
     * no opina: la regla `string` es la que responde 422.
     */
    public function validateUppercase($attribute, $value, $parameters)
    {
        return ! is_string($value) || (parent::validateUppercase($attribute, $value, $parameters) && $this->validateNoHtml($attribute, $value));
    }

    /**
     * Los textos que se guardan se muestran en avisos de la pantalla que interpretan HTML: sin `<` ni `>` no hay etiquetas que
     * inyectar. Si no es texto no opina: la regla `string` responde 422.
     */
    public function validateNoHtml($attribute, $value): bool
    {
        return ! is_string($value) || ! preg_match('/[<>]/', $value);
    }

    /**
     * Un código numérico no empieza por cero: «01006» y «1006» serían el mismo código escrito de dos formas. Si no es texto no
     * opina: la regla `numeric` responde 422.
     */
    public function validateNoLeadingZero($attribute, $value): bool
    {
        return ! is_string($value) || ! preg_match('/^0\d/', $value);
    }

    /**
     * `uppercase` también rechaza `<` y `>`: en ese caso el mensaje es el del HTML, no el de las mayúsculas.
     */
    protected function getMessage($attribute, $rule)
    {
        if ($rule === 'Uppercase' && ! $this->validateNoHtml($attribute, data_get($this->data, $attribute))) {
            return parent::getMessage($attribute, 'NoHtml');
        }

        return parent::getMessage($attribute, $rule);
    }

    /**
     * `regex` de Laravel llama a preg_match sin protegerlo: una expresión inválida (por ejemplo la que una marca o una
     * talla guardó mal) lanza ErrorException (500). Aquí una expresión que no compila simplemente no coincide.
     */
    public function validateRegex($attribute, $value, $parameters)
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }

        $this->requireParameterCount(1, $parameters, 'regex');

        return @preg_match($parameters[0], $value) === 1;
    }

    private function failsOnlyOnMissingRouteRecord(): bool
    {
        $route = request()->route();
        if (! $route) {
            return false;
        }

        $routeParams = array_keys($route->parameters());
        foreach ($this->failed() as $attribute => $rules) {
            if (in_array($attribute, $routeParams, true) && array_key_exists('Exists', $rules)) {
                return true;
            }
        }

        return false;
    }
}
