<?php

namespace App\Mcp\Prompts\Operation;

use App\Mcp\Prompts\RoutePrompt;

class OperationUpdatePrompt extends RoutePrompt
{
    protected string $name = 'operation_update';

    protected string $title = 'Editar una operación';

    protected string $description = 'Editar una operación';

    protected string $method = 'PUT';

    protected string $path = '/workflow/processes/subprocesses/operations/update/{id}';

    protected string $business = 'Edita una operación enviando solo lo que cambia (todo es opcional y la operación conserva su subproceso: no se envía subprocess_id), con las mismas validaciones que crearla (nombre y color únicos; siguientes, dependencias y subprocesos siguientes coherentes con el flujo del subproceso y sin ciclos). El schema no se edita aquí: se conserva. Efecto: las listas after_operations, after_subprocesses y before_operations solo se aplican si se envían (omitirlas ya NO las toca; para vaciar una se envía vacía, []); «depende de» se agrega o quita en la operación de la que depende. Las claves de settings cambian reglas: productivity_measurement, time_multiplier, units_entry y schedule_units sobrescriben lo heredado del subproceso; in_technical_sheet decide si la ficha debe marcarla. Efecto en programación y conteo de turnos futuros. La IA debe confirmar los cambios. Reversible editando de nuevo.';
}
