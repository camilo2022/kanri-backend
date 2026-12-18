<?php

namespace App\Http\Controllers;

use App\Http\Requests\Headquarter\HeadquarterAllRequest;
use App\Http\Requests\Headquarter\HeadquarterDeleteRequest;
use App\Http\Requests\Headquarter\HeadquarterFindRequest;
use App\Http\Requests\Headquarter\HeadquarterRestoreRequest;
use App\Http\Requests\Headquarter\HeadquarterStoreRequest;
use App\Http\Requests\Headquarter\HeadquarterUpdateRequest;
use App\Http\Requests\Headquarter\HeadquarterWarehouseAssignRequest;
use App\Http\Requests\Headquarter\HeadquarterWarehouseRemoveRequest;
use App\Http\Resources\Headquarter\HeadquarterCollection;
use App\Http\Resources\Headquarter\HeadquarterResource;
use App\Models\City;
use App\Models\Department;
use App\Models\Headquarter;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Headquarters",
 *     description="Endpoints para gestionar las sedes de las empresas del módulo comercial"
 * )
 *
 * @OA\Schema(
 *     schema="HeadquarterDetail",
 *     type="object",
 *     description="Sede como la entrega `HeadquarterResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="code", type="string", description="Código de la sede; prefijo de consecutivos. Único dentro de la empresa.", example="N"),
 *     @OA\Property(property="name", type="string", description="Único dentro de la empresa.", example="NACIONAL"),
 *     @OA\Property(property="location_type", type="string", enum={"country", "department", "city"}, example="city"),
 *     @OA\Property(property="location", type="object", description="País, departamento o ciudad según `location_type`."),
 *     @OA\Property(property="address", type="string", example="CALLE 10 # 5-20"),
 *     @OA\Property(property="neighborhood", type="string", nullable=true, example="CENTRO"),
 *     @OA\Property(property="phone_country", type="object", description="País del teléfono."),
 *     @OA\Property(property="phone", type="string", example="3104567812"),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="enterprise", ref="#/components/schemas/EnterpriseDetail")
 * )
 *
 * @OA\Schema(
 *     schema="HeadquarterResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="headquarter", ref="#/components/schemas/HeadquarterDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="HeadquarterListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="headquarters", type="array", @OA\Items(ref="#/components/schemas/HeadquarterDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="HeadquarterRequest",
 *     type="object",
 *     required={"enterprise_id", "code", "name", "location_type", "location_id", "address", "phone_country_id", "phone"},
 *     @OA\Property(property="enterprise_id", type="integer", description="Empresa activa.", example=1),
 *     @OA\Property(property="code", type="string", maxLength=5, description="En mayúsculas. Único dentro de la empresa.", example="N"),
 *     @OA\Property(property="name", type="string", maxLength=100, description="Único dentro de la empresa.", example="NACIONAL"),
 *     @OA\Property(property="location_type", type="string", enum={"country", "department", "city"}, description="Debe ser el último nivel disponible."),
 *     @OA\Property(property="location_id", type="integer"),
 *     @OA\Property(property="address", type="string", maxLength=255),
 *     @OA\Property(property="neighborhood", type="string", description="En mayúsculas.", maxLength=100),
 *     @OA\Property(property="phone_country_id", type="integer"),
 *     @OA\Property(property="phone", type="string", description="Debe cumplir alguna regla del país del teléfono.")
 * )
 */
