<?php

namespace App\Mcp\Prompts\ProductionOrder;

use App\Mcp\Prompts\RoutePrompt;

class ProductionOrderUpdatePrompt extends RoutePrompt
{
    protected string $name = 'production_order_update';

    protected string $title = 'Editar una orden de producción';

    protected string $description = 'Editar una orden de producción';

    protected string $method = 'PUT';

    protected string $path = '/technical_sheets/production_orders/update/{id}';

    protected string $business = 'Edita una orden de producción existente enviando solo lo que cambia: todos los campos son opcionales y la ficha técnica no se cambia. Los detalles (production_order_details) se envían por elemento (la curva de un destino, la tela, una pieza o un rollo) y lo que no se envía no se toca: omitir un elemento ya NO lo quita. Para quitar una pieza, un rollo o dejar un destino de la curva en 0 se usa removed_details, una lista de {model_type, model_id, destination}; por ejemplo {"removed_details": [{"model_type": "App\\Models\\Piece", "model_id": 31}]}. El destino (NACIONAL, MEDELLIN o STARA) solo va en los productos; en una pieza o un rollo no se envía. Una pieza o un rollo en cero no es válido: se quitan. La tela no se puede quitar. Si el lote ya se empezó a trabajar o está programado no se puede cambiar el estado ni el corte, ni cambiar o quitar la curva, las piezas ni los rollos. ANTES de quitar algo, consulta la orden para obtener el identificador exacto del elemento y confirma con la persona qué se va a quitar. Cambiar la tela exige enviar en el mismo envío el detalle de la nueva tela con sus filas (y el color si el guardado no pertenece a la tela nueva). Se rechaza si el corte ya existe en otra orden de la misma ficha, si el color no está asociado a la tela (salvo que la orden ya tuviera esa tela y color), por las reglas de curva, rollos (la cantidad disponible no cuenta la propia orden) y piezas, y si en producción en satélite no hay proveedor (con producción en BLESS el proveedor no aplica). Si llega un PDF de trazos se agrega como documento nuevo, sin comparar su nombre. Efectos: un destino quitado queda en 0 (no se borra), las piezas y los rollos quitados se eliminan, y con reasigned_curve se descuentan unidades de otras órdenes origen. Una orden cancelada no se puede reactivar. Confirmar qué se quitará y el efecto sobre otras órdenes si hay reasignación. Las piezas y rollos eliminados y los descuentos de curva no se restauran desde la API.';
}
