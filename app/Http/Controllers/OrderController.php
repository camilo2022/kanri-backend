<?php

namespace App\Http\Controllers;

use App\Http\Requests\Order\OrderAllRequest;
use App\Http\Requests\Order\OrderFindRequest;
use App\Http\Requests\Order\OrderDispatchRequest;
use App\Http\Requests\Order\OrderManagedApproveRequest;
use App\Http\Requests\Order\OrderManagedAuthorizeRequest;
use App\Http\Requests\Order\OrderManagedCancelRequest;
use App\Http\Requests\Order\OrderManagedRejectRequest;
use App\Http\Requests\Order\OrderManagedSuspendRequest;
use App\Http\Requests\Order\OrderPdfRequest;
use App\Http\Requests\Order\OrderSellerApproveRequest;
use App\Http\Requests\Order\OrderSellerCancelRequest;
use App\Http\Requests\Order\OrderSellerPendingRequest;
use App\Http\Requests\Order\OrderStoreRequest;
use App\Http\Requests\Order\OrderUpdateRequest;
use App\Http\Resources\Order\OrderCollection;
use App\Http\Resources\Order\OrderResource;
use App\Models\City;
use App\Models\Department;
use App\Models\Headquarter;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\ChromePdfService;
use App\Services\CollectionService;
use App\Services\DispatchOrderTransitionService;
use App\Services\DispatchOrderService;
use App\Services\InventoryService;
use App\Services\OrderDetailTransitionService;
use App\Services\OrderService;
use App\Services\QrCodeService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

class OrderController extends Controller
{
    use ApiMessage, ApiResponser;

    /** Estados de una referencia que ya no cambian. */

