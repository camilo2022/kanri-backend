<?php

namespace App\Http\Controllers;

use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailAllRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailDeleteRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailFinishRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailMinusRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailMovementRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailOptionsRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailPlusRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailReferenceRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailReprocessAllRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailReprocessDeleteRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailReprocessRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailScheduleRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailStartRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailStopEndRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailStopRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailStoreRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailTechnicalSheetRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailUpdateRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailWorkstationMineRequest;
use App\Http\Requests\Productivity\ProductivityDetail\ProductivityDetailWorkstationRequest;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailCollection;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailFinishResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailMovementResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailOptionsResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailReferenceResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailReprocessResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailScheduledResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailWorkstationMineResource;
use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailWorkstationResource;
use App\Models\Employee;
use App\Models\Movement;
use App\Models\Operation;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Stop;
use App\Models\Subprocess;
use App\Services\ProductivityDetailService;
use App\Services\RollRedistributionService;
use App\Services\StandardRuleService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * @OA\Tag(
 *     name="Productivities › Details",
 *     description="Endpoints para gestionar los registros de trabajo de los turnos"
 * )
 * @OA\Tag(
 *     name="Productivities › Details › Workstation",
 *     description="Endpoints para gestionar el trabajo en la estación de cada puesto"
 * )
 *
 * @OA\Schema(
 *     schema="ProductivityDetailInProgress",
 *     type="object",
 *     description="Registro de trabajo en curso de un puesto (productivity_details): tiempos, empleados, paradas, la orden que se trabaja (con su referencia y regla) y, si el puesto crea ingresos, sus destinos con la curva actual.",
 *
 *     @OA\Property(property="id", type="integer", example=12, description="Registro de trabajo"),
 *     @OA\Property(property="start", type="string", example="2026-10-24 07:00:00", description="Inicio oficial: la hora programada; sin programación, la hora de inicio del turno o el fin del registro anterior del puesto. La hora real del escaneo queda en settings.scanned_at"),
 *     @OA\Property(property="scanned_at", type="string", example="2026-10-24 07:12:40", description="Hora real en que se inició"),
 *     @OA\Property(property="shift_end", type="string", example="2026-10-24 17:00:00", description="Fin del turno: si se finaliza después, el fin oficial es este"),
 *     @OA\Property(property="employees", type="array", @OA\Items(
 *         @OA\Property(property="id", type="integer", example=15),
 *         @OA\Property(property="name", type="string", example="ANA PÉREZ")
 *     )),
 *     @OA\Property(property="stops", type="array", description="Paradas registradas (productivity_detail_models)", @OA\Items(
 *         @OA\Property(property="id", type="integer", example=40),
 *         @OA\Property(property="stop_id", type="integer", example=480),
 *         @OA\Property(property="name", type="string", example="PARO MECANICO", description="Nombre de la parada del catálogo relacionada (no se guarda en settings)"),
 *         @OA\Property(property="type", type="string", enum={"programmed", "unprogrammed"}, example="unprogrammed", description="Según el tipo de la parada relacionada (`has_defined_time_range`); no se guarda en settings"),
 *         @OA\Property(property="start", type="string", example="2026-10-24 08:05:00"),
 *         @OA\Property(property="end", type="string", nullable=true, example=null, description="La programada trae su fin (inicio + duración del catálogo); la no programada abierta, null")
 *     )),
 *     @OA\Property(property="open_stop", type="object", nullable=true, description="Parada en curso: no programada sin fin o programada que aún no termina"),
 *     @OA\Property(property="creates_ingress", type="boolean", example=false, description="Al finalizar pide unidades y crea los ingresos (último puesto de la cadena del primer proceso)"),
 *     @OA\Property(property="measurement", type="string", enum={"lots", "units"}, example="units"),
 *     @OA\Property(property="produced", type="integer", example=35, description="Unidades que lleva este registro con el +1"),
 *     @OA\Property(property="counters", type="object", nullable=true, description="Solo por unidades: contadores del lote en el proceso",
 *         @OA\Property(property="details", type="array", @OA\Items(
 *             @OA\Property(property="movement_detail_id", type="integer", example=200),
 *             @OA\Property(property="destination", type="string", example="NACIONAL"),
 *             @OA\Property(property="received", type="integer", example=700),
 *             @OA\Property(property="produced", type="integer", example=520)
 *         )),
 *         @OA\Property(property="received", type="integer", example=1100),
 *         @OA\Property(property="produced", type="integer", example=520),
 *         @OA\Property(property="current", type="integer", nullable=true, example=200, description="Detalle que se está llenando; null si el lote está completo")
 *     ),
 *     @OA\Property(property="destinations", type="array", @OA\Items(
 *         @OA\Property(property="production_order_detail_id", type="integer", example=365),
 *         @OA\Property(property="destination", type="string", example="NACIONAL"),
 *         @OA\Property(property="reference", type="string", example="BO125478", description="Referencia (código del producto) de ese destino"),
 *         @OA\Property(property="sizes", type="array", @OA\Items(
 *             @OA\Property(property="size_id", type="integer", example=374),
 *             @OA\Property(property="name", type="string", example="04"),
 *             @OA\Property(property="quantity", type="integer", example=20)
 *         ))
 *     )),
 *     @OA\Property(property="preview", type="object", nullable=true, description="Resumen si se finalizara en este momento (con el fin oficial): start, end, people, duration_minutes, stop_minutes, available_minutes, dead_minutes, worked_minutes, standard_minutes, efficiency y stops (cada una con name, type, start, end y minutes, recortadas al trabajo)"),
 *     @OA\Property(property="production_order", type="object"),
 *     @OA\Property(property="reference", type="object"),
 *     @OA\Property(property="rule", type="object")
 * )
 *
 * @OA\Schema(
 *     schema="ProductivityDetailReprocessResponse",
 *     type="object",
 *     description="Reprocesos de un registro de trabajo y los pasos del lote a los que se pueden devolver unidades.",
 *
 *     @OA\Property(property="data", type="object",
 *         @OA\Property(property="productivity_detail", type="object",
 *             @OA\Property(property="id", type="integer", example=12, description="Registro de trabajo"),
 *             @OA\Property(property="model", type="object", description="Puesto crudo (proceso, subproceso u operación) donde se trabaja"),
 *             @OA\Property(property="production_order", type="object", description="Orden de producción (lote) cruda que se trabaja"),
 *             @OA\Property(property="reprocesses", type="array", description="Reprocesos registrados (settings.reprocesses). Su posición en la lista es el `index` para anularlos", @OA\Items(
 *                 @OA\Property(property="units", type="integer", example=30, description="Unidades devueltas"),
 *                 @OA\Property(property="steps", type="array", description="Claves de los pasos que se vuelven a hacer (`key` de `steps`)", @OA\Items(type="string", example="App\Models\Operation:42")),
 *                 @OA\Property(property="note", type="string", nullable=true, example="MANCHAS EN EL FRENTE", description="Motivo"),
 *                 @OA\Property(property="user_id", type="integer", nullable=true, example=3, description="Usuario que lo registró"),
 *                 @OA\Property(property="at", type="string", example="2026-10-24 10:15:00", description="Fecha y hora del registro")
 *             ))
 *         ),
 *         @OA\Property(property="steps", type="array", description="Pasos que el lote lleva en el proceso, con lo que llevan hecho", @OA\Items(
 *             @OA\Property(property="key", type="string", example="App\Models\Operation:42", description="Modelo y id del paso; es lo que se envía en `steps`"),
 *             @OA\Property(property="model_type", type="string", example="App\Models\Operation"),
 *             @OA\Property(property="model_id", type="integer", example=42),
 *             @OA\Property(property="name", type="string", example="RESINA"),
 *             @OA\Property(property="produced", type="integer", example=120, description="Unidades hechas en el paso")
 *         ))
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 */
class ProductivityDetailController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/productivity/details/all/{productivity_id}",
     *     tags={"Productivities › Details"},
     *     summary="Registros de trabajo de un turno",
     *     description="Registros del turno ordenados por hora de inicio (ojito de la tabla de turnos). Los finalizados traen referencia, lote, puesto, regla, empleados, inicio oficial, hora de escaneo, fin, personas, minutos (duración, paradas, trabajado y estándar), eficiencia, paradas, unidades (ingresos que creó en Corte o lo que sumó con el +1 en procesos por unidades) y, si creó ingresos, sus destinos con las cantidades por talla y el estado del ingreso. Los que están en curso traen status «En curso», su inicio y sus paradas. Los puestos que no crean ingresos ni cuentan unidades traen status «Terminado» y `units` null. Solo con los procesos que la persona tiene asignados: si el proceso del turno no es de uno de ellos, responde 422 en `productivity_id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="productivity_id", in="path", required=true, description="Turno", @OA\Schema(type="integer", example=1)),
     *
     *     @OA\Response(response=200, description="Registros del turno", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="productivity_details", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
     *         ),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(ProductivityDetailAllRequest $request, $productivity_id)
    {
        try {
            $details = ProductivityDetail::with(['productivity', 'model', 'rule', 'stops', 'produced_quantities', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet' => ['product', 'garment_type'], 'production_order_details_product' => ['model']], 'movement_details' => ['movement' => ['production_order_detail' => ['model']], 'movement_detail_quantities' => ['size']]])
                ->where('productivity_id', $productivity_id)
                // El id desempata los que inician a la misma hora o no han iniciado: al paginar ninguno se repite ni se pierde
                ->orderBy('start')
                ->orderBy('id');

            $details = $details->paginate($request->integer('per_page', max($details->count(), 1)));
            $details->getCollection()->loadMorph('model', [Operation::class => ['subprocess']]);

            return $this->successResponse(
                new ProductivityDetailCollection($details),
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
     *     path="/productivity/details/technical_sheet/{technical_sheet_id}",
     *     tags={"Productivities › Details"},
     *     summary="Productividad de una referencia",
     *     description="Registros de trabajo iniciados de todos los lotes de la ficha técnica, de todos los turnos y procesos, crudos como en el listado del turno (con el turno y su proceso). La pantalla arma la línea por lote y proceso y calcula tiempos y eficiencia.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="technical_sheet_id", in="path", required=true, @OA\Schema(type="integer", example=12)),
     *
     *     @OA\Response(response=200, description="Registros de trabajo de la referencia", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_details", type="array", @OA\Items(type="object"))),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function technical_sheet(ProductivityDetailTechnicalSheetRequest $request, $technical_sheet_id)
    {
        try {
            $details = ProductivityDetail::with(['productivity' => ['model'], 'model', 'rule', 'stops', 'produced_quantities', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet' => ['product', 'garment_type'], 'production_order_details_product' => ['model']], 'movement_details' => ['movement' => ['production_order_detail' => ['model']], 'movement_detail_quantities' => ['size']]])
                ->whereNotNull('settings->scanned_at')
                ->whereHas('production_order', fn ($production_order) => $production_order->where('technical_sheet_id', $technical_sheet_id))
                ->orderBy('start');

            $details = $details->paginate($request->integer('per_page', max($details->count(), 1)));
            $details->getCollection()->loadMorph('model', [Operation::class => ['subprocess']]);

            return $this->successResponse(
                new ProductivityDetailCollection($details),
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
     *     path="/productivity/details/movement/{movement_id}",
     *     tags={"Productivities › Details"},
     *     summary="Productividad de un movimiento",
     *     description="Registros de trabajo iniciados del lote en los puestos del proceso del movimiento (todos los turnos), con las unidades que le tocaron a ese destino: por unidades, los +1 contados contra sus ingresos aprobados (y other_units, lo del mismo registro en otros destinos); en Corte, los ingresos que creó el registro para el destino; si no, null. Trae lo recibido por el destino (ingresos aprobados). Solo con los procesos que la persona tiene asignados: si el proceso del movimiento no es de uno de ellos, responde 422 en `movement_id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="movement_id", in="path", required=true, @OA\Schema(type="integer", example=12)),
     *
     *     @OA\Response(response=200, description="Productividad", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="measurement", type="string", example="units", nullable=true),
     *             @OA\Property(property="received", type="integer", example=400),
     *             @OA\Property(property="steps", type="array", description="Pasos que la ficha le exige al lote en el proceso. Las unidades se suman dentro de un paso y no entre pasos. Cada registro trae su paso en `step`.", @OA\Items(type="object",
     *                 @OA\Property(property="model_type", type="string", example="App\\Models\\Operation"),
     *                 @OA\Property(property="model_id", type="integer", example=31),
     *                 @OA\Property(property="name", type="string", example="PARCHE")
     *             )),
     *             @OA\Property(property="productivity_details", type="array", @OA\Items(type="object"))
     *         ),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function movement(ProductivityDetailMovementRequest $request, $movement_id)
    {
        try {
            $movement = Movement::with(['model', 'production_order_detail' => ['production_order'], 'movement_details_input' => ['movement_detail_quantities']])->find($movement_id);
            $workstations = app(ProductivityDetailService::class)->workstations($movement->model);

            logger()->debug($workstations);

            $productivity_details = ProductivityDetail::with(['model', 'rule', 'stops', 'produced_quantities', 'productivity', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet'], 'movement_details' => ['movement_detail_quantities']])
                ->where('production_order_id', $movement->production_order_detail->production_order_id)
                ->whereNotNull('settings->scanned_at')
                ->where(fn ($query) => $workstations->each(fn ($workstation) => $query->orWhere(fn ($same) => $same
                    ->where('model_type', $workstation['model_type'])
                    ->where('model_id', $workstation['model_id']))))
                ->orderBy('start')
                ->get()
                ->loadMorph('model', [Operation::class => ['subprocess']]);

            return $this->successResponse(
                new ProductivityDetailMovementResource([
                    'movement' => $movement,
                    'productivity_details' => $productivity_details,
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
     *     path="/productivity/details/workstation/mine",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Puestos de trabajo del empleado que inició sesión",
     *     description="Lo llama la pantalla de Productividad al entrar el empleado, para llevarlo a su puesto sin escanear el QR. Toma el empleado del usuario autenticado (si el usuario no tiene empleado, devuelve la lista vacía) y responde, en este orden de prioridad: 1) sus trabajos en curso (ya iniciados); 2) si no hay, lo programado para ahora en el turno de hoy (o, si no hay nada para ahora, lo atrasado sin iniciar o lo próximo del día), con la hora programada en `start`; 3) si no tiene nada programado, su puesto fijo (`workstation_id` del empleado), expandido a sus operaciones o subprocesos. Puede traer más de un puesto si el mismo grupo tiene dos puestos a la misma hora. El `token` de cada puesto sirve para llamar a `workstation/{token}`. No tiene parámetros.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(response=200, description="Puestos del empleado", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="workstations", type="array", @OA\Items(
     *                 @OA\Property(property="token", type="string", format="uuid", example="9b2f6c1e-4a7d-4c3b-8e5f-2d1a0b9c8e7f", description="Identificador (uuid) del puesto, el mismo de su QR"),
     *                 @OA\Property(property="name", type="string", example="PRETINADO"),
     *                 @OA\Property(property="path", type="string", example="CONFECCION › ENSAMBLE", description="Proceso y subproceso del puesto separados por ›; vacío si el puesto es un proceso"),
     *                 @OA\Property(property="start", type="string", nullable=true, example="7:00 AM", description="Hora programada del trabajo (formato g:i A, hora del servidor); null cuando el puesto sale del puesto fijo del empleado")
     *             )),
     *             @OA\Property(property="own", type="array", description="Puesto fijo del empleado (el asociado a su registro), esté o no trabajando ahora. Mismos campos de `workstations`, con `start` en null.", @OA\Items(type="object")),
     *             @OA\Property(property="running", type="array", description="Trabajos en curso en los que está el empleado, en su puesto o prestado en otro. Mismos campos de `workstations` (`start` = hora en que inició el trabajo) más `productivity_detail_id` y `production_order` (`id`, `cut`, `technical_sheet.product.code`).", @OA\Items(type="object"))
     *         ),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function workstation_mine(ProductivityDetailWorkstationMineRequest $request)
    {
        try {
            $employee = $request->user()->employee;

            return $this->successResponse(
                new ProductivityDetailWorkstationMineResource([
                    'workstations' => $employee ? app(ProductivityDetailService::class)->employeeWorkstations($employee) : collect(),
                    'own' => $employee ? app(ProductivityDetailService::class)->ownWorkstations($employee) : collect(),
                    'running' => $employee ? app(ProductivityDetailService::class)->runningWorks($employee) : collect(),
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
     *     path="/productivity/details/workstation/{token}",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Resolver el QR de un puesto de trabajo",
     *     description="Lo llama la pantalla de Productividad al escanear el QR del puesto. Devuelve el puesto crudo (proceso, subproceso u operación, siempre el nivel más bajo) con sus padres y los turnos de su proceso (de hoy en adelante y el del registro en curso), y el registro en curso del puesto si lo tiene. En references van los lotes que se pueden trabajar en el puesto, para elegirlos sin escanear: primero los programados y sin iniciar en el turno abierto (con start, su hora) y luego los demás (start null). La pantalla decide con qué turno se trabaja. Responde 422 si el código no existe o si el puesto no es del nivel más bajo.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="token",
     *         in="path",
     *         description="Identificador (uuid) del puesto de trabajo que lleva su QR",
     *         required=true,
     *
     *         @OA\Schema(type="string", format="uuid", example="9b2f6c1e-4a7d-4c3b-8e5f-2d1a0b9c8e7f")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Puesto de trabajo",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="workstation", type="object", description="Puesto crudo con subprocess.process.productivities (operación), process.productivities (subproceso) o productivities (proceso)"),
     *                 @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress", nullable=true)
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function workstation(ProductivityDetailWorkstationRequest $request, $token)
    {
        try {
            $workstation = null;

            foreach ([Operation::class, Subprocess::class, Process::class] as $model) {
                $workstation ??= $model::where('settings->uuid', $token)->first();
            }

            $service = app(ProductivityDetailService::class);
            $process = $service->processOfWorkstation($workstation);
            $groups = $process && $service->programmable($process, $workstation);
            $productivity_details = $groups ? $service->inProgressRows($workstation) : collect();
            $productivity_detail = $groups && ! $request->integer('productivity_detail_id')
                ? null
                : $service->inProgress($workstation, $request->integer('productivity_detail_id'));
            $productivity_ids = $productivity_details->pluck('productivity_id')->push($productivity_detail?->productivity_id)->filter();

            $shifts = fn ($query) => $query
                ->where(fn ($dates) => $dates->whereDate('date', '>=', today())
                    ->orWhereIn('id', $productivity_ids))
                ->orderBy('date')
                ->orderBy('start_time');

            $workstation->load(match (true) {
                $workstation instanceof Operation => ['subprocess' => ['process' => ['productivities' => $shifts]]],
                $workstation instanceof Subprocess => ['process' => ['productivities' => $shifts]],
                default => ['productivities' => $shifts],
            });

            return $this->successResponse(
                new ProductivityDetailWorkstationResource([
                    'workstation' => $workstation,
                    'productivity_detail' => $productivity_detail,
                    'productivity_details' => $productivity_details,
                    'references' => $request->boolean('references', true) ? $service->workstationReferences($workstation) : collect(),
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
     *     path="/productivity/details/workstation/{token}/reference/{uuid}",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Resolver la ficha técnica escaneada en un puesto de trabajo",
     *     description="Recibe el uuid del QR del puesto y el uuid de la orden de producción (sacado del QR de la ficha técnica impresa). Valida el puesto y el turno abierto como el endpoint del puesto, y devuelve la orden (código y lote), la referencia y la regla estándar que aplica: la del proceso del puesto, que coincide con su subproceso u operación si los tiene y con todos sus maestros, y que suma más puntos según los pesos configurados. Si ninguna aplica, `rule` es null.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid", example="9b2f6c1e-4a7d-4c3b-8e5f-2d1a0b9c8e7f")),
     *     @OA\Parameter(name="uuid", in="path", required=true, description="uuid de la orden de producción escaneada", @OA\Schema(type="string", format="uuid", example="3f1c2b4a-8d7e-4f6a-9b0c-1d2e3f4a5b6c")),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Referencia y regla estándar",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="production_order", type="object",
     *                     @OA\Property(property="id", type="integer", example=123),
     *                     @OA\Property(property="code", type="string", example="00123"),
     *                     @OA\Property(property="lot", type="string", example="A")
     *                 ),
     *                 @OA\Property(property="reference", type="object",
     *                     @OA\Property(property="code", type="string", example="4521"),
     *                     @OA\Property(property="trademark", type="string", example="BLESS ORIGINAL"),
     *                     @OA\Property(property="group", type="string", example="DAMA"),
     *                     @OA\Property(property="category", type="string", example="CLASICO"),
     *                     @OA\Property(property="subcategory", type="string", example="JEAN SKINNY"),
     *                     @OA\Property(property="subgroup", type="string", example="TIRO ALTO"),
     *                     @OA\Property(property="collection", type="string", example="C52026 - COLOMBIA MODA")
     *                 ),
     *                 @OA\Property(property="rule", type="object", nullable=true,
     *                     @OA\Property(property="id", type="integer", example=487),
     *                     @OA\Property(property="name", type="string", example="CORTE · MA BLESS ORIGINAL · GR DAMA"),
     *                     @OA\Property(property="time", type="number", example=60),
     *                     @OA\Property(property="time_unit", type="string", example="seg"),
     *                     @OA\Property(property="people", type="integer", example=4),
     *                     @OA\Property(property="points", type="integer", example=31)
     *                 ),
     *                 @OA\Property(property="employees", type="array", description="Empleados que se pueden elegir: asignados al puesto, activos y sin otro registro en curso", @OA\Items(
     *                     @OA\Property(property="id", type="integer", example=15),
     *                     @OA\Property(property="name", type="string", example="ANA PÉREZ")
     *                 )),
     *                 @OA\Property(property="creates_ingress", type="boolean", example=true),
     *                 @OA\Property(property="sequence", type="object", description="Cadena en secuencia: el lote debe haber terminado en los puestos anteriores (vacío si el puesto es el primero o su padre va en paralelo)",
     *                     @OA\Property(property="ready", type="boolean", example=true),
     *                     @OA\Property(property="message", type="string", nullable=true, example="El lote BO001-A aún se está trabajando en EXTENDIDO."),
     *                     @OA\Property(property="previous", type="array", @OA\Items(
     *                         @OA\Property(property="name", type="string", example="EXTENDIDO"),
     *                         @OA\Property(property="status", type="string", enum={"finished", "in_progress", "missing"}, example="finished"),
     *                         @OA\Property(property="end", type="string", nullable=true, example="2026-10-26 07:40:00")
     *                     )),
     *                     @OA\Property(property="previous_end", type="string", nullable=true, example="2026-10-26 07:40:00")
     *                 ),
     *                 @OA\Property(property="registered", type="object", nullable=true, description="Proceso por lotes: el lote ya se trabajó en este puesto (no se puede volver a iniciar). end null si sigue en curso",
     *                     @OA\Property(property="start", type="string", example="2026-10-27 09:00:00"),
     *                     @OA\Property(property="end", type="string", nullable=true, example="2026-10-27 10:00:00")
     *                 ),
     *                 @OA\Property(property="start", type="string", nullable=true, example="2026-10-26 07:40:00", description="Hora oficial a la que iniciaría el trabajo si se inicia ahora")
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function reference(ProductivityDetailReferenceRequest $request, $token, $uuid)
    {
        try {
            $context = app(ProductivityDetailService::class)->workstationContext($token);

            return $this->successResponse(
                new ProductivityDetailReferenceResource([
                    'production_order' => ProductionOrder::where('uuid', $uuid)->firstOrFail(),
                    'workstation' => $context['workstation'],
                    'process' => $context['process'],
                    'shift' => $context['shift'],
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
     * @OA\Post(
     *     path="/productivity/details/workstation/{token}/start",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Iniciar trabajo en un puesto",
     *     description="Retoma el registro programado del lote en el puesto dentro del turno (422 si no está programado o si aún no llega su hora: no se empieza antes de la hora programada, salvo en la cadena de Corte, donde se puede adelantar la siguiente del orden programado del puesto si el lote ya pasó por el puesto anterior; adelantada, su inicio oficial es apenas quedó libre el puesto y el lote soltó el puesto anterior) y le pone los empleados que vinieron; solo los puestos que no se programan crean el registro al escanear. En los procesos en paralelo el inicio oficial es la hora real del escaneo; si no, es lo más tardío entre la hora programada, la hora de inicio del turno, el fin del registro anterior del puesto en el turno y, en una cadena en secuencia, el fin del lote en el puesto anterior; la hora real queda en settings.scanned_at. En una cadena en secuencia el lote debe haber terminado en los puestos anteriores. Responde 422 si el puesto ya tiene un trabajo en curso, si el turno ya terminó, si el primer proceso trabaja sus hijos en paralelo, si no hay regla estándar que aplique, si el puesto crea ingresos y la orden no tiene curva por destino, si el lote ya se trabajó en el puesto o si la regla no tiene capacidad para las personas del puesto (por lotes, una capacidad con ese número exacto; por unidades, la de 1 persona multiplicada).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"production_order", "employees"},
     *
     *         @OA\Property(property="production_order", type="string", format="uuid", description="uuid de la orden de producción escaneada"),
     *         @OA\Property(property="employees", type="array", description="Empleados que trabajan; si está programado, el grupo programado (la capacidad de la regla sale de cuántos son)", @OA\Items(type="integer", example=15)),
     *         @OA\Property(property="replaces", type="object", description="Reemplazos de programados ocupados en otro trabajo en curso, uno por uno: { id del que entra: id del programado }. Queda en el settings del empleado como replaces", example={"31": 29})
     *     )),
     *
     *     @OA\Response(response=201, description="Trabajo en curso", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress")),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function start(ProductivityDetailStartRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $workstation = $context['workstation'];
            $process = $context['process'];
            $shift = $context['shift'];
            $production_order = ProductionOrder::where('uuid', $request->input('production_order'))->first();
            $employees = collect($request->input('employees'))->map(fn ($id) => (int) $id);

            $scheduled = $service->schedulable($process, $workstation) ? $service->scheduledDetail($shift, $workstation, $production_order, $employees) : null;
            $companions = $scheduled ? $service->companionsToStart($scheduled, $process) : collect();
            $replaces = collect((array) $request->input('replaces'))->mapWithKeys(fn ($old, $new) => [(int) $new => (int) $old]);

            $productivity_detail = $this->startRow($service, $shift, $process, $workstation, $production_order, $scheduled, $employees, $replaces);

            foreach ($companions as $companion) {
                $this->startRow($service, $shift, $process, $companion->model, $production_order, $companion, $employees, $replaces);
            }

            $service->refreshWaitingStops($shift, $production_order, $process);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailResource($productivity_detail->load(['productivity', 'stops', 'employees' => ['person']])),
                $this->getMessage('Success'),
                201
            );
        } catch (DomainException $e) {
            return $this->errorResponse(['message' => $e->getMessage()], 422);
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
     * Inicia el registro del lote en el puesto: el programado o uno nuevo, con su hora oficial y su grupo.
     */
    protected function startRow(ProductivityDetailService $service, Productivity $shift, Process $process, Model $workstation, ProductionOrder $production_order, ?ProductivityDetail $scheduled, Collection $employees, Collection $replaces): ProductivityDetail
    {
        $rule = $scheduled?->rule ?? app(StandardRuleService::class)->resolve($production_order, $workstation, $process)['rule'];

        $productivity_detail = $scheduled ?? new ProductivityDetail;
        $productivity_detail->productivity_id = $shift->id;
        $productivity_detail->model_type = $workstation::class;
        $productivity_detail->model_id = $workstation->id;
        $productivity_detail->production_order_id = $production_order->id;
        $productivity_detail->rule_id = $rule->id;
        $limit = $service->unitsLimit($shift, $production_order, $workstation, $process, $scheduled ? $service->scheduledStart($scheduled) : now());
        $start = $service->startTime($shift, $workstation, $production_order, $service->programmable($process, $workstation) ? $scheduled : null, $employees);
        $productivity_detail->start = match (true) {
            // Proceso continuo: pegado al trabajo anterior del grupo o al inicio del turno y, programado, no antes de su hora
            $service->continuous($process) => $service->continuousStart($shift, $workstation, $employees, $scheduled),
            ! $scheduled && $service->schedulable($process, $workstation) => now(),
            $scheduled && ! $service->programmable($process, $workstation) => $service->lotStart($start, $scheduled, $shift),
            default => $start,
        };
        $productivity_detail->settings = array_merge(
            (array) $productivity_detail->settings,
            ['scanned_at' => now()->format('Y-m-d H:i:s')],
            $limit && $limit['limit'] < 1 && ! $limit['chain'] ? ['took_lot' => true] : [],
            $service->measuredByUnits($workstation) ? [] : ['capacity' => $service->capacity($rule, $workstation, $employees->count())],
            // Manda la regla del inicio: la lista de capacidades y el factor de ese momento quedan congelados en el trabajo
            ['standard' => $service->standardFor($rule, $production_order, $workstation, ((array) $productivity_detail->settings)['multiplier'] ?? null)]
        );
        // Reserva el inicio con una sola sentencia: si dos envíos llegan a la vez, solo uno toma el registro programado
        if ($scheduled && ! ProductivityDetail::whereKey($scheduled->id)->whereNull('settings->scanned_at')->update(['settings->scanned_at' => now()->format('Y-m-d H:i:s')])) {
            throw new DomainException('Este trabajo ya se inició.');
        }

        $productivity_detail->save();

        // Sin registro programado no hay nada que reservar: si otro envío creó antes (id menor) el mismo trabajo en curso, este se retira
        if (! $scheduled && ProductivityDetail::inProgress()
            ->where('productivity_id', $shift->id)
            ->where('model_type', $workstation::class)
            ->where('model_id', $workstation->id)
            ->where('production_order_id', $production_order->id)
            ->where('id', '<', $productivity_detail->id)
            ->exists()) {
            $productivity_detail->delete();

            throw new DomainException('Este trabajo ya se inició.');
        }

        $productivity_detail->models()->where('model_type', Employee::class)->delete();

        $own = $service->eligibleEmployees($workstation, $production_order->id)->pluck('id');
        $borrowable = $service->borrowableEmployees($workstation, $process, $production_order->id)->keyBy('id');

        foreach ($employees as $employee_id) {
            $productivity_detail->models()->create([
                'model_type' => Employee::class,
                'model_id' => $employee_id,
                'settings' => array_merge(
                    $own->contains($employee_id) ? [] : ['borrowed_from' => $borrowable[$employee_id]['workstation'] ?? null],
                    $replaces->has($employee_id) ? ['replaces' => $replaces[$employee_id]] : [],
                ),
            ]);
        }

        return $productivity_detail;
    }

    /**
     * @OA\Get(
     *     path="/productivity/details/options/{productivity_id}",
     *     tags={"Productivities › Details"},
     *     summary="Opciones para programar un turno",
     *     description="Datos que necesita la pantalla de programación de un turno. Solo aplica a turnos de un proceso con puestos que tengan medición (por lote o por unidades) y que aún no hayan terminado; en otro caso responde 422. `busy` trae los trabajos de otros turnos que se cruzan en el tiempo con este: sus empleados están ocupados ahí. `by_lot` es true si el proceso es el primero (se programa por lote, con la hora de fin que digita quien programa). `chain` es true si el turno se programa como cadena (proceso medido por lote con sus subprocesos en secuencia): se programan las referencias y su orden, y el sistema calcula las horas; solo en ese caso `workstations` trae los puestos en el orden de la cadena con sus empleados (si no, viene vacío). `parallel_groups` agrupa los puestos que se pueden trabajar a la vez (el mismo grupo de empleados puede estar en dos del mismo lote). Los lotes y su `estimate` (unidades por hacer y tiempo por unidad de la regla) salen de `production_orders/all` con `process_id`, `model_type` y `model_id`. Requiere el permiso `productivity.store`. Solo con los procesos que la persona tiene asignados: si el proceso del turno no es de uno de ellos, responde 422 en `productivity_id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="productivity_id", in="path", required=true, description="Turno (productivity) que se va a programar", @OA\Schema(type="integer", example=10)),
     *
     *     @OA\Response(response=200, description="Opciones de programación", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="busy", type="array", description="Trabajos de otros turnos que se cruzan con este", @OA\Items(
     *                 @OA\Property(property="employees", type="array", description="Ids de los empleados ocupados en ese trabajo", @OA\Items(type="integer", example=15)),
     *                 @OA\Property(property="name", type="string", example="PRETINADO (CONFECCION)", description="Puesto y entre paréntesis el proceso del turno"),
     *                 @OA\Property(property="start", type="string", example="2026-10-24 07:00:00"),
     *                 @OA\Property(property="end", type="string", example="2026-10-24 09:30:00", description="Hasta cuándo siguen ocupados")
     *             )),
     *             @OA\Property(property="by_lot", type="boolean", example=true, description="El proceso es el primero: se programa por lote"),
     *             @OA\Property(property="chain", type="boolean", example=false, description="El turno se programa como cadena de referencias"),
     *             @OA\Property(property="workstations", type="array", description="Solo si `chain` es true: puestos en el orden de la cadena con sus empleados asignados", @OA\Items(
     *                 @OA\Property(property="model_type", type="string", example="App\Models\Operation"),
     *                 @OA\Property(property="model_id", type="integer", example=42),
     *                 @OA\Property(property="name", type="string", example="PRETINADO"),
     *                 @OA\Property(property="group", type="string", nullable=true, example="ENSAMBLE", description="Subproceso de la operación; null si el puesto no es una operación"),
     *                 @OA\Property(property="employees", type="array", @OA\Items(type="object"))
     *             )),
     *             @OA\Property(property="parallel_groups", type="array", description="Cada grupo reúne los puestos que se trabajan a la vez", @OA\Items(type="array", @OA\Items(
     *                 @OA\Property(property="model_type", type="string", example="App\Models\Operation"),
     *                 @OA\Property(property="model_id", type="integer", example=42)
     *             )))
     *         ),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(
     *         response=422,
     *         description="El turno no existe, el proceso no tiene puestos con medición o el turno ya terminó.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"productivity_id": "Turno."},
     *                 "errors": {"productivity_id": {"El turno ya terminó; su programación no se puede cambiar."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function options(ProductivityDetailOptionsRequest $request, $productivity_id)
    {
        try {
            return $this->successResponse(
                new ProductivityDetailOptionsResource(Productivity::find($productivity_id)),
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
     *     path="/productivity/details/store",
     *     tags={"Productivities › Details"},
     *     summary="Programar un registro de trabajo",
     *     description="Solo procesos por unidades y antes de que inicie el turno. Crea el registro (sin settings.scanned_at = programado) con el lote, el puesto, la regla, el inicio y los empleados; crea en 0 los contadores que falten y reparte las unidades por hacer del lote entre sus registros del turno en partes iguales y enteras (settings.scheduled: start, end, units = tope, people, unit_time, time_unit, minutes). Solo con los procesos que la persona tiene asignados: si el proceso del turno no es de uno de ellos, responde 422 en `productivity_id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"productivity_id", "model_type", "model_id", "production_order_id", "start", "employees"},
     *
     *         @OA\Property(property="productivity_id", type="integer", example=10),
     *         @OA\Property(property="model_type", type="string", example="App\\Models\\Operation"),
     *         @OA\Property(property="model_id", type="integer", example=343),
     *         @OA\Property(property="production_order_id", type="integer", example=61),
     *         @OA\Property(property="start", type="string", example="07:00"),
     *         @OA\Property(property="employees", type="array", @OA\Items(type="integer", example=15))
     *     )),
     *
     *     @OA\Response(response=201, description="Programado", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object"),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(ProductivityDetailStoreRequest $request)
    {
        try {
            $shift = Productivity::find($request->integer('productivity_id'));
            $production_order = ProductionOrder::find($request->integer('production_order_id'));
            $service = app(ProductivityDetailService::class);

            $productivity_detail = new ProductivityDetail;
            $productivity_detail->productivity_id = $shift->id;
            $productivity_detail->model_type = $request->input('model_type');
            $productivity_detail->model_id = $request->integer('model_id');
            $productivity_detail->production_order_id = $production_order->id;
            $rule = $service->unitTime($production_order, $productivity_detail->model, $shift->model)['rule'];
            $productivity_detail->rule_id = $rule->id;
            $productivity_detail->start = $shift->date->format('Y-m-d').' '.$request->input('start');
            // Cantidad que multiplica el tiempo (golpes por prenda…), solo en los puestos que la piden
            $productivity_detail->settings = ($service->multiplierOf($productivity_detail->model)['mode'] ?? null) === 'manual'
                ? ['multiplier' => (float) $request->input('multiplier')]
                : [];
            $productivity_detail->settings = [...(array) $productivity_detail->settings, 'standard' => $service->standardFor($rule, $production_order, $productivity_detail->model, $request->input('multiplier'))];
            // Tandas: las unidades las digita quien programa; el reparto las conserva
            if ($service->typedUnits($shift->model, $productivity_detail->model)) {
                $productivity_detail->settings = [...(array) $productivity_detail->settings, 'scheduled' => ['units' => $request->integer('units')]];
            }
            $productivity_detail->save();

            $borrowed = $service->workstations($shift->model)
                ->reject(fn ($item) => $item['model_type'] === $productivity_detail->model_type && $item['model_id'] === $productivity_detail->model_id)
                ->flatMap(fn ($item) => collect($item['employees'])->map(fn ($employee) => [$employee['id'], $item['name']]))
                ->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]]);

            foreach ($request->input('employees') as $employee_id) {
                $productivity_detail->models()->create([
                    'model_type' => Employee::class,
                    'model_id' => (int) $employee_id,
                    'settings' => isset($borrowed[$employee_id]) ? ['borrowed_from' => $borrowed[$employee_id]] : [],
                ]);
            }

            $service->reshare($shift, $production_order, $productivity_detail->model);

            if ($service->schedulesByLot($shift->model, $productivity_detail->model)) {
                $service->scheduleLot($productivity_detail, $request->input('end'));
            }

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailScheduledResource($productivity_detail->refresh()->load(['model', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet' => ['product']], 'rule'])),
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
     * @OA\Post(
     *     path="/productivity/details/schedule/{productivity_id}",
     *     tags={"Productivities › Details"},
     *     summary="Programar en cadena un turno de Corte",
     *     description="Para el primer proceso con sus subprocesos en secuencia (Corte): recibe las referencias en el orden en que se trabajan, cada una con los puestos que el líder le quitó (`removed`, «model_type:model_id»; desde el primero quitado no sigue a los siguientes) y sus empleados por puesto (`employees`: los elige el líder; sin personas la fila no tiene tiempo y no se puede guardar). Con `preview: true` solo calcula y responde `{rows, errors}` (lo iniciado y lo calculado) sin guardar. Sin `preview` quita lo programado sin iniciar del turno y lo vuelve a crear: cada lote entra a cada puesto cuando lo soltó el puesto anterior y el puesto terminó el lote anterior, con el tiempo de la regla para esas personas (settings.scheduled: start, end, minutes, units). Lo ya iniciado se queda. Responde 422 si falta una regla o su capacidad, si un puesto no tiene empleados, si una referencia no alcanza a terminar en el turno o si un empleado está ocupado en esa franja. Solo con los procesos que la persona tiene asignados: si el proceso del turno no es de uno de ellos, responde 422 en `productivity_id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="productivity_id", in="path", required=true, @OA\Schema(type="integer", example=10)),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"production_orders"},
     *
     *         @OA\Property(property="preview", type="boolean", example=true, description="Solo calcular, sin guardar"),
     *         @OA\Property(property="production_orders", type="array", description="En el orden en que se trabajan", @OA\Items(
     *             @OA\Property(property="id", type="integer", example=61),
     *             @OA\Property(property="removed", type="array", @OA\Items(type="string", example="App\Models\Subprocess:604")),
     *             @OA\Property(property="employees", type="object", example={"App\Models\Subprocess:602": {15, 16}})
     *         ))
     *     )),
     *
     *     @OA\Response(response=200, description="Programado", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object"),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function schedule_store(ProductivityDetailScheduleRequest $request, $productivity_id)
    {
        try {
            $shift = Productivity::find($productivity_id);
            $service = app(ProductivityDetailService::class);

            if ($request->boolean('preview')) {
                return $this->successResponse($service->chainPreview($shift, $service->chainPlan($shift, $request->input('production_orders'))), $this->getMessage('Success'), 200);
            }

            // Un guardado a la vez por turno: dos a la vez mezclarían y duplicarían las filas
            $lock = Cache::lock("productivity-schedule-{$shift->id}", 30);

            if (! $lock->get()) {
                throw new DomainException('Otro guardado de la programación de este turno está en curso: inténtalo de nuevo en unos segundos.');
            }

            try {
                $plan = $service->chainPlan($shift, $request->input('production_orders'));
                $old_ids = $shift->productivity_details()->scheduled()->pluck('id');
                $created = collect();

                // Primero se crea lo nuevo y al final se borra lo viejo: si algo falla, la programación anterior queda como estaba
                try {
                    foreach ($plan['rows'] as $row) {
                        $productivity_detail = new ProductivityDetail;
                        $productivity_detail->productivity_id = $shift->id;
                        $productivity_detail->model_type = $row['workstation']::class;
                        $productivity_detail->model_id = $row['workstation']->id;
                        $productivity_detail->production_order_id = $row['production_order']->id;
                        $productivity_detail->rule_id = $row['rule']->id;
                        $productivity_detail->start = $row['start'];
                        $productivity_detail->settings = [
                            'scheduled' => [
                                'start' => $row['start']->format('Y-m-d H:i:s'),
                                'units' => $service->lotUnitsIn($row['production_order'], $shift->model),
                                'minutes' => round($row['minutes'], 2),
                                'end' => $row['end']->format('Y-m-d H:i:s'),
                            ],
                            'standard' => $service->standardFor($row['rule'], $row['production_order'], $row['workstation']),
                        ];
                        $productivity_detail->save();
                        $created->push($productivity_detail);

                        foreach ($row['employees'] as $employee_id) {
                            $productivity_detail->models()->create([
                                'model_type' => Employee::class,
                                'model_id' => $employee_id,
                                'settings' => isset($row['borrowed'][$employee_id]) ? ['borrowed_from' => $row['borrowed'][$employee_id]] : [],
                            ]);
                        }
                    }
                } catch (\Throwable $e) {
                    $created->each(fn (ProductivityDetail $row) => $row->delete());

                    throw $e;
                }

                ProductivityDetail::whereIn('id', $old_ids)->get()->each(fn (ProductivityDetail $row) => $row->delete());
            } finally {
                $lock->release();
            }

            $service->announceProcess((int) $shift->model_id);

            return $this->successResponse(
                ProductivityDetailScheduledResource::collection($shift->productivity_details()->with(['model', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet' => ['product']], 'rule'])->orderBy('start')->get()),
                $this->getMessage('Success'),
                200
            );
        } catch (DomainException $e) {
            return $this->errorResponse(['message' => $e->getMessage()], 422);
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
     *     path="/productivity/details/update/{id}",
     *     tags={"Productivities › Details"},
     *     summary="Editar un registro programado",
     *     description="Edición parcial: se envían solo los campos que cambian (`model_type` y `model_id` en pareja, `production_order_id`, `start`, `employees`, `multiplier`, `units`, `end`); lo que no llega se completa con lo guardado y se revisa todo igual que al programar, sin contar el registro mismo. Al cambiar de puesto no se heredan `multiplier`, `units` ni `end`. Los errores de un campo que no se envió indican que viene de lo ya guardado. `employees` reemplaza la lista completa y solo se rehacen los empleados si llegan distintos o cambia el puesto (las paradas no se tocan); la regla de tiempo (`rule_id`) solo se recalcula si cambia el puesto o la referencia. Si no se envía ningún campo, o todo es igual a lo guardado, responde 422 bajo la llave `fields`. Solo antes de que inicie el turno y si la estación no lo ha iniciado. Rehace el reparto del lote (y del lote anterior si cambió). Solo con los procesos que la persona tiene asignados: si el proceso del turno del registro no es de uno de ellos, responde 422 en `id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *
     *     @OA\Response(response=200, description="Actualizado", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object"),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(ProductivityDetailUpdateRequest $request, $id)
    {
        try {
            $productivity_detail = ProductivityDetail::with('productivity')->findOrFail($id);
            $shift = $productivity_detail->productivity;
            $previous_order = $productivity_detail->production_order;
            $previous_workstation = $productivity_detail->model_type::find($productivity_detail->model_id);
            $production_order = ProductionOrder::find($request->integer('production_order_id'));
            $service = app(ProductivityDetailService::class);

            $productivity_detail->model_type = $request->input('model_type');
            $productivity_detail->model_id = $request->integer('model_id');
            $productivity_detail->production_order_id = $production_order->id;
            // La regla de tiempo se calcula al programar: solo se recalcula si cambia el puesto o la referencia
            $rule = null;
            if ($request->boolean('recalculate_rule')) {
                $rule = $service->unitTime($production_order, $productivity_detail->model, $shift->model)['rule'];
                $productivity_detail->rule_id = $rule->id;
            }
            $productivity_detail->start = $shift->date->format('Y-m-d').' '.$request->input('start');
            $settings = (array) $productivity_detail->settings;
            unset($settings['multiplier']);
            if (($service->multiplierOf($productivity_detail->model)['mode'] ?? null) === 'manual') {
                $settings['multiplier'] = (float) $request->input('multiplier');
            }
            // Tandas: las unidades las digita quien programa; el reparto las conserva
            if ($service->typedUnits($shift->model, $productivity_detail->model)) {
                $settings['scheduled'] = [...(array) ($settings['scheduled'] ?? []), 'units' => $request->integer('units')];
            }
            // El estándar solo se vuelve a escribir si cambia el puesto o el lote (puede aplicar otra regla); si no, se conserva
            // y solo sigue a la cantidad digitada cuando el puesto la pide
            if ($rule) {
                $settings['standard'] = $service->standardFor($rule, $production_order, $productivity_detail->model, $request->input('multiplier'));
            } elseif (isset($settings['standard']) && ($settings['standard']->factor->mode ?? null) === 'manual') {
                $standard = json_decode(json_encode($settings['standard']), true);
                $standard['factor']['value'] = (float) ($request->input('multiplier') ?: 1);
                $settings['standard'] = $standard;
            }
            $productivity_detail->settings = $settings;
            $productivity_detail->save();

            // Solo se rehacen los empleados si llegaron distintos o cambió el puesto; las paradas y demás vínculos no se tocan
            if ($request->boolean('replace_employees')) {
                $productivity_detail->models()->where('model_type', Employee::class)->delete();
                $borrowed = $service->workstations($shift->model)
                    ->reject(fn ($item) => $item['model_type'] === $productivity_detail->model_type && $item['model_id'] === $productivity_detail->model_id)
                    ->flatMap(fn ($item) => collect($item['employees'])->map(fn ($employee) => [$employee['id'], $item['name']]))
                    ->mapWithKeys(fn ($pair) => [$pair[0] => $pair[1]]);

                foreach ($request->input('employees') as $employee_id) {
                    $productivity_detail->models()->create([
                        'model_type' => Employee::class,
                        'model_id' => (int) $employee_id,
                        'settings' => isset($borrowed[$employee_id]) ? ['borrowed_from' => $borrowed[$employee_id]] : [],
                    ]);
                }
            }

            $service->reshare($shift, $production_order, $productivity_detail->model);

            if ($service->schedulesByLot($shift->model, $productivity_detail->model)) {
                $service->scheduleLot($productivity_detail, $request->input('end'));
            }

            if ($previous_order && $previous_order->id !== $production_order->id) {
                $service->reshare($shift, $previous_order, $previous_workstation);
            }

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailScheduledResource($productivity_detail->refresh()->load(['model', 'employees:id,person_id' => ['person:id,names,last_names'], 'production_order' => ['technical_sheet' => ['product']], 'rule'])),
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
     *     path="/productivity/details/delete/{id}",
     *     tags={"Productivities › Details"},
     *     summary="Quitar un registro programado",
     *     description="Solo antes de que inicie el turno y si la estación no lo ha iniciado. Rehace el reparto del lote entre los registros que quedan; los contadores del lote no se tocan. Solo con los procesos que la persona tiene asignados: si el proceso del turno del registro no es de uno de ellos, responde 422 en `id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *
     *     @OA\Response(response=200, description="Quitado", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object"),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(ProductivityDetailDeleteRequest $request, $id)
    {
        try {
            $productivity_detail = ProductivityDetail::with(['productivity', 'production_order', 'model'])->findOrFail($id);
            $productivity_detail->delete();

            app(ProductivityDetailService::class)->reshare($productivity_detail->productivity, $productivity_detail->production_order, $productivity_detail->model);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailScheduledResource($productivity_detail),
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
     *     path="/productivity/details/workstation/{token}/stop",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Registrar una parada",
     *     description="Registra que el trabajo en curso del puesto se detuvo ahora. La parada programada (almuerzo, pausa activa…) termina sola con la duración del catálogo; la no programada (paro mecánico, falta de insumos…) queda abierta hasta «Terminar parada». Una a la vez y solo mientras el turno no haya terminado. Responde 422 si la programada terminaría después del fin del turno.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"stop_id"},
     *
     *         @OA\Property(property="stop_id", type="integer", example=480, description="Parada del catálogo, programada o no programada")
     *     )),
     *
     *     @OA\Response(response=200, description="Trabajo en curso con la parada abierta", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress")),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function stop_store(ProductivityDetailStopRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $productivity_detail = $service->inProgress($context['workstation'], $request->integer('productivity_detail_id'));

            $stop = Stop::with('stop_type')->find($request->integer('stop_id'));

            // La parada detiene también a los acompañantes (el mismo grupo en PARCHE + RELOJERA)
            $service->companions($productivity_detail)
                ->reject(fn (ProductivityDetail $row) => ($open = $service->openStop($row)) && ! ($open->settings->automatic ?? false))
                ->prepend($productivity_detail)
                ->each(function (ProductivityDetail $row) use ($service, $stop) {
                    $service->endWaitingStop($row);
                    $service->startStop($row, $stop);
                });

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailResource($productivity_detail->refresh()),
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
     *     path="/productivity/details/workstation/{token}/stop_end",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Terminar la parada no programada en curso",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(response=200, description="Trabajo en curso sin parada abierta", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress")),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function stop_end(ProductivityDetailStopEndRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $productivity_detail = $service->inProgress($context['workstation'], $request->integer('productivity_detail_id'));

            $service->companions($productivity_detail)
                ->filter(fn (ProductivityDetail $row) => ($open = $service->openStop($row))
                    && ! ($open->settings->automatic ?? false)
                    && $service->stopTypeOf($open) !== ProductivityDetailModel::PROGRAMMED)
                ->prepend($productivity_detail)
                ->each(fn (ProductivityDetail $row) => $service->endStop($row));
            $service->refreshWaitingStops($productivity_detail->productivity, $productivity_detail->production_order, $context['process']);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailResource($productivity_detail->refresh()),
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
     *     path="/productivity/details/workstation/{token}/plus",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Sumar una unidad (+1)",
     *     description="Proceso medido por unidades: suma una unidad en el contador del primer detalle recibido del lote que no esté lleno (Nacional, luego Medellín, luego Stara; dentro de cada destino por orden de llegada) y en el registro (settings.produced). El contador es una fila de movement_detail_quantities sin talla dentro del detalle recibido; su tope es lo recibido en ese detalle. 422 si el turno terminó, si hay una parada en curso o si el lote está completo.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(response=200, description="Trabajo en curso con los contadores actualizados", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress")),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function plus(ProductivityDetailPlusRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $productivity_detail = $service->inProgress($context['workstation'], $request->integer('productivity_detail_id'));

            // Un +1 suma en el registro y en sus acompañantes que aún pueden sumar (el mismo grupo en PARCHE + RELOJERA). El
            // límite del lote lo revisa plus() dentro del candado del paso: si otra pantalla ganó la última unidad, no suma
            $added = 0;
            $failed = null;

            foreach ($service->companions($productivity_detail)->prepend($productivity_detail)->reject(fn (ProductivityDetail $row) => $service->plusStateError($row)) as $row) {
                try {
                    $service->plus($row, $context['process']);
                    $added++;
                } catch (DomainException $e) {
                    $failed ??= $e;
                }
            }

            if (! $added) {
                throw $failed ?? new DomainException('No se pudo sumar la unidad.');
            }

            $service->refreshWaitingStops($productivity_detail->productivity, $productivity_detail->production_order, $context['process']);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailResource($productivity_detail->refresh()),
                $this->getMessage('Success'),
                200
            );
        } catch (DomainException $e) {
            return $this->errorResponse(['message' => $e->getMessage()], 422);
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
     *     path="/productivity/details/workstation/{token}/minus",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Quitar una unidad (−1)",
     *     description="Quita la última unidad que sumó este mismo registro (por si se tocó de más); no toca lo de otros registros. 422 si el registro no tiene unidades.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\Response(response=200, description="Trabajo en curso con los contadores actualizados", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object", @OA\Property(property="productivity_detail", ref="#/components/schemas/ProductivityDetailInProgress")),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function minus(ProductivityDetailMinusRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $productivity_detail = $service->inProgress($context['workstation'], $request->integer('productivity_detail_id'));

            // Con acompañantes se quita en los que recibieron el último +1: los que más llevan
            $rows = $service->companions($productivity_detail)->prepend($productivity_detail);
            $most = $rows->max(fn (ProductivityDetail $row) => $service->producedBy($row));
            $rows->filter(fn (ProductivityDetail $row) => $most > 0 && $service->producedBy($row) === $most)
                ->each(fn (ProductivityDetail $row) => $service->minus($row, $context['process']));
            $service->refreshWaitingStops($productivity_detail->productivity, $productivity_detail->production_order, $context['process']);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailResource($productivity_detail->refresh()),
                $this->getMessage('Success'),
                200
            );
        } catch (DomainException $e) {
            return $this->errorResponse(['message' => $e->getMessage()], 422);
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
     *     path="/productivity/details/workstation/{token}/finish",
     *     tags={"Productivities › Details › Workstation"},
     *     summary="Finalizar el trabajo en curso",
     *     description="Termina el registro: el fin oficial es ahora o, si ya pasó, la hora de fin del turno y devuelve tiempos y eficiencia (no se guardan: el frontend los calcula). Responde 422 si hay una parada en curso (programada o no programada): primero debe terminar. Solo el último puesto de la cadena del primer proceso (creates_ingress) envía `quantities` y crea un ingreso por destino: un detalle de movimiento cuyo origen es el registro de trabajo, en estado Pendiente, en el movimiento del proceso y destino (se crea si no existe), con las unidades por talla. El proceso lo aprueba en Movimientos y la curva de la orden se ajusta. Los demás puestos no envían unidades.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="token", in="path", required=true, description="uuid del puesto de trabajo (de su QR)", @OA\Schema(type="string", format="uuid")),
     *
     *     @OA\RequestBody(required=false, @OA\JsonContent(
     *
     *         @OA\Property(property="lot_complete", type="boolean", nullable=true, description="Solo el puesto que registra la curva por partes (Revisión de Corte): si con este registro el lote quedó completo. Con todo lo que le falta al lote (o más) queda completo sin enviarlo; con menos es obligatorio (422 en `lot_complete`). Con `true` y todas las unidades en 0 cierra un lote que ya tiene unidades registradas: no crea ingresos. Mientras el lote no esté completo, o tenga ingresos pendientes, su curva guardada sigue siendo la planeada."),
     *         @OA\Property(property="quantities", type="array", @OA\Items(
     *             @OA\Property(property="production_order_detail_id", type="integer", example=365, description="Destino de la orden"),
     *             @OA\Property(property="size_id", type="integer", example=374),
     *             @OA\Property(property="quantity", type="integer", example=20)
     *         )),
     *         @OA\Property(property="rolls", type="array", description="Solo el puesto que registra la curva: metros realmente utilizados de cada rollo de la orden (todos sus rollos). Lo que no se utilizó queda disponible para otra orden de la misma tela.", @OA\Items(
     *             @OA\Property(property="production_order_detail_id", type="integer", example=138772, description="Detalle de rollo de la orden"),
     *             @OA\Property(property="used", type="number", example=40, description="Metros utilizados; máximo lo asignado o lo que el rollo tenga libre")
     *         ))
     *     )),
     *
     *     @OA\Response(response=200, description="Resumen del trabajo", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object",
     *             @OA\Property(property="start", type="string", example="2026-10-24 07:00:00"),
     *             @OA\Property(property="end", type="string", example="2026-10-24 08:30:00"),
     *             @OA\Property(property="people", type="integer", example=4),
     *             @OA\Property(property="duration_minutes", type="number", example=90),
     *             @OA\Property(property="stop_minutes", type="number", example=15),
     *             @OA\Property(property="available_minutes", type="number", example=360),
     *             @OA\Property(property="dead_minutes", type="number", example=60),
     *             @OA\Property(property="worked_minutes", type="number", example=300),
     *             @OA\Property(property="standard_minutes", type="number", example=240),
     *             @OA\Property(property="efficiency", type="number", nullable=true, example=80),
     *             @OA\Property(property="stops", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="units", type="integer", example=345),
     *             @OA\Property(property="movement_details", type="array", @OA\Items(type="integer"))
     *         ),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function finish(ProductivityDetailFinishRequest $request, $token)
    {
        try {
            $service = app(ProductivityDetailService::class);
            $context = $service->workstationContext($token);
            $productivity_detail = $service->inProgress($context['workstation'], $request->integer('productivity_detail_id'));
            // Los acompañantes (el mismo grupo en PARCHE + RELOJERA, todos con +1) terminan con él
            $companions = $service->companions($productivity_detail);

            // Primero el principal (si ya se finalizó no se cierra nada) y después sus acompañantes; el que ya esté cerrado se omite
            $finished = $service->finish(
                $productivity_detail,
                $context['process'],
                $request->input('quantities'),
                $service->totalAtFinish($context['process'], $context['workstation']) ? $request->integer('units') : null,
                $request->input('lot_complete')
            );

            // Metros realmente utilizados de cada rollo: quedan junto a lo asignado en el detalle de la orden. Si el lote se
            // finaliza en varias vueltas, cada cierre digita solo los suyos y se suman a los anteriores
            foreach ($request->input('rolls') ?? [] as $roll) {
                $production_order_detail = $productivity_detail->production_order->rolls()->find($roll['production_order_detail_id']);
                $production_order_detail->settings = array_merge((array) $production_order_detail->settings, ['used' => round((float) ($production_order_detail->settings->used ?? 0) + (float) $roll['used'], 2)]);
                $production_order_detail->save();

                app(RollRedistributionService::class)->apply($production_order_detail, $roll['redistribute'] ?? null);
            }

            foreach ($companions as $companion) {
                try {
                    $service->finish($companion, $context['process'], null);
                } catch (DomainException) {
                    continue;
                }
            }

            $service->refreshWaitingStops($productivity_detail->productivity, $productivity_detail->production_order, $context['process']);

            app(ProductivityDetailService::class)->announce($productivity_detail);

            return $this->successResponse(
                new ProductivityDetailFinishResource($finished),
                $this->getMessage('Success'),
                200
            );
        } catch (DomainException $e) {
            return $this->errorResponse(['message' => $e->getMessage()], 422);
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
     *     path="/productivity/details/reprocess/{id}",
     *     tags={"Productivities › Details"},
     *     summary="Reprocesos de un registro de trabajo",
     *     description="Devuelve los reprocesos ya registrados del trabajo (`settings.reprocesses`) y los pasos del lote en el proceso a los que se pueden devolver unidades, con lo que lleva hecho cada uno. Solo aplica a procesos que permiten reprocesos (`settings.reprocesses` del proceso) y a trabajos ya iniciados; si no, responde 422. Requiere el permiso `productivity.reprocess`. Solo con los procesos que la persona tiene asignados: si el proceso del turno del registro no es de uno de ellos, responde 422 en `id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, description="Registro de trabajo (productivity_details)", @OA\Schema(type="integer", example=12)),
     *
     *     @OA\Response(response=200, description="Reprocesos y pasos disponibles", @OA\JsonContent(ref="#/components/schemas/ProductivityDetailReprocessResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="El registro no existe, el proceso no permite reprocesos o el trabajo aún no se ha iniciado.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Registro de trabajo."},
     *                 "errors": {"id": {"El trabajo aún no se ha iniciado: no tiene unidades para reprocesar."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function reprocess_all(ProductivityDetailReprocessAllRequest $request, $id)
    {
        try {
            $productivity_detail = ProductivityDetail::with(['productivity' => ['model'], 'production_order' => ['technical_sheet' => ['product']], 'model'])->findOrFail($id);

            return $this->successResponse(
                new ProductivityDetailReprocessResource($productivity_detail),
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
     *     path="/productivity/details/reprocess/{id}",
     *     tags={"Productivities › Details"},
     *     summary="Registrar un reproceso",
     *     description="Registra que unas unidades vuelven a los pasos elegidos: dejan de contar como hechas ahí y se vuelven a hacer. Se agrega a `settings.reprocesses` del trabajo (con el usuario y la fecha) y responde 201 con la misma forma que la consulta. Solo en procesos que permiten reprocesos y con el trabajo ya iniciado. Cada paso debe ser de los que el lote lleva en el proceso (`key` de la consulta) y tener hechas al menos las unidades que se devuelven. Requiere el permiso `productivity.reprocess`. Solo con los procesos que la persona tiene asignados: si el proceso del turno del registro no es de uno de ellos, responde 422 en `id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, description="Registro de trabajo (productivity_details)", @OA\Schema(type="integer", example=12)),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         required={"units", "steps"},
     *
     *         @OA\Property(property="units", type="integer", minimum=1, maximum=100000, example=30, description="Unidades que se devuelven"),
     *         @OA\Property(property="steps", type="array", minItems=1, description="Claves (`key`) de los pasos que se vuelven a hacer; sin repetir", @OA\Items(type="string", example="App\Models\Operation:42")),
     *         @OA\Property(property="note", type="string", nullable=true, maxLength=255, example="MANCHAS EN EL FRENTE", description="Motivo")
     *     )),
     *
     *     @OA\Response(response=201, description="Reproceso registrado", @OA\JsonContent(ref="#/components/schemas/ProductivityDetailReprocessResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos: proceso sin reprocesos, trabajo sin iniciar, paso que el lote no lleva o con menos unidades hechas que las devueltas.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Registro de trabajo.", "units": "Unidades a reprocesar.", "steps": "Pasos que se vuelven a hacer.", "note": "Motivo."},
     *                 "errors": {"steps.0": {"RESINA lleva 20 unidades hechas: no se pueden devolver 30."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function reprocess_store(ProductivityDetailReprocessRequest $request, $id)
    {
        try {
            $productivity_detail = ProductivityDetail::with(['productivity' => ['model'], 'production_order' => ['technical_sheet' => ['product']], 'model'])->findOrFail($id);
            app(ProductivityDetailService::class)->addReprocess($productivity_detail, [
                'units' => $request->integer('units'),
                'steps' => array_values($request->input('steps')),
                'note' => $request->input('note'),
                'user_id' => $request->user()?->id,
                'at' => now()->format('Y-m-d H:i:s'),
            ]);

            return $this->successResponse(
                new ProductivityDetailReprocessResource($productivity_detail->refresh()),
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
     * @OA\Delete(
     *     path="/productivity/details/reprocess/{id}/{index}",
     *     tags={"Productivities › Details"},
     *     summary="Anular un reproceso",
     *     description="Anula un reproceso registrado por error: lo quita de `settings.reprocesses` y las unidades vuelven a contar como hechas en sus pasos. Los reprocesos restantes se reenumeran. Responde 200 con la misma forma que la consulta. Requiere el permiso `productivity.reprocess`. Solo con los procesos que la persona tiene asignados: si el proceso del turno del registro no es de uno de ellos, responde 422 en `id` («No tienes asignado el proceso…»).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, description="Registro de trabajo (productivity_details)", @OA\Schema(type="integer", example=12)),
     *     @OA\Parameter(name="index", in="path", required=true, description="Posición del reproceso en `reprocesses` (empieza en 0)", @OA\Schema(type="integer", minimum=0, example=0)),
     *
     *     @OA\Response(response=200, description="Reproceso anulado", @OA\JsonContent(ref="#/components/schemas/ProductivityDetailReprocessResponse")),
     *     @OA\Response(
     *         response=422,
     *         description="El registro no existe o el reproceso no existe en el trabajo.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Registro de trabajo.", "index": "Reproceso."},
     *                 "errors": {"index": {"Ese reproceso no existe en el trabajo."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function reprocess_delete(ProductivityDetailReprocessDeleteRequest $request, $id, $index)
    {
        try {
            $productivity_detail = ProductivityDetail::with(['productivity' => ['model'], 'production_order' => ['technical_sheet' => ['product']], 'model'])->findOrFail($id);
            app(ProductivityDetailService::class)->removeReprocess($productivity_detail, $request->integer('index'));

            return $this->successResponse(
                new ProductivityDetailReprocessResource($productivity_detail->refresh()),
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
