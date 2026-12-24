<?php

namespace App\Http\Controllers;

use App\Http\Requests\DispatchOrder\DispatchOrderAllRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderCancelRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderDetailCancelRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderDetailPendingRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderDispatchRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderFindRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderInvoicingRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderPackingRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderPdfRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderPickingRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderPreparingRequest;
use App\Http\Requests\DispatchOrder\DispatchOrderUpdateRequest;
use App\Http\Resources\DispatchOrder\DispatchOrderCollection;
use App\Http\Resources\DispatchOrder\DispatchOrderResource;
use App\Models\DispatchOrder;
use App\Models\City;
use App\Models\Department;
use App\Services\ChromePdfService;
use App\Services\QrCodeService;
use App\Services\DispatchOrderTransitionService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="DispatchOrders",
 *     description="Órdenes de despacho: lo que el filtro comprometió para una sucursal y su paso por alistar, empacar, facturar y despachar"
 * )
 */
class DispatchOrderController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/dispatch_orders/all",
     *     tags={"DispatchOrders"},
     *     summary="Listar las órdenes de despacho de una sede",
     *     description="Solo las de la sede indicada, que debe estar asignada al empleado del usuario; si el front cambia de sede envía otro `headquarter_id`. Quién creó la orden y quién la dejó en su estado actual salen de la auditoría.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"Preparando", "Alistando", "Empacando", "Facturando", "Despachado", "Cancelado"})),
     *     @OA\Parameter(name="branch_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="from", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(ref="#/components/parameters/Search"),
     *     @OA\Parameter(name="column", in="query", required=false, @OA\Schema(type="string", enum={"id", "consecutive", "status", "branch", "created_at", "updated_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(response=200, description="Órdenes de despacho cargadas correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(DispatchOrderAllRequest $request)
    {
        try {
            $orders = DispatchOrder::with(['branch' => ['company'], 'collection', 'created_by' => ['employee' => ['person']], 'picking_audit', 'packing_audit', 'invoicing_audit', 'invoiced_audit', 'dispatched_audit', 'cancelled_audit'])
                ->withCount('details')
                ->where('headquarter_id', $request->integer('headquarter_id'))
                ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
                ->when($request->filled('branch_id'), fn ($query) => $query->where('branch_id', $request->integer('branch_id')))
                ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->input('from')))
                ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->input('to')))
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $orders = $orders->paginate($request->integer('per_page', $orders->count()));

            return $this->successResponse(new DispatchOrderCollection($orders), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/find/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Consultar una orden de despacho",
     *     description="Con sus referencias (líneas) y unidades por talla, el historial de quién la pasó por cada estado, quién registró las facturas, y el alistamiento y el empaque vigentes (los más recientes). La sede de la orden debe estar asignada al empleado del usuario.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho cargada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(DispatchOrderFindRequest $request, $id)
    {
        try {
            $order = DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
            ])->findOrFail($id);

            return $this->successResponse(new DispatchOrderResource($order), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/update/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Registrar las facturas, la transportadora y la guía de una orden Facturando",
     *     description="Cada factura se escribe tal cual aparece en su sistema (ej. FBE10: prefijo FBE y número 10) y el back la verifica: en Siesa con `getFacturasEncabezado`; en Visual TNS todavía no hay conexión, así que queda sin verificar. Si el sistema dice que la factura no existe no se guarda nada. Reemplaza las facturas registradas antes. Quien registra las facturas (auditoría) es quien facturó. Desde que hay facturas registradas la orden y sus referencias ya no cambian y dejan de contar como comprometidas en el filtro.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"invoices", "carrier_id", "guide"},
     *             @OA\Property(property="invoices", type="array", minItems=1, @OA\Items(
     *                 required={"system", "number"},
     *                 @OA\Property(property="system", type="string", enum={"siesa", "tns"}),
     *                 @OA\Property(property="number", type="string", example="FBE10")
     *             )),
     *             @OA\Property(property="carrier_id", type="integer", description="Transportadora (catálogo `carriers`)."),
     *             @OA\Property(property="guide", type="string", maxLength=50, description="Número de la guía de la transportadora.")
     *         )
     *     ),
     *     @OA\Response(response=200, description="Facturas registradas correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos o factura inexistente.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(DispatchOrderUpdateRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->registerInvoices((int) $id, $request->input('registered'), $request->integer('carrier_id'), $request->input('guide'));

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/preparing/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Devolver la orden a preparación",
     *     description="Alistando → Preparando; las referencias Alistado vuelven a Preparado y el alistamiento en curso (pendiente o en revisión) se cancela. Sirve para agregarle unidades a la orden antes de alistar. Con el alistamiento aprobado no se devuelve.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function preparing(DispatchOrderPreparingRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->preparing((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/picking/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Pasar la orden a alistar",
     *     description="Preparando → Alistando; las referencias Preparado pasan a Alistado (las pendientes y canceladas no se mueven). Los pasos Alistando → Empacando y Empacando → Facturando ocurren solos al aprobarse el alistamiento y el empaque; las rutas `packing` e `invoicing` son para darlos a mano cuando no ocurrieron.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function picking(DispatchOrderPickingRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->picking((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/packing/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Pasar la orden a empaque a mano",
     *     description="Alistando → Empacando cuando el paso no se dio solo. Sin alistamiento sin cancelar; las referencias Alistado pasan a Empacado con las unidades que tienen.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function packing(DispatchOrderPackingRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->packing((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/invoicing/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Pasar la orden a facturación a mano",
     *     description="Empacando → Facturando cuando el paso no se dio solo. Sin empaque sin cancelar; las referencias Empacado pasan a Facturado.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function invoicing(DispatchOrderInvoicingRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->invoicing((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/dispatch/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Despachar la orden",
     *     description="Facturando → Despachado; exige facturas registradas y verificadas (la guía es opcional). Las referencias Facturado pasan a Despachado y las referencias del pedido de Comprometido a Despachado. No exige que cartera haya autorizado el pedido ni valida la fecha de despacho del pedido.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho despachada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function dispatch(DispatchOrderDispatchRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->dispatch((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/cancel/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Cancelar la orden de despacho",
     *     description="Estado final. Solo se cancelan las referencias que están en el estado que corresponde al de la orden (Preparando: Preparado; Alistando: Alistado; Empacando: Empacado; Facturando: Facturado) y sus referencias del pedido pasan a Cancelado; las Pendiente no se tocan (para no cancelar una referencia, primero se deja Pendiente). El pedido no se cancela y el alistamiento y el empaque quedan como están. No se cancela una orden Despachada ni una con facturas registradas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de despacho cancelada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel(DispatchOrderCancelRequest $request, $id)
    {
        try {
            app(DispatchOrderTransitionService::class)->cancel((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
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
     *     path="/dispatch_orders/details/pending/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Dejar pendiente una referencia de la orden de despacho",
     *     description="«Me equivoqué al comprometer»: la referencia (línea) pasa a Pendiente y la referencia del pedido vuelve de Comprometido a Aprobado para volver a filtrarla. Se puede en cualquier momento hasta que se registren las facturas. Lo ya alistado o empacado de la referencia queda como historial.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function detail_pending(DispatchOrderDetailPendingRequest $request, $id)
    {
        try {
            $line = app(DispatchOrderTransitionService::class)->linePending((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
            ])->findOrFail($line->dispatch_order_id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/details/cancel/{id}",
     *     tags={"DispatchOrders"},
     *     summary="Cancelar una referencia de la orden de despacho",
     *     description="La referencia (línea) pasa a Cancelado y la referencia del pedido pasa a Cancelado. Se puede en cualquier momento hasta que se registren las facturas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Referencia actualizada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function detail_cancel(DispatchOrderDetailCancelRequest $request, $id)
    {
        try {
            $line = app(DispatchOrderTransitionService::class)->lineCancel((int) $id);

            return $this->successResponse(new DispatchOrderResource(DispatchOrder::with([
                'branch' => ['company'],
                'collection',
                'carrier' => ['logo'],
                'created_by' => ['employee' => ['person']],
                'picking_audit',
                'packing_audit',
                'invoicing_audit',
                'invoiced_audit',
                'dispatched_audit',
                'cancelled_audit',
                'details' => ['order_detail' => ['order', 'product', 'warehouse'], 'quantities' => ['size'], 'filtered_audit'],
                'picking_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'details' => ['quantities' => ['size'], 'dispatch_order_detail' => ['order_detail' => ['product']]]],
                'packing_order' => ['created_by' => ['employee' => ['person']], 'approved_audit', 'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]]],
            ])->findOrFail($line->dispatch_order_id)), $this->getMessage('Success'), 200);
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

    /** Relaciones de la orden completa (find y respuestas de los cambios de estado). */
    /**
     * @OA\Get(
     *     path="/dispatch_orders/pdf/{uuid}/{name}",
     *     tags={"DispatchOrders"},
     *     summary="PDF de la orden de despacho",
     *     description="Ruta firmada (la misma que lleva el código QR de la hoja): al escanearlo se imprime la orden de despacho actualizada. Lleva el cliente y lo que se filtró (referencias por marca). Se obtiene de `pdf_url` en la lista de órdenes.",
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Parameter(name="name", in="path", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="PDF generado correctamente"),
     *     @OA\Response(response=403, description="Firma inválida."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function pdf(DispatchOrderPdfRequest $request, $uuid, $name = null)
    {
        try {
            $order = DispatchOrder::with([
                'headquarter' => ['location' => fn ($morph) => $morph->morphWith([City::class => ['department' => ['country']], Department::class => ['country']])],
                'collection',
                'branch' => ['company' => ['customer', 'document_type'], 'phone_country', 'location' => fn ($morph) => $morph->morphWith([City::class => ['department' => ['country']], Department::class => ['country']])],
                'details' => ['quantities' => ['size'], 'order_detail' => ['product' => ['trademark'], 'order' => ['created_by' => ['employee' => ['person']]]]],
            ])->where('uuid', $uuid)->firstOrFail();

            $title = 'Orden de despacho '.$order->consecutive;
            $image = fn (string $path) => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($path)));
            $output = app(ChromePdfService::class)->render(
                view('pdf.DispatchOrder.pdf', [
                    'order' => $order,
                    'logo' => $image('images/logo.png'),
                    'qr' => app(QrCodeService::class)->generate($order->pdfUrl()),
                    'name' => $title,
                ])->render(),
                [
                    'footer' => view('pdf.DispatchOrder.pdf', [
                        'footer' => true,
                        'kanri' => $image('images/logo-kanri-dark.png'),
                        'code' => 'GLD-FR-01',
                        'version' => '01',
                        'address' => collect([$order->headquarter?->address, $order->headquarter?->neighborhood, $order->headquarter?->location?->name, $order->headquarter?->location?->department?->name])->filter()->implode(' · '),
                    ])->render(),
                    'margin_top' => 12,
                    'margin_bottom' => 22,
                    'margin_side' => 20,
                    'landscape' => true,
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
