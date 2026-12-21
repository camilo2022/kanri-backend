<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotificationType\NotificationTypeAllRequest;
use App\Http\Requests\NotificationType\NotificationTypeFindRequest;
use App\Http\Requests\NotificationType\NotificationTypeStoreRequest;
use App\Http\Requests\NotificationType\NotificationTypeUpdateRequest;
use App\Http\Resources\NotificationType\NotificationTypeCollection;
use App\Http\Resources\NotificationType\NotificationTypeResource;
use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Services\NotificationService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use App\Traits\ModelTypes;
use Illuminate\Support\Str;

/**
 * @OA\Tag(
 *     name="NotificationType",
 *     description="Endpoints para gestionar tipos de notificación"
 * )
 *
 * @OA\Schema(
 *     schema="NotificationType",
 *     type="object",
 *
 *     @OA\Property(property="id", type="integer", example=1100),
 *     @OA\Property(property="item_id", type="integer", example=46),
 *     @OA\Property(property="name", type="string", example="FICHA TÉCNICA APROBADA"),
 *     @OA\Property(property="description", type="string", example="UNA FICHA TÉCNICA PASA A APROBADO"),
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         description="`key`: llave de código del tipo (no se edita). `icon`: nombre de un ícono de react-icons/fa (por ejemplo `FaBell`). `color`: código hexadecimal `#RRGGBB` que se elige libremente. `recipients`: una entrada por modelo de destinatario (rol con sus permisos, usuario o proceso) con `model_type` y `by_process` (exige además el proceso del evento); los registros elegidos no se guardan aquí sino como relaciones en `model_has_subitems` y llegan en `recipients` de la respuesta. `variables`: pestañas → grupos → campos disponibles para el mensaje, con `path` en cada nivel como en T-HÜMAN, y `type` (`date`, `datetime`, `number` o `entity`; este último es un elemento del catálogo que se muestra por nombre, descripción, código o una combinación) en los campos que admiten formato (no se editan). `title` y `message`: el aviso; `message` es el HTML del editor con las variables como `span[data-variable]` (con `data-format` opcional).",
 *         example={"key": "technical_sheet_approved", "icon": "FaClipboardCheck", "color": "#16A34A", "recipients": {{"model_type": "App\Models\Area", "by_process": false}}, "variables": {{"label": "Ficha técnica", "path": "technical_sheet", "groups": {{"title": "Identificación", "path": "", "fields": {{"label": "Código", "field": "code", "key": "technical_sheet_code"}}}}}}, "title": "Ficha técnica aprobada", "message": "<p>La ficha técnica <span data-variable=""technical_sheet_code"" class=""var-chip"">Código</span> fue aprobada.</p>"}
 *     ),
 *     @OA\Property(property="created_at", type="string", example="2026-12-01 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-01 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(
 *         property="item",
 *         type="object",
 *         @OA\Property(property="id", type="integer", example=45),
 *         @OA\Property(property="name", type="string", example="Tipos de Notificación"),
 *         @OA\Property(property="description", type="string", example="Configuración de las notificaciones del sistema"),
 *         @OA\Property(property="settings", type="object", nullable=true, example=null),
 *         @OA\Property(property="created_at", type="string", format="date-time", example="2026-12-01T10:00:00.000000Z"),
 *         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-12-01T10:00:00.000000Z"),
 *         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="NotificationTypeResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(
 *             property="notification_type",
 *             allOf={
 *
 *                 @OA\Schema(ref="#/components/schemas/NotificationType"),
 *                 @OA\Schema(
 *                     type="object",
 *
 *                     @OA\Property(property="recipients", type="object", description="Registros vinculados como destinatarios, tal como están en la base (incluidos los desactivados), agrupados por modelo: `permission`, `user` (con `employee.person`) y `process`. Cada lista va vacía si el modelo no se usa.", example={"permission": {}, "user": {}, "process": {}})
 *                 )
 *             }
 *         ),
 *         @OA\Property(property="model_types", type="object", description="Modelos que se pueden elegir como destinatarios (`permission`, `user`, `process`), cada uno con `label`, `model`, `url` del listado, `option` (qué mostrar) y, según el caso, `group` o `parent`.", example={"area": {"label": "ÁREAS", "model": "App\Models\Area", "relation": "areas", "url": "/organizational_structure/areas/all", "value": "id", "option": "name"}}),
 *         @OA\Property(property="formats", type="object", description="Formatos disponibles por tipo de dato (`date`, `datetime`, `number`), con un ejemplo ya formateado en `label`.", example={"date": {{"value": "DD-MM-YYYY", "label": "31-12-2026"}}})
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="NotificationTypeListResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="notification_types", type="array", @OA\Items(ref="#/components/schemas/NotificationType")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="NotificationTypeRequest",
 *     type="object",
 *     required={"settings"},
 *
 *     @OA\Property(
 *         property="settings",
 *         type="object",
 *         required={"icon", "color", "title", "message", "recipients"},
 *         description="Los ids de `recipients[].model_ids` se guardan como relaciones del tipo de notificación (tabla `model_has_subitems`); en `settings` solo queda por modelo `model_type` y `by_process`. Un modelo solo puede ir en una fila.",
 *         @OA\Property(property="icon", type="string", description="Nombre de ícono de react-icons/fa, en PascalCase.", example="FaClipboardCheck"),
 *         @OA\Property(property="color", type="string", pattern="^#[0-9A-Fa-f]{6}$", description="Color en formato #RRGGBB.", example="#16A34A"),
 *         @OA\Property(property="title", type="string", maxLength=120, example="Ficha técnica aprobada"),
 *         @OA\Property(property="message", type="string", maxLength=5000, description="HTML del editor. Solo se conservan negrita, cursiva, subrayado, listas, tamaño, color, alineación, variables (`span[data-variable]` con `data-format` opcional); lo demás se elimina al guardar. Cada variable debe existir en el tipo, y cada formato debe corresponder al tipo de dato de su variable.", example="<p>La ficha técnica <span data-variable=""technical_sheet_code"" class=""var-chip"">Código</span> fue aprobada.</p>"),
 *         @OA\Property(
 *             property="recipients",
 *             type="array",
 *             minItems=1,
 *
 *             @OA\Items(
 *                 type="object",
 *                 required={"model_type", "model_ids", "by_process"},
 *
 *                 @OA\Property(property="model_type", type="string", enum={"App\Models\Permission", "App\Models\Role", "App\Models\Area", "App\Models\Position", "App\Models\Employee", "App\Models\Process"}, example="App\Models\Area"),
 *                 @OA\Property(property="model_ids", type="array", minItems=1, description="Registros elegidos del modelo (pueden estar desactivados). Se guardan como relaciones, no en `settings`.", @OA\Items(type="integer", example=3)),
 *                 @OA\Property(property="by_process", type="boolean", description="Si es verdadero, solo les llega a quienes además tienen el proceso, subproceso u operación del evento.", example=false)
 *             )
 *         )
 *     )
 * )
 */
