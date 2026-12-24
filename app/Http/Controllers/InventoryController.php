<?php

namespace App\Http\Controllers;

use App\Exports\InventoryExport;
use App\Http\Requests\Inventory\InventoryAllRequest;
use App\Http\Requests\Inventory\InventoryDownloadRequest;
use App\Http\Requests\Inventory\InventoryQueryRequest;
use App\Http\Requests\Inventory\InventoryUploadRequest;
use App\Http\Resources\Inventory\InventoryCollection;
use App\Http\Resources\Product\ProductResource;
use App\Http\Resources\Warehouse\WarehouseResource;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Maatwebsite\Excel\Facades\Excel;

/**
 * @OA\Tag(
 *     name="Inventories",
 *     description="Endpoints para consultar el inventario por bodega, referencia, talla y color"
 * )
 */
class InventoryController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/inventories/all",
     *     tags={"Inventories"},
     *     summary="Listar el inventario de una sede",
     *     description="Solo de las bodegas asociadas a la sede, que debe estar asignada al empleado del usuario.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, description="Sede.", @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="warehouse_id", in="query", required=false, description="Una bodega de la sede.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="product_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="size_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="color_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca por código de la referencia.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "quantity", "warehouse", "product", "size", "color", "updated_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(response=200, description="Inventario cargado correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(InventoryAllRequest $request, InventoryService $inventory)
    {
        try {
            $inventories = Inventory::with(['warehouse', 'product', 'size', 'color'])
                ->whereIn('warehouse_id', $inventory->employeeWarehouseIds($request->integer('headquarter_id'), $request->user()->employee))
                ->when($request->filled('warehouse_id'), fn ($query) => $query->where('warehouse_id', $request->integer('warehouse_id')))
                ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->integer('product_id')))
                ->when($request->filled('size_id'), fn ($query) => $query->where('size_id', $request->integer('size_id')))
                ->when($request->filled('color_id'), fn ($query) => $query->where('color_id', $request->integer('color_id')))
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $inventories = $inventories->paginate($request->integer('per_page', $inventories->count()));

            return $this->successResponse(
                new InventoryCollection($inventories),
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
     *     path="/inventories/download",
     *     tags={"Inventories"},
     *     summary="Descargar el inventario de una bodega en Excel",
     *     description="Columnas: referencia, talla, color y cantidad (las mismas de la carga masiva). La bodega debe ser de la sede.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="warehouse_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Archivo Excel"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function download(InventoryDownloadRequest $request)
    {
        try {
            $warehouse = Warehouse::findOrFail($request->integer('warehouse_id'));

            return Excel::download(new InventoryExport($warehouse->id), 'INVENTARIO_'.$warehouse->settings->code.'.xlsx');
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
     * @OA\Post(
     *     path="/inventories/upload",
     *     tags={"Inventories"},
     *     summary="Carga masiva de inventario de una bodega",
     *     description="Solo bodegas con `settings.bulk_upload`. Actualiza el inventario de la bodega con el archivo (xlsx con las columnas referencia, talla, color y cantidad): cada referencia y talla se actualiza o se crea, y las que no vienen en el archivo quedan en 0; las filas nunca se borran. Si alguna fila es inválida no se guarda nada y se devuelven los errores por fila.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\MediaType(mediaType="multipart/form-data", @OA\Schema(
     *         required={"headquarter_id", "warehouse_id", "file"},
     *         @OA\Property(property="headquarter_id", type="integer"),
     *         @OA\Property(property="warehouse_id", type="integer"),
     *         @OA\Property(property="file", type="string", format="binary")
     *     ))),
     *     @OA\Response(response=200, description="Inventario cargado correctamente"),
     *     @OA\Response(response=422, description="Datos o filas inválidas.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function upload(InventoryUploadRequest $request, InventoryService $inventory)
    {
        try {
            $count = $inventory->replace($request->integer('warehouse_id'), $request->rows);

            return $this->successResponse(
                ['warehouse_id' => $request->integer('warehouse_id'), 'rows' => $count],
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
     *     path="/inventories/query",
     *     tags={"Inventories"},
     *     summary="Unidades por talla de una referencia",
     *     description="Para armar el detalle de un pedido: solo las tallas con unidades disponibles de la referencia en una bodega de la sede. Devuelve la referencia y la bodega consultadas. Disponible = inventario de la bodega menos lo comprometido (detalles aprobados por cartera o comprometidos que salen de esa bodega) y lo despachado después de la última carga o sincronización de la bodega. La sede debe estar asignada al empleado del usuario.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="product_id", in="query", required=true, @OA\Schema(type="integer", example=10)),
     *     @OA\Parameter(name="warehouse_id", in="query", required=true, description="Una bodega de la sede.", @OA\Schema(type="integer")),
     *     @OA\Response(
     *         response=200,
     *         description="Unidades consultadas correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="product", type="object"),
     *                 @OA\Property(property="warehouse", type="object"),
     *                 @OA\Property(property="sizes", type="array", @OA\Items(type="object", @OA\Property(property="size_id", type="integer"), @OA\Property(property="name", type="string"), @OA\Property(property="quantity", type="integer")))
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function query(InventoryQueryRequest $request, InventoryService $inventory)
    {
        try {
            $product = Product::with(['trademark' => ['group', 'sizes'], 'subcategory' => ['category']])->findOrFail($request->integer('product_id'));
            $warehouse = Warehouse::with(['item', 'headquarters'])->findOrFail($request->integer('warehouse_id'));
            $units = $inventory->available($request->integer('headquarter_id'), $product->id, $warehouse->id);

            $sizes = ($product->trademark?->sizes ?? collect())
                ->map(fn ($size) => [
                    'size_id' => $size->id,
                    'name' => $size->name,
                    'quantity' => $units->get($size->id, 0),
                ])->where('quantity', '>', 0)->values();

            return $this->successResponse(
                [
                    'product' => new ProductResource($product),
                    'warehouse' => new WarehouseResource($warehouse),
                    'sizes' => $sizes,
                ],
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
}
