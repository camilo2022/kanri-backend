<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subzone\SubzoneAllRequest;
use App\Http\Requests\Subzone\SubzoneDeleteRequest;
use App\Http\Requests\Subzone\SubzoneFindRequest;
use App\Http\Requests\Subzone\SubzoneLocationAssignRequest;
use App\Http\Requests\Subzone\SubzoneLocationRemoveRequest;
use App\Http\Requests\Subzone\SubzoneRestoreRequest;
use App\Http\Requests\Subzone\SubzoneStoreRequest;
use App\Http\Requests\Subzone\SubzoneUpdateRequest;
use App\Http\Resources\Subzone\SubzoneCollection;
use App\Http\Resources\Subzone\SubzoneResource;
use App\Models\Subzone;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Subzones",
 *     description="Endpoints para gestionar las subzonas de una zona"
 * )
 *
 * @OA\Schema(
 *     schema="SubzoneDetail",
 *     type="object",
 *     description="Subzona como la entrega `SubzoneResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=49),
 *     @OA\Property(property="name", type="string", example="HUECO"),
 *     @OA\Property(property="description", type="string", example="SUBZONA HUECO DE ANTIOQUIA"),
 *     @OA\Property(property="settings", type="object", nullable=true),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="item", type="object", description="Catálogo al que pertenece (Subzonas)."),
 *     @OA\Property(property="zone", type="array", description="Zona a la que pertenece la subzona.", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="SubzoneResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="subzone", ref="#/components/schemas/SubzoneDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="SubzoneListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="subzones", type="array", @OA\Items(ref="#/components/schemas/SubzoneDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="SubzoneRequest",
 *     type="object",
 *     required={"zone_id", "name", "description"},
 *     @OA\Property(property="zone_id", type="integer", description="Zona activa que admite subzonas (`settings.subzones` verdadero).", example=1),
 *     @OA\Property(property="name", type="string", minLength=3, maxLength=50, description="En mayúsculas. Único entre las subzonas.", example="HUECO"),
 *     @OA\Property(property="description", type="string", maxLength=255, description="En mayúsculas.", example="SUBZONA HUECO DE ANTIOQUIA")
 * )
 */