class NotificationTypeController extends Controller
{
    use ApiMessage, ApiResponser, ModelTypes;

    /**
     * @OA\Get(
     *     path="/notification_types/all",
     *     tags={"NotificationType"},
     *     summary="Listar los tipos de notificación",
     *     description="La lista es fija: los tipos no se crean ni se eliminan desde la aplicación.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/Search"),
     *     @OA\Parameter(
     *         name="column",
     *         in="query",
     *         required=false,
     *         description="Columna para ordenar. Solo se aplica junto con `dir`.",
     *
     *         @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"}, example="name")
     *     ),
     *
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Lista de tipos de notificación cargada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/NotificationTypeListResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Parámetros de consulta inválidos.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"per_page": "Registros por pagina.", "page": "N° de pagina.", "search": "Filtro de Busqueda.", "column": "Columna a ordenar.", "dir": "Sentido del orden."},
     *                 "errors": {"per_page": {"Debe ser un valor numérico."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(NotificationTypeAllRequest $request)
    {
        try {
            $notification_type = NotificationType::with(['item'])->when($request->filled('search'), function ($query) use ($request) {
                return $query->search($request->input('search'));
            })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $notification_type = $notification_type->paginate($request->integer('per_page', $notification_type->count()));

            return $this->successResponse(
                new NotificationTypeCollection($notification_type),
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
     *     path="/notification_types/find/{id}",
     *     tags={"NotificationType"},
     *     summary="Obtener un tipo de notificación",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tipo de notificación cargado correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/NotificationTypeResponse")
     *     ),
     *
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(NotificationTypeFindRequest $request, $id)
    {
        try {
            $notification_type = NotificationType::with(['item'])
                ->findOrFail($id);

            return $this->successResponse(
                new NotificationTypeResource($notification_type),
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
     *     path="/notification_types/store",
     *     tags={"NotificationType"},
     *     summary="Crear una alerta de notificación",
     *     description="Crea una alerta dentro de un evento (por ejemplo la ficha técnica): el disparador que la activa, las condiciones que se deben cumplir (todas; sin condiciones se envía siempre), el icono, el color, el título, el mensaje con variables del evento y del disparador, y los destinatarios por modelo. Nace activa y le llega también a quien hizo la acción. El HTML del mensaje se limpia antes de guardarse.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "settings"},
     *
     *             @OA\Property(property="name", type="string", example="FICHA TÉCNICA APROBADA"),
     *             @OA\Property(property="description", type="string", nullable=true, example="UNA FICHA TÉCNICA PASA A APROBADO"),
     *             @OA\Property(
     *                 property="settings",
     *                 type="object",
     *                 required={"event", "trigger", "icon", "color", "title", "message", "recipients"},
     *                 @OA\Property(property="event", type="string", example="technical_sheet"),
     *                 @OA\Property(property="trigger", type="string", example="status_change"),
     *                 @OA\Property(property="conditions", type="array", @OA\Items(type="object", required={"field", "operator", "value"}, @OA\Property(property="field", type="string", example="status"), @OA\Property(property="operator", type="string", enum={"=", "!="}, example="="), @OA\Property(property="value", type="string", example="Aprobado"))),
     *                 @OA\Property(property="icon", type="string", example="FaClipboardCheck"),
     *                 @OA\Property(property="color", type="string", example="#16A34A"),
     *                 @OA\Property(property="title", type="string", example="Ficha técnica aprobada"),
     *                 @OA\Property(property="message", type="string", example="<p>La ficha técnica <span data-variable=""technical_sheet_code"" class=""var-chip"">Código</span> fue aprobada.</p>"),
     *                 @OA\Property(property="recipients", type="array", @OA\Items(type="object", required={"model_type", "model_ids", "by_process"}, @OA\Property(property="model_type", type="string", example="App\Models\Permission"), @OA\Property(property="model_ids", type="array", @OA\Items(type="integer"), example={12, 15}), @OA\Property(property="by_process", type="boolean", example=false)))
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Alerta creada correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/NotificationTypeResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Error de validación.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"settings.trigger": "Disparador"},
     *                 "errors": {"settings.trigger": {"El disparador no existe en este evento."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    /**
     * Parámetros numéricos que declara el disparador (días sin movimiento…), tomados del request ya validado.
     */
    private function parameters(string $event_key, string $trigger_key, $request): array
    {
        $trigger = collect(NotificationEvent::key($event_key)->first()?->settings->triggers ?? [])->firstWhere('key', $trigger_key);
        $parameters = collect($trigger->parameters ?? [])->mapWithKeys(fn ($parameter) => [$parameter->key => $request->integer('settings.parameters.'.$parameter->key)])->all();

        return $parameters ? ['parameters' => $parameters] : [];
    }

