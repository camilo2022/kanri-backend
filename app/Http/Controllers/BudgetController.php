<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budget\BudgetAllRequest;
use App\Http\Requests\Budget\BudgetDeleteRequest;
use App\Http\Requests\Budget\BudgetFindRequest;
use App\Http\Requests\Budget\BudgetRestoreRequest;
use App\Http\Requests\Budget\BudgetStoreRequest;
use App\Http\Requests\Budget\BudgetUpdateRequest;
use App\Http\Resources\Budget\BudgetCollection;
use App\Http\Resources\Budget\BudgetResource;
use App\Models\Budget;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Budgets",
 *     description="Endpoints para gestionar los presupuestos"
 * )
 *
 * @OA\Schema(
 *     schema="BudgetDetail",
 *     type="object",
 *     description="Presupuesto como la entrega `BudgetResource` (find, store, update, delete, restore).",
 *
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="collection_id", type="integer", description="Correría.", example=27215),
 *     @OA\Property(property="branch_id", type="integer", description="Sucursal.", example=618),
 *     @OA\Property(property="employee_id", type="integer", description="Vendedor.", example=1),
 *     @OA\Property(property="trademark_id", type="integer", description="Marca.", example=1),
 *     @OA\Property(property="quantity", type="integer", description="Unidades presupuestadas.", example=120),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null)
 * )
 *
 * @OA\Schema(
 *     schema="BudgetResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", type="object", @OA\Property(property="budget", ref="#/components/schemas/BudgetDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="BudgetListResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="budgets", type="array", @OA\Items(ref="#/components/schemas/BudgetDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="BudgetRequest",
 *     type="object",
 *     required={"collection_id", "branch_id", "employee_id", "trademark_id", "quantity"},
 *
 *     @OA\Property(property="collection_id", type="integer", description="Correría.", example=27215),
 *     @OA\Property(property="branch_id", type="integer", description="Sucursal.", example=618),
 *     @OA\Property(property="employee_id", type="integer", description="Vendedor.", example=1),
 *     @OA\Property(property="trademark_id", type="integer", description="Marca. Debe estar asignada al vendedor.", example=1),
 *     @OA\Property(property="quantity", type="integer", description="Unidades presupuestadas.", example=120)
 * )
 */
class BudgetController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/budgets/all",
     *     tags={"Budgets"},
     *     summary="Listar los presupuestos",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="collection_id", in="query", required=false, description="Correría.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="branch_id", in="query", required=false, description="Sucursal.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="employee_id", in="query", required=false, description="Vendedor.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="trademark_id", in="query", required=false, description="Marca.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en la sucursal, la razón social (nombre o documento) y el vendedor.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(BudgetAllRequest $request)
    {
        try {
            $budgets = Budget::with(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark'])
                ->when($request->filled('collection_id'), fn ($query) => $query->where('collection_id', $request->integer('collection_id')))
                ->when($request->filled('branch_id'), fn ($query) => $query->where('branch_id', $request->integer('branch_id')))
                ->when($request->filled('employee_id'), fn ($query) => $query->where('employee_id', $request->integer('employee_id')))
                ->when($request->filled('trademark_id'), fn ($query) => $query->where('trademark_id', $request->integer('trademark_id')))
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $budgets = $budgets->paginate($request->integer('per_page', $budgets->count()));

            return $this->successResponse(
                new BudgetCollection($budgets),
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
     *     path="/budgets/find/{id}",
     *     tags={"Budgets"},
     *     summary="Consultar un presupuesto",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\Response(response=200, description="Presupuesto consultado correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetResponse")),
     *     @OA\Response(response=422, description="Presupuesto no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(BudgetFindRequest $request, $id)
    {
        try {
            $budget = Budget::with(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark'])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new BudgetResource($budget),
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
     *     path="/budgets/store",
     *     tags={"Budgets"},
     *     summary="Crear un presupuesto",
     *     description="Unidades de una marca que un vendedor debe venderle a una sucursal en una correría. La marca debe estar asignada al vendedor. No se repite la misma sucursal, vendedor, marca y correría.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/BudgetRequest")),
     *
     *     @OA\Response(response=201, description="Presupuesto creado correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(BudgetStoreRequest $request)
    {
        try {
            $budget = new Budget;
            $budget->collection_id = $request->integer('collection_id');
            $budget->branch_id = $request->integer('branch_id');
            $budget->employee_id = $request->integer('employee_id');
            $budget->trademark_id = $request->integer('trademark_id');
            $budget->quantity = $request->integer('quantity');
            $budget->save();

            $budget->load(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark']);

            return $this->successResponse(
                new BudgetResource($budget),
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
     *     path="/budgets/update/{id}",
     *     tags={"Budgets"},
     *     summary="Editar un presupuesto",
     *     description="Solo cambia la cantidad. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(@OA\Property(property="quantity", type="integer", description="Unidades presupuestadas.", example=150))),
     *
     *     @OA\Response(response=200, description="Presupuesto actualizado correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(BudgetUpdateRequest $request, $id)
    {
        try {
            $budget = Budget::findOrFail($id);

            foreach (['quantity'] as $field) {
                if ($request->has($field)) {
                    $budget->{$field} = $request->input($field);
                }
            }

            $budget->save();

            $budget->load(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark']);

            return $this->successResponse(
                new BudgetResource($budget),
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
     *     path="/budgets/delete/{id}",
     *     tags={"Budgets"},
     *     summary="Desactivar un presupuesto",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\Response(response=200, description="Presupuesto desactivado correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetResponse")),
     *     @OA\Response(response=422, description="El presupuesto no existe o ya está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(BudgetDeleteRequest $request, $id)
    {
        try {
            $budget = Budget::findOrFail($id);
            $budget->delete();

            $budget->load(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark']);

            return $this->successResponse(
                new BudgetResource($budget),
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
     *     path="/budgets/restore/{id}",
     *     tags={"Budgets"},
     *     summary="Restaurar un presupuesto",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\Response(response=200, description="Presupuesto restaurado correctamente", @OA\JsonContent(ref="#/components/schemas/BudgetResponse")),
     *     @OA\Response(response=422, description="El presupuesto no existe o no está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(BudgetRestoreRequest $request, $id)
    {
        try {
            $budget = Budget::withTrashed()->findOrFail($id);
            $budget->restore();

            $budget->load(['collection', 'branch' => ['company' => ['customer']], 'employee' => ['person'], 'trademark']);

            return $this->successResponse(
                new BudgetResource($budget),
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