class SubzoneController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/zones/subzones/all/{zone_id}",
     *     tags={"Subzones"},
     *     summary="Listar las subzonas",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="zone_id", in="path", required=false, description="Solo las subzonas de esta zona. Sin ella, todas.", @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en nombre y descripción.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(SubzoneAllRequest $request, $zone_id = null)
    {
        try {
            $subzones = Subzone::with(['item', 'zone'])
                ->when($zone_id, fn ($query) => $query->whereHas('zone', fn ($zone) => $zone->where('subitems.id', $zone_id)))
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $subzones = $subzones->paginate($request->integer('per_page', $subzones->count()));

            return $this->successResponse(
                new SubzoneCollection($subzones),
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
     *     path="/zones/subzones/find/{id}",
     *     tags={"Subzones"},
     *     summary="Consultar una subzona",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Subzona consultada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Subzona no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(SubzoneFindRequest $request, $id)
    {
        try {
            $subzone = Subzone::with(['item', 'zone', 'cities', 'users', 'employees' => ['person']])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new SubzoneResource($subzone),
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
     *     path="/zones/subzones/store",
     *     tags={"Subzones"},
     *     summary="Crear una subzona",
     *     description="Solo se crean subzonas en una zona que las admite.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/SubzoneRequest")),
     *     @OA\Response(response=201, description="Subzona creada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(SubzoneStoreRequest $request)
    {
        try {
            $subzone = new Subzone;
            $subzone->name = $request->input('name');
            $subzone->description = $request->input('description');
            $subzone->save();

            $subzone->auditSync('zone', $request->integer('zone_id'));

            $subzone->load(['item', 'zone', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new SubzoneResource($subzone),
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
     *     path="/zones/subzones/update/{id}",
     *     tags={"Subzones"},
     *     summary="Editar una subzona",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.». `zone_id` pasa la subzona a otra zona, que también debe admitir subzonas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/SubzoneRequest")),
     *     @OA\Response(response=200, description="Subzona actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(SubzoneUpdateRequest $request, $id)
    {
        try {
            $subzone = Subzone::findOrFail($id);

            foreach (['name', 'description'] as $field) {
                if ($request->has($field)) {
                    $subzone->{$field} = $request->input($field);
                }
            }

            $subzone->save();

            if ($request->has('zone_id')) {
                $subzone->auditSync('zone', $request->integer('zone_id'));
            }

            if ($request->has('user_id')) {
                $subzone->auditSync('users', $request->filled('user_id') ? [$request->integer('user_id')] : []);
            }

            $subzone->load(['users', 'employees' => ['person']]);

            $subzone->load(['item', 'zone', 'cities']);

            return $this->successResponse(
                new SubzoneResource($subzone),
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
     *     path="/zones/subzones/delete/{id}",
     *     tags={"Subzones"},
     *     summary="Desactivar una subzona",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Subzona desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="La subzona no existe o ya está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(SubzoneDeleteRequest $request, $id)
    {
        try {
            $subzone = Subzone::findOrFail($id);
            $subzone->delete();

            $subzone->load(['item', 'zone', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new SubzoneResource($subzone),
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
     *     path="/zones/subzones/restore/{id}",
     *     tags={"Subzones"},
     *     summary="Restaurar una subzona",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Subzona restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Subzona no existe o no está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(SubzoneRestoreRequest $request, $id)
    {
        try {
            $subzone = Subzone::withTrashed()->findOrFail($id);
            $subzone->restore();

            $subzone->load(['item', 'zone', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(
                new SubzoneResource($subzone),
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
     *     path="/zones/subzones/location/assign/{id}",
     *     tags={"Subzones"},
     *     summary="Asignar una ciudad a una subzona",
     *     description="Se asigna de a una ciudad por petición. La ciudad queda asignada también a la zona de la subzona. Una ciudad pertenece a una sola zona o subzona: si ya pertenece a otra responde 422.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"city_id"},
     *             @OA\Property(property="city_id", type="integer", description="Ciudad que se asigna.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Ciudad asignada correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o ciudad que ya pertenece a otra zona o subzona.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_location(SubzoneLocationAssignRequest $request, $id)
    {
        try {
            $subzone = Subzone::findOrFail($id);

            if (! $subzone->cities()->whereKey($request->integer('city_id'))->exists()) {
                $subzone->auditAttach('cities', [$request->integer('city_id')]);
            }

            // La ciudad queda también en la zona de la subzona
            $zone = $subzone->zone()->first();

            if ($zone && ! $zone->cities()->whereKey($request->integer('city_id'))->exists()) {
                $zone->auditAttach('cities', [$request->integer('city_id')]);
            }

            $subzone->load(['item', 'zone', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(new SubzoneResource($subzone), $this->getMessage('Success'), 200);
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
     *     path="/zones/subzones/location/remove/{id}",
     *     tags={"Subzones"},
     *     summary="Quitar una ciudad de una subzona",
     *     description="La ciudad también se quita de la zona de la subzona.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"city_id"},
     *             @OA\Property(property="city_id", type="integer", description="Ciudad que se quita.", example=1)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Ciudad removida correctamente", @OA\JsonContent(ref="#/components/schemas/SubzoneResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o ciudad que no pertenece a la subzona.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_location(SubzoneLocationRemoveRequest $request, $id)
    {
        try {
            $subzone = Subzone::findOrFail($id);

            $subzone->auditDetach('cities', [$request->integer('city_id')]);

            // Al quitarla de la subzona también se quita de su zona
            $subzone->zone()->first()?->auditDetach('cities', [$request->integer('city_id')]);

            $subzone->load(['item', 'zone', 'cities', 'users', 'employees' => ['person']]);

            return $this->successResponse(new SubzoneResource($subzone), $this->getMessage('Success'), 200);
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
