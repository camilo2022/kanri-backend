<?php

namespace App\Http\Controllers;

use App\Http\Requests\Ranking\Range\RangeAllRequest;
use App\Http\Requests\Ranking\Range\RangeDeleteRequest;
use App\Http\Requests\Ranking\Range\RangeFindRequest;
use App\Http\Requests\Ranking\Range\RangeRestoreRequest;
use App\Http\Requests\Ranking\Range\RangeStoreRequest;
use App\Http\Requests\Ranking\Range\RangeUpdateRequest;
use App\Http\Resources\Ranking\Range\RangeCollection;
use App\Http\Resources\Ranking\Range\RangeResource;
use App\Models\Range;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Ranges",
 *     description="Endpoints para gestionar los rangos"
 * )
 *
 * @OA\Schema(
 *     schema="RangeDetail",
 *     type="object",
 *     description="Rango como la entrega `RangeResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=51),
 *     @OA\Property(property="name", type="string", example="S+"),
 *     @OA\Property(property="description", type="string", example="RANGO S+"),
 *     @OA\Property(property="settings", type="object", @OA\Property(property="code", type="string", example="SP"), @OA\Property(property="max_percent", type="number", example=20)),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="item", type="object", description="Catálogo al que pertenece (Rangos)."),
 *     @OA\Property(property="levels", type="array", description="Niveles a los que pertenece el rango.", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="RangeResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="range", ref="#/components/schemas/RangeDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="RangeListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="ranges", type="array", @OA\Items(ref="#/components/schemas/RangeDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="RangeRequest",
 *     type="object",
 *     required={"name", "description", "settings"},
 *     @OA\Property(property="name", type="string", minLength=1, maxLength=50, description="En mayúsculas. Único entre los rangos.", example="S+"),
 *     @OA\Property(property="description", type="string", maxLength=255, description="En mayúsculas.", example="RANGO S+"),
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         required={"code", "max_percent"},
 *         @OA\Property(property="code", type="string", maxLength=10, description="Código del rango: letras mayúsculas y números. Único entre los rangos.", example="SP"),
 *         @OA\Property(property="max_percent", type="number", maximum=100, description="Hasta qué porcentaje acumulado de las unidades llega el rango, con todas las sucursales ordenadas de mayor a menor (S+ 20, S 50, A 80, B 95, C 100). El último rango va en 100.", example=20)
 *     )
 * )
 */
class RangeController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/rankings/ranges/all",
     *     tags={"Ranges"},
     *     summary="Listar los rangos",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en nombre y descripción.", @OA\Schema(type="string", example="S+")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista de rangos cargada correctamente", @OA\JsonContent(ref="#/components/schemas/RangeListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(RangeAllRequest $request)
    {
        try {
            $ranges = Range::with(['item', 'levels'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $ranges = $ranges->paginate($request->integer('per_page', $ranges->count()));

            return $this->successResponse(
                new RangeCollection($ranges),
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
     *     path="/rankings/ranges/find/{id}",
     *     tags={"Ranges"},
     *     summary="Consultar un rango",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Rango consultado correctamente", @OA\JsonContent(ref="#/components/schemas/RangeResponse")),
     *     @OA\Response(response=422, description="El rango no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(RangeFindRequest $request, $id)
    {
        try {
            $range = Range::with(['item', 'levels'])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new RangeResource($range),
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
     *     path="/rankings/ranges/store",
     *     tags={"Ranges"},
     *     summary="Crear un rango",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/RangeRequest")),
     *     @OA\Response(response=201, description="Rango creado correctamente", @OA\JsonContent(ref="#/components/schemas/RangeResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(RangeStoreRequest $request)
    {
        try {
            $range = new Range;
            $range->name = $request->input('name');
            $range->description = $request->input('description');
            $range->settings = $request->input('settings');
            $range->save();

            $range->load(['item', 'levels']);

            return $this->successResponse(
                new RangeResource($range),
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
     *     path="/rankings/ranges/update/{id}",
     *     tags={"Ranges"},
     *     summary="Editar un rango",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/RangeRequest")),
     *     @OA\Response(response=200, description="Rango actualizado correctamente", @OA\JsonContent(ref="#/components/schemas/RangeResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(RangeUpdateRequest $request, $id)
    {
        try {
            $range = Range::findOrFail($id);

            foreach (['name', 'description', 'settings'] as $field) {
                if ($request->has($field)) {
                    $range->{$field} = $request->input($field);
                }
            }

            $range->save();

            $range->load(['item', 'levels']);

            return $this->successResponse(
                new RangeResource($range),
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
     *     path="/rankings/ranges/delete/{id}",
     *     tags={"Ranges"},
     *     summary="Desactivar un rango",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Rango desactivado correctamente", @OA\JsonContent(ref="#/components/schemas/RangeResponse")),
     *     @OA\Response(response=422, description="El rango no existe o ya está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(RangeDeleteRequest $request, $id)
    {
        try {
            $range = Range::findOrFail($id);
            $range->delete();

            $range->load(['item', 'levels']);

            return $this->successResponse(
                new RangeResource($range),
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
     *     path="/rankings/ranges/restore/{id}",
     *     tags={"Ranges"},
     *     summary="Restaurar un rango",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Rango restaurado correctamente", @OA\JsonContent(ref="#/components/schemas/RangeResponse")),
     *     @OA\Response(response=422, description="El rango no existe o no está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(RangeRestoreRequest $request, $id)
    {
        try {
            $range = Range::withTrashed()->findOrFail($id);
            $range->restore();

            $range->load(['item', 'levels']);

            return $this->successResponse(
                new RangeResource($range),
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