class HeadquarterController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/headquarters/all",
     *     tags={"Headquarters"},
     *     summary="Listar las sedes",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="enterprise_id", in="query", required=false, description="Solo las sedes de esta empresa.", @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en código, nombre, dirección y teléfono.", @OA\Schema(type="string", example="NACIONAL")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "enterprise_id", "code", "name", "address", "phone", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista de sedes cargada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(HeadquarterAllRequest $request)
    {
        try {
            $headquarters = Headquarter::with(['enterprise', 'phone_country'])
                ->when($request->filled('enterprise_id'), function ($query) use ($request) {
                    return $query->where('enterprise_id', $request->integer('enterprise_id'));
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

            $headquarters = $headquarters->paginate($request->integer('per_page', $headquarters->count()));

            return $this->successResponse(
                new HeadquarterCollection($headquarters),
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
     *     path="/headquarters/find/{id}",
     *     tags={"Headquarters"},
     *     summary="Consultar una sede",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Sede consultada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="La sede no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(HeadquarterFindRequest $request, $id)
    {
        try {
            $headquarter = Headquarter::with(['enterprise', 'phone_country', 'warehouses'])->withTrashed()->findOrFail($id);
            $headquarter->loadMorph('location', [City::class => ['department' => ['country']], Department::class => ['country']]);

            return $this->successResponse(
                new HeadquarterResource($headquarter),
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
     *     path="/headquarters/store",
     *     tags={"Headquarters"},
     *     summary="Crear una sede",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/HeadquarterRequest")),
     *     @OA\Response(response=201, description="Sede creada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(HeadquarterStoreRequest $request)
    {
        try {
            $headquarter = new Headquarter;
            $headquarter->enterprise_id = $request->integer('enterprise_id');
            $headquarter->code = $request->input('code');
            $headquarter->name = $request->input('name');
            $headquarter->location_type = $request->input('location_type');
            $headquarter->location_id = $request->integer('location_id');
            $headquarter->address = $request->input('address');
            $headquarter->neighborhood = $request->input('neighborhood');
            $headquarter->phone_country_id = $request->integer('phone_country_id');
            $headquarter->phone = $request->input('phone');
            $headquarter->save();

            return $this->successResponse(
                new HeadquarterResource($headquarter),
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
     *     path="/headquarters/update/{id}",
     *     tags={"Headquarters"},
     *     summary="Editar una sede",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/HeadquarterRequest")),
     *     @OA\Response(response=200, description="Sede actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(HeadquarterUpdateRequest $request, $id)
    {
        try {
            $headquarter = Headquarter::findOrFail($id);

            foreach (['enterprise_id', 'location_id', 'phone_country_id'] as $field) {
                if ($request->has($field)) {
                    $headquarter->{$field} = $request->integer($field);
                }
            }

            foreach (['code', 'name', 'location_type', 'address', 'neighborhood', 'phone'] as $field) {
                if ($request->has($field)) {
                    $headquarter->{$field} = $request->input($field);
                }
            }

            $headquarter->save();

            return $this->successResponse(
                new HeadquarterResource($headquarter),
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
     *     path="/headquarters/delete/{id}",
     *     tags={"Headquarters"},
     *     summary="Desactivar una sede",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Sede desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="La sede no existe o ya está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(HeadquarterDeleteRequest $request, $id)
    {
        try {
            $headquarter = Headquarter::findOrFail($id);
            $headquarter->delete();

            return $this->successResponse(
                new HeadquarterResource($headquarter),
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
     *     path="/headquarters/restore/{id}",
     *     tags={"Headquarters"},
     *     summary="Restaurar una sede",
     *     description="La empresa de la sede debe estar activa.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Sede restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="La sede no existe, no está desactivada o su empresa está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(HeadquarterRestoreRequest $request, $id)
    {
        try {
            $headquarter = Headquarter::withTrashed()->findOrFail($id);
            $headquarter->restore();

            return $this->successResponse(
                new HeadquarterResource($headquarter),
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
     *     path="/headquarters/warehouse/assign/{id}",
     *     tags={"Headquarters"},
     *     summary="Asignar una bodega a una sede",
     *     description="Se asigna de a una bodega por petición. Si la sede ya la tenía no pasa nada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"warehouse_id"},
     *             @OA\Property(property="warehouse_id", type="integer", description="Bodega activa que se asigna a la sede.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Bodega asignada correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_warehouse(HeadquarterWarehouseAssignRequest $request)
    {
        try {
            $headquarter = Headquarter::findOrFail($request->integer('id'));

            if (! $headquarter->warehouses()->whereKey($request->integer('warehouse_id'))->exists()) {
                $headquarter->auditAttach('warehouses', [$request->integer('warehouse_id')]);
            }

            $headquarter->load(['enterprise', 'phone_country', 'warehouses']);

            return $this->successResponse(new HeadquarterResource($headquarter), $this->getMessage('Success'), 200);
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
     *     path="/headquarters/warehouse/remove/{id}",
     *     tags={"Headquarters"},
     *     summary="Quitar una bodega de una sede",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"warehouse_id"},
     *             @OA\Property(property="warehouse_id", type="integer", description="Bodega que la sede tiene y se le quita.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Bodega removida correctamente", @OA\JsonContent(ref="#/components/schemas/HeadquarterResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o bodega que la sede no tiene.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_warehouse(HeadquarterWarehouseRemoveRequest $request)
    {
        try {
            $headquarter = Headquarter::findOrFail($request->integer('id'));

            $headquarter->auditDetach('warehouses', [$request->integer('warehouse_id')]);

            $headquarter->load(['enterprise', 'phone_country', 'warehouses']);

            return $this->successResponse(new HeadquarterResource($headquarter), $this->getMessage('Success'), 200);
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
