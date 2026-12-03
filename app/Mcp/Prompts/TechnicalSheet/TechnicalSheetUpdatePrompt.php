<?php

namespace App\Mcp\Prompts\TechnicalSheet;

use App\Mcp\Prompts\RoutePrompt;

class TechnicalSheetUpdatePrompt extends RoutePrompt
{
    protected string $name = 'technical_sheet_update';

    protected string $title = 'Editar una ficha técnica';

    protected string $description = 'Editar una ficha técnica';

    protected string $method = 'PUT';

    protected string $path = '/technical_sheets/update/{id}';

    protected string $business = 'Edita una ficha técnica: se envían solo los campos que cambian (por ejemplo, únicamente la colección) y el resto de la ficha queda como está; no hay que enviar fotos ni insumos para cambiar un dato. Lo que se envíe puede ser datos, insumos (se reemplazan por los enviados), fotos nuevas y detalles por proceso. Los detalles solo se tocan si se envían, y entonces deben ir TODOS los de la ficha (procesos, subprocesos y operaciones): los existentes se actualizan (cada detalle exige su estado; si no se envían sus settings se conservan los guardados, y si se envían, aunque vayan vacíos, se reemplazan), los nuevos se crean y los subprocesos u operaciones guardados que no se envíen se quitan de la ficha; si solo se cambia otro dato, no se envían los detalles. Rechazos: no se puede quitar (dejar fuera de los detalles) algo que esté Aprobado ni algo donde algún lote de la ficha ya se trabajó; no se puede agregar un subproceso u operación cuyo proceso o subproceso padre ya está Aprobado; la secuencia debe cumplirse contando lo que queda tras quitar; el código y el producto no pueden repetirse en otra ficha; fecha no posterior a hoy; si se envían insumos, uno por cada tipo requerido; fotos nombradas «código-D» y «código-T»; tablas dinámicas o estáticas con las reglas de sus columnas. Efectos: lo que ya está Aprobado y llega Aprobado se conserva sin cambios; al quitar un subproceso se quitan también sus operaciones; los subprocesos automáticos no se quitan por omisión: se quedan si aplican y se eliminan solos si ya no aplican. Este mismo Request lo usa la edición de transformaciones, por lo que acepta el permiso de fichas o de transformaciones. Confirmar cambios de estado y lo que se quitará. Lo quitado no se restaura desde la API.';
}
