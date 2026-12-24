<?php

namespace App\Http\Controllers;

use App\Http\Requests\Visit\VisitAllRequest;
use App\Http\Requests\Visit\VisitDeleteRequest;
use App\Http\Requests\Visit\VisitFindRequest;
use App\Http\Requests\Visit\VisitFinishRequest;
use App\Http\Requests\Visit\VisitObservationRequest;
use App\Http\Requests\Visit\VisitStartRequest;
use App\Http\Requests\Visit\VisitStoreRequest;
use App\Http\Requests\Visit\VisitUpdateRequest;
use App\Http\Resources\Visit\VisitCollection;
use App\Http\Resources\Visit\VisitResource;
use App\Models\Visit;
use App\Services\VisitService;
use App\Services\MapService;
use App\Models\Branch;
use App\Models\Customer;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\Auth;

class VisitController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/visits/all",
     *     tags={"Visits"},
     *     summary="Listar visitas",
     *     description="Sirve de agenda: filtra por empleado, estado y rango de fechas programadas (`from` y `to`, formato Y-m-d).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="employee_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Pendiente", "Programada", "En curso", "Efectiva", "Inefectiva", "Cancelada"})),
     *     @OA\Parameter(name="from", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="search", in="query", required=false, description="Nombre o documento del empleado.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(VisitAllRequest $request)
    {
        try {
            $visits = $request->visibleVisits(Visit::query())->with(['employee' => ['person'], 'visited', 'branch'])
                ->when($request->filled('employee_id'), fn ($query) => $query->where('employee_id', $request->integer('employee_id')))
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
                ->when($request->filled('from'), fn ($query) => $query->whereDate('scheduled_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($query) => $query->whereDate('scheduled_date', '<=', $request->input('to')))
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->boolean('with_trashed'), fn ($query) => $query->withTrashed())
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $visits = $visits->paginate($request->integer('per_page', $visits->count()));

            return $this->successResponse(new VisitCollection($visits), $this->getMessage('Success'), 200);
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
     *     path="/visits/find/{id}",
     *     tags={"Visits"},
     *     summary="Consultar una visita",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Visita cargada correctamente"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(VisitFindRequest $request, $id)
    {
        try {
            $visit = $request->visibleVisits(Visit::query())->with(['employee' => ['person'], 'visited', 'branch'])->withTrashed()->findOrFail($id);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/store",
     *     tags={"Visits"},
     *     summary="Programar una visita",
     *     description="Queda «Programada». Sin `employee_id` es para el empleado del usuario. Una sucursal debe estar en las zonas del empleado.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"visited_type", "visited_id", "scheduled_date"},
     *             @OA\Property(property="employee_id", type="integer", nullable=true),
     *             @OA\Property(property="visited_type", type="string", enum={"App\Models\Customer", "App\Models\Company", "App\Models\Branch"}),
     *             @OA\Property(property="visited_id", type="integer"),
     *             @OA\Property(property="scheduled_date", type="string", format="date", example="2026-12-21")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Visita programada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(VisitStoreRequest $request)
    {
        try {
            $visit = new Visit;
            $visit->employee_id = $request->integer('employee_id');
            $visit->visited_type = $request->input('visited_type');
            $visit->visited_id = $request->integer('visited_id');
            $visit->scheduled_date = $request->input('scheduled_date');
            $visit->status = Visit::PROGRAMMED;
            $visit->save();

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 201);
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
     *     path="/visits/update/{id}",
     *     tags={"Visits"},
     *     summary="Cambiar la fecha de una visita programada",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(required={"scheduled_date"}, @OA\Property(property="scheduled_date", type="string", format="date", example="2026-12-22"))
     *     ),
     *     @OA\Response(response=200, description="Visita actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(VisitUpdateRequest $request, $id)
    {
        try {
            $visit = Visit::findOrFail($id);
            $visit->scheduled_date = $request->input('scheduled_date');
            $visit->save();

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/start/{id}",
     *     tags={"Visits"},
     *     summary="Iniciar una visita",
     *     description="Solo la inicia el empleado de la visita y solo si no tiene otra en curso. Guarda dónde está y detecta la sucursal más cercana (radio de la razón social, 150 m si no lo tiene); la distancia queda en metros aunque esté lejos.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(required={"latitude", "longitude"}, @OA\Property(property="latitude", type="number", format="double"), @OA\Property(property="longitude", type="number", format="double"))
     *     ),
     *     @OA\Response(response=200, description="Visita iniciada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function start(VisitStartRequest $request, $id)
    {
        try {
            $visit = Visit::findOrFail($id);

            app(VisitService::class)->start($visit, $request->float('latitude'), $request->float('longitude'));

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/finish/{id}",
     *     tags={"Visits"},
     *     summary="Cerrar una visita",
     *     description="Solo la cierra el empleado de la visita. El resultado es «Efectiva» o «Inefectiva»; la observación es opcional.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"latitude", "longitude", "status"},
     *             @OA\Property(property="latitude", type="number", format="double"),
     *             @OA\Property(property="longitude", type="number", format="double"),
     *             @OA\Property(property="status", type="string", enum={"Efectiva", "Inefectiva"}),
     *             @OA\Property(property="observation", type="string", nullable=true, maxLength=1000)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Visita cerrada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function finish(VisitFinishRequest $request, $id)
    {
        try {
            $visit = Visit::findOrFail($id);

            app(VisitService::class)->finish(
                $visit,
                $request->float('latitude'),
                $request->float('longitude'),
                $request->input('status'),
                $request->input('observation'),
                Auth::user()->employee_id
            );

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/observation/{id}",
     *     tags={"Visits"},
     *     summary="Agregar una observación a una visita",
     *     description="Se agrega al final de la lista de observaciones (con quién y cuándo). Solo la agrega el empleado de la visita y no sirve en una cancelada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(required={"observation"}, @OA\Property(property="observation", type="string", maxLength=1000))
     *     ),
     *     @OA\Response(response=200, description="Observación agregada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function observation(VisitObservationRequest $request, $id)
    {
        try {
            $visit = Visit::findOrFail($id);

            app(VisitService::class)->observe($visit, $request->input('observation'), Auth::user()->employee_id);

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/delete/{id}",
     *     tags={"Visits"},
     *     summary="Cancelar una visita programada",
     *     description="La visita queda «Cancelada» y desactivada. Solo se cancela una programada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Visita cancelada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(VisitDeleteRequest $request, $id)
    {
        try {
            $visit = Visit::findOrFail($id);
            $visit->status = Visit::CANCELLED;
            $visit->save();
            $visit->delete();

            $visit->load(['employee' => ['person'], 'visited', 'branch']);

            return $this->successResponse(new VisitResource($visit), $this->getMessage('Success'), 200);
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
     *     path="/visits/geolocation",
     *     tags={"Visits"},
     *     summary="Visitas para el mapa",
     *     description="FeatureCollection de puntos para el mapa. El punto es donde se inició la visita; si aún no se inicia, la sucursal visitada (si tiene coordenadas). Acepta los filtros de `all` (`employee_id`, `status`, `from`, `to`).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="employee_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(name="from", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Response(response=200, description="Visitas cargadas correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function geolocation(VisitAllRequest $request)
    {
        try {
            $map = app(MapService::class);

            $visits = $request->visibleVisits(Visit::query())->with(['employee' => ['person'], 'visited'])
                ->when($request->filled('employee_id'), fn ($query) => $query->where('employee_id', $request->integer('employee_id')))
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
                ->when($request->filled('from'), fn ($query) => $query->whereDate('scheduled_date', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($query) => $query->whereDate('scheduled_date', '<=', $request->input('to')))
                ->get();

            $features = $visits->map(function ($visit) use ($map) {
                $latitude = $visit->start_latitude ?? ($visit->visited instanceof Branch ? $visit->visited->latitude : null);
                $longitude = $visit->start_longitude ?? ($visit->visited instanceof Branch ? $visit->visited->longitude : null);

                return $latitude === null || $longitude === null ? null : $map->point($latitude, $longitude, [
                    'id' => $visit->id,
                    'status' => $visit->status,
                    'scheduled_date' => $visit->scheduled_date?->format('Y-m-d'),
                    'employee_id' => $visit->employee_id,
                    'employee' => trim($visit->employee?->person?->names.' '.$visit->employee?->person?->last_names),
                    'visited_type' => match ($visit->visited_type) {
                        Branch::class => 'branch',
                        Customer::class => 'customer',
                        default => 'company',
                    },
                    'visited_id' => $visit->visited_id,
                    'distance' => $visit->distance,
                ]);
            })->filter()->all();

            return $this->successResponse($map->collection($features), $this->getMessage('Success'), 200);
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
