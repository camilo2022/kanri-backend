<?php

namespace App\Http\Controllers;

use App\Http\Requests\Zone\ZoneAllRequest;
use App\Http\Requests\Zone\ZoneDeleteRequest;
use App\Http\Requests\Zone\ZoneFindRequest;
use App\Http\Requests\Zone\ZoneLocationAssignRequest;
use App\Http\Requests\Zone\ZoneLocationRemoveRequest;
use App\Http\Requests\Zone\ZoneRestoreRequest;
use App\Http\Requests\Zone\ZoneStoreRequest;
use App\Http\Requests\Zone\ZoneUpdateRequest;
use App\Http\Resources\Zone\ZoneCollection;
use App\Http\Resources\Zone\ZoneResource;
use App\Models\Zone;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Zones",
 *     description="Endpoints para gestionar las zonas comerciales"
 * )
 *
 * @OA\Schema(
 *     schema="ZoneDetail",
 *     type="object",
 *     description="Zona como la entrega `ZoneResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=48),
 *     @OA\Property(property="name", type="string", example="NORTE"),
 *     @OA\Property(property="description", type="string", example="ZONA NORTE DEL PAÍS"),
 *     @OA\Property(property="settings", type="object", nullable=true, @OA\Property(property="subzones", type="boolean", description="Si la zona admite subzonas.", example=true)),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="item", type="object", description="Catálogo al que pertenece (Zonas)."),
 *     @OA\Property(property="subzones", type="array", description="Subzonas de la zona (solo si admite subzonas).", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="ZoneResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="zone", ref="#/components/schemas/ZoneDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="ZoneListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="zones", type="array", @OA\Items(ref="#/components/schemas/ZoneDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="ZoneRequest",
 *     type="object",
 *     required={"name", "description", "settings"},
 *     @OA\Property(property="name", type="string", minLength=3, maxLength=50, description="En mayúsculas. Único entre las zonas.", example="NORTE"),
 *     @OA\Property(property="description", type="string", maxLength=255, description="En mayúsculas.", example="ZONA NORTE DEL PAÍS"),
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         required={"subzones"},
 *         @OA\Property(property="subzones", type="boolean", description="Si es verdadero la zona admite subzonas; si es falso solo es una zona.", example=true)
 *     )
 * )
 */
class ZoneController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/zones/all",
     *     tags={"Zones"},
     *     summary="Listar las zonas",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en nombre y descripción.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(ZoneAllRequest $request)
    {
        try {
            $zones = Zone::with(['item', 'subzones'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $zones = $zones->paginate($request->integer('per_page', $zones->count()));

            return $this->successResponse(
                new ZoneCollection($zones),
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
     *     path="/zones/find/{id}",
     *     tags={"Zones"},
     *     summary="Consultar una zona",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Zona consultada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Zona no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(ZoneFindRequest $request, $id)
    {
        try {
            $zone = Zone::with(['item', 'subzones', 'cities', 'users', 'employees' => ['person']])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new ZoneResource($zone),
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
     *     path="/zones/store",
     *     tags={"Zones"},
     *     summary="Crear una zona",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/ZoneRequest")),
     *     @OA\Response(response=201, description="Zona creada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(ZoneStoreRequest $request)
    {
        try {
            $zone = new Zone;
            $zone->name = $request->input('name');
            $zone->description = $request->input('description');
            $zone->settings = $request->input('settings');
            $zone->save();

            $zone->load(['item', 'subzones', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new ZoneResource($zone),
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
     *     path="/zones/update/{id}",
     *     tags={"Zones"},
     *     summary="Editar una zona",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.». Si la zona tiene subzonas activas no se puede quitar `settings.subzones`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/ZoneRequest")),
     *     @OA\Response(response=200, description="Zona actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(ZoneUpdateRequest $request, $id)
    {
        try {
            $zone = Zone::findOrFail($id);

            foreach (['name', 'description', 'settings'] as $field) {
                if ($request->has($field)) {
                    $zone->{$field} = $request->input($field);
                }
            }

            $zone->save();

            if ($request->has('user_id')) {
                $zone->auditSync('users', $request->filled('user_id') ? [$request->integer('user_id')] : []);
            }

            $zone->load(['users', 'employees' => ['person']]);

            $zone->load(['item', 'subzones', 'cities']);

            return $this->successResponse(
                new ZoneResource($zone),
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
     *     path="/zones/delete/{id}",
     *     tags={"Zones"},
     *     summary="Desactivar una zona",
     *     description="No se puede desactivar una zona que tenga subzonas activas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Zona desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="La zona no existe, ya está desactivada o tiene subzonas activas.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(ZoneDeleteRequest $request, $id)
    {
        try {
            $zone = Zone::findOrFail($id);
            $zone->delete();

            $zone->load(['item', 'subzones', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new ZoneResource($zone),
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
     *     path="/zones/restore/{id}",
     *     tags={"Zones"},
     *     summary="Restaurar una zona",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Zona restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Zona no existe o no está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(ZoneRestoreRequest $request, $id)
    {
        try {
            $zone = Zone::withTrashed()->findOrFail($id);
            $zone->restore();

            $zone->load(['item', 'subzones', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new ZoneResource($zone),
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
     *     path="/zones/location/assign/{id}",
     *     tags={"Zones"},
     *     summary="Asignar una ciudad a una zona",
     *     description="Se asigna de a una ciudad por petición. Una ciudad pertenece a una sola zona o subzona: si ya pertenece a otra responde 422. Si la zona admite subzonas, sus ciudades se asignan a una subzona.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"city_id"},
     *             @OA\Property(property="city_id", type="integer", description="Ciudad que se asigna.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Ciudad asignada correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o ciudad que ya pertenece a otra zona o subzona.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_location(ZoneLocationAssignRequest $request, $id)
    {
        try {
            $zone = Zone::findOrFail($id);

            if (! $zone->cities()->whereKey($request->integer('city_id'))->exists()) {
                $zone->auditAttach('cities', [$request->integer('city_id')]);
            }

            $zone->load(['item', 'subzones', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(new ZoneResource($zone), $this->getMessage('Success'), 200);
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
     *     path="/zones/location/remove/{id}",
     *     tags={"Zones"},
     *     summary="Quitar una ciudad de una zona",
     *     description="La ciudad también se quita de las subzonas de la zona.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"city_id"},
     *             @OA\Property(property="city_id", type="integer", description="Ciudad que se quita.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Ciudad removida correctamente", @OA\JsonContent(ref="#/components/schemas/ZoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o ciudad que no pertenece a la zona.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_location(ZoneLocationRemoveRequest $request, $id)
    {
        try {
            $zone = Zone::findOrFail($id);

            $zone->auditDetach('cities', [$request->integer('city_id')]);

            // Al quitarla de la zona también se quita de sus subzonas
            foreach ($zone->subzones()->get() as $subzone) {
                $subzone->auditDetach('cities', [$request->integer('city_id')]);
            }

            $zone->load(['item', 'subzones', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(new ZoneResource($zone), $this->getMessage('Success'), 200);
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
