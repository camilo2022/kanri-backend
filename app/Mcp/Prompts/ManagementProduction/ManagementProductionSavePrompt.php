<?php

namespace App\Mcp\Prompts\ManagementProduction;

use App\Mcp\Prompts\RoutePrompt;

class ManagementProductionSavePrompt extends RoutePrompt
{
    protected string $name = 'management_production_save';

    protected string $title = 'Crear o actualizar una orden de producción';

    protected string $description = 'Crear o actualizar una orden de producción';

    protected string $method = 'POST';

    protected string $path = '/management/production/save';

    protected string $business = 'Pantalla de Gestión de producción: crea o actualiza una orden de producción (lote) con su color, curva por destino, tela, procesos y fechas de programación. Sin id CREA con consecutivo y uuid nuevos: exige ficha, corte, estado, lugar de producción, prioridad, color, una tela (Supply) y al menos una curva (Product); el corte debe ser consecutivo respecto del último de la ficha (A para el primero, luego B, C…). Con id EDITA SOLO LO QUE SE ENVÍA: se manda el id y únicamente lo que cambió (un campo de la cabecera, la tela, las tallas modificadas de un destino, la fecha de un proceso); lo que no llega queda igual, así dos personas que cambian campos distintos del mismo lote no se pisan. La ficha de un lote no se cambia, el corte no se revisa al editar, y sin campos o con todo igual a lo guardado responde 422 en `fields` («No enviaste ningún campo…» / «No hiciste ningún cambio…»). Los detalles ya guardados se envían con su id: la tela con el id de su detalle y la curva de un destino que ya existe con el id de su detalle y solo las tallas que cambiaron; una tela o un producto sin id para algo que ya existe da 422. Las reglas que cruzan datos usan lo enviado o, si no llega, lo guardado (estado para programar, color y tela, lugar y proveedor, fechas de procesos vecinos). Al crear, la curva usa los destinos NACIONAL, MEDELLIN o STARA; el producto debe corresponder al destino (la ficha para NACIONAL/MEDELLIN, uno de sus productos STARA para STARA). El color debe estar asociado a la tela. Si el lugar de producción es SATELITE se exige proveedor. Fechas de proceso: el proceso debe estar «En revisión» o «Aprobado» en la ficha, la fecha no puede haber pasado, hoy solo antes de terminar el turno, no puede ser anterior a la de un proceso previo ni posterior a la de uno siguiente, y no se cambia si el lote ya se trabajó allí. Con reasigned_curve se descuentan unidades por talla de otras órdenes de origen (que no deben haberse empezado ni estar programadas). Un destino ya guardado se puede dejar en cero con su id; sin id y en cero no se crea. Devuelve el lote completo y ya actualizado. Confirmar corte, curva, tela, color y orígenes. No hay deshacer directo.';
}
