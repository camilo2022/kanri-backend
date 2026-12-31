<?php

namespace App\Http\Controllers;

use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderAllRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderExportPDFRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderFindRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderStoreRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderUpdateRequest;
use App\Http\Resources\TechnicalSheet\ProductionOrder\ProductionOrderCollection;
use App\Http\Resources\TechnicalSheet\ProductionOrder\ProductionOrderResource;
use App\Models\File;
use App\Models\Piece;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductionOrderDetailQuantities;
use App\Models\Productivity;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Services\ChromePdfService;
use App\Services\ConsecutiveService;
use App\Services\FileService;
use App\Services\ProductionOrderCurveService;
use App\Services\ProductionPlanService;
use App\Services\ProductivityDetailService;
use App\Services\QrCodeService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;

/**
 * @OA\Schema(
 *     schema="ProductionOrder",
 *     type="object",
 *     description="Orden de producción (lote: referencia + corte, por ejemplo LM4521-A) como la entrega `ProductionOrderResource` (find, store y update). Fechas en `Y-m-d H:i:s`. Las relaciones se cargan según la operación: `find` carga todas; `store` y `update` las leen al serializar. Este Resource no trae `uuid` (sí lo trae la lista).",
 *
 *     @OA\Property(property="id", type="integer", example=1315),
 *     @OA\Property(property="technical_sheet_id", type="integer", example=905),
 *     @OA\Property(property="consecutive", type="string", description="Consecutivo generado por el procedimiento `generate_production_order_consecutive`.", example="OP-000412"),
 *     @OA\Property(property="efficiency", type="number", example=85),
 *     @OA\Property(property="cut", type="string", description="Identificador del lote (corte) dentro de la referencia.", example="A"),
 *     @OA\Property(property="width", type="number", description="Ancho de la tela.", example=1.6),
 *     @OA\Property(property="pocket_fabric", type="boolean", example=false),
 *     @OA\Property(property="observation", type="string", nullable=true, example="CORTAR CON TENDIDO DOBLE"),
 *     @OA\Property(property="settings", type="array", description="Tendidos de la orden. Cada elemento trae `large` y `quantity` (ver `ProductionOrderRequest`).", @OA\Items(type="object", @OA\Property(property="large", type="number", example=12.5), @OA\Property(property="quantity", type="integer", example=30))),
 *     @OA\Property(property="status", type="string", enum={"Pendiente", "Aprobado", "Cancelado"}, example="Pendiente"),
 *     @OA\Property(property="priority", type="integer", nullable=true, description="Prioridad (1 muy baja a 5 muy alta); la asigna Gestión de producción.", example=3),
 *     @OA\Property(property="production_place", type="string", enum={"BLESS", "SATELITE"}, example="BLESS"),
 *     @OA\Property(property="in_traceability", type="boolean", description="true si el lote ya tiene movimientos o productividad: no se le puede reasignar curva ni usarlo de origen; la pantalla oculta «Reasignar Lote».", example=false),
 *     @OA\Property(property="supplier_id", type="integer", nullable=true, description="Proveedor; obligatorio cuando el lugar es SATELITE.", example=null),
 *     @OA\Property(property="created_at", type="string", example="2026-10-22 11:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-10-22 11:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="technical_sheet", type="object", nullable=true, description="Ficha técnica. En `find` trae el producto (con marca, grupo y tallas, subcategoría y categoría), los productos STARA, el tipo de prenda, el subgrupo, la colección y las fotos."),
 *     @OA\Property(property="strokes", nullable=true, description="Archivo PDF de los trazos (tipo de archivo 3, subtipo 15).", allOf={@OA\Schema(ref="#/components/schemas/File")}),
 *     @OA\Property(property="production_order_details", type="array", description="Detalles de la orden: curva de cada destino (Product, con `production_order_detail_quantities`), tela y rollos (Supply), color, piezas, procesos programados y reasignaciones; `model` es el elemento al que apunta cada uno.", @OA\Items(type="object")),
 *     @OA\Property(property="fabric", type="object", nullable=true, description="Detalle de la tela de la orden (con su `model`)."),
 *     @OA\Property(property="fabric_id", type="integer", nullable=true, description="Identificador del detalle de tela (no del insumo).", example=40118),
 *     @OA\Property(property="color", type="array", description="Color de la orden.", @OA\Items(ref="#/components/schemas/Subitem")),
 *     @OA\Property(property="pieces", type="array", description="Detalles de tipo pieza.", @OA\Items(type="object")),
 *     @OA\Property(property="rolls", type="array", description="Rollos de tela con metros asignados a la orden.", @OA\Items(type="object")),
 *     @OA\Property(property="reassignments", type="array", description="Reasignaciones de curva desde otras órdenes.", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="ProductionOrderListItem",
 *     type="object",
 *     description="Orden de producción como la entrega `ProductionOrderCollection` (all). Trae `uuid` y los proveedores, pero no `color`, `rolls`, `reassignments` ni `priority`. Las claves `estimate`, `previous_missing` y `previous` solo salen cuando se envían `process_id`, `model_type` y `model_id` (programación del turno); `planned_date` cuando se envía `process_id` con puesto.",
 *
 *     @OA\Property(property="id", type="integer", example=1315),
 *     @OA\Property(property="has_audits", type="boolean", description="Si la orden tiene historial de auditoría.", example=true),
 *     @OA\Property(property="uuid", type="string", format="uuid", nullable=true, description="Identificador público; se usa en las rutas de PDF.", example="9b2f3a54-6c1e-4d57-8a0f-1e2d3c4b5a69"),
 *     @OA\Property(property="technical_sheet_id", type="integer", example=905),
 *     @OA\Property(property="production_place", type="string", enum={"BLESS", "SATELITE"}, example="BLESS"),
 *     @OA\Property(property="supplier_id", type="integer", nullable=true, example=null),
 *     @OA\Property(property="consecutive", type="string", example="OP-000412"),
 *     @OA\Property(property="efficiency", type="number", example=85),
 *     @OA\Property(property="cut", type="string", example="A"),
 *     @OA\Property(property="width", type="number", example=1.6),
 *     @OA\Property(property="pocket_fabric", type="boolean", example=false),
 *     @OA\Property(property="observation", type="string", nullable=true, example="CORTAR CON TENDIDO DOBLE"),
 *     @OA\Property(property="settings", type="array", @OA\Items(type="object", @OA\Property(property="large", type="number", example=12.5), @OA\Property(property="quantity", type="integer", example=30))),
 *     @OA\Property(property="status", type="string", enum={"Pendiente", "Aprobado", "Cancelado"}, example="Pendiente"),
 *     @OA\Property(property="created_at", type="string", example="2026-10-22 11:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-10-22 11:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="strokes", nullable=true, allOf={@OA\Schema(ref="#/components/schemas/File")}),
 *     @OA\Property(property="technical_sheet", type="object", nullable=true, description="Ficha técnica con su producto, productos STARA y tipo de prenda (y las tipologías de cada proceso con `with_typologies`)."),
 *     @OA\Property(property="production_order_details", type="array", @OA\Items(type="object")),
 *     @OA\Property(property="fabric", type="object", nullable=true),
 *     @OA\Property(property="pieces", type="array", @OA\Items(type="object")),
 *     @OA\Property(property="supplier", type="object", nullable=true),
 *     @OA\Property(property="estimate", type="object", description="Solo con `process_id`, `model_type` y `model_id`: estimado del lote en el puesto."),
 *     @OA\Property(property="previous_missing", type="array", description="Solo con puesto: puestos anteriores de la cadena donde al lote aún le falta estar programado.", @OA\Items(type="object", @OA\Property(property="model_type", type="string", example="App\Models\Operation"), @OA\Property(property="model_id", type="integer", example=312), @OA\Property(property="name", type="string", example="EXTENDIDO"))),
 *     @OA\Property(property="previous", type="array", description="Solo con puesto: puestos que van antes en la cadena del lote.", @OA\Items(type="object", @OA\Property(property="model_type", type="string", example="App\Models\Operation"), @OA\Property(property="model_id", type="integer", example=312))),
 *     @OA\Property(property="planned_date", type="string", nullable=true, description="Solo con `process_id`: fecha que Gestión de producción le puso al lote en ese proceso.", example="2026-10-27")
 * )
 *
 * @OA\Schema(
 *     schema="ProductionOrderResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="production_order", ref="#/components/schemas/ProductionOrder"),
 *         @OA\Property(property="status_production_order", type="array", description="Estados posibles de una orden.", @OA\Items(type="string"), example={"Pendiente", "Cancelado", "Aprobado"})
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="ProductionOrderListResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="production_orders", type="array", @OA\Items(ref="#/components/schemas/ProductionOrderListItem")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="ProductionOrderFormDetail",
 *     type="object",
 *     required={"model_type"},
 *     description="Detalle que se guarda con la orden. Según `model_type`: Product = curva de un destino (`destination` y `sizes`); Supply con `rows` = tela distribuida por tallas; Supply sin `rows` = rollo (`settings.quantity` en metros); Piece = pieza (`settings.quantity`); Color = color de la orden. Los productos con curva en 0 y las telas, rollos y piezas con cantidad vacía o 0 no se guardan.",
 *
 *     @OA\Property(property="model_type", type="string", enum={"App\Models\Product", "App\Models\Supply", "App\Models\Color", "App\Models\Piece"}, example="App\Models\Product"),
 *     @OA\Property(property="model_id", type="integer", description="Identificador del producto, insumo, color o pieza. Debe existir; para la tela, el de `fabric_id`; para el color, el de `color_id`; para la curva, el producto de la ficha (`GET /products/all`); para una pieza, `GET /pieces/all`.", example=1520),
 *     @OA\Property(property="destination", type="string", nullable=true, enum={"NACIONAL", "MEDELLIN", "STARA"}, description="Obligatorio para los productos.", example="NACIONAL"),
 *     @OA\Property(property="sizes", type="array", description="Curva de un producto: cantidad por talla. `size_id` es una talla de la marca del producto (`GET /sizes/all`); `quantity` es un entero de 0 a 100.000.", @OA\Items(type="object", @OA\Property(property="size_id", type="integer", example=101), @OA\Property(property="quantity", type="integer", example=120))),
 *     @OA\Property(property="rows", type="array", description="Tela: filas con la cantidad por talla. En cada talla, `id` es el de la cantidad existente (`null` si es nueva).", @OA\Items(type="object", @OA\Property(property="sizes", type="array", @OA\Items(type="object", @OA\Property(property="id", type="integer", nullable=true, example=null), @OA\Property(property="size_id", type="integer", example=101), @OA\Property(property="quantity", type="integer", example=60))))),
 *     @OA\Property(property="settings", type="object", description="Rollo o pieza: `quantity` es obligatoria. En un rollo no puede superar los metros disponibles del rollo.", @OA\Property(property="quantity", type="number", example=45.5))
 * )
 *
 * @OA\Schema(
 *     schema="ProductionOrderRequest",
 *     type="object",
 *     required={"technical_sheet_id", "efficiency", "cut", "fabric_id", "color_id", "width", "pocket_fabric", "status", "production_place", "production_order_details", "settings"},
 *     description="Sin archivo se envía como `application/json`: es la forma de probarlo desde esta página. `multipart/form-data` solo hace falta para adjuntar el PDF de trazos, y ahí cada lista va campo por campo con la notación de corchetes (`settings[0][large]`, `production_order_details[0][model_type]`); el formulario multipart de esta página envía cada lista como un solo texto y la API responde «Debe ser una lista». Los identificadores de los ejemplos son ilustrativos: cambian de una base a otra, y cada campo dice de dónde sale el valor real. Hay diferencias entre crear y editar (ver cada operación).",
 *
 *     @OA\Property(property="technical_sheet_id", type="integer", description="Ficha técnica de la orden. Debe existir y estar En revisión o Aprobado. Es el `technical_sheet.id` de la referencia en `GET /products/all`.", example=905),
 *     @OA\Property(property="efficiency", type="number", minimum=1, maximum=100, example=85),
 *     @OA\Property(property="cut", type="string", maxLength=1, description="Corte del lote: una sola letra de la A a la Z, en MAYÚSCULAS. No puede repetirse dentro de la misma ficha.", example="A"),
 *     @OA\Property(property="fabric_id", type="integer", description="Tela (insumo) de un tipo de insumo apto para órdenes. Solo se valida: la tela se guarda desde `production_order_details` (insumo con `rows`). Sale de `GET /typification/supply_types/supplies/all/{supply_type_id}` con el tipo de insumo de las telas.", example=5230),
 *     @OA\Property(property="color_id", type="integer", description="Color de la orden. Debe estar asociado a la tela: es uno de los colores que trae esa tela (o `GET /colors/all`).", example=3120),
 *     @OA\Property(property="width", type="number", minimum=1, maximum=999999.99, description="Ancho de la tela, hasta 2 decimales.", example=1.6),
 *     @OA\Property(property="pocket_fabric", type="boolean", example=false),
 *     @OA\Property(property="observation", type="string", nullable=true, maxLength=1000, example="CORTAR CON TENDIDO DOBLE"),
 *     @OA\Property(property="status", type="string", enum={"Pendiente", "Aprobado", "Cancelado"}, example="Pendiente"),
 *     @OA\Property(property="production_place", type="string", enum={"BLESS", "SATELITE"}, example="BLESS"),
 *     @OA\Property(property="supplier_id", type="integer", nullable=true, description="Obligatorio si `production_place` es SATELITE. Debe existir como proveedor (`GET /typification/supplier_types/suppliers/all/{supplier_type_id}`); si falta responde «Debes elegir el satélite.». Con BLESS se ignora y la orden queda sin proveedor.", example=null),
 *     @OA\Property(property="settings", type="array", description="Tendidos del lote. `quantity` no puede repetirse entre elementos.", @OA\Items(type="object", required={"large", "quantity"}, @OA\Property(property="large", type="number", example=12.5), @OA\Property(property="quantity", type="integer", minimum=1, example=30))),
 *     @OA\Property(property="production_order_details", type="array", @OA\Items(ref="#/components/schemas/ProductionOrderFormDetail")),
 *     @OA\Property(property="removed_details", type="array", description="Solo al editar. Lo que se quita: un destino de la curva queda en 0, una pieza o un rollo se eliminan; la tela no se puede quitar. `destination` es obligatorio solo en productos.", @OA\Items(type="object", required={"model_type", "model_id"}, @OA\Property(property="model_type", type="string", enum={"App\Models\Product", "App\Models\Piece", "App\Models\Supply"}), @OA\Property(property="model_id", type="integer", example=31), @OA\Property(property="destination", type="string", nullable=true, enum={"NACIONAL", "MEDELLIN", "STARA"}))),
 *     @OA\Property(property="reasigned_curve", type="boolean", description="`true`: reasigna curva de otras órdenes (requiere `reassigned_origins`). El nombre del campo se escribe así en el código.", example=false),
 *     @OA\Property(
 *         property="reassigned_origins",
 *         type="array",
 *         description="Obligatorio si `reasigned_curve` es `true`. No se permite reasignar de un lote que ya se empezó a trabajar o está programado.",
 *
 *         @OA\Items(
 *             type="object",
 *             required={"production_order_id", "selected_rows", "reassigned_details"},
 *
 *             @OA\Property(property="production_order_id", type="integer", description="Orden de origen.", example=1290),
 *             @OA\Property(property="selected_rows", type="array", @OA\Items(type="string", enum={"NACIONAL", "MEDELLIN", "STARA"})),
 *             @OA\Property(property="reassigned_details", type="array", description="Unidades que entrega el origen, por destino del lote que recibe. Cada `quantity` es un entero de 0 a 100.000 y el origen debe entregar al menos una unidad; no puede pedir más de lo que tiene en sus `selected_rows`.", @OA\Items(type="object", @OA\Property(property="location", type="string", enum={"NACIONAL", "MEDELLIN", "STARA"}, example="NACIONAL"), @OA\Property(property="sizes", type="array", @OA\Items(type="object", @OA\Property(property="size_id", type="integer", example=101), @OA\Property(property="quantity", type="integer", minimum=0, maximum=100000, example=5)))))
 *         )
 *     ),
 *     @OA\Property(property="strokes_file", type="object", description="Trazos en PDF (opcional).", @OA\Property(property="file", type="string", format="binary", description="PDF de máximo 10 MB. Al crear, el nombre del archivo (sin extensión) debe ser el código de la referencia seguido de un guion y el corte, por ejemplo `LM4521-A`."), @OA\Property(property="photo_type_id", type="integer", description="Tipo de archivo (no se valida). Hoy: 3.", example=3), @OA\Property(property="photo_subtype_id", type="integer", description="Subtipo de archivo (no se valida). Hoy: 15 = trazos.", example=15))
 * )
 */
