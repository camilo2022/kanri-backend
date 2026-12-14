<?php

namespace App\Mcp\Prompts\Process;

use App\Mcp\Prompts\RoutePrompt;

class ProcessUpdatePrompt extends RoutePrompt
{
    protected string $name = 'process_update';

    protected string $title = 'Editar un proceso';

    protected string $description = 'Editar un proceso';

    protected string $method = 'PUT';

    protected string $path = '/workflow/processes/update/{id}';

    protected string $business = 'Edita un proceso enviando solo lo que cambia: nombre, descripción, procesos posteriores (after_processes) y settings son opcionales. settings es un bloque: si se envía va completo y reemplaza el guardado; si no se envía, no se toca. Aplica las mismas validaciones que crearlo (nombre y color únicos, un solo lugar de producción, medición obligatoria si va en la orden). El schema (tablas de la ficha) no se maneja aquí: se conserva el guardado desde configuración. Efecto: los procesos posteriores solo se cambian si se envía after_processes (omitirlo ya NO los quita; para quitarlos todos se envía vacío, []) y, si se envía settings y el flujo de subprocesos deja de ser sequence, borra las cadenas entre sus subprocesos. Si el proceso ya tiene turnos, trabajos o fichas técnicas, no se pueden cambiar subprocesos, in_production_order, any_workstation, holding, subprocess_flow, paragraph ni productivity_measurement. Cambiar in_production_order, productivity_measurement, any_workstation o los posteriores altera quién es el primer proceso, la medición de sus puestos y qué puestos trabajan cada referencia, así que afecta programación futura. Responde 200. La IA debe confirmar los cambios y avisar de ese impacto. Reversible editando de nuevo, salvo las cadenas borradas.';
}
