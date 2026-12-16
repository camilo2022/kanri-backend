<?php

namespace App\Mcp\Prompts\ManagementCollection;

use App\Mcp\Prompts\RoutePrompt;

class ManagementCollectionFindPrompt extends RoutePrompt
{
    protected string $name = 'management_collection_find';

    protected string $title = 'Obtener una colección con sus fichas técnicas para gestionarlas';

    protected string $description = 'Obtener una colección con sus fichas técnicas para gestionarlas';

    protected string $method = 'GET';

    protected string $path = '/management/collections/find/{id}';

    protected string $business = 'Es la consulta de la pantalla Gestión de colecciones: trae una colección por su id numérico, para que la gerencia revise en qué estado está cada ficha técnica. Sin más datos devuelve solo la colección y su resumen de marcas, categorías y subcategorías con cuántas fichas tiene cada una (no trae las fichas). Para ver las fichas hay que indicar la marca (`trademark_id`), y se puede acotar con la categoría (`category_id`) o la subcategoría (`subcategory_id`). Úsala cuando la persona diga «muéstrame las fichas de la marca X en la colección Y» o «¿qué fichas de esta colección faltan por aprobar?»: primero pide el resumen, luego las fichas de cada marca y categoría. Cada ficha viene con su producto (marca, subcategoría y categoría), los insumos con su tipo, los detalles por proceso con su estado y tipología, el tipo de prenda, el tono de lavado, el tipo de bota y las fotos delantera y trasera. No trae lotes ni órdenes de producción (eso lo trae la consulta de gestión de producción) ni filtra por estado';
}
