<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrderDetail\OrderDetailAllRequest;
use App\Http\Requests\OrderDetail\OrderDetailApproveRequest;
use App\Http\Requests\OrderDetail\OrderDetailCancelRequest;
use App\Http\Requests\OrderDetail\OrderDetailDispatchRequest;
use App\Http\Requests\OrderDetail\OrderDetailFindRequest;
use App\Http\Requests\OrderDetail\OrderDetailRejectRequest;
use App\Http\Requests\OrderDetail\OrderDetailStoreRequest;
use App\Http\Requests\OrderDetail\OrderDetailSuspendRequest;
use App\Http\Requests\OrderDetail\OrderDetailUpdateRequest;
use App\Http\Resources\OrderDetail\OrderDetailCollection;
use App\Http\Resources\OrderDetail\OrderDetailResource;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\DispatchOrderTransitionService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

class OrderDetailController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/orders/details/all",
     *     tags={"OrderDetails"},
     *     summary="Listar referencias de pedidos",
     *     description="Las de los pedidos que el usuario puede ver (`orders.all`, `orders.seller` o `orders.managed`).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="order_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Pendiente", "Aprobado", "Suspendido", "Cancelado", "Rechazado", "Agotado", "Comprometido", "Despachado"})),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(response=200, description="Lista cargada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(OrderDetailAllRequest $request)
    {
        try {
            $details = OrderDetail::with(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']])
                ->whereHas('order', fn ($query) => $request->visibleOrders($query))
                ->when($request->filled('order_id'), fn ($query) => $query->where('order_id', $request->integer('order_id')))
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
                ->orderBy('id');

            $details = $details->paginate($request->integer('per_page', $details->count()));

            return $this->successResponse(new OrderDetailCollection($details), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/find/{id}",
     *     tags={"OrderDetails"},
     *     summary="Consultar una referencia del pedido con sus tallas",
     *     description="Solo si el pedido es de los que el usuario puede ver.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia cargada correctamente"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(OrderDetailFindRequest $request, $id)
    {
        try {
            $detail = OrderDetail::with(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']])
                ->whereHas('order', fn ($query) => $request->visibleOrders($query))
                ->findOrFail($id);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/store",
     *     tags={"OrderDetails"},
     *     summary="Agregar una referencia a un pedido",
     *     description="Solo a un pedido pendiente y si la referencia no está en él. Las tallas son las de la marca de la referencia.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"order_id", "product_id", "warehouse_id", "quantities"},
     *             @OA\Property(property="warehouse_id", type="integer", description="Bodega de la sede del pedido de la que sale la referencia; ahí se valida el inventario disponible."),
     *             @OA\Property(property="order_id", type="integer"),
     *             @OA\Property(property="product_id", type="integer"),
     *             @OA\Property(property="quantities", type="array", @OA\Items(
     *                 @OA\Property(property="size_id", type="integer"),
     *                 @OA\Property(property="quantity", type="integer", minimum=1)
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=201, description="Referencia creada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(OrderDetailStoreRequest $request)
    {
        try {
            $detail = OrderDetail::create(['order_id' => $request->integer('order_id'), 'product_id' => $request->integer('product_id'), 'warehouse_id' => $request->integer('warehouse_id'), 'status' => OrderDetail::PENDING]);

            foreach ($request->input('quantities') as $quantity) {
                $detail->quantities()->create(['size_id' => $quantity['size_id'], 'quantity' => $quantity['quantity']]);
            }
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 201);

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
     *     path="/orders/details/update/{id}",
     *     tags={"OrderDetails"},
     *     summary="Editar las tallas de una referencia",
     *     description="Solo una referencia pendiente, aprobada o agotada de un pedido pendiente. Se envía la lista completa de tallas: las que no vienen se quitan.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"quantities"},
     *             @OA\Property(property="quantities", type="array", @OA\Items(
     *                 @OA\Property(property="size_id", type="integer"),
     *                 @OA\Property(property="quantity", type="integer", minimum=1)
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(OrderDetailUpdateRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            $sent = collect($request->input('quantities'))->mapWithKeys(fn ($item) => [(int) $item['size_id'] => (int) $item['quantity']]);

            $detail->quantities()->whereNotIn('size_id', $sent->keys())->get()->each->delete();

            $sent->each(function (int $quantity, int $size_id) use ($detail) {
                $row = $detail->quantities()->where('size_id', $size_id)->first() ?? $detail->quantities()->make(['size_id' => $size_id]);
                $row->quantity = $quantity;
                $row->save();
            });
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/approve/{id}",
     *     tags={"OrderDetails"},
     *     summary="Aprobar una referencia (cartera)",
     *     description="Pendiente, Suspendido, Cancelado o Rechazado → Aprobado. Si cartera no había gestionado el pedido, queda «Aprobado» (aprobación parcial).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function approve(OrderDetailApproveRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            $detail->status = OrderDetail::APPROVED;
            $detail->save();

            // Cartera gestiona el pedido a través de la referencia
            $order = $detail->order;
            $order->status_managed = ($order->status_managed === Order::PENDING ? Order::APPROVED : $order->status_managed);
            $order->save();
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/cancel/{id}",
     *     tags={"OrderDetails"},
     *     summary="Cancelar una referencia",
     *     description="Pendiente, Aprobado, Suspendido o Comprometido → Cancelado.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel(OrderDetailCancelRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            // Regla de cartera: la línea de la orden de despacho de una referencia comprometida se cancela
            app(DispatchOrderTransitionService::class)->cancelLines($detail);

            $detail->status = OrderDetail::CANCELLED;
            $detail->save();
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/reject/{id}",
     *     tags={"OrderDetails"},
     *     summary="Rechazar una referencia",
     *     description="Pendiente, Aprobado, Suspendido o Comprometido → Rechazado.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function reject(OrderDetailRejectRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            // Regla de cartera: la línea de la orden de despacho de una referencia comprometida se cancela
            app(DispatchOrderTransitionService::class)->cancelLines($detail);

            $detail->status = OrderDetail::REJECTED;
            $detail->save();
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/suspend/{id}",
     *     tags={"OrderDetails"},
     *     summary="Suspender una referencia",
     *     description="Aprobado o Comprometido → Suspendido. Si la referencia está en una orden de despacho sin facturas, su línea queda Pendiente; con facturas registradas no se puede.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function suspend(OrderDetailSuspendRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            // Regla de cartera: la línea de la orden de despacho de una referencia comprometida se cancela
            app(DispatchOrderTransitionService::class)->cancelLines($detail);

            $detail->status = OrderDetail::SUSPENDED;
            $detail->save();
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
     *     path="/orders/details/dispatch/{id}",
     *     tags={"OrderDetails"},
     *     summary="Despachar una referencia",
     *     description="Aprobado → Despachado, con el pedido «Autorizado» por cartera. La fecha de despacho del pedido es solo indicativa: no bloquea.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function dispatch(OrderDetailDispatchRequest $request, $id)
    {
        try {
            $detail = OrderDetail::findOrFail($id);

            $detail->status = OrderDetail::DISPATCHED;
            $detail->save();
            $detail->load(['order', 'product', 'warehouse', 'created_audit' => ['user'], 'status_audit' => ['user'], 'quantities' => ['size']]);

            return $this->successResponse(new OrderDetailResource($detail), $this->getMessage('Success'), 200);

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
