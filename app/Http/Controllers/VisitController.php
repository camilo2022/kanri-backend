<?php

namespace App\Http\Controllers;

use App\Http\Requests\Visit\VisitAllRequest;
use App\Http\Requests\Visit\VisitDeleteRequest;
use App\Http\Requests\Visit\VisitFindRequest;
use App\Http\Requests\Visit\VisitFinishRequest;
use App\Http\Requests\Visit\VisitObservationRequest;
use App\Http\Requests\Visit\VisitOptionsRequest;
use App\Http\Requests\Visit\VisitStartRequest;
use App\Http\Requests\Visit\VisitStoreRequest;
use App\Http\Requests\Visit\VisitUpdateRequest;
use App\Http\Resources\Visit\VisitCollection;
use App\Http\Resources\Visit\VisitOptionsResource;
use App\Http\Resources\Visit\VisitResource;
use App\Models\Visit;
use App\Services\BranchZoningService;
use App\Services\VisitService;
use App\Models\Branch;
use App\Models\Company;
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
     *     description="Solo las visitas del empleado del usuario. Las de los demás se consultan en el reporte de visitas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Nombre de lo visitado o documento de la razón social.", @OA\Schema(type="string")),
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
            $visits = Visit::where('employee_id', $request->user()->employee_id)->with(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders'])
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
     *     path="/visits/options",
     *     tags={"Visits"},
     *     summary="Lo que el usuario puede visitar",
     *     description="Clientes con sus razones sociales y sucursales, solo los de las zonas del vendedor y las sucursales asociadas de la mercaderista. `visited_types` dice qué puede programar.",
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Opciones cargadas correctamente"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function options(VisitOptionsRequest $request)
    {
        try {
            $employee = $request->user()->employee;
            $visited_types = $employee ? app(VisitService::class)->visitedTypes($employee) : [];
            $branches = $employee ? app(BranchZoningService::class)->visitableBy(Branch::query(), $employee)
                ->whereHas('company.customer')->with(['company' => ['customer'], 'location'])->orderBy('name')->get() : collect();

            return $this->successResponse(new VisitOptionsResource(['visited_types' => $visited_types, 'branches' => $branches]), $this->getMessage('Success'), 200);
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
            $visit = $request->visibleVisits(Visit::query())->with(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders'])->withTrashed()->findOrFail($id);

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
     *     description="Queda «Programada» para el empleado del usuario. Lo visitado debe estar en sus zonas o entre sus sucursales asociadas (ver /visits/options).",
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
            $visit->employee_id = Auth::user()->employee_id;
            $visit->visited_type = $request->input('visited_type');
            $visit->visited_id = $request->integer('visited_id');
            $visit->scheduled_date = $request->input('scheduled_date');
            $visit->status = Visit::PROGRAMMED;
            $visit->save();

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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

            $visit->load(['employee' => ['person'], 'visited' => fn ($visited) => $visited->morphWith([Company::class => ['customer'], Branch::class => ['company' => ['customer']]]), 'branch', 'orders']);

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
}
