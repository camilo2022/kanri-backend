<?php

namespace App\Http\Controllers;

use App\Events\NotificationRead;
use App\Http\Requests\Notification\NotificationAllRequest;
use App\Http\Requests\Notification\NotificationUpdateAllRequest;
use App\Http\Requests\Notification\NotificationUpdateRequest;
use App\Http\Resources\Notification\NotificationCollection;
use App\Http\Resources\Notification\NotificationResource;
use App\Models\Notification;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Notification",
 *     description="Endpoints para gestionar las notificaciones del usuario"
 * )
 *
 * @OA\Schema(
 *     schema="Notification",
 *     type="object",
 *     @OA\Property(property="id", type="integer", example=15),
 *     @OA\Property(property="notification_type_id", type="integer", example=1100),
 *     @OA\Property(property="user_id", type="integer", example=3),
 *     @OA\Property(property="channel", type="string", example="Sistema"),
 *     @OA\Property(property="title", type="string", example="Ficha técnica aprobada"),
 *     @OA\Property(property="message", type="string", description="HTML ya armado, con los valores de las variables escapados.", example="<p>La ficha técnica <strong>BO001</strong> fue aprobada.</p>"),
 *     @OA\Property(property="path", type="string", nullable=true, description="Pantalla a la que lleva.", example="/technical_sheets"),
 *     @OA\Property(property="model_type", type="string", nullable=true, example="App\Models\TechnicalSheet"),
 *     @OA\Property(property="model_id", type="integer", nullable=true, example=212),
 *     @OA\Property(property="status", type="string", enum={"Pendiente", "Enviada", "Fallida"}, example="Enviada"),
 *     @OA\Property(property="sent_at", type="string", nullable=true, example="2026-12-02 09:15:00"),
 *     @OA\Property(property="read_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="created_at", type="string", example="2026-12-02 09:15:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-02 09:15:00"),
 *     @OA\Property(property="notification_type", type="object", description="Tipo de notificación con su configuración (icono y color en `settings`).", example={"id": 1100, "name": "FICHA TÉCNICA APROBADA", "settings": {"icon": "FaClipboardCheck", "color": "#16A34A"}})
 * )
 *
 * @OA\Schema(
 *     schema="NotificationResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="notification", ref="#/components/schemas/Notification")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="NotificationListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="notifications", type="array", @OA\Items(ref="#/components/schemas/Notification")),
 *         @OA\Property(
 *             property="meta",
 *             type="object",
 *             @OA\Property(property="pagination", ref="#/components/schemas/PaginationMeta"),
 *             @OA\Property(property="unread", type="integer", description="Notificaciones del usuario sin leer, sin importar la página.", example=4)
 *         )
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 */
class NotificationController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/notifications/all",
     *     tags={"Notification"},
     *     summary="Listar mis notificaciones",
     *     description="Solo las del usuario autenticado, de la más reciente a la más antigua, 10 por página por defecto. `meta.unread` trae el total sin leer.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Registros por página (1 a 100).", @OA\Schema(type="integer", example=10)),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Response(
     *         response=200,
     *         description="Notificaciones cargadas correctamente",
     *         @OA\JsonContent(ref="#/components/schemas/NotificationListResponse")
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Parámetros de consulta inválidos.",
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"per_page": "Registros por pagina.", "page": "N° de pagina."},
     *                 "errors": {"per_page": {"Debe ser un valor numérico."}}
     *             }
     *         )
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(NotificationAllRequest $request)
    {
        try {
            $notification = Notification::with(['notification_type'])
                ->where('user_id', $request->user()->id)
                ->where('status', Notification::SENT)
                ->orderByDesc('created_at')
                ->orderByDesc('id');

            $notification = $notification->paginate($request->integer('per_page', 10));

            return $this->successResponse(
                new NotificationCollection($notification),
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
     *     path="/notifications/update/{id}",
     *     tags={"Notification"},
     *     summary="Marcar una notificación como leída",
     *     description="Solo funciona con las notificaciones del propio usuario. Si ya estaba leída, conserva su fecha de lectura.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(
     *         response=200,
     *         description="Notificación marcada como leída",
     *         @OA\JsonContent(ref="#/components/schemas/NotificationResponse")
     *     ),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(NotificationUpdateRequest $request, $id)
    {
        try {
            $notification = Notification::with(['notification_type'])->findOrFail($id);

            if (! $notification->read_at) {
                $notification->read_at = now();
                $notification->save();

                NotificationRead::dispatch($notification->user_id, [$notification->id]);
            }

            return $this->successResponse(
                new NotificationResource($notification),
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
     *     path="/notifications/update_all",
     *     tags={"Notification"},
     *     summary="Marcar todas mis notificaciones como leídas",
     *     description="Marca las del usuario autenticado y devuelve la primera página ya actualizada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="per_page", in="query", required=false, description="Registros de la primera página devuelta (1 a 100).", @OA\Schema(type="integer", example=10)),
     *     @OA\Response(
     *         response=200,
     *         description="Notificaciones marcadas como leídas",
     *         @OA\JsonContent(ref="#/components/schemas/NotificationListResponse")
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Parámetros de consulta inválidos.",
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"per_page": "Registros por pagina."},
     *                 "errors": {"per_page": {"Debe ser un valor numérico."}}
     *             }
     *         )
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update_all(NotificationUpdateAllRequest $request)
    {
        try {
            Notification::where('user_id', $request->user()->id)
                ->where('status', Notification::SENT)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            NotificationRead::dispatch($request->user()->id, [], true);

            $notification = Notification::with(['notification_type'])
                ->where('user_id', $request->user()->id)
                ->where('status', Notification::SENT)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($request->integer('per_page', 10));

            return $this->successResponse(
                new NotificationCollection($notification),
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
