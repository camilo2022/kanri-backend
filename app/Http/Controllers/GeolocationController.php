<?php

namespace App\Http\Controllers;

use App\Http\Requests\Geolocation\GeolocationAllRequest;
use App\Http\Requests\Geolocation\GeolocationStoreRequest;
use App\Http\Resources\Geolocation\GeolocationCollection;
use App\Http\Resources\Geolocation\GeolocationResource;
use App\Models\Geolocation;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\Auth;

class GeolocationController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/geolocations/all",
     *     tags={"Geolocations"},
     *     summary="Listar los puntos GPS de un empleado",
     *     description="Los puntos de un empleado entre dos fechas (`from` y `to`, Y-m-d), del más viejo al más nuevo. Con `type` solo los de ese tipo.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="employee_id", in="query", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="type", in="query", required=false, @OA\Schema(type="string", enum={"Entrada", "Salida", "Seguimiento"})),
     *     @OA\Parameter(name="from", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="to", in="query", required=true, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(response=200, description="Lista cargada correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(GeolocationAllRequest $request)
    {
        try {
            $geolocations = Geolocation::where('employee_id', $request->integer('employee_id'))
                ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
                ->whereBetween('recorded_at', [$request->input('from').' 00:00:00', $request->input('to').' 23:59:59'])
                ->orderBy('recorded_at');

            $geolocations = $geolocations->paginate($request->integer('per_page', 500));

            return $this->successResponse(new GeolocationCollection($geolocations), $this->getMessage('Success'), 200);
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
     *     path="/geolocations/store",
     *     tags={"Geolocations"},
     *     summary="Guardar los puntos GPS del empleado",
     *     description="Recibe hasta 500 puntos de una vez (el celular los junta sin señal y los envía después). Son del empleado del usuario. `recorded_at` es la hora en que el dispositivo tomó el punto.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"points"},
     *             @OA\Property(property="points", type="array", maxItems=500, @OA\Items(
     *                 required={"type", "latitude", "longitude", "recorded_at"},
     *                 @OA\Property(property="type", type="string", enum={"Entrada", "Salida", "Seguimiento"}),
     *                 @OA\Property(property="latitude", type="number", format="double"),
     *                 @OA\Property(property="longitude", type="number", format="double"),
     *                 @OA\Property(property="accuracy", type="integer", nullable=true, description="Metros."),
     *                 @OA\Property(property="recorded_at", type="string", example="2026-12-21 08:00:00")
     *             ))
     *         )
     *     ),
     *     @OA\Response(response=201, description="Puntos guardados correctamente, tal como quedaron"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(GeolocationStoreRequest $request)
    {
        try {
            $geolocations = collect();

            foreach ($request->input('points') as $point) {
                $geolocation = new Geolocation;
                $geolocation->employee_id = Auth::user()->employee_id;
                $geolocation->type = $point['type'];
                $geolocation->latitude = $point['latitude'];
                $geolocation->longitude = $point['longitude'];
                $geolocation->accuracy = $point['accuracy'] ?? null;
                $geolocation->recorded_at = $point['recorded_at'];
                $geolocation->save();

                $geolocations->push($geolocation);
            }

            $geolocations = Geolocation::with(['employee'])->whereIn('id', $geolocations->pluck('id'))->get();

            return $this->successResponse(GeolocationResource::collection($geolocations), $this->getMessage('Success'), 201);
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
