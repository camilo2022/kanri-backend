<?php

namespace App\Mcp\Prompts\Rule;

use App\Mcp\Prompts\RoutePrompt;

class RuleUpdatePrompt extends RoutePrompt
{
    protected string $name = 'rule_update';

    protected string $title = 'Editar una regla específica';

    protected string $description = 'Editar una regla específica';

    protected string $method = 'PUT';

    protected string $path = '/rules/update/{id}';

    protected string $business = 'Edita una regla estándar de productividad enviando solo lo que cambia: nombre, descripción, capacidades (personas y tiempo) y las relaciones que definen a qué proceso, subproceso, operación u otros criterios aplica son opcionales. Las relaciones van como un mapa: una relación que no se envía NO se toca (omitirla ya no la borra); para vaciar una se envía vacía (null o []). El proceso no se puede vaciar y no hace falta reenviarlo en cada edición. Si se cambia el proceso y el subproceso o la operación guardados quedan incoherentes, hay que enviarlos de nuevo o con null; si el cambio de relaciones hace que las capacidades guardadas incumplan la medición, hay que enviar también las capacidades. Se RECHAZA si el nombre no está en MAYÚSCULAS (uppercase rechaza) o ya lo usa otra regla, si el proceso queda vacío, si el subproceso o la operación no son coherentes con su padre, si un criterio no está habilitado o no existe, si la combinación resultante ya la tiene otra regla activa, o si las capacidades incumplen la medición (una sola capacidad salvo medición por lotes, donde más personas exigen menos tiempo). Confirma con la persona los cambios, pues alteran los tiempos calculados. Es reversible editando de nuevo.';
}
