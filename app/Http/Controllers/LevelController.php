<?php

namespace App\Http\Controllers;

use App\Http\Requests\Ranking\Level\LevelAllRequest;
use App\Http\Requests\Ranking\Level\LevelDeleteRequest;
use App\Http\Requests\Ranking\Level\LevelFindRequest;
use App\Http\Requests\Ranking\Level\LevelMatrixRequest;
use App\Http\Requests\Ranking\Level\LevelRangeAssignRequest;
use App\Http\Requests\Ranking\Level\LevelRangeRemoveRequest;
use App\Http\Requests\Ranking\Level\LevelRestoreRequest;
use App\Http\Requests\Ranking\Level\LevelSettingRequest;
use App\Http\Requests\Ranking\Level\LevelStoreRequest;
use App\Http\Requests\Ranking\Level\LevelUpdateRequest;
use App\Http\Resources\Ranking\Level\LevelCollection;
use App\Http\Resources\Ranking\Level\LevelResource;
use App\Models\Branch;
use App\Models\Item;
use App\Models\Level;
use App\Models\Range;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Levels",
 *     description="Endpoints para gestionar los niveles"
 * )
 *
 * @OA\Schema(
 *     schema="LevelDetail",
 *     type="object",
 *     description="Nivel como la entrega `LevelResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=50),
 *     @OA\Property(property="name", type="string", example="DIAMANTE"),
 *     @OA\Property(property="description", type="string", example="NIVEL DIAMANTE"),
 *     @OA\Property(property="settings", type="object", @OA\Property(property="code", type="string", example="DIAMANTE"), @OA\Property(property="units", type="integer", example=50000)),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="item", type="object", description="Catálogo al que pertenece (Niveles)."),
 *     @OA\Property(property="ranges", type="array", description="Rangos asociados al nivel.", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *     schema="LevelResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="level", ref="#/components/schemas/LevelDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="LevelListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="levels", type="array", @OA\Items(ref="#/components/schemas/LevelDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="LevelRequest",
 *     type="object",
 *     required={"name", "description", "settings"},
 *     @OA\Property(property="name", type="string", minLength=3, maxLength=50, description="En mayúsculas. Único entre los niveles.", example="DIAMANTE"),
 *     @OA\Property(property="description", type="string", maxLength=255, description="En mayúsculas.", example="NIVEL DIAMANTE"),
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         required={"code", "units"},
 *         @OA\Property(property="code", type="string", maxLength=10, description="Código del nivel: letras mayúsculas y números. Único entre los niveles.", example="DIAMANTE"),
 *         @OA\Property(property="units", type="integer", minimum=0, description="Unidades mínimas del periodo para que la razón social tenga este nivel. Único entre los niveles.", example=50000)
 *     )
 * )
 */
