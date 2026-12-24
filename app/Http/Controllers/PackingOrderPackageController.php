<?php

namespace App\Http\Controllers;

use App\Http\Requests\PackingOrderPackage\PackingOrderPackageAllRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageCloseRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageDeleteRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageDetailDeleteRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageDetailSaveRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageOpenRequest;
use App\Http\Requests\PackingOrderPackage\PackingOrderPackageStoreRequest;
use App\Http\Resources\PackingOrder\PackingOrderPackageCollection;
use App\Http\Resources\PackingOrder\PackingOrderPackageResource;
use App\Models\PackingOrder;
use App\Models\PackingOrderPackage;
use App\Services\PackingOrderService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="PackingOrderPackages",
 *     description="Paquetes (caja, bolsa, saco…) de una orden de empaque: se abren, se llenan por referencia y talla, se cierran con su peso y se eliminan"
 * )
 */
class PackingOrderPackageController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/dispatch_orders/packing_orders/packages/all",
     *     tags={"PackingOrderPackages"},
     *     summary="Listar los paquetes de una orden de empaque",
     *     description="Con su tipo, peso, estado, rótulo «Paquete X de N» y contenido.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="packing_order_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(PackingOrderPackageAllRequest $request)
    {
        try {
            $packages = PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->where('packing_order_id', $request->integer('packing_order_id'))->orderBy('number')->get();

            return $this->successResponse(new PackingOrderPackageCollection($packages), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/packages/store",
     *     tags={"PackingOrderPackages"},
     *     summary="Abrir un paquete nuevo",
     *     description="Se elige el tipo de empaque (catálogo `package_types`). El paquete nace Abierto con el número siguiente; solo puede haber un paquete abierto a la vez en la orden de empaque.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"packing_order_id", "package_type_id"}, @OA\Property(property="packing_order_id", type="integer"), @OA\Property(property="package_type_id", type="integer"))),
     *     @OA\Response(response=201, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(PackingOrderPackageStoreRequest $request)
    {
        try {
            $package = app(PackingOrderService::class)->openPackage(PackingOrder::findOrFail($request->integer('packing_order_id')), $request->integer('package_type_id'));

            return $this->successResponse(new PackingOrderPackageResource(PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->findOrFail($package->id)), $this->getMessage('Success'), 201);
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
     *     path="/dispatch_orders/packing_orders/packages/open/{id}",
     *     tags={"PackingOrderPackages"},
     *     summary="Volver a abrir un paquete cerrado",
     *     description="Mientras el empaque esté Pendiente y no haya otro paquete abierto. El peso se borra y se vuelve a pedir al cerrarlo.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function open(PackingOrderPackageOpenRequest $request, $id)
    {
        try {
            $package = app(PackingOrderService::class)->reopenPackage(PackingOrderPackage::findOrFail($id));

            return $this->successResponse(new PackingOrderPackageResource(PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->findOrFail($package->id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/packages/close/{id}",
     *     tags={"PackingOrderPackages"},
     *     summary="Cerrar el paquete abierto",
     *     description="Pide el peso en kilogramos (obligatorio y mayor que cero). Un paquete vacío no se cierra.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"weight"}, @OA\Property(property="weight", type="number", format="float", example=12.5))),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function close(PackingOrderPackageCloseRequest $request, $id)
    {
        try {
            $package = app(PackingOrderService::class)->closePackage(PackingOrderPackage::findOrFail($id), (float) $request->input('weight'));

            return $this->successResponse(new PackingOrderPackageResource(PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->findOrFail($package->id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/packages/delete/{id}",
     *     tags={"PackingOrderPackages"},
     *     summary="Eliminar un paquete",
     *     description="Elimina el paquete (abierto o cerrado) con todo su contenido, mientras el empaque esté Pendiente y solo por quien lo creó. Los paquetes que quedan se vuelven a numerar de 1 a N. Responde con los paquetes que quedan.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(PackingOrderPackageDeleteRequest $request, $id)
    {
        try {
            $packing = app(PackingOrderService::class)->deletePackage(PackingOrderPackage::findOrFail($id));
            $packages = PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->where('packing_order_id', $packing->id)->orderBy('number')->get();

            return $this->successResponse(new PackingOrderPackageCollection($packages), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/packages/details/save",
     *     tags={"PackingOrderPackages"},
     *     summary="Guardar una referencia en el paquete abierto",
     *     description="Unidades absolutas por talla de la referencia en ese paquete (reemplazan lo que tenía; 0 u omitida la saca). Si la referencia no está en el paquete la agrega. Una referencia puede repartirse en varios paquetes, pero entre todos no se empacan más unidades de las alistadas. Solo con el paquete abierto.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"packing_order_package_id", "dispatch_order_detail_id", "quantities"}, @OA\Property(property="packing_order_package_id", type="integer"), @OA\Property(property="dispatch_order_detail_id", type="integer", description="Referencia (línea) de la orden de despacho en estado Empacado."), @OA\Property(property="quantities", type="array", @OA\Items(@OA\Property(property="size_id", type="integer"), @OA\Property(property="quantity", type="integer", minimum=0))))),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function detail_save(PackingOrderPackageDetailSaveRequest $request)
    {
        try {
            $package = app(PackingOrderService::class)->fill(PackingOrderPackage::findOrFail($request->integer('packing_order_package_id')), $request->integer('dispatch_order_detail_id'), $request->input('quantities'));

            return $this->successResponse(new PackingOrderPackageResource(PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->findOrFail($package->id)), $this->getMessage('Success'), 200);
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
     *     path="/dispatch_orders/packing_orders/packages/details/delete/{id}",
     *     tags={"PackingOrderPackages"},
     *     summary="Sacar una referencia del paquete abierto",
     *     description="`{id}` es el paquete; la referencia (`dispatch_order_detail_id`, en la query) sale con todas sus tallas. Solo con el paquete abierto.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Parameter(name="dispatch_order_detail_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Operación completada correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function detail_delete(PackingOrderPackageDetailDeleteRequest $request, $id)
    {
        try {
            $package = app(PackingOrderService::class)->removeLine(PackingOrderPackage::findOrFail($id), $request->integer('dispatch_order_detail_id'));

            return $this->successResponse(new PackingOrderPackageResource(PackingOrderPackage::with([
                'package_type',
                'details' => ['size', 'dispatch_order_detail' => ['order_detail' => ['product']]],
            ])->findOrFail($package->id)), $this->getMessage('Success'), 200);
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