    public function store(NotificationTypeStoreRequest $request)
    {
        try {
            $notification_type = new NotificationType;
            $notification_type->name = $request->input('name');
            $notification_type->description = $request->input('description');
            $notification_type->settings = [
                'event' => $request->input('settings.event'),
                'trigger' => $request->input('settings.trigger'),
                'conditions' => collect($request->array('settings.conditions'))->map(fn ($condition) => [
                    'field' => $condition['field'],
                    'operator' => $condition['operator'],
                    'value' => $condition['value'],
                ])->values()->all(),
                'icon' => $request->input('settings.icon'),
                'color' => $request->input('settings.color'),
                'title' => $request->input('settings.title'),
                'message' => app(NotificationService::class)->clean($request->input('settings.message')),
                'recipients' => collect($request->array('settings.recipients'))->map(fn ($recipient) => [
                    'model_type' => $recipient['model_type'],
                    'by_process' => (bool) $recipient['by_process'],
                ])->values()->all(),
                'exclude_actor' => false,
                'active' => true,
                ...$this->parameters($request->input('settings.event'), $request->input('settings.trigger'), $request),
            ];
            $notification_type->save();

            $ids = collect($request->array('settings.recipients'))->mapWithKeys(fn ($recipient) => [
                $recipient['model_type'] => array_map('intval', array_values(array_unique($recipient['model_ids']))),
            ])->all();

            foreach ($this->getModelTypesFromNotifications() as $key => $config) {
                $notification_type->auditSync("recipient_".Str::plural($key), $ids[$config['model']] ?? []);
            }

            return $this->successResponse(
                new NotificationTypeResource($notification_type),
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
     * @OA\Put(
     *     path="/notification_types/update/{id}",
     *     tags={"NotificationType"},
     *     summary="Configurar un tipo de notificación",
     *     description="Edición parcial dentro de `settings`: `icon`, `color`, `title` y `message` viajan sueltos y solo se actualizan los que se envían. `recipients` y `parameters` son listas: si llegan, reemplazan las guardadas completas (`recipients` guarda el tipo y «exige el proceso» en `settings` y los registros en relaciones, y se reemplazan juntos; `parameters` solo aplica a disparadores que declaran parámetros, como «Referencia sin movimiento»). `recipients` exige al menos un destinatario: `[]` da 422. `event`, `trigger` y `conditions` no se tocan. El nombre, la descripción, la llave y las variables no se editan. El HTML del mensaje se limpia antes de guardarse. Si no se envía ninguno de los campos, o si lo enviado es igual a lo guardado, responde 422 bajo la llave `fields`.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *
     *     @OA\RequestBody(
     *         required=true,
     *         description="Dentro de `settings` todos los campos son opcionales, pero debe llegar al menos uno.",
     *         @OA\JsonContent(
     *             @OA\Property(property="settings", type="object",
     *                 @OA\Property(property="icon", type="string", example="Bell"),
     *                 @OA\Property(property="color", type="string", example="#2563EB"),
     *                 @OA\Property(property="title", type="string", example="Referencia sin movimiento"),
     *                 @OA\Property(property="message", type="string", description="HTML con variables."),
     *                 @OA\Property(property="parameters", type="object", description="Parámetros que declara el disparador (por ejemplo `days`). Reemplaza los guardados."),
     *                 @OA\Property(property="recipients", type="array", description="Destinatarios por modelo. Reemplaza la lista completa; mínimo uno.", @OA\Items(type="object",
     *                     @OA\Property(property="model_type", type="string"),
     *                     @OA\Property(property="model_ids", type="array", @OA\Items(type="integer")),
     *                     @OA\Property(property="by_process", type="boolean")
     *                 ))
     *             ),
     *             example={"settings": {"color": "#2563EB"}}
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Tipo de notificación configurado correctamente",
     *
     *         @OA\JsonContent(ref="#/components/schemas/NotificationTypeResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos o tipo de notificación no registrado.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Identificador del tipo de notificación", "settings.color": "Color"},
     *                 "errors": {"settings.message": {"El mensaje usa una variable que no existe para este tipo de notificación."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(NotificationTypeUpdateRequest $request, $id)
    {
        try {
            $notification_type = NotificationType::findOrFail($id);
            $settings = (array) $notification_type->settings;

            foreach (['icon', 'color', 'title'] as $field) {
                if ($request->has("settings.{$field}")) {
                    $settings[$field] = $request->input("settings.{$field}");
                }
            }

            if ($request->has('settings.message')) {
                $settings['message'] = app(NotificationService::class)->clean($request->input('settings.message'));
            }

            if ($request->has('settings.recipients')) {
                $settings['recipients'] = collect($request->array('settings.recipients'))->map(fn ($recipient) => [
                    'model_type' => $recipient['model_type'],
                    'by_process' => (bool) $recipient['by_process'],
                ])->values()->all();
            }

            if ($request->has('settings.parameters')) {
                $parameters = $this->parameters($settings['event'] ?? '', $settings['trigger'] ?? '', $request);

                if ($parameters) {
                    $settings['parameters'] = $parameters['parameters'];
                }
            }

            $notification_type->settings = $settings;
            $notification_type->save();

            if ($request->has('settings.recipients')) {
                $ids = collect($request->array('settings.recipients'))->mapWithKeys(fn ($recipient) => [
                    $recipient['model_type'] => array_map('intval', array_values(array_unique($recipient['model_ids']))),
                ])->all();

                foreach ($this->getModelTypesFromNotifications() as $key => $config) {
                    $notification_type->auditSync("recipient_".Str::plural($key), $ids[$config['model']] ?? []);
                }
            }

            return $this->successResponse(
                new NotificationTypeResource($notification_type),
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