class ProductionOrderController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/technical_sheets/production_orders/all",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Listar las órdenes de producción",
     *     description="Lista paginada de órdenes (lotes) de todas las fichas, con ficha, producto, curva, tela, piezas, trazos y proveedor. Sin ficha técnica en la ruta exige `start_date` y `end_date` (o `process_id`). Con la ficha en la ruta (`/all/{technical_sheet_id}`) solo las de esa ficha. La usan el cronograma, Gestión de producción y la programación del turno. Sin `per_page` devuelve todas en una sola página.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Texto a buscar en el consecutivo y en el corte.",
     *
     *         @OA\Schema(type="string", example="OP-0004")
     *     ),
     *
     *     @OA\Parameter(
     *         name="column",
     *         in="query",
     *         required=false,
     *         description="Columna para ordenar. Solo se aplica junto con `dir`.",
     *
     *         @OA\Schema(type="string", enum={"id", "consecutive", "cut", "status", "created_at", "updated_at", "deleted_at"}, example="consecutive")
     *     ),
     *
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashedOptional"),
     *     @OA\Parameter(
     *         name="start_date",
     *         in="query",
     *         required=false,
     *         description="Fecha inicial (`Y-m-d`). Solo trae órdenes con algún proceso programado desde esa fecha (`settings.date` de un detalle). Obligatoria si no se envía ni la ficha técnica ni `process_id`.",
     *
     *         @OA\Schema(type="string", format="date", example="2026-10-01")
     *     ),
     *
     *     @OA\Parameter(
     *         name="end_date",
     *         in="query",
     *         required=false,
     *         description="Fecha final (`Y-m-d`), igual o posterior a `start_date`. Solo trae órdenes con algún proceso programado hasta esa fecha. Obligatoria en los mismos casos que `start_date`.",
     *
     *         @OA\Schema(type="string", format="date", example="2026-10-31")
     *     ),
     *
     *     @OA\Parameter(
     *         name="processes_id[]",
     *         in="query",
     *         required=false,
     *         description="Procesos (al menos uno): solo órdenes con un detalle de alguno de esos procesos; junto con las fechas, programado en ellos.",
     *
     *         @OA\Schema(type="array", @OA\Items(type="integer", example=301))
     *     ),
     *
     *     @OA\Parameter(
     *         name="has_programations",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: solo órdenes con algún proceso programado; `false`/`0`: solo las que no tienen ninguno. No pasa por validación (el código lo lee directamente).",
     *
     *         @OA\Schema(type="boolean", example=true)
     *     ),
     *
     *     @OA\Parameter(
     *         name="with_typologies",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: cada ficha trae además las tipologías de sus detalles de proceso (cronograma de producción).",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Parameter(
     *         name="process_id",
     *         in="query",
     *         required=false,
     *         description="Proceso a programar. Solo trae los lotes programables en ese proceso (la ficha lo tiene en revisión o aprobado y, si no es el primero, ya recibió unidades). Con `model_type` y `model_id` filtra por puesto y agrega `estimate`, `previous_missing` y `previous`.",
     *
     *         @OA\Schema(type="integer", example=301)
     *     ),
     *
     *     @OA\Parameter(
     *         name="model_type",
     *         in="query",
     *         required=false,
     *         description="Tipo de puesto de trabajo. Se envía junto con `model_id`.",
     *
     *         @OA\Schema(type="string", enum={"App\Models\Process", "App\Models\Subprocess", "App\Models\Operation"}, example="App\Models\Operation")
     *     ),
     *
     *     @OA\Parameter(
     *         name="model_id",
     *         in="query",
     *         required=false,
     *         description="Puesto de trabajo (proceso, subproceso u operación activo). Se envía junto con `model_type`.",
     *
     *         @OA\Schema(type="integer", example=312)
     *     ),
     *
     *     @OA\Parameter(
     *         name="pending_previous",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: con puesto, incluye también los lotes a los que solo les falta el puesto anterior de la cadena (`previous_missing` dice cuál).",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Parameter(
     *         name="productivity_id",
     *         in="query",
     *         required=false,
     *         description="Turno de productividad cuyas filas sin iniciar no cuentan en `previous_missing`.",
     *
     *         @OA\Schema(type="integer", example=88)
     *     ),
     *
     *     @OA\Parameter(
     *         name="chain",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: con `process_id`, programación en cadena (CORTE): los lotes a los que les falta cualquier puesto de la cadena, no solo el indicado.",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Lista de órdenes de producción cargada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/ProductionOrderListResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Parámetros inválidos, ficha técnica inexistente o faltan las fechas.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"start_date": "start date", "end_date": "end date"}, "errors": {"start_date": {"El campo start date es obligatorio cuando none de technical sheet id / process id están presentes."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     *
     * @OA\Get(
     *     path="/technical_sheets/production_orders/all/{technical_sheet_id}",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Listar las órdenes de producción de una ficha técnica",
     *     description="Igual que `/all`, pero solo con las órdenes de la ficha de la ruta. Con la ficha, `start_date` y `end_date` dejan de ser obligatorias. Sin `per_page` devuelve todas en una sola página.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="technical_sheet_id",
     *         in="path",
     *         required=true,
     *         description="Ficha técnica. Debe existir.",
     *
     *         @OA\Schema(type="integer", example=905)
     *     ),
     *
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         required=false,
     *         description="Texto a buscar en el consecutivo y en el corte.",
     *
     *         @OA\Schema(type="string", example="OP-0004")
     *     ),
     *
     *     @OA\Parameter(
     *         name="column",
     *         in="query",
     *         required=false,
     *         description="Columna para ordenar. Solo se aplica junto con `dir`.",
     *
     *         @OA\Schema(type="string", enum={"id", "consecutive", "cut", "status", "created_at", "updated_at", "deleted_at"}, example="consecutive")
     *     ),
     *
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashedOptional"),
     *     @OA\Parameter(
     *         name="start_date",
     *         in="query",
     *         required=false,
     *         description="Fecha inicial (`Y-m-d`). Solo trae órdenes con algún proceso programado desde esa fecha (`settings.date` de un detalle). Obligatoria si no se envía ni la ficha técnica ni `process_id`.",
     *
     *         @OA\Schema(type="string", format="date", example="2026-10-01")
     *     ),
     *
     *     @OA\Parameter(
     *         name="end_date",
     *         in="query",
     *         required=false,
     *         description="Fecha final (`Y-m-d`), igual o posterior a `start_date`. Solo trae órdenes con algún proceso programado hasta esa fecha. Obligatoria en los mismos casos que `start_date`.",
     *
     *         @OA\Schema(type="string", format="date", example="2026-10-31")
     *     ),
     *
     *     @OA\Parameter(
     *         name="processes_id[]",
     *         in="query",
     *         required=false,
     *         description="Procesos (al menos uno): solo órdenes con un detalle de alguno de esos procesos; junto con las fechas, programado en ellos.",
     *
     *         @OA\Schema(type="array", @OA\Items(type="integer", example=301))
     *     ),
     *
     *     @OA\Parameter(
     *         name="has_programations",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: solo órdenes con algún proceso programado; `false`/`0`: solo las que no tienen ninguno. No pasa por validación (el código lo lee directamente).",
     *
     *         @OA\Schema(type="boolean", example=true)
     *     ),
     *
     *     @OA\Parameter(
     *         name="with_typologies",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: cada ficha trae además las tipologías de sus detalles de proceso (cronograma de producción).",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Parameter(
     *         name="process_id",
     *         in="query",
     *         required=false,
     *         description="Proceso a programar. Solo trae los lotes programables en ese proceso (la ficha lo tiene en revisión o aprobado y, si no es el primero, ya recibió unidades). Con `model_type` y `model_id` filtra por puesto y agrega `estimate`, `previous_missing` y `previous`.",
     *
     *         @OA\Schema(type="integer", example=301)
     *     ),
     *
     *     @OA\Parameter(
     *         name="model_type",
     *         in="query",
     *         required=false,
     *         description="Tipo de puesto de trabajo. Se envía junto con `model_id`.",
     *
     *         @OA\Schema(type="string", enum={"App\Models\Process", "App\Models\Subprocess", "App\Models\Operation"}, example="App\Models\Operation")
     *     ),
     *
     *     @OA\Parameter(
     *         name="model_id",
     *         in="query",
     *         required=false,
     *         description="Puesto de trabajo (proceso, subproceso u operación activo). Se envía junto con `model_type`.",
     *
     *         @OA\Schema(type="integer", example=312)
     *     ),
     *
     *     @OA\Parameter(
     *         name="pending_previous",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: con puesto, incluye también los lotes a los que solo les falta el puesto anterior de la cadena (`previous_missing` dice cuál).",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Parameter(
     *         name="productivity_id",
     *         in="query",
     *         required=false,
     *         description="Turno de productividad cuyas filas sin iniciar no cuentan en `previous_missing`.",
     *
     *         @OA\Schema(type="integer", example=88)
     *     ),
     *
     *     @OA\Parameter(
     *         name="chain",
     *         in="query",
     *         required=false,
     *         description="`true`/`1`: con `process_id`, programación en cadena (CORTE): los lotes a los que les falta cualquier puesto de la cadena, no solo el indicado.",
     *
     *         @OA\Schema(type="boolean", example=false)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Lista de órdenes de producción cargada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/ProductionOrderListResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Parámetros inválidos, ficha técnica inexistente o faltan las fechas.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"start_date": "start date", "end_date": "end date"}, "errors": {"start_date": {"El campo start date es obligatorio cuando none de technical sheet id / process id están presentes."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(ProductionOrderAllRequest $request, $technical_sheet_id = null)
    {
        try {
            $production_orders = ProductionOrder::with(['strokes', 'supplier', 'fabric', 'pieces', 'technical_sheet' => ['product', 'products', 'garment_type'], 'production_order_details' => ['production_order_detail_quantities', 'model']])
                ->when($technical_sheet_id, function ($query) use ($technical_sheet_id) {
                    return $query->where('technical_sheet_id', $technical_sheet_id);
                })
                ->when($request->has('has_programations'), function ($query) use ($request) {
                    if ($request->boolean('has_programations')) {
                        return $query->whereHas('production_order_details', function ($r) {
                            $r->whereNotNull('settings->date');
                        });
                    }

                    return $query->whereDoesntHave('production_order_details', function ($r) {
                        $r->whereNotNull('settings->date');
                    });
                })
                ->when($request->filled('processes_id') || $request->filled('start_date') || $request->filled('end_date'),
                    function ($query) use ($request) {
                        return $query->whereHas('production_order_details', function ($r) use ($request) {
                            if ($request->filled('processes_id')) {
                                $r->whereIn('model_id', $request->input('processes_id'));
                            }

                            if ($request->filled('start_date')) {
                                $r->whereNotNull('settings->date')
                                    ->where('settings->date', '>=', $request->date('start_date')->format('Y-m-d'));
                            }

                            if ($request->filled('end_date')) {
                                $r->whereNotNull('settings->date')
                                    ->where('settings->date', '<=', $request->date('end_date')->format('Y-m-d'));
                            }
                        });
                    }
                )
                ->when($request->filled('process_id'), function ($query) use ($request) {
                    $workstation = $request->filled('model_type') ? $request->input('model_type')::find($request->integer('model_id')) : null;

                    return $request->boolean('chain')
                        ? $query->chainPending($request->integer('process_id'))
                        : $query->programmableIn($request->integer('process_id'), $workstation, $request->boolean('pending_previous'));
                })
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            // Programación en cadena: su selector solo usa la referencia, el lote y la fecha planeada
            if ($request->boolean('chain') && $request->filled('process_id')) {
                return $this->successResponse($this->chainReferences($production_orders, $request->integer('process_id')), $this->getMessage('Success'), 200);
            }

            // Programación del turno: su selector solo usa la referencia, el lote, la fecha planeada, el estimado y los
            // anteriores de la cadena
            if ($request->filled('process_id') && $request->filled('model_type')) {
                return $this->successResponse($this->workstationReferences($production_orders, $request), $this->getMessage('Success'), 200);
            }

            // Cronograma de producción: solo lo que pinta, para que un rango de años responda
            if ($request->boolean('with_typologies')) {
                return $this->successResponse($this->schedule($production_orders), $this->getMessage('Success'), 200);
            }

            $total = $production_orders->count();

            $production_orders = $production_orders->paginate($request->integer('per_page', $total), ['*'], 'page', null, $total);

            return $this->successResponse(
                new ProductionOrderCollection($production_orders),
                $this->getMessage('Success'),
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * @OA\Get(
     *     path="/technical_sheets/production_orders/find/{id}",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Consultar una orden de producción",
     *     description="Devuelve la orden con su ficha (producto con marca, grupo y tallas, subcategoría y categoría, tipo de prenda, subgrupo, colección y fotos), detalles con curvas, tela, color, piezas, rollos (con su tipo de insumo y los datos configurables del tipo), reasignaciones y derivados. Consulta también órdenes desactivadas.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Orden de producción cargada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/ProductionOrderResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="La orden de producción no existe.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"id": "Identificador de la orden de producción"}, "errors": {"id": {"No hay ningún registro."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(ProductionOrderFindRequest $request, $id)
    {
        try {
            $production_order = ProductionOrder::with(['technical_sheet' => ['product' => ['trademark' => ['group', 'sizes'], 'subcategory' => ['category']], 'products', 'garment_type', 'subgroup', 'collection', 'photo_d', 'photo_t'], 'production_order_details' => ['production_order_detail_quantities', 'model'], 'fabric' => ['model'], 'pieces', 'rolls' => ['model' => ['supply_type', 'production_order_details' => ['production_order:id,status' => ['lot_marks:id,production_order_id,settings']]]], 'reassignments' => ['model' => ['technical_sheet' => ['product']]], 'derivatives' => ['model' => ['technical_sheet' => ['product']]]])
                ->findOrFail($id);

            return $this->successResponse(
                new ProductionOrderResource($production_order),
                $this->getMessage('Success'),
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * Los lotes de $query como los lee la Programación en cadena (CORTE): la referencia, la letra y la fecha planeada en el
     * proceso. Sin tiempo estimado ni puestos anteriores (esa pantalla no los usa) y sin armar el lote completo: con el
     * listado normal, cada lote costaba varias consultas y la lista no respondía.
     */
    private function workstationReferences($query, ProductionOrderAllRequest $request): array
    {
        $service = app(ProductivityDetailService::class);
        $process = Process::find($request->integer('process_id'));
        $workstation = $request->input('model_type')::find($request->integer('model_id'));
        $productivity_id = $request->integer('productivity_id') ?: null;

        // Sin lo que la lista general carga de cada lote (trazos, tela, piezas, detalles con cantidades): aquí no se pinta
        $production_orders = $query->setEagerLoads([])->with(['technical_sheet' => ['product' => ['trademark', 'subcategory']]])->get();

        // Fecha que Gestión de Producción le puso al lote en este proceso: la programación la muestra, no obliga
        $planned = ProductionOrderDetail::query()
            ->whereIntegerInRaw('production_order_id', $production_orders->pluck('id'))
            ->where('model_type', Process::class)
            ->where('model_id', $process->id)
            ->toBase()
            ->get(['production_order_id', 'settings'])
            ->keyBy('production_order_id');

        // Un solo servicio y los datos de todos los lotes cargados de una vez: lote por lote eran unas 47 consultas por cada uno
        $rows = $service->withLots($production_orders, $process, fn () => $production_orders->map(fn (ProductionOrder $production_order) => [
            'id' => $production_order->id,
            'technical_sheet_id' => $production_order->technical_sheet_id,
            'cut' => $production_order->cut,
            'technical_sheet' => $production_order->technical_sheet ? [
                'id' => $production_order->technical_sheet->id,
                'product_id' => $production_order->technical_sheet->product_id,
                'product' => $production_order->technical_sheet->product ? ['id' => $production_order->technical_sheet->product->id, 'code' => $production_order->technical_sheet->product->code] : null,
            ] : null,
            'estimate' => $service->estimate($production_order, $workstation, $process),
            // Anteriores de la cadena donde al lote aún le falta estar programado (la programación lo resuelve en vivo);
            // workstations: puestos donde se cumple el paso (con uno basta)
            'previous_missing' => $service->previousMissingGroups($production_order, $workstation, $process, $productivity_id)
                ->map(fn ($previous) => ['model_type' => $previous['step']::class, 'model_id' => $previous['step']->id, 'name' => $previous['step']->name, 'workstations' => $previous['workstations']->map(fn ($item) => ['model_type' => $item::class, 'model_id' => $item->id])->values()])
                ->values(),
            // Puestos que van antes en la cadena del lote: la programación arranca el puesto después de ellos (o a la vez,
            // con el mismo grupo)
            'previous' => $service->chainAncestors($production_order, $workstation, $process)
                ->map(fn ($previous) => ['model_type' => $previous::class, 'model_id' => $previous->id])
                ->values(),
            'planned_date' => ($detail = $planned->get($production_order->id)) ? (json_decode((string) $detail->settings)->date ?? null) : null,
        ])->values());

        return [
            'production_orders' => $rows->all(),
            'waiting' => $this->waitingReferences($process, $productivity_id, $production_orders->pluck('id')->all()),
            'meta' => ['pagination' => ['total' => $rows->count(), 'count' => $rows->count(), 'per_page' => $rows->count(), 'current_page' => 1, 'total_pages' => 1]],
        ];
    }

    /**
     * Lotes que Gestión de Producción dejó para el día del turno en este proceso y que todavía no se pueden programar porque no le
     * han llegado unidades: con un traslado por aceptar (pending_transfer) o con sus unidades en procesos anteriores (not_arrived,
     * con los nombres). El selector los muestra deshabilitados con el motivo. Los que ya pasaron de largo no salen.
     *
     * @param  array<int, int>  $offered
     * @return array<int, array<string, mixed>>
     */
    private function waitingReferences(Process $process, ?int $productivity_id, array $offered): array
    {
        $shift = $productivity_id ? Productivity::find($productivity_id) : null;

        if (! $shift || $process->isFirst()) {
            return [];
        }

        $date = $shift->date->format('Y-m-d');
        $plan = app(ProductionPlanService::class);
        $production_orders = ProductionOrder::with(['technical_sheet' => ['product']])
            ->where('status', '!=', ProductionOrder::CANCELLED)
            ->whereNotIn('production_place', app(ProductivityDetailService::class)->excludedPlaces($process))
            ->whereIntegerNotInRaw('id', $offered)
            ->whereHas('production_order_details', fn ($detail) => $detail
                ->where('model_type', Process::class)
                ->where('model_id', $process->id)
                ->where('settings->date', $date))
            ->get();
        $units = $plan->unitsByProcess($production_orders->pluck('id')->all());

        return $production_orders
            ->map(fn (ProductionOrder $production_order) => [
                'id' => $production_order->id,
                'technical_sheet_id' => $production_order->technical_sheet_id,
                'cut' => $production_order->cut,
                'technical_sheet' => $production_order->technical_sheet ? [
                    'id' => $production_order->technical_sheet->id,
                    'product_id' => $production_order->technical_sheet->product_id,
                    'product' => $production_order->technical_sheet->product ? ['id' => $production_order->technical_sheet->product->id, 'code' => $production_order->technical_sheet->product->code] : null,
                ] : null,
                'planned_date' => $date,
                'waiting' => $plan->standing($production_order, $process, $units[$production_order->id] ?? ['stock' => [], 'pending' => [], 'received' => []]),
            ])
            ->filter(fn (array $row) => in_array($row['waiting']['status'], [ProductionPlanService::PENDING_TRANSFER, ProductionPlanService::NOT_ARRIVED], true))
            ->values()
            ->all();
    }

    private function chainReferences($query, int $process_id): array
    {
        $production_orders = $query->toBase()->get(['production_orders.id', 'production_orders.technical_sheet_id', 'production_orders.cut']);

        $technical_sheets = TechnicalSheet::with(['product:id,code'])
            ->select('id', 'product_id')
            ->whereIntegerInRaw('id', $production_orders->pluck('technical_sheet_id')->unique())
            ->get()
            ->keyBy('id');

        // Fecha que Gestión de Producción le puso al lote en este proceso: la programación la muestra, no obliga
        $planned = ProductionOrderDetail::query()
            ->whereIntegerInRaw('production_order_id', $production_orders->pluck('id'))
            ->where('model_type', Process::class)
            ->where('model_id', $process_id)
            ->toBase()
            ->get(['production_order_id', 'settings'])
            ->keyBy('production_order_id');

        $rows = $production_orders->map(fn ($production_order) => [
            'id' => $production_order->id,
            'technical_sheet_id' => $production_order->technical_sheet_id,
            'cut' => $production_order->cut,
            'technical_sheet' => $technical_sheets->get($production_order->technical_sheet_id)?->toArray(),
            'planned_date' => ($detail = $planned->get($production_order->id)) ? (json_decode((string) $detail->settings)->date ?? null) : null,
        ]);

        return [
            'production_orders' => $rows->all(),
            'meta' => ['pagination' => ['total' => $rows->count(), 'count' => $rows->count(), 'per_page' => $rows->count(), 'current_page' => 1, 'total_pages' => 1]],
        ];
    }

    /**
     * Los lotes de $query como los lee el Cronograma de producción: letra, lugar, estado, la ficha con su código, su tipo de
     * prenda y la tipología de cada proceso, las fechas de proceso y la curva con sus cantidades. Sin trazos, tela, piezas,
     * satélite ni PDF, y sin armar un modelo por cada detalle y cada cantidad (toBase): con el listado normal un año completo
     * pasaba de 800 MB y no respondía.
     */
    private function schedule($query): array
    {
        // Un lote cancelado conserva las fechas que tenía, pero ya no se programa: no va en el cronograma
        $production_orders = $query->where('production_orders.status', '!=', ProductionOrder::CANCELLED)->toBase()->get(['production_orders.id', 'production_orders.technical_sheet_id', 'production_orders.cut', 'production_orders.production_place', 'production_orders.status']);

        $details = ProductionOrderDetail::query()
            ->whereIntegerInRaw('production_order_id', $production_orders->pluck('id'))
            ->where(function ($detail) {
                $detail->where('model_type', Product::class)
                    ->orWhere(fn ($process) => $process->where('model_type', Process::class)->whereNotNull('settings->date'));
            })
            ->toBase()
            ->get(['id', 'production_order_id', 'model_type', 'model_id', 'destination', 'settings']);

        $quantities = ProductionOrderDetailQuantities::query()
            ->whereIntegerInRaw('production_order_detail_id', $details->where('model_type', Product::class)->pluck('id'))
            ->toBase()
            ->get(['id', 'production_order_detail_id', 'size_id', 'quantity'])
            ->groupBy('production_order_detail_id');

        $technical_sheets = TechnicalSheet::with(['product:id,code', 'garment_type:id,name'])
            ->select('id', 'product_id', 'garment_type_id')
            ->whereIntegerInRaw('id', $production_orders->pluck('technical_sheet_id')->unique())
            ->get()
            ->keyBy('id');

        // Solo los procesos de la ficha que tienen tipología: es lo único que el cronograma lee de ellos
        $typologies = TechnicalSheetDetail::with(['typology'])
            ->select('id', 'technical_sheet_id', 'model_id', 'model_type')
            ->where('model_type', Process::class)
            ->whereIntegerInRaw('technical_sheet_id', $technical_sheets->keys())
            ->has('typology')
            ->get()
            ->groupBy('technical_sheet_id');

        $details = $details->groupBy('production_order_id');

        $rows = $production_orders->map(function ($production_order) use ($details, $quantities, $technical_sheets, $typologies) {
            $technical_sheet = $technical_sheets->get($production_order->technical_sheet_id);

            return [
                'id' => $production_order->id,
                'technical_sheet_id' => $production_order->technical_sheet_id,
                'cut' => $production_order->cut,
                'production_place' => $production_order->production_place,
                'status' => $production_order->status,
                'technical_sheet' => $technical_sheet
                    ? $technical_sheet->toArray() + ['technical_sheet_details_processes' => ($typologies->get($technical_sheet->id) ?? collect())->values()->toArray()]
                    : null,
                'production_order_details' => ($details->get($production_order->id) ?? collect())->map(fn ($detail) => [
                    'id' => $detail->id,
                    'model_type' => $detail->model_type,
                    'model_id' => $detail->model_id,
                    'destination' => $detail->destination,
                    'settings' => $detail->model_type === Process::class ? ['date' => json_decode((string) $detail->settings)->date ?? null] : null,
                    'production_order_detail_quantities' => ($quantities->get($detail->id) ?? collect())->values()->all(),
                ])->values()->all(),
            ];
        });

        return [
            'production_orders' => $rows->all(),
            'meta' => ['pagination' => ['total' => $rows->count(), 'count' => $rows->count(), 'per_page' => $rows->count(), 'current_page' => 1, 'total_pages' => 1]],
        ];
    }

    /**
     * @OA\Post(
     *     path="/technical_sheets/production_orders/store",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Crear una orden de producción",
     *     description="Crea el lote de una ficha técnica con un consecutivo nuevo y un `uuid`. Guarda el color, los detalles (curvas, tela, rollos y piezas) y, si se envía, el PDF de trazos; también puede reasignar curva de otras órdenes (`reasigned_curve`). El PDF de trazos es opcional; si el nombre no es el código de la referencia seguido del corte (`LM4521-A`), se rechaza. Los productos exigen destino y curva en alguna talla; los rollos no pueden superar los metros disponibles. Responde la orden creada.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="application/json",
     *
     *             @OA\Schema(ref="#/components/schemas/ProductionOrderRequest"),
     *
     *             @OA\Examples(example="lote_sin_archivo", summary="Lote sin PDF de trazos (identificadores ilustrativos)", value={"technical_sheet_id": 905, "efficiency": 85, "cut": "A", "fabric_id": 5230, "color_id": 3120, "width": 1.6, "pocket_fabric": false, "observation": null, "status": "Pendiente", "production_place": "BLESS", "supplier_id": null, "settings": {{"large": 12.5, "quantity": 30}}, "production_order_details": {{"model_type": "App\Models\Supply", "model_id": 5230, "destination": null, "rows": {{"id": 1, "sizes": {{"id": null, "size_id": 101, "quantity": 120}, {"id": null, "size_id": 102, "quantity": 80}}}}}, {"model_type": "App\Models\Product", "model_id": 1520, "destination": "NACIONAL", "sizes": {{"size_id": 101, "quantity": 120}, {"size_id": 102, "quantity": 80}}}}})
     *         ),
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(ref="#/components/schemas/ProductionOrderRequest")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=201,
     *         description="Orden de producción creada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/ProductionOrderResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos, corte repetido en la ficha, rollo sin metros suficientes o reasignación de un lote ya empezado.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"cut": "Identificador de lote", "efficiency": "Eficiencia"}, "errors": {"cut": {"Ya existe un lote con ese corte para esta referencia."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(ProductionOrderStoreRequest $request)
    {
        try {
            $production_order = new ProductionOrder;

            $production_order->uuid = Str::uuid();
            $production_order->technical_sheet_id = $request->integer('technical_sheet_id');
            $production_order->efficiency = $request->input('efficiency');
            $production_order->cut = $request->input('cut');
            $production_order->width = $request->input('width');
            $production_order->pocket_fabric = $request->boolean('pocket_fabric');
            $production_order->observation = $request->input('observation');
            $production_order->status = $request->input('status');
            $production_order->settings = $production_order->mergedSettings($request->input('settings'));
            $production_order->production_place = $request->input('production_place');

            $production_order->supplier_id = $request->input('production_place') === ProductionOrder::SATELITE
                ? $request->integer('supplier_id')
                : null;

            app(ConsecutiveService::class)->save($production_order, 'generate_production_order_consecutive');

            if ($request->filled('strokes_file.strokes_file_id')) {

                $file = File::findOrFail($request->input('strokes_file.strokes_file_id'));

                File::create([
                    'model_id' => $production_order->id,
                    'model_type' => ProductionOrder::class,
                    'file_type_id' => $file->file_type_id,
                    'file_subtype_id' => $file->file_subtype_id,
                    'name' => $file->name,
                    'path' => $file->path,
                    'mime' => $file->mime,
                    'extension' => $file->extension,
                    'size' => $file->size,
                    'metadata' => $file->metadata,
                ]);
            }

            if ($request->hasFile('strokes_file')) {
                app(FileService::class)->save(
                    $production_order,
                    $request->file('strokes_file.file'),
                    $request->integer('strokes_file.photo_type_id'),
                    $request->integer('strokes_file.photo_subtype_id'),
                    'public',
                    'production_order'
                );
            }

            $production_order->color()->sync([$request->input('color_id')]);

            if ($request->boolean('reasigned_curve')) {
                app(ProductionOrderCurveService::class)->reassign($request->input('reassigned_origins', []), $production_order->id);
            }

            $this->save_details($request->input('production_order_details', []), $production_order->id);

            return $this->successResponse(
                new ProductionOrderResource($production_order),
                $this->getMessage('Success'),
                201
            );
        } catch (\Throwable $e) {
            if (app(ProductionOrderCurveService::class)->isCutConflict($e)) {
                return response()->json(['message' => 'Error de validación.', 'errors' => ['cut' => ['Ya existe un lote con ese corte para esta referencia.']]], 422);
            }

            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * @OA\Put(
     *     path="/technical_sheets/production_orders/update/{id}",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Editar una orden de producción",
     *     description="Edición parcial: todos los campos son opcionales y solo se actualiza lo que se envía; la ficha técnica no se cambia (`technical_sheet_id` se ignora). `settings` (líneas del trazo) es una lista que reemplaza completa si llega y no puede ir vacía. `production_order_details` es una lista de elementos y solo se aplican los que llegan: el que no llega no se toca (omitir ya NO quita). Cada elemento se identifica por `model_type` (texto exacto con el espacio de nombres: `App\Models\Product` curva de un destino, `App\Models\Supply` tela con `rows` o rollo con `settings.quantity`, `App\Models\Piece` pieza con `settings.quantity`), `model_id` y `destination`: el destino (`NACIONAL`, `MEDELLIN` o `STARA`) es obligatorio solo en los productos y va `null` en tela, rollos y piezas. Para quitar se usa `removed_details` (lista de `{model_type, model_id, destination}`; `destination` solo en productos): un destino queda en 0 (no se borra), una pieza o un rollo se eliminan y la tela no se puede quitar; no puede coincidir con un elemento de `production_order_details`. Pieza y rollo exigen cantidad mayor que cero (para dejarlos en cero se quitan). La tela llega completa: sus cantidades guardadas que no llegan quedan en 0 y no puede quedar sin cantidades. Primero se guardan los cambios y al final se aplica lo que se quita. Si el lote ya se empezó a trabajar no se puede cambiar ni quitar curva, piezas ni rollos. Obtén el `model_id` y el `destination` exactos consultando la orden antes de quitar. Cambiar `fabric_id` exige enviar en el mismo envío el detalle de esa tela con sus filas; si cambia la tela y no se envía `color_id`, el color guardado debe pertenecer a la tela nueva. `production_place` y `supplier_id` van en pareja con lo guardado: el satélite exige proveedor y con BLESS `supplier_id` da 422 (al pasar a BLESS el proveedor se limpia). Si no se envía ningún campo, o si lo enviado es igual a lo guardado, responde 422 bajo la llave `fields`. Para adjuntar el PDF de trazos (multipart) el frontend envía **POST** a esta misma URL con el campo `_method=PUT`, porque PHP no lee archivos en un PUT multipart. Actualiza los datos de la orden, el color, los detalles y el trazo (se agrega como documento nuevo). Lo que la edición quita (destino con curva en 0, piezas o rollos que ya no llegan) se pone en 0 o se elimina; en un lote que ya se empezó a trabajar o está programado no se permite quitarlos. Al editar no se acepta `strokes_file.strokes_file_id` y el nombre del PDF no se compara con el código y el corte. Responde la orden editada.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\MediaType(
     *             mediaType="application/json",
     *
     *             @OA\Schema(ref="#/components/schemas/ProductionOrderRequest"),
     *
     *             @OA\Examples(example="quitar_pieza", summary="Quitar una pieza", value={"removed_details": {{"model_type": "App\Models\Piece", "model_id": 31}}}),
     *             @OA\Examples(example="quitar_rollo", summary="Quitar un rollo", value={"removed_details": {{"model_type": "App\Models\Supply", "model_id": 5230}}}),
     *             @OA\Examples(example="destino_en_cero", summary="Dejar un destino en 0", value={"removed_details": {{"model_type": "App\Models\Product", "model_id": 1520, "destination": "MEDELLIN"}}}),
     *             @OA\Examples(example="cambiar_un_destino", summary="Cambiar solo un destino (los demás no se tocan)", value={"production_order_details": {{"model_type": "App\Models\Product", "model_id": 1520, "destination": "NACIONAL", "sizes": {{"size_id": 101, "quantity": 120}, {"size_id": 102, "quantity": 80}}}}}),
     *             @OA\Examples(example="cambiar_cantidad_pieza", summary="Cambiar la cantidad de una pieza", value={"production_order_details": {{"model_type": "App\Models\Piece", "model_id": 31, "destination": null, "settings": {"quantity": 6}}}}),
     *             @OA\Examples(example="combinacion", summary="Cambiar + quitar + un escalar", value={"efficiency": 90, "production_order_details": {{"model_type": "App\Models\Piece", "model_id": 31, "destination": null, "settings": {"quantity": 6}}}, "removed_details": {{"model_type": "App\Models\Supply", "model_id": 5230}}})
     *         ),
     *
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *
     *             @OA\Schema(
     *                 allOf={
     *                     @OA\Schema(ref="#/components/schemas/ProductionOrderRequest"),
     *                     @OA\Schema(@OA\Property(property="_method", type="string", enum={"PUT"}, description="Solo si se envía como POST."))
     *                 }
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Orden de producción editada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/ProductionOrderResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos, orden no registrada, corte repetido en la ficha o intento de quitar destinos, piezas o rollos de un lote ya empezado.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"id": "Identificador de la orden de producción"}, "errors": {"pieces": {"No se pueden quitar piezas: el lote ya se empezó a trabajar."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(ProductionOrderUpdateRequest $request, $id)
    {
        try {
            $production_order = ProductionOrder::findOrFail($id);

            foreach (['efficiency', 'cut', 'width', 'observation', 'status'] as $field) {
                if ($request->has($field)) {
                    $production_order->{$field} = $request->input($field);
                }
            }

            // Las líneas del trazo reemplazan a las guardadas; lo demás de settings (prioridad) se conserva
            if ($request->has('settings')) {
                $production_order->settings = $production_order->mergedSettings($request->input('settings'));
            }

            if ($request->has('pocket_fabric')) {
                $production_order->pocket_fabric = $request->boolean('pocket_fabric');
            }

            if ($request->has('production_place') || $request->has('supplier_id')) {
                $place = $request->has('production_place') ? $request->input('production_place') : $production_order->production_place;

                $production_order->production_place = $place;
                $production_order->supplier_id = $place === ProductionOrder::SATELITE
                    ? ($request->has('supplier_id') ? $request->integer('supplier_id') : $production_order->supplier_id)
                    : null;
            }

            $production_order->save();

            if ($request->hasFile('strokes_file')) {
                app(FileService::class)->save_document(
                    $production_order,
                    $request->file('strokes_file.file'),
                    $request->integer('strokes_file.photo_type_id'),
                    $request->integer('strokes_file.photo_subtype_id'),
                    'public',
                    'production_order'
                );
            }

            if ($request->has('color_id')) {
                $production_order->color()->sync([$request->input('color_id')]);
            }

            // Lo que la edición quita (removed_details: destino en 0, pieza o rollo); el Request ya impidió hacerlo en un lote empezado
            $removed = app(ProductionOrderCurveService::class)->removalPlan($production_order->id, (array) $request->input('removed_details', []));

            if ($request->boolean('reasigned_curve')) {
                app(ProductionOrderCurveService::class)->reassign($request->input('reassigned_origins', []), $production_order->id);
            }

            // Primero lo que se agrega o cambia y al final lo que se quita, para que una falla a la mitad no deje la orden sin elementos
            if ($request->has('production_order_details')) {
                $this->save_details($request->input('production_order_details', []), $production_order->id);
            }

            ProductionOrderDetailQuantities::whereIn('production_order_detail_id', $removed['zero_products'])->update(['quantity' => 0]);
            ProductionOrderDetail::whereIn('id', $removed['delete'])->get()->each->delete();

            return $this->successResponse(
                new ProductionOrderResource($production_order),
                $this->getMessage('Success'),
                200
            );
        } catch (\Throwable $e) {
            if (app(ProductionOrderCurveService::class)->isCutConflict($e)) {
                return response()->json(['message' => 'Error de validación.', 'errors' => ['cut' => ['Ya existe un lote con ese corte para esta referencia.']]], 422);
            }

            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    public function save_details(array $production_order_details, int $production_order_id)
    {
        try {
            foreach ($production_order_details as $production_order_detail_item) {

                $model_type = $production_order_detail_item['model_type'];

                if ($model_type === Product::class) {
                    $sizes = $production_order_detail_item['sizes'] ?? [];
                    if (array_sum(array_column($sizes, 'quantity')) === 0) {
                        continue;
                    }
                }

                if ($model_type === Supply::class) {

                    if (! empty($production_order_detail_item['rows'])) {

                        $quantities = [];

                        foreach ($production_order_detail_item['rows'] as $row) {
                            $quantities = array_merge($quantities, $row['sizes'] ?? []);
                        }

                        if (array_sum(array_column($quantities, 'quantity')) === 0) {
                            continue;
                        }

                    } else {
                        $quantity = data_get($production_order_detail_item, 'settings.quantity');

                        if ($quantity === null || $quantity <= 0) {
                            continue;
                        }
                    }
                }

                if ($model_type === Piece::class) {

                    $quantity = data_get($production_order_detail_item, 'settings.quantity');

                    if ($quantity === null || $quantity <= 0) {
                        continue;
                    }
                }

                if ($model_type === Supply::class && ! empty($production_order_detail_item['rows'])) {
                    app(ProductionOrderCurveService::class)->alignFabricDetail($production_order_id, (int) $production_order_detail_item['model_id']);
                }

                $production_order_detail = ProductionOrderDetail::firstOrCreate(
                    [
                        'production_order_id' => $production_order_id,
                        'model_type' => $model_type,
                        'model_id' => $production_order_detail_item['model_id'],
                        'destination' => $production_order_detail_item['destination'] ?? null,
                    ]
                );

                if ($model_type === Supply::class) {

                    if (! empty($production_order_detail_item['rows'])) {

                        // La tela llega completa: las cantidades guardadas que ya no llegan (una celda que quedó en 0) se ponen en 0
                        $sent_ids = collect($production_order_detail_item['rows'])->flatMap(fn ($row) => collect($row['sizes'] ?? [])->pluck('id'))->filter()->all();
                        ProductionOrderDetailQuantities::where('production_order_detail_id', $production_order_detail->id)->whereNotIn('id', $sent_ids)->update(['quantity' => 0]);

                        foreach ($production_order_detail_item['rows'] as $row) {
                            foreach ($row['sizes'] as $size) {
                                ProductionOrderDetailQuantities::updateOrCreate([
                                    'id' => $size['id'],
                                ], [
                                    'production_order_detail_id' => $production_order_detail->id,
                                    'size_id' => $size['size_id'],
                                    'quantity' => $size['quantity'],
                                ]);
                            }
                        }

                    } else {
                        // Lo realmente utilizado del rollo (`used`) lo registra el primer proceso al finalizar, y de qué orden
                        // vino tela redistribuida (`from`) lo deja esa orden: editar lo asignado no los borra ni los cambia
                        $production_order_detail->settings = array_merge(
                            collect($production_order_detail_item['settings'] ?? [])->except(['used', 'from'])->all(),
                            collect((array) $production_order_detail->settings)->only(['used', 'from'])->filter(fn ($value) => $value !== null)->all()
                        );
                        $production_order_detail->save();
                    }
                }

                if ($model_type === Product::class) {

                    foreach ($production_order_detail_item['sizes'] as $size) {
                        ProductionOrderDetailQuantities::updateOrCreate(
                            [
                                'production_order_detail_id' => $production_order_detail->id,
                                'size_id' => $size['size_id'],
                            ],
                            [
                                'quantity' => $size['quantity'],
                            ]
                        );
                    }

                }

                if ($model_type === Piece::class) {
                    $production_order_detail->settings = $production_order_detail_item['settings'] ?? [];
                    $production_order_detail->save();
                }
            }

        } catch (\Throwable $e) {
            throw $e;
        }
    }

    /**
     * @OA\Get(
     *     path="/technical_sheets/production_orders/pdf/{uuid}/{name}",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Ver el PDF de una orden de producción (enlace firmado temporal)",
     *     description="Entrega el PDF de la orden sin pedir sesión: la ruta está protegida por **firma** en la dirección (`signature`, sin vencimiento), no por token. La dirección con `{name}` la envía la lista de órdenes en `pdf_url`; la del código QR del documento va sin `name`. En los dos casos genera el PDF en ese momento. El PDF (A4 horizontal, nombre `PO-<referencia>-<corte>.pdf`) lleva el diseño de la orden y, al final, las páginas del PDF de trazos si existe. Responde el archivo, no JSON.",
     *
     *     @OA\Parameter(
     *         name="uuid",
     *         in="path",
     *         required=true,
     *         description="Identificador público (`uuid`) de la orden, el que trae la lista en `uuid`. Debe existir.",
     *
     *         @OA\Schema(type="string", format="uuid", example="9b2f3a54-6c1e-4d57-8a0f-1e2d3c4b5a69")
     *     ),
     *
     *     @OA\Parameter(
     *         name="name",
     *         in="path",
     *         required=true,
     *         description="Nombre del archivo (`PO-<referencia>-<corte>.pdf`), para que el navegador lo muestre y lo guarde con ese nombre.",
     *
     *         @OA\Schema(type="string", example="PO-LM4521-A.pdf")
     *     ),
     *
     *     @OA\Parameter(
     *         name="signature",
     *         in="query",
     *         required=true,
     *         description="Firma de la dirección; la agrega el sistema al generar el enlace.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="PDF de la orden de producción (se muestra en línea).",
     *
     *         @OA\MediaType(mediaType="application/pdf", @OA\Schema(type="string", format="binary"))
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Enlace sin firma, con firma inválida o vencido.",
     *
     *         @OA\JsonContent(
     *             type="object",
     *
     *             @OA\Property(property="message", type="string", example="El enlace no es válido."),
     *             @OA\Property(property="error", type="string", example="El enlace no es válido.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="No existe una orden con ese `uuid`.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"id": "Identificador de la orden de producción"}, "errors": {"uuid": {"No hay ningún registro."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     *
     * @OA\Get(
     *     path="/technical_sheets/production_orders/pdf/{uuid}",
     *     tags={"Technical Sheets › Production Orders"},
     *     summary="Ver el PDF de una orden de producción (enlace firmado del código QR)",
     *     description="Misma ruta que `/pdf/{uuid}/{name}` con el `name` omitido (la ruta lo declara opcional): es el enlace firmado sin vencimiento que lleva el código QR impreso en el PDF. Siempre genera el PDF de nuevo. Responde el archivo, no JSON.",
     *
     *     @OA\Parameter(
     *         name="uuid",
     *         in="path",
     *         required=true,
     *         description="Identificador público (`uuid`) de la orden, el que trae la lista en `uuid`. Debe existir.",
     *
     *         @OA\Schema(type="string", format="uuid", example="9b2f3a54-6c1e-4d57-8a0f-1e2d3c4b5a69")
     *     ),
     *
     *     @OA\Parameter(
     *         name="signature",
     *         in="query",
     *         required=true,
     *         description="Firma de la dirección; la agrega el sistema al generar el enlace.",
     *
     *         @OA\Schema(type="string")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="PDF de la orden de producción (se muestra en línea).",
     *
     *         @OA\MediaType(mediaType="application/pdf", @OA\Schema(type="string", format="binary"))
     *     ),
     *
     *     @OA\Response(
     *         response=403,
     *         description="Enlace sin firma, con firma inválida o vencido.",
     *
     *         @OA\JsonContent(
     *             type="object",
     *
     *             @OA\Property(property="message", type="string", example="El enlace no es válido."),
     *             @OA\Property(property="error", type="string", example="El enlace no es válido.")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="No existe una orden con ese `uuid`.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={"message": "Error de validación.", "attributes": {"id": "Identificador de la orden de producción"}, "errors": {"uuid": {"No hay ningún registro."}}}
     *         )
     *     ),
     *
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function pdf(ProductionOrderExportPDFRequest $request, string $uuid)
    {
        try {
            $production_order = ProductionOrder::with([
                'technical_sheet' => [
                    'collection',
                    'subgroup',
                    'color',
                    'waistband_type',
                    'garment_type',
                    'wash_tone',
                    'boot_type',
                    'yoke_type',
                    'back_type',
                    'technical_sheet_details' => ['typology'],
                    'pattern_maker' => ['person', 'position'],
                    'supplies' => ['supply_type'],
                    'product' => ['trademark' => ['group', 'sizes'], 'subcategory' => ['category']],
                    'products' => ['trademark'],
                ],
                'production_order_details' => ['production_order_detail_quantities', 'model'],
                'fabric' => ['model'],
                'pieces',
                'rolls' => ['model' => ['supply_type', 'production_order_details' => ['production_order:id,status' => ['lot_marks:id,production_order_id,settings']]]],
                'derivatives' => ['production_order' => ['technical_sheet' => ['product']]],
                'reassignments' => ['model' => ['technical_sheet' => ['product']]],
                'supplier',
            ])->where('uuid', $uuid)->firstOrFail();

            $pdfUrl = URL::signedRoute(
                'production_orders.technical_sheets.pdf',
                [
                    'uuid' => $production_order->uuid,
                ]
            );

            $qr = app(QrCodeService::class)->generate($pdfUrl);

            $name = $production_order->pdfName();

            // Se imprime con Chrome en A4 horizontal, con el diseño de las fichas; los trazos se pegan después con FPDI
            $image = fn (string $path) => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($path)));
            $output = app(ChromePdfService::class)->render(
                view('pdf.ProductionOrder.pdf', [
                    'production_order' => $production_order,
                    'logo' => $image('images/logo.png'),
                    'qr' => $qr,
                    'name' => $name,
                ])->render(),
                [
                    'footer' => view('pdf.ProductionOrder.pdf', ['footer' => true, 'kanri' => $image('images/logo-kanri-dark.png'), 'code' => 'GP-FR-05', 'version' => '02'])->render(),
                    'margin_top' => 12,
                    'margin_bottom' => 22,
                    'margin_side' => 20,
                    'landscape' => true,
                ]
            );

            $tempDir = storage_path('app/temp');

            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0777, true);
            }

            $mainPdf = $tempDir.'/orden_'.$production_order->id.'.pdf';

            file_put_contents(
                $mainPdf,
                $output
            );

            $fpdi = new Fpdi;

            $pageCount = $fpdi->setSourceFile($mainPdf);

            for ($page = 1; $page <= $pageCount; $page++) {

                $tpl = $fpdi->importPage($page);

                $size = $fpdi->getTemplateSize($tpl);

                $fpdi->AddPage(
                    $size['orientation'],
                    [$size['width'], $size['height']]
                );

                $fpdi->useTemplate($tpl);
            }

            if ($production_order->strokes) {

                $stroke = $production_order->strokes;

                $strokePath = public_path(
                    str_replace(
                        url('/'),
                        '',
                        parse_url($stroke->path, PHP_URL_PATH)
                    )
                );

                if (file_exists($strokePath)) {

                    $pageCount = $fpdi->setSourceFile($strokePath);

                    for ($page = 1; $page <= $pageCount; $page++) {

                        $tpl = $fpdi->importPage($page);

                        $size = $fpdi->getTemplateSize($tpl);

                        $fpdi->AddPage(
                            $size['orientation'],
                            [$size['width'], $size['height']]
                        );

                        $fpdi->useTemplate($tpl);
                    }
                }
            }

            @unlink($mainPdf);

            // FPDI arma un PDF nuevo, así que el título se vuelve a poner aquí
            $fileName = $name.'.pdf';

            $fpdi->SetTitle($name, true);

            return response(
                $fpdi->Output('S'),
                200,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="'.$fileName.'"',
                ]
            );
        } catch (\Throwable $e) {

            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }
}
