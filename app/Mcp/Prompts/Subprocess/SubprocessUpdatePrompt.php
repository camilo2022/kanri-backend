<?php

namespace App\Mcp\Prompts\Subprocess;

use App\Mcp\Prompts\RoutePrompt;

class SubprocessUpdatePrompt extends RoutePrompt
{
    protected string $name = 'subprocess_update';

    protected string $title = 'Editar un subproceso';

    protected string $description = 'Editar un subproceso';

    protected string $method = 'PUT';

    protected string $path = '/workflow/processes/subprocesses/update/{id}';

    protected string $business = 'Edita un subproceso enviando solo lo que cambia: nombre, descripción, siguientes (after_subprocesses) y settings son opcionales y el subproceso conserva su proceso. settings es un bloque: si se envía va completo y reemplaza el guardado; si no, no se toca. Aplica las mismas validaciones que al crearlo (nombre y color únicos; siguientes solo hermanos del proceso en secuencia, sin ser él mismo ni formar ciclos; un regreso debe apuntar a un paso anterior; ciclos revisados tono por tono). El schema no se edita aquí: se conserva. Efecto: las flechas de siguientes solo cambian si se envía after_subprocesses (omitirlo ya NO las quita; para quitarlas todas se envía vacío, []). Las claves de settings cambian reglas del flujo: in_technical_sheet decide si va solo si la ficha lo marca, only_after_previous si exige el anterior, next_conditions filtra por tono, productivity_measurement, time_multiplier, units_entry y schedule_units cambian cómo se mide, programa y cuenta. Responde 200. La IA debe confirmar los cambios y advertir del impacto. Reversible editando.';
}