class LevelController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/rankings/levels/all",
     *     tags={"Levels"},
     *     summary="Listar los niveles",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en nombre y descripción.", @OA\Schema(type="string", example="DIAMANTE")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista de niveles cargada correctamente", @OA\JsonContent(ref="#/components/schemas/LevelListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(LevelAllRequest $request)
    {
        try {
            $levels = Level::with(['item', 'ranges'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $levels = $levels->paginate($request->integer('per_page', $levels->count()));

            return $this->successResponse(
                new LevelCollection($levels),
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
     *     path="/rankings/levels/matrix",
     *     tags={"Levels"},
     *     summary="Matriz de niveles y rangos",
     *     description="Cuántas razones sociales hay en cada nivel y, de sus sucursales, cuántas hay en cada rango.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(response=200, description="Matriz cargada correctamente"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function matrix(LevelMatrixRequest $request)
    {
        try {
            $ranges = Range::all()->sortBy(fn ($range) => $range->settings->max_percent)->values();

            $levels = Level::withCount('companies')->get()->sortByDesc(fn ($level) => $level->settings->units)->values()
                ->map(fn ($level) => [
                    'id' => $level->id,
                    'name' => $level->name,
                    'companies' => $level->companies_count,
                    'ranges' => $ranges->map(fn ($range) => [
                        'id' => $range->id,
                        'name' => $range->name,
                        'branches' => Branch::whereHas('range', fn ($query) => $query->whereKey($range->id))
                            ->whereHas('company.level', fn ($query) => $query->whereKey($level->id))->count(),
                    ]),
                ]);

            return $this->successResponse(['levels' => $levels], $this->getMessage('Success'), 200);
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
     *     path="/rankings/levels/find/{id}",
     *     tags={"Levels"},
     *     summary="Consultar un nivel",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Nivel consultado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(response=422, description="El nivel no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(LevelFindRequest $request, $id)
    {
        try {
            $level = Level::with(['item', 'ranges'])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/store",
     *     tags={"Levels"},
     *     summary="Crear un nivel",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/LevelRequest")),
     *     @OA\Response(response=201, description="Nivel creado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(LevelStoreRequest $request)
    {
        try {
            $level = new Level;
            $level->name = $request->input('name');
            $level->description = $request->input('description');
            $level->settings = $request->input('settings');
            $level->save();

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/update/{id}",
     *     tags={"Levels"},
     *     summary="Editar un nivel",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/LevelRequest")),
     *     @OA\Response(response=200, description="Nivel actualizado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(LevelUpdateRequest $request, $id)
    {
        try {
            $level = Level::findOrFail($id);

            foreach (['name', 'description', 'settings'] as $field) {
                if ($request->has($field)) {
                    $level->{$field} = $request->input($field);
                }
            }

            $level->save();

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/delete/{id}",
     *     tags={"Levels"},
     *     summary="Desactivar un nivel",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Nivel desactivado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(response=422, description="El nivel no existe o ya está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(LevelDeleteRequest $request, $id)
    {
        try {
            $level = Level::findOrFail($id);
            $level->delete();

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/restore/{id}",
     *     tags={"Levels"},
     *     summary="Restaurar un nivel",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Nivel restaurado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(response=422, description="El nivel no existe o no está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(LevelRestoreRequest $request, $id)
    {
        try {
            $level = Level::withTrashed()->findOrFail($id);
            $level->restore();

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/range/assign/{id}",
     *     tags={"Levels"},
     *     summary="Asignar un rango a un nivel",
     *     description="Agrega el rango a los rangos del nivel. Un rango puede estar en varios niveles y un nivel tiene varios rangos.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(type="object", required={"range_id"}, @OA\Property(property="range_id", type="integer", example=1))
     *     ),
     *     @OA\Response(response=200, description="Rango asignado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Nivel o rango no registrado, o el rango ya está asignado al nivel.",
     *         @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function range_assign(LevelRangeAssignRequest $request, $id)
    {
        try {
            $level = Level::findOrFail($id);

            $level->auditAttach('ranges', $request->integer('range_id'));

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     *     path="/rankings/levels/range/remove/{id}",
     *     tags={"Levels"},
     *     summary="Quitar un rango de un nivel",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(type="object", required={"range_id"}, @OA\Property(property="range_id", type="integer", example=1))
     *     ),
     *     @OA\Response(response=200, description="Rango quitado correctamente", @OA\JsonContent(ref="#/components/schemas/LevelResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="El nivel no tiene ese rango.",
     *         @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function range_remove(LevelRangeRemoveRequest $request, $id)
    {
        try {
            $level = Level::findOrFail($id);

            $level->auditDetach('ranges', $request->integer('range_id'));

            $level->load(['item', 'ranges']);

            return $this->successResponse(
                new LevelResource($level),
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
     * @OA\Put(
     *     path="/rankings/levels/setting/{id}",
     *     tags={"Levels"},
     *     summary="Configurar el ranking de niveles",
     *     description="Guarda en el ítem de niveles el periodo rodante en meses y los estados de referencia cuyas unidades cuentan. Lo demás de la configuración (las razones sociales que no se clasifican, `excluded_companies`) no cambia. El `id` es el del ítem (50).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"settings"},
     *             example={"settings": {"period_months": 12, "states": {"DESPACHADO", "COMPROMETIDO", "APROBADO"}}}
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Configuración guardada. Devuelve el id del ítem y su `settings` completo.",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="id", type="integer", example=50), @OA\Property(property="settings", type="object")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Configuración inválida o el ítem no es el de niveles.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function setting(LevelSettingRequest $request, $id)
    {
        try {
            $item = Item::findOrFail($id);
            $item->settings = [
                ...(array) ($item->settings ?? []),
                'period_months' => $request->integer('settings.period_months'),
                'states' => array_values($request->input('settings.states')),
            ];
            $item->save();

            return $this->successResponse(
                ['id' => $item->id, 'settings' => $item->settings],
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
