<?php

namespace App\Http\Controllers;

use App\Http\Requests\Map\MapCustomerRequest;
use App\Http\Requests\Map\MapEmployeeRequest;
use App\Services\MapService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Maps",
 *     description="Mapa de clientes, vendedores y mercaderistas"
 * )
 */
class MapController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/maps/customers",
     *     tags={"Maps"},
     *     summary="Mapa de clientes",
     *     description="Sucursales de los clientes. `map` es un GeoJSON con un punto por sucursal con latitud y longitud; `summary` dice cuántas hay y cuántas quedan sin ubicación; `cities` cuántos clientes y sucursales hay por ciudad; `customers` los clientes que se pueden elegir; `companies` las razones sociales del cliente elegido con sus sucursales; `zones` las zonas con sus subzonas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="zone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="subzone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="customer_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="company_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="branch_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Mapa cargado correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function customers(MapCustomerRequest $request)
    {
        try {
            $map = app(MapService::class)->customers([
                'zone_id' => $request->integer('zone_id') ?: null,
                'subzone_id' => $request->integer('subzone_id') ?: null,
                'customer_id' => $request->integer('customer_id') ?: null,
                'company_id' => $request->integer('company_id') ?: null,
                'branch_id' => $request->integer('branch_id') ?: null,
            ]);

            return $this->successResponse($map, $this->getMessage('Success'), 200);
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
     *     path="/maps/sellers",
     *     tags={"Maps"},
     *     summary="Mapa de vendedores",
     *     description="Visitas y recorrido de los vendedores (empleados con zonas) entre dos fechas, máximo 31 días. `map` es un GeoJSON con un punto por visita (donde se inició o, si no se ha iniciado, en la sucursal que se va a visitar; `minutes` es lo que duró y `unscheduled` si se hizo sin programar) y una línea por persona y día con su recorrido. `employees` resume a cada persona con actividad, `options` son las personas que se pueden elegir y `zones` las zonas con sus subzonas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="zone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="subzone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="employee_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="from", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Response(response=200, description="Mapa cargado correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function sellers(MapEmployeeRequest $request)
    {
        return $this->employees($request, false);
    }

    /**
     * @OA\Get(
     *     path="/maps/merchandisers",
     *     tags={"Maps"},
     *     summary="Mapa de mercaderistas",
     *     description="Lo mismo que `/maps/sellers`, para las mercaderistas (empleados con sucursales de clientes asignadas). La zona y la subzona son las de sus sucursales.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="zone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="subzone_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="employee_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="from", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Response(response=200, description="Mapa cargado correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function merchandisers(MapEmployeeRequest $request)
    {
        return $this->employees($request, true);
    }

    private function employees(MapEmployeeRequest $request, bool $merchandisers)
    {
        try {
            $map = app(MapService::class)->employees($merchandisers, [
                'zone_id' => $request->integer('zone_id') ?: null,
                'subzone_id' => $request->integer('subzone_id') ?: null,
                'employee_id' => $request->integer('employee_id') ?: null,
                'from' => $request->input('from'),
                'to' => $request->input('to'),
            ]);

            return $this->successResponse($map, $this->getMessage('Success'), 200);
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
