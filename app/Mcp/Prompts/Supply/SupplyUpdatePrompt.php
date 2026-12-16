<?php

namespace App\Mcp\Prompts\Supply;

use App\Mcp\Prompts\RoutePrompt;

class SupplyUpdatePrompt extends RoutePrompt
{
    protected string $name = 'supply_update';

    protected string $title = 'Editar un insumo';

    protected string $description = 'Editar un insumo';

    protected string $method = 'PUT';

    protected string $path = '/typification/supply_types/supplies/update/{id}';

    protected string $business = 'Edita un insumo. El tipo no cambia: el formulario que se aplica es el del tipo que el insumo ya tiene. Se envía solo lo que cambia: nombre y descripción son opcionales; values (valores del formulario) y class (relaciones con catálogos) son mapas por campo, y un campo que no se envía NO se toca (omitirlo ya no lo borra); para vaciar un campo que no es obligatorio se envía vacío (null) y, en una lista de catálogo, vacía ([]); un campo obligatorio no se puede vaciar. Los datos guardados que no son del formulario (por ejemplo los de los rollos migrados) se conservan siempre. Las fotos solo se procesan si llegan (se pueden marcar archivos para eliminar, pero solo del propio insumo). Se rechaza si el nombre lo usa otro insumo, si un valor incumple las reglas del formulario del tipo o si una relación no pertenece al grupo configurado. Queda en la auditoría. La IA debe mostrar qué cambia y confirmar. Los datos son reversibles al editar; las fotos eliminadas o reemplazadas pueden no recuperarse.';
}
