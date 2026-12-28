<?php

namespace App\Http\Controllers;

use App\Http\Requests\PickingOrder\PickingOrderApproveRequest;
use App\Http\Requests\PickingOrder\PickingOrderCancelRequest;
use App\Http\Requests\PickingOrder\PickingOrderDetailSaveRequest;
use App\Http\Requests\PickingOrder\PickingOrderFindRequest;
use App\Http\Requests\PickingOrder\PickingOrderReviewRequest;
use App\Http\Requests\PickingOrder\PickingOrderStoreRequest;
use App\Http\Requests\PickingOrder\PickingOrderUpdateRequest;
use App\Http\Resources\PickingOrder\PickingOrderResource;
use App\Models\PickingOrder;
use App\Services\PickingOrderService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="PickingOrders",
 *     description="Alistamiento de las órdenes de despacho: conteo por talla, revisión del líder de bodega y aprobación"
 * )
 */
class PickingOrderController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/dispatch_orders/picking_orders/find/{id}",
     *     tags={"PickingOrders"},
     *     summary="Consultar una orden de alistamiento",
     *     description="Con lo filtrado (`expected`) y lo contado (`quantity`) por talla de cada referencia. Mientras está Pendiente solo la ve quien la creó; En revisión también el líder de bodega (`picking_orders.lead`). `created_by` es quien alistó; `approved_by` quien la aprobó.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de alistamiento cargada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(PickingOrderFindRequest $request, $id)
    {
        try {
            $picking = PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($id);

            return $this->successResponse(new PickingOrderResource($picking), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/picking_orders/store",
     *     tags={"PickingOrders"},
     *     summary="Iniciar el alistamiento de una orden de despacho",
     *     description="La orden debe estar Alistando y no tener otro alistamiento vivo (distinto de Cancelado): una sola persona alista; si dos le dan «alistar» a la vez, la segunda falla. Crea una referencia por cada línea Alistado con lo filtrado por talla como `expected` y el conteo en 0.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"dispatch_order_id"}, @OA\Property(property="dispatch_order_id", type="integer"))),
     *     @OA\Response(response=201, description="Orden de alistamiento creada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(PickingOrderStoreRequest $request)
    {
        try {
            $picking = app(PickingOrderService::class)->store($request->integer('dispatch_order_id'));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($picking->id)), $this->getMessage('Success'), 201);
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
     *     path="/dispatch_orders/picking_orders/update/{id}",
     *     tags={"PickingOrders"},
     *     summary="Registrar el conteo del alistamiento",
     *     description="Cantidades absolutas por talla (se puede contar más de lo filtrado, no agregar tallas). Solo quien creó el alistamiento y mientras está Pendiente.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"details"},
     *             @OA\Property(property="details", type="array", @OA\Items(
     *                 required={"picking_order_detail_id", "quantities"},
     *                 @OA\Property(property="picking_order_detail_id", type="integer"),
     *                 @OA\Property(property="quantities", type="array", @OA\Items(
     *                     @OA\Property(property="size_id", type="integer"),
     *                     @OA\Property(property="quantity", type="integer", minimum=0)
     *                 ))
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=200, description="Conteo registrado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(PickingOrderUpdateRequest $request, $id)
    {
        try {
            app(PickingOrderService::class)->count(PickingOrder::findOrFail($id), $request->input('details'));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/picking_orders/review/{id}",
     *     tags={"PickingOrders"},
     *     summary="Mandar el alistamiento a revisión",
     *     description="Pendiente → En revisión, por quien creó el alistamiento (cuando lo contado no coincide con lo filtrado, o cuando prefiere que el líder decida). En revisión nadie cuenta: el líder de bodega ajusta cantidades, aprueba o cancela.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Alistamiento enviado a revisión correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function review(PickingOrderReviewRequest $request, $id)
    {
        try {
            app(PickingOrderService::class)->review(PickingOrder::findOrFail($id));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/picking_orders/approve/{id}",
     *     tags={"PickingOrders"},
     *     summary="Aprobar el alistamiento",
     *     description="Pendiente: lo aprueba quien lo creó, solo si lo contado es igual a lo filtrado en cada talla (si no, 422: debe mandarlo a revisión). En revisión: lo aprueba el líder de bodega (`picking_orders.lead`) con las cantidades que haya. Al aprobar, lo alistado sobrescribe las unidades de las líneas de la orden de despacho (una línea en 0 en todas las tallas queda Pendiente y su referencia del pedido vuelve a Aprobado; si ninguna queda con unidades, 422) y la orden de despacho pasa a Empacando. Las unidades del pedido no se tocan.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Alistamiento aprobado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function approve(PickingOrderApproveRequest $request, $id)
    {
        try {
            app(PickingOrderService::class)->approve(PickingOrder::findOrFail($id));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/picking_orders/cancel/{id}",
     *     tags={"PickingOrders"},
     *     summary="Cancelar el alistamiento",
     *     description="Pendiente lo cancela quien lo creó; En revisión, el líder de bodega. Los conteos quedan como historial, las líneas siguen Alistado y se puede iniciar otro alistamiento.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Alistamiento cancelado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel(PickingOrderCancelRequest $request, $id)
    {
        try {
            app(PickingOrderService::class)->cancel(PickingOrder::findOrFail($id));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/picking_orders/details/save",
     *     tags={"PickingOrders"},
     *     summary="Guardar la cantidad alistada de una talla de una referencia",
     *     description="Recibe la referencia de la orden de despacho (`dispatch_order_detail_id`, en estado Alistado), la talla y la cantidad absoluta. Si la referencia o la talla ya están en el alistamiento actualiza la cantidad; si no, las crea. Sin validar disponibilidad ni curva: es lo que físicamente se alistó. Con el alistamiento Pendiente lo guarda quien lo creó; En revisión, el líder de bodega.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"picking_order_id", "dispatch_order_detail_id", "size_id", "quantity"}, @OA\Property(property="picking_order_id", type="integer"), @OA\Property(property="dispatch_order_detail_id", type="integer"), @OA\Property(property="size_id", type="integer"), @OA\Property(property="quantity", type="integer", minimum=0))),
     *     @OA\Response(response=200, description="Cantidad guardada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function detail_save(PickingOrderDetailSaveRequest $request)
    {
        try {
            $picking = app(PickingOrderService::class)->save(PickingOrder::findOrFail($request->integer('picking_order_id')), $request->integer('dispatch_order_detail_id'), $request->integer('size_id'), $request->integer('quantity'));

            return $this->successResponse(new PickingOrderResource(PickingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['order', 'product' => ['trademark' => ['sizes']]]]],
            ])->findOrFail($picking->id)), $this->getMessage('Success'), 200);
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
