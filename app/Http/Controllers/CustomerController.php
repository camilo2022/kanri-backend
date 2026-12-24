<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\CustomerAllRequest;
use App\Http\Requests\Customer\CustomerDeleteRequest;
use App\Http\Requests\Customer\CustomerFindRequest;
use App\Http\Requests\Customer\CustomerRestoreRequest;
use App\Http\Requests\Customer\CustomerStoreRequest;
use App\Http\Requests\Customer\CustomerUpdateRequest;
use App\Http\Resources\Customer\CustomerCollection;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\Customer;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Customers",
 *     description="Endpoints para gestionar los clientes"
 * )
 *
 * @OA\Schema(
 *     schema="CustomerDetail",
 *     type="object",
 *     description="Cliente como la entrega `CustomerResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="name", type="string", description="Nombre del cliente. Único.", example="GRUPO EJEMPLO"),
 *     @OA\Property(property="companies", type="array", description="Razones sociales del cliente (solo al consultarlo).", @OA\Items(type="object")),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null)
 * )
 *
 * @OA\Schema(
 *     schema="CustomerResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="customer", ref="#/components/schemas/CustomerDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="CustomerListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="customers", type="array", @OA\Items(ref="#/components/schemas/CustomerDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="CustomerRequest",
 *     type="object",
 *     required={"name"},
 *     @OA\Property(property="name", type="string", maxLength=255, description="En mayúsculas. Único entre los clientes.", example="GRUPO EJEMPLO")
 * )
 */
class CustomerController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/customers/all",
     *     tags={"Customers"},
     *     summary="Listar los clientes",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en el nombre.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(CustomerAllRequest $request)
    {
        try {
            $customers = Customer::with([])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $customers = $customers->paginate($request->integer('per_page', $customers->count()));

            return $this->successResponse(
                new CustomerCollection($customers),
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
     *     path="/customers/find/{id}",
     *     tags={"Customers"},
     *     summary="Consultar un cliente",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Cliente consultada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerResponse")),
     *     @OA\Response(response=422, description="Cliente no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(CustomerFindRequest $request, $id)
    {
        try {
            $customer = Customer::with(['companies'])->withTrashed()->findOrFail($id);

            return $this->successResponse(
                new CustomerResource($customer),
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
     *     path="/customers/store",
     *     tags={"Customers"},
     *     summary="Crear un cliente",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/CustomerRequest")),
     *     @OA\Response(response=201, description="Cliente creada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(CustomerStoreRequest $request)
    {
        try {
            $customer = new Customer;
            $customer->name = $request->input('name');
            $customer->save();

            $customer->load(['companies']);

            return $this->successResponse(
                new CustomerResource($customer),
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
     *     path="/customers/update/{id}",
     *     tags={"Customers"},
     *     summary="Editar un cliente",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/CustomerRequest")),
     *     @OA\Response(response=200, description="Cliente actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(CustomerUpdateRequest $request, $id)
    {
        try {
            $customer = Customer::findOrFail($id);

            foreach (['name'] as $field) {
                if ($request->has($field)) {
                    $customer->{$field} = $request->input($field);
                }
            }

            $customer->save();

            $customer->load(['companies']);

            return $this->successResponse(
                new CustomerResource($customer),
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
     *     path="/customers/delete/{id}",
     *     tags={"Customers"},
     *     summary="Desactivar un cliente",
     *     description="No se puede desactivar un cliente que tenga razones sociales activas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Cliente desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerResponse")),
     *     @OA\Response(response=422, description="El cliente no existe, ya está desactivado o tiene razones sociales activas.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(CustomerDeleteRequest $request, $id)
    {
        try {
            $customer = Customer::findOrFail($id);
            $customer->delete();

            $customer->load(['companies']);

            return $this->successResponse(
                new CustomerResource($customer),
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
     *     path="/customers/restore/{id}",
     *     tags={"Customers"},
     *     summary="Restaurar un cliente",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Cliente restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/CustomerResponse")),
     *     @OA\Response(response=422, description="El cliente no existe o no está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(CustomerRestoreRequest $request, $id)
    {
        try {
            $customer = Customer::withTrashed()->findOrFail($id);
            $customer->restore();

            $customer->load(['companies']);

            return $this->successResponse(
                new CustomerResource($customer),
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
