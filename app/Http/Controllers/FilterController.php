<?php

namespace App\Http\Controllers;

use App\Http\Requests\Filter\FilterInventoryRequest;
use App\Http\Requests\Filter\FilterOrdersRequest;
use App\Http\Requests\Filter\FilterReferencesRequest;
use App\Http\Requests\Filter\FilterStoreRequest;
use App\Http\Resources\DispatchOrder\DispatchOrderResource;
use App\Http\Resources\Filter\FilterInventoryResource;
use App\Http\Resources\Filter\FilterOrderCollection;
use App\Http\Resources\Filter\FilterReferenceCollection;
use App\Models\DispatchOrder;
use App\Models\Headquarter;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\DispatchOrderService;
use App\Services\FilterService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

class FilterController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/filter/references",
     *     tags={"Filter"},
     *     summary="Listar las referencias por filtrar",
     *     description="Referencias con pedidos aprobados (por el vendedor y por cartera; los autorizados no se filtran) de la sede, que salen de las bodegas indicadas, de la que más unidades tiene pedidas a la que menos. Cada una trae su posición en la lista. Con `product_id` también devuelve en qué posición está esa referencia, si es la primera o la última y cuáles son la anterior y la siguiente. La sede debe estar asignada al empleado del usuario.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="warehouse_ids[]", in="query", required=true, description="Bodegas de la sede que se filtran.", @OA\Schema(type="array", @OA\Items(type="integer"))),
     *     @OA\Parameter(name="product_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Referencias cargadas correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function references(FilterReferencesRequest $request)
    {
        try {
            $references = app(FilterService::class)->references($request->integer('headquarter_id'), $request->input('warehouse_ids'));

            return $this->successResponse(
                new FilterReferenceCollection($references, $request->integer('product_id') ?: null),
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
     *     path="/filter/inventory",
     *     tags={"Filter"},
     *     summary="Inventario de una referencia en las bodegas que se filtran",
     *     description="Por bodega y talla: el inventario de cada sistema con el que se sincroniza (Siesa o Visual TNS, o el propio de Kanri si no se sincroniza), lo comprometido en las órdenes de despacho (líneas preparadas, alistadas, empacadas o facturadas, porque la orden puede despachar distinto a lo pedido) y lo disponible. Si un sistema no tiene información o no responde, lo dice en `status` y `message`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="product_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="warehouse_ids[]", in="query", required=true, @OA\Schema(type="array", @OA\Items(type="integer"))),
     *     @OA\Response(response=200, description="Inventario consultado correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function inventory(FilterInventoryRequest $request)
    {
        try {
            $product = Product::with(['trademark' => ['sizes']])->findOrFail($request->integer('product_id'));
            $service = app(FilterService::class);
            $headquarter = Headquarter::findOrFail($request->integer('headquarter_id'));

            $warehouses = Warehouse::whereIn('id', $request->input('warehouse_ids'))->get()
                ->map(fn (Warehouse $warehouse) => $service->inventory($product, $warehouse, $headquarter));

            return $this->successResponse(
                new FilterInventoryResource([
                    'product' => $product,
                    'sizes' => $product->trademark?->sizes->sortBy('id') ?? collect(),
                    'warehouses' => $warehouses,
                ]),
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
     *     path="/filter/orders",
     *     tags={"Filter"},
     *     summary="Pedidos aprobados de una referencia",
     *     description="Las referencias de pedidos aprobados de la referencia que salen de las bodegas indicadas, con sus unidades por talla: primero las de despacho inmediato y luego por fecha del pedido.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="headquarter_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="product_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="warehouse_ids[]", in="query", required=true, @OA\Schema(type="array", @OA\Items(type="integer"))),
     *     @OA\Response(response=200, description="Pedidos cargados correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function orders(FilterOrdersRequest $request)
    {
        try {
            $details = app(FilterService::class)->details($request->integer('headquarter_id'), $request->input('warehouse_ids'))
                ->where('product_id', $request->integer('product_id'))
                ->with(['order' => ['branch' => ['company']], 'quantities'])
                ->get()
                ->sortBy([
                    fn ($a, $b) => ($a->order->dispatch_type === Order::IMMEDIATE ? 0 : 1) <=> ($b->order->dispatch_type === Order::IMMEDIATE ? 0 : 1),
                    fn ($a, $b) => $a->order->created_at <=> $b->order->created_at,
                    fn ($a, $b) => $a->id <=> $b->id,
                ]);

            return $this->successResponse(new FilterOrderCollection($details), $this->getMessage('Success'), 200);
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
     *     path="/filter/store",
     *     tags={"Filter"},
     *     summary="Filtrar referencias de pedidos",
     *     description="Cada referencia de pedido aprobada pasa a «Comprometido» con las unidades que se van a despachar (pueden ser distintas a las pedidas) y entra a la orden de despacho «Preparando» de la sucursal del pedido; si no hay, se crea. Se valida que alcancen las unidades de cada talla en cada bodega y que la curva que quede sea vendible.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"headquarter_id", "product_id", "details"},
     *             @OA\Property(property="headquarter_id", type="integer"),
     *             @OA\Property(property="product_id", type="integer"),
     *             @OA\Property(property="details", type="array", @OA\Items(
     *                 required={"order_detail_id", "quantities"},
     *                 @OA\Property(property="order_detail_id", type="integer"),
     *                 @OA\Property(property="quantities", type="array", @OA\Items(
     *                     @OA\Property(property="size_id", type="integer"),
     *                     @OA\Property(property="quantity", type="integer", minimum=1)
     *                 ))
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=201, description="Referencias filtradas correctamente: las órdenes de despacho donde quedaron"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(FilterStoreRequest $request)
    {
        try {
            $orders = app(DispatchOrderService::class)->filter($request->integer('headquarter_id'), $request->input('details'));

            $orders = DispatchOrder::with([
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
            ])->whereIn('id', $orders->pluck('id'))->get();

            return $this->successResponse(DispatchOrderResource::collection($orders), $this->getMessage('Success'), 201);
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
