<?php

namespace App\Mcp\Prompts\Module;

use App\Mcp\Prompts\RoutePrompt;

class ModuleUpdatePrompt extends RoutePrompt
{
    protected string $name = 'module_update';

    protected string $title = 'Editar un módulo';

    protected string $description = 'Editar un módulo';

    protected string $method = 'PUT';

    protected string $path = '/navegation/modules/update/{id}';

    protected string $business = 'Edita el nombre, el icono y, si es una página directa, su url y su permiso. No modifica los submódulos que ya tiene. Solo se envía lo que cambia. Se RECHAZA si el módulo no existe, si el nombre coincide con el de otro módulo (activo o eliminado), si pasa de 18 caracteres o tiene un formato no permitido (solo letras con tildes y ñ separadas por espacios o por punto y espacio), o si el icono no cumple el formato Fa… de Font Awesome. No exige mayúsculas. También se RECHAZA cambiar entre carpeta y página directa (has_submodules) si el módulo tiene o tuvo submódulos, dejar url o permiso en una carpeta, dejar una página directa sin url o sin permiso, o repetir una url o un permiso que ya usa otro módulo o submódulo. Confirma con la persona cuál módulo cambia y los nuevos valores, pues el menú de todos los usuarios cambia. Es reversible volviendo a editarlo.';
}