    /**
     * @OA\Get(
     *     path="/orders/all",
     *     tags={"Orders"},
     *     summary="Listar pedidos",
     *     description="Con `orders.all` todos; con `orders.seller` los que creó el usuario; con `orders.managed` los aprobados por el vendedor (se suman si tiene varios).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="branch_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="created_by", in="query", required=false, description="Vendedor (usuario).", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status_seller", in="query", required=false, @OA\Schema(type="string", enum={"Pendiente", "Aprobado", "Cancelado"})),
     *     @OA\Parameter(name="status_managed", in="query", required=false, @OA\Schema(type="string", enum={"Pendiente", "Aprobado", "Autorizado", "Rechazado", "Cancelado"})),
     *     @OA\Parameter(name="from", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="search", in="query", required=false, description="Consecutivo, sucursal o razón social.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(response=200, description="Lista cargada correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(OrderAllRequest $request)
    {
        try {
            $orders = $request->visibleOrders(Order::query())
                ->with(['branch' => ['company' => ['customer'], 'location' => fn ($morph) => $morph->morphWith([City::class => ['department']])], 'created_by' => ['employee' => ['person']], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details'])->withCount('details')->withSum('quantities', 'quantity')
                // La lista muestra los pedidos de la colección en curso
                ->where('collection_id', app(CollectionService::class)->current()?->id)
                ->when($request->filled('headquarter_id'), fn ($query) => $query->where('headquarter_id', $request->integer('headquarter_id')))
                ->when($request->filled('branch_id'), fn ($query) => $query->where('branch_id', $request->integer('branch_id')))
                ->when($request->filled('created_by'), fn ($query) => $query->whereHas('created_by', fn ($seller) => $seller->whereKey($request->integer('created_by'))))
                ->when($request->filled('status_seller'), fn ($query) => $query->where('status_seller', $request->input('status_seller')))
                ->when($request->filled('status_managed'), fn ($query) => $query->where('status_managed', $request->input('status_managed')))
                ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->input('to')))
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $orders = $orders->paginate($request->integer('per_page', $orders->count()));

            return $this->successResponse(new OrderCollection($orders), $this->getMessage('Success'), 200);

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
     *     path="/orders/find/{id}",
     *     tags={"Orders"},
     *     summary="Consultar un pedido con sus referencias y tallas",
     *     description="Solo los pedidos que el usuario puede ver (`orders.all`, `orders.seller` o `orders.managed`).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Pedido cargado correctamente"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(OrderFindRequest $request, $id)
    {
        try {
            $order = $request->visibleOrders(Order::with(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]))->findOrFail($id);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/store",
     *     tags={"Orders"},
     *     summary="Crear un pedido",
     *     description="Queda «Pendiente» con cartera «Pendiente» y sus referencias «Pendiente». El vendedor es el usuario. La sucursal debe estar en las zonas de su empleado y las tallas de cada referencia, ser las de su marca. Con `dispatch_type` Antes o Después se envía `dispatch_date`.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"headquarter_id", "branch_id", "dispatch_type", "details"},
     *             @OA\Property(property="headquarter_id", type="integer", description="Sede del empleado en la que se crea el pedido"),
     *             @OA\Property(property="branch_id", type="integer"),
     *             @OA\Property(property="visit_id", type="integer", nullable=true),
     *             @OA\Property(property="dispatch_type", type="string", enum={"Inmediato", "Antes", "Después"}),
     *             @OA\Property(property="dispatch_date", type="string", format="date", nullable=true),
     *             @OA\Property(property="observation_seller", type="string", nullable=true, maxLength=1000),
     *             @OA\Property(property="details", type="array", @OA\Items(
     *                 @OA\Property(property="product_id", type="integer"),
     *                 @OA\Property(property="warehouse_id", type="integer", description="Bodega de la sede de la que sale la referencia."),
     *                 @OA\Property(property="quantities", type="array", @OA\Items(
     *                     @OA\Property(property="size_id", type="integer"),
     *                     @OA\Property(property="quantity", type="integer", minimum=1)
     *                 ))
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=201, description="Pedido creado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(OrderStoreRequest $request)
    {
        try {
            $order = app(OrderService::class)->create(
                $request->safe()->only(['branch_id', 'visit_id', 'dispatch_type', 'dispatch_date', 'observation_seller', 'details']),
                Headquarter::findOrFail($request->integer('headquarter_id'))
            );

            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 201);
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
     *     path="/orders/update/{id}",
     *     tags={"Orders"},
     *     summary="Editar un pedido",
     *     description="Un pedido pendiente: se envía lo que cambia de `dispatch_type`, `dispatch_date` (Antes o Después) y `observation_seller`. Un pedido que cartera ya aprobó o autorizó: solo `observation_managed`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="dispatch_type", type="string", enum={"Inmediato", "Antes", "Después"}),
     *         @OA\Property(property="dispatch_date", type="string", format="date", nullable=true),
     *         @OA\Property(property="observation_seller", type="string", nullable=true, maxLength=1000)
     *     )),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(OrderUpdateRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $data = $request->safe()->only(['dispatch_type', 'dispatch_date', 'observation_seller', 'observation_managed']);

            // Con despacho inmediato no hay fecha
            if (($data['dispatch_type'] ?? null) === Order::IMMEDIATE) {
                $data['dispatch_date'] = null;
            }

            $order->fill($data);
            $order->save();
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/seller/approve/{id}",
     *     tags={"Orders"},
     *     summary="Aprobar un pedido (vendedor)",
     *     description="Solo un pedido pendiente: queda a la espera de cartera. Vuelve a validar cada referencia contra el inventario de la sede: la que no alcanza queda agotada (aunque estuviera aprobada) y la agotada que ya alcanza vuelve a pendiente. `sold_out` marca además como agotadas referencias pendientes (no todas). Si todas quedan agotadas, se rechaza: cancela el pedido.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=false, @OA\JsonContent(@OA\Property(property="sold_out", type="array", @OA\Items(type="integer")))),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function seller_approve(OrderSellerApproveRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $order->status_seller = Order::APPROVED;
            $order->save();

            // Se vuelve a validar cada referencia contra el inventario: sin unidades queda agotada
            foreach (app(InventoryService::class)->approvalStatuses($order, $request->input('sold_out', [])) as $detail_id => $status) {
                $detail = $order->details()->findOrFail($detail_id);
                $detail->status = $status;
                $detail->save();
            }
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/seller/pending/{id}",
     *     tags={"Orders"},
     *     summary="Devolver un pedido a pendiente (vendedor)",
     *     description="Un pedido aprobado o cancelado por el vendedor que cartera todavía no gestionó. Las referencias agotadas y las que se cancelaron con el pedido vuelven a pendientes.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function seller_pending(OrderSellerPendingRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            // De un pedido cancelado vuelven las referencias que se cancelaron con él; las que ya estaban canceladas, no
            $cancellation = $order->status_seller === Order::CANCELLED ? $order->status_seller_audit : null;

            $order->status_seller = Order::PENDING;
            $order->save();

            // Las referencias agotadas vuelven a pendientes
            $order->details()->with('status_audit')->whereIn('status', [OrderDetail::SOLD_OUT, OrderDetail::CANCELLED])->get()->each(function (OrderDetail $detail) use ($cancellation) {
                if ($detail->status === OrderDetail::SOLD_OUT || ($cancellation && $detail->status_audit?->id > $cancellation->id)) {
                    $detail->status = OrderDetail::PENDING;
                    $detail->save();
                }
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);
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
     *     path="/orders/seller/cancel/{id}",
     *     tags={"Orders"},
     *     summary="Cancelar un pedido (vendedor)",
     *     description="Solo con el pedido pendiente del vendedor: aprobado, solo cartera lo cancela. Pasa a «Cancelado» sus referencias.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function seller_cancel(OrderSellerCancelRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $order->status_seller = Order::CANCELLED;
            $order->save();

            $order->details()->whereNotIn('status', [OrderDetail::CANCELLED, OrderDetail::REJECTED, OrderDetail::DISPATCHED, OrderDetail::SOLD_OUT])->get()->each(function (OrderDetail $detail) {
                $detail->status = OrderDetail::CANCELLED;
                $detail->save();
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/managed/approve/{id}",
     *     tags={"Orders"},
     *     summary="Aprobar un pedido (cartera)",
     *     description="Solo pedidos aprobados por el vendedor. Deja el pedido «Aprobado» y pasa a «Aprobado» todas las referencias pendientes. Con `partial` en true (aprobado parcial) solo queda aprobado el pedido y cartera aprueba las referencias una a una; con false se aprueban también las referencias pendientes.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"partial"},
     *         @OA\Property(property="partial", type="boolean", description="true: aprobado parcial, solo queda aprobado el pedido. false: también aprueba las referencias pendientes."),
     *         @OA\Property(property="observation_managed", type="string", nullable=true, maxLength=1000)
     *     )),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function managed_approve(OrderManagedApproveRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $details = app(OrderDetailTransitionService::class)->approvable($order);

            $order->status_managed = $order->status_managed === Order::AUTHORIZED ? Order::AUTHORIZED : Order::APPROVED;
            $order->observation_managed = $request->input('observation_managed') ?? $order->observation_managed;
            $order->save();

            if (! $request->boolean('partial')) {
                $details->each(function (OrderDetail $detail) {
                    $detail->status = OrderDetail::APPROVED;
                    $detail->save();
                });
            }
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/managed/authorize/{id}",
     *     tags={"Orders"},
     *     summary="Autorizar un pedido (cartera)",
     *     description="Un pedido pendiente, suspendido, rechazado o cancelado por cartera: lo deja «Autorizado» y pasa a «Aprobado» todas las referencias pendientes. Con el pedido autorizado se habilita despacharlo.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=false, @OA\JsonContent(@OA\Property(property="observation_managed", type="string", nullable=true, maxLength=1000))),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function managed_authorize(OrderManagedAuthorizeRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $details = app(OrderDetailTransitionService::class)->approvable($order);

            $order->status_managed = Order::AUTHORIZED;
            $order->observation_managed = $request->input('observation_managed') ?? $order->observation_managed;
            $order->save();

            $details->each(function (OrderDetail $detail) {
                $detail->status = OrderDetail::APPROVED;
                $detail->save();
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/managed/suspend/{id}",
     *     tags={"Orders"},
     *     summary="Suspender un pedido (cartera)",
     *     description="Pasa a «Suspendido» las referencias pendientes, aprobadas y comprometidas, y cancela la línea de la orden de despacho de las comprometidas. Después se aprueba, autoriza, rechaza o cancela.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=false, @OA\JsonContent(@OA\Property(property="observation_managed", type="string", nullable=true, maxLength=1000))),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function managed_suspend(OrderManagedSuspendRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $order->status_managed = Order::SUSPENDED;
            $order->observation_managed = $request->input('observation_managed') ?? $order->observation_managed;
            $order->save();

            // Lo pendiente, lo aprobado y lo comprometido se detiene; lo comprometido sale también de su orden de despacho
            $order->details()->whereIn('status', [OrderDetail::PENDING, OrderDetail::APPROVED, OrderDetail::COMMITTED])->get()->each(function (OrderDetail $detail) {
                app(DispatchOrderTransitionService::class)->cancelLines($detail);

                $detail->status = OrderDetail::SUSPENDED;
                $detail->save();
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/managed/reject/{id}",
     *     tags={"Orders"},
     *     summary="Rechazar un pedido (cartera)",
     *     description="Pasa a «Rechazado» todas las referencias menos las despachadas y las agotadas, y cancela la línea de la orden de despacho de las comprometidas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=false, @OA\JsonContent(@OA\Property(property="observation_managed", type="string", nullable=true, maxLength=1000))),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function managed_reject(OrderManagedRejectRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $order->status_managed = Order::REJECTED;
            $order->observation_managed = $request->input('observation_managed') ?? $order->observation_managed;
            $order->save();

            // Todo lo que no se ha despachado ni está agotado; lo comprometido sale también de su orden de despacho
            $order->details()->whereNotIn('status', [OrderDetail::DISPATCHED, OrderDetail::SOLD_OUT, OrderDetail::REJECTED])->get()->each(function (OrderDetail $detail) {
                app(DispatchOrderTransitionService::class)->cancelLines($detail);

                $detail->status = OrderDetail::REJECTED;
                $detail->save();
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/managed/cancel/{id}",
     *     tags={"Orders"},
     *     summary="Cancelar un pedido (cartera)",
     *     description="Pasa a «Cancelado» todas las referencias menos las despachadas y las agotadas, y cancela la línea de la orden de despacho de las comprometidas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=false, @OA\JsonContent(@OA\Property(property="observation_managed", type="string", nullable=true, maxLength=1000))),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function managed_cancel(OrderManagedCancelRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $order->status_managed = Order::CANCELLED;
            $order->observation_managed = $request->input('observation_managed') ?? $order->observation_managed;
            $order->save();

            // Todo lo que no se ha despachado ni está agotado; lo comprometido sale también de su orden de despacho
            $order->details()->whereNotIn('status', [OrderDetail::DISPATCHED, OrderDetail::SOLD_OUT, OrderDetail::CANCELLED])->get()->each(function (OrderDetail $detail) {
                app(DispatchOrderTransitionService::class)->cancelLines($detail);

                $detail->status = OrderDetail::CANCELLED;
                $detail->save();
            });
            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     *     path="/orders/dispatch/{id}",
     *     tags={"Orders"},
     *     summary="Despachar un pedido",
     *     description="Con el pedido «Autorizado» por cartera, marca como «Despachado» las referencias aprobadas: todas, o solo las de `details` (despacho parcial). Crea la orden de despacho ya «Despachado» con esas referencias y las facturas, que deben existir en su sistema; no pasa por alistamiento ni empaque.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"invoices"},
     *         @OA\Property(property="details", type="array", nullable=true, @OA\Items(type="integer"), description="Referencias (ids de detalle) a despachar: despacho parcial."),
     *         @OA\Property(property="invoices", type="array", description="Facturas del pedido.", @OA\Items(type="object", required={"system", "number"},
     *             @OA\Property(property="system", type="string", enum={"siesa", "tns"}, example="tns"),
     *             @OA\Property(property="number", type="string", description="Prefijo seguido del número.", example="PO669")
     *         ))
     *     )),
     *     @OA\Response(response=200, description="Pedido actualizado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function dispatch(OrderDispatchRequest $request, $id)
    {
        try {
            $order = Order::findOrFail($id);

            $details = $order->details()->when($request->filled('details'), fn ($query) => $query->whereIn('id', $request->input('details')), fn ($query) => $query->where('status', OrderDetail::APPROVED))->get();

            app(DispatchOrderService::class)->dispatchAuthorized($order, $details, $request->input('registered'));

            $order->load(['branch' => ['company'], 'created_by' => ['employee' => ['person']], 'status_seller_audit' => ['user' => ['employee' => ['person']]], 'status_managed_audit' => ['user' => ['employee' => ['person']]], 'details' => ['product' => ['trademark' => ['sizes'], 'subcategory' => ['category']], 'warehouse', 'quantities' => ['size']]]);

            return $this->successResponse(new OrderResource($order), $this->getMessage('Success'), 200);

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
     * Cambia el estado de las referencias del pedido que elige el filtro.
     */
    /**
     * @OA\Get(
     *     path="/orders/pdf/{id}/{name}",
     *     tags={"Orders"},
     *     summary="PDF del pedido",
     *     description="Ruta firmada (la misma que lleva el código QR de la hoja): al escanearlo se imprime el pedido actualizado. Se obtiene de `pdf_url` del pedido.",
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Parameter(name="name", in="path", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="PDF generado correctamente"),
     *     @OA\Response(response=403, description="Firma inválida."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function pdf(OrderPdfRequest $request, $id, $name = null)
    {
        try {
            $order = Order::with([
                'headquarter' => ['location' => fn ($morph) => $morph->morphWith([City::class => ['department' => ['country']], Department::class => ['country']])],
                'collection', 'created_by' => ['employee' => ['person']],
                'branch' => ['company' => ['customer', 'document_type'], 'phone_country', 'location' => fn ($morph) => $morph->morphWith([City::class => ['department' => ['country']], Department::class => ['country']])],
                'details' => ['product' => ['trademark', 'subcategory'], 'warehouse', 'quantities' => ['size']],
            ])->findOrFail($id);

            $title = 'Pedido '.$order->consecutive;
            $image = fn (string $path) => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($path)));
            $output = app(ChromePdfService::class)->render(
                view('pdf.Order.pdf', [
                    'order' => $order,
                    'logo' => $image('images/logo.png'),
                    'qr' => app(QrCodeService::class)->generate($order->pdfUrl()),
                    'name' => $title,
                ])->render(),
                [
                    'footer' => view('pdf.Order.pdf', [
                        'footer' => true,
                        'kanri' => $image('images/logo-kanri-dark.png'),
                        'code' => 'PD-FR-01',
                        'version' => '01',
                        'address' => collect([$order->headquarter?->address, $order->headquarter?->neighborhood, $order->headquarter?->location?->name, $order->headquarter?->location?->department?->name])->filter()->implode(' · '),
                    ])->render(),
                    'margin_top' => 12,
                    'margin_bottom' => 22,
                    'margin_side' => 20,
                ]
            );

            return response($output, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline;  filename="'.$title.'.pdf"']);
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
