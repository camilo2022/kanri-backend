<?php

namespace App\Http\Controllers;

use App\Http\Requests\Warehouse\WarehouseAllRequest;
use App\Http\Requests\Warehouse\WarehouseDeleteRequest;
use App\Http\Requests\Warehouse\WarehouseFindRequest;
use App\Http\Requests\Warehouse\WarehouseRestoreRequest;
use App\Http\Requests\Warehouse\WarehouseStoreRequest;
use App\Http\Requests\Warehouse\WarehouseUpdateRequest;
use App\Http\Resources\Warehouse\WarehouseCollection;
use App\Http\Resources\Warehouse\WarehouseResource;
use App\Models\Warehouse;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Warehouses",
 *     description="Endpoints para gestionar las bodegas"
 * )
 *
 * @OA\Schema(
 *     schema="WarehouseDetail",
 *     type="object",
 *     description="Bodega como la entrega `WarehouseResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=47),
 *     @OA\Property(property="name", type="string", example="PT001"),
 *     @OA\Property(property="description", type="string", example="PRODUCTO TERMINADO NACIONAL"),
 *     @OA\Property(property="settings", type="object", @OA\Property(property="code", type="string", example="PT001")),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="item", type="object", description="Catálogo al que pertenece (Bodegas)."),
 *     @OA\Property(property="headquarters", type="array", description="Sedes a las que está asociada la bodega.", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="WarehouseResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="warehouse", ref="#/components/schemas/WarehouseDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="WarehouseListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="warehouses", type="array", @OA\Items(ref="#/components/schemas/WarehouseDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="WarehouseRequest",
 *     type="object",
 *     required={"name", "description", "settings"},
 *     @OA\Property(property="name", type="string", minLength=3, maxLength=50, description="En mayúsculas. Único entre las bodegas.", example="PT001"),
 *     @OA\Property(property="description", type="string", maxLength=255, description="En mayúsculas.", example="PRODUCTO TERMINADO NACIONAL"),
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         required={"code"},
 *         @OA\Property(property="code", type="string", maxLength=10, description="Código de la bodega: letras mayúsculas y números. Único entre las bodegas.", example="PT001"),
 *         @OA\Property(property="bulk_upload", type="boolean", nullable=true, description="Si a la bodega se le puede hacer carga masiva de inventario. Sin dato, no.", example=false),
 *         @OA\Property(
 *             property="syncs",
 *             type="array",
 *             nullable=true,
 *             description="Sistemas de los que se sincroniza el inventario de la bodega. Sin sistemas, la bodega no se sincroniza. No se repite el sistema.",
 *             @OA\Items(
 *                 type="object",
 *                 required={"system", "code"},
 *                 @OA\Property(property="system", type="string", enum={"siesa", "tns"}, example="siesa"),
 *                 @OA\Property(property="code", type="string", maxLength=10, description="Código de la bodega en ese sistema.", example="PT001")
 *             )
 *         )
 *     )
 * )
 */
class WarehouseController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/warehouses/all",
     *     tags={"Warehouses"},
     *     summary="Listar las bodegas",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en nombre y descripción.", @OA\Schema(type="string", example="PT001")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista de bodegas cargada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(WarehouseAllRequest $request)
    {
        try {
            $warehouses = Warehouse::with(['item', 'headquarters'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $warehouses = $warehouses->paginate($request->integer('per_page', $warehouses->count()));

            return $this->successResponse(
                new WarehouseCollection($warehouses),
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
     *     path="/warehouses/find/{id}",
     *     tags={"Warehouses"},
     *     summary="Consultar una bodega",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Bodega consultada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseResponse")),
     *     @OA\Response(response=422, description="La bodega no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(WarehouseFindRequest $request, $id)
    {
        try {
            $warehouse = Warehouse::with(['item', 'headquarters'])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new WarehouseResource($warehouse),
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
     * @OA\Post(
     *     path="/warehouses/store",
     *     tags={"Warehouses"},
     *     summary="Crear una bodega",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/WarehouseRequest")),
     *     @OA\Response(response=201, description="Bodega creada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(WarehouseStoreRequest $request)
    {
        try {
            $warehouse = new Warehouse;
            $warehouse->name = $request->input('name');
            $warehouse->description = $request->input('description');
            $warehouse->settings = $request->input('settings');
            $warehouse->save();

            $warehouse->load(['item', 'headquarters']);

            return $this->successResponse(
                new WarehouseResource($warehouse),
                $this->getMessage('Success'),
                201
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
     * @OA\Put(
     *     path="/warehouses/update/{id}",
     *     tags={"Warehouses"},
     *     summary="Editar una bodega",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/WarehouseRequest")),
     *     @OA\Response(response=200, description="Bodega actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(WarehouseUpdateRequest $request, $id)
    {
        try {
            $warehouse = Warehouse::findOrFail($id);

            foreach (['name', 'description', 'settings'] as $field) {
                if ($request->has($field)) {
                    $warehouse->{$field} = $request->input($field);
                }
            }

            $warehouse->save();

            $warehouse->load(['item', 'headquarters']);

            return $this->successResponse(
                new WarehouseResource($warehouse),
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
     * @OA\Delete(
     *     path="/warehouses/delete/{id}",
     *     tags={"Warehouses"},
     *     summary="Desactivar una bodega",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Bodega desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseResponse")),
     *     @OA\Response(response=422, description="La bodega no existe o ya está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(WarehouseDeleteRequest $request, $id)
    {
        try {
            $warehouse = Warehouse::findOrFail($id);
            $warehouse->delete();

            $warehouse->load(['item', 'headquarters']);

            return $this->successResponse(
                new WarehouseResource($warehouse),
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
     * @OA\Patch(
     *     path="/warehouses/restore/{id}",
     *     tags={"Warehouses"},
     *     summary="Restaurar una bodega",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Bodega restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/WarehouseResponse")),
     *     @OA\Response(response=422, description="La bodega no existe o no está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(WarehouseRestoreRequest $request, $id)
    {
        try {
            $warehouse = Warehouse::withTrashed()->findOrFail($id);
            $warehouse->restore();

            $warehouse->load(['item', 'headquarters']);

            return $this->successResponse(
                new WarehouseResource($warehouse),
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
