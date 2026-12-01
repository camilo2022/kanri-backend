<?php

namespace App\Mcp\Prompts\Movement;

use App\Mcp\Prompts\RoutePrompt;

class MovementReassignmentOptionsPrompt extends RoutePrompt
{
    protected string $name = 'movement_reassignment_options';

    protected string $title = 'Opciones de reasignación: lotes a los que se pueden pasar unidades';

    protected string $description = 'Opciones de reasignación: lotes a los que se pueden pasar unidades';

    protected string $method = 'GET';

    protected string $path = '/movements/reassignment_options';

    protected string $business = 'Lista detalles de órdenes de producción para elegir el lote destino de un traslado de unidades. Cada detalle trae su orden de producción (el lote) y el elemento al que apunta; cuando es una curva de producto, ese elemento es el producto con su marca y tallas. Úsala cuando la persona pregunte «¿a qué lote puedo trasladar estas unidades?». Recibe has_destination (obligatorio, verdadero o falso): con verdadero solo trae los detalles que tienen destino, es decir las curvas, y deja por fuera telas, piezas y rollos. Con production_order_detail_id se excluye ese detalle de la lista (el de origen del traslado). No tiene búsqueda ni paginación: devuelve todos los que cumplan. No registra el traslado.';
}
