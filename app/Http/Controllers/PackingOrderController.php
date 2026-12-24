<?php

namespace App\Http\Controllers;

use App\Http\Requests\PackingOrder\PackingOrderApproveRequest;
use App\Http\Requests\PackingOrder\PackingOrderCancelRequest;
use App\Http\Requests\PackingOrder\PackingOrderFindRequest;
use App\Http\Requests\PackingOrder\PackingOrderPdfRequest;
use App\Http\Requests\PackingOrder\PackingOrderStoreRequest;
use App\Http\Resources\PackingOrder\PackingOrderResource;
use App\Models\City;
use App\Models\Department;
use App\Models\PackingOrder;
use App\Services\ChromePdfService;
use App\Services\QrCodeService;
use App\Services\PackingOrderService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="PackingOrders",
 *     description="Empaque de las órdenes de despacho en paquetes (caja, bolsa, saco…) con su peso y rótulo «paquete X de N»"
 * )
 */
class PackingOrderController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/dispatch_orders/packing_orders/find/{id}",
     *     tags={"PackingOrders"},
     *     summary="Consultar una orden de empaque",
     *     description="Con sus paquetes (tipo, peso, estado, rótulo y contenido) y lo que falta por empacar (`pending`). Mientras está Pendiente solo la ve quien la creó. `created_by` es quien empacó.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Orden de empaque cargada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(PackingOrderFindRequest $request, $id)
    {
        try {
            $packing = PackingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]],
            ])->findOrFail($id);

            return $this->successResponse(new PackingOrderResource($packing), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/store",
     *     tags={"PackingOrders"},
     *     summary="Iniciar el empaque de una orden de despacho",
     *     description="La orden debe estar Empacando y no tener otro empaque vivo (distinto de Cancelado). Se empaca lo alistado (líneas Empacado). Sin revisión.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"dispatch_order_id"}, @OA\Property(property="dispatch_order_id", type="integer"))),
     *     @OA\Response(response=201, description="Orden de empaque creada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(PackingOrderStoreRequest $request)
    {
        try {
            $packing = app(PackingOrderService::class)->store($request->integer('dispatch_order_id'));

            return $this->successResponse(new PackingOrderResource(PackingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]],
            ])->findOrFail($packing->id)), $this->getMessage('Success'), 201);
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
     *     path="/dispatch_orders/packing_orders/approve/{id}",
     *     tags={"PackingOrders"},
     *     summary="Aprobar el empaque",
     *     description="Solo quien lo creó, con todas las referencias en empaque completas en paquetes y todos los paquetes cerrados. El empaque queda Aprobado y la orden de despacho pasa a Facturando (las líneas Empacado a Facturado).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Empaque aprobado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function approve(PackingOrderApproveRequest $request, $id)
    {
        try {
            app(PackingOrderService::class)->approve(PackingOrder::findOrFail($id));

            return $this->successResponse(new PackingOrderResource(PackingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]],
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
     *     path="/dispatch_orders/packing_orders/cancel/{id}",
     *     tags={"PackingOrders"},
     *     summary="Cancelar el empaque",
     *     description="Solo quien lo creó y mientras está Pendiente. Los paquetes quedan como historial y se puede iniciar otro empaque desde cero.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Empaque cancelado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel(PackingOrderCancelRequest $request, $id)
    {
        try {
            app(PackingOrderService::class)->cancel(PackingOrder::findOrFail($id));

            return $this->successResponse(new PackingOrderResource(PackingOrder::with([
                'dispatch_order' => ['branch'],
                'created_by' => ['employee' => ['person']],
                'approved_audit',
                'cancelled_audit',
                'packages' => ['package_type', 'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]]],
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
     * @OA\Get(
     *     path="/dispatch_orders/packing_orders/pdf/{uuid}/{name}",
     *     tags={"PackingOrders"},
     *     summary="PDF de la orden de empaque (el rótulo)",
     *     description="Ruta firmada (la misma que lleva el código QR del rótulo): una hoja por paquete con la guía y la transportadora de la orden de despacho. Al escanearlo se imprime el rótulo actualizado. Se obtiene de `pdf_url` de la orden de empaque.",
     *     @OA\Parameter(name="uuid", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Parameter(name="name", in="path", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="PDF generado correctamente"),
     *     @OA\Response(response=403, description="Firma inválida."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function pdf(PackingOrderPdfRequest $request, $uuid, $name = null)
    {
        try {
            $packing = PackingOrder::with([
                'created_by' => ['employee' => ['person']],
                'packages' => ['package_type', 'details'],
                'dispatch_order' => [
                    'headquarter' => ['enterprise' => ['document_type'], 'location' => fn ($morph) => $morph->morphWith([City::class => ['department' => ['country']], Department::class => ['country']])],
                    'carrier' => ['logo'],
                    'branch' => ['company', 'phone_country', 'location' => fn ($morph) => $morph->morphWith([City::class => ['department']])],
                    'created_by' => ['employee' => ['person']],
                    'invoiced_audit',
                    'dispatched_audit',
                    'picking_order' => ['created_by' => ['employee' => ['person']]],
                ],
            ])->where('uuid', $uuid)->firstOrFail();

            $title = 'Rótulo '.$packing->dispatch_order->consecutive;
            $image = fn (string $path) => 'data:image/png;base64,'.base64_encode(file_get_contents(public_path($path)));
            $output = app(ChromePdfService::class)->render(
                view('pdf.PackingOrder.pdf', [
                    'packing' => $packing,
                    'logo' => $image('images/logo.png'),
                    'qr' => app(QrCodeService::class)->generate($packing->pdfUrl()),
                    'name' => $title,
                ])->render(),
                [
                    'footer' => view('pdf.PackingOrder.pdf', [
                        'footer' => true,
                        'kanri' => $image('images/logo-kanri-dark.png'),
                        'code' => 'GLD-FR-02',
                        'version' => '02',
                        'address' => collect([$packing->dispatch_order->headquarter?->address, $packing->dispatch_order->headquarter?->neighborhood, $packing->dispatch_order->headquarter?->location?->name, $packing->dispatch_order->headquarter?->location?->department?->name])->filter()->implode(' · '),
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
