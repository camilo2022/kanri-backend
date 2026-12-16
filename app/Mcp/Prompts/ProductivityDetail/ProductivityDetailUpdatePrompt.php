<?php

namespace App\Mcp\Prompts\ProductivityDetail;

use App\Mcp\Prompts\RoutePrompt;

class ProductivityDetailUpdatePrompt extends RoutePrompt
{
    protected string $name = 'productivity_detail_update';

    protected string $title = 'Editar un registro programado';

    protected string $description = 'Editar un registro programado';

    protected string $method = 'PUT';

    protected string $path = '/productivity/details/update/{id}';

    protected string $business = 'Edita un registro programado enviando solo lo que cambia: puesto (model_type y model_id, siempre juntos), referencia, inicio, empleados y, según el puesto, fin, cantidad multiplicadora o unidades de la tanda. Lo que no se envía se completa con lo guardado y se revisa todo igual; si se cambia de puesto, la cantidad multiplicadora, las unidades y el fin no se heredan y hay que enviarlos de nuevo si el puesto nuevo los pide. Aplica las mismas reglas que programarlo (sin contarse a sí mismo). Se rechaza si el registro ya fue iniciado en la estación (tiene escaneo), si el turno está desactivado o terminó, si el inicio cae fuera del turno o en el pasado con el turno En curso, o si hay cruces de horario, empleados ocupados o ficha técnica Pendiente. Efecto: los empleados, si se envían, reemplazan la lista completa (no puede quedar vacía; las paradas del registro no se tocan); la regla de tiempo solo se recalcula si cambia el puesto o la referencia; se rehace el reparto de unidades del lote en el puesto nuevo y, si cambió de referencia, también en la anterior. La IA debe confirmar los cambios. Reversible editando de nuevo, mientras no se escanee.';
}
