<?php

namespace App\Http\Controllers;

use App\Jobs\RunAssistantTurn;
use App\Http\Requests\Assistant\Chat\AssistantChatConversationAllRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatConversationFindRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatMessageStoreRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatRunRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatSuggestionRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatTableRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatUsageRequest;
use App\Http\Resources\Assistant\Chat\AssistantChatConversationCollection;
use App\Http\Resources\Assistant\Chat\AssistantChatConversationResource;
use App\Http\Resources\Assistant\Chat\AssistantChatReplyResource;
use App\Http\Resources\Assistant\Chat\AssistantChatRunResource;
use App\Http\Resources\Assistant\Chat\AssistantChatSuggestionResource;
use App\Http\Resources\Assistant\Chat\AssistantChatTableResource;
use App\Http\Resources\Assistant\Chat\AssistantChatUsageResource;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use App\Mcp\McpFailure;
use App\Services\AssistantGuideService;
use App\Services\AssistantTableService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;

/**
 * @OA\Schema(
 *     schema="AssistantChatMessageRequest",
 *     type="object",
 *     required={"message"},
 *
 *     @OA\Property(property="conversation_id", type="string", nullable=true, maxLength=64, description="Conversación a la que pertenece el mensaje. Vacío para empezar una nueva; si se envía, debe ser una conversación de quien escribe.", example=null),
 *     @OA\Property(property="message", type="string", maxLength=2000, description="Lo que la persona le escribe a Blessi. Obligatorio salvo que se envíen imágenes (entonces el texto por defecto es «¿Qué es esto?»).", example="¿Qué tengo programado hoy en corte?"),
 *     @OA\Property(property="images", type="array", description="Hasta 3 imágenes (JPG, PNG, WebP o GIF, máximo 5 MB cada una). Si se envían, la petición va como `multipart/form-data` (`images[]`) y el mensaje se responde siempre con Sonnet. Las imágenes no se guardan: se borran al terminar el turno.", @OA\Items(type="string", format="binary")),
 *     @OA\Property(property="model", type="string", nullable=true, enum={"claude-sonnet-5-5", "claude-haiku-5-5"}, description="Modelo con el que se responde este mensaje (Sonnet o Haiku). Vacío usa el modelo por defecto.", example="claude-haiku-5-5")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatReply",
 *     type="object",
 *
 *     @OA\Property(property="conversation_id", type="string", nullable=true, description="Conversación del mensaje, nueva o existente.", example="0198f2c4-7a3e-7d1b-9c55-3d2f8a6b1e40"),
 *     @OA\Property(
 *         property="reply",
 *         type="object",
 *         @OA\Property(property="type", type="string", enum={"text"}, description="Forma en la que la interfaz pinta la respuesta.", example="text"),
 *         @OA\Property(property="text", type="string", description="Texto de la respuesta de Blessi.", example="Hola, soy Blessi. ¿En qué te ayudo hoy?"),
 *         @OA\Property(property="message_id", type="string", description="Mensaje de Blessi que lleva las tablas (solo si mostró alguna).", example="0198f2c4-7a3e-7d1b-9c55-3d2f8a6b1e41"),
 *         @OA\Property(property="tables", type="array", description="Tablas que Blessi mostró en esta respuesta (máximo 3).", @OA\Items(ref="#/components/schemas/AssistantChatTableSummary")),
 *         @OA\Property(property="links", type="array", description="Documentos y fotos que Blessi mostró en esta respuesta (máximo 6).", @OA\Items(ref="#/components/schemas/AssistantChatLink"))
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatTableSummary",
 *     type="object",
 *
 *     @OA\Property(property="index", type="integer", example=0),
 *     @OA\Property(property="title", type="string", example="Lotes programados en corte hoy"),
 *     @OA\Property(property="total", type="integer", description="Filas que tenía cuando Blessi respondió.", example=42),
 *     @OA\Property(property="truncated", type="boolean", description="true si la consulta tenía más filas que el tope (5.000).", example=false),
 *     @OA\Property(property="answered_at", type="string", format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatTable",
 *     type="object",
 *
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="columns", type="array", @OA\Items(type="string")),
 *     @OA\Property(property="rows", type="array", @OA\Items(type="array", @OA\Items(type="object"))),
 *     @OA\Property(property="total", type="integer", description="Filas de esta carga."),
 *     @OA\Property(property="truncated", type="boolean"),
 *     @OA\Property(property="original_total", type="integer", description="Filas cuando Blessi respondió."),
 *     @OA\Property(property="answered_at", type="string", format="date-time"),
 *     @OA\Property(property="loaded_at", type="string", format="date-time"),
 *     @OA\Property(property="refreshed", type="boolean", description="true si hubo que volver a ejecutar la consulta.")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatTableResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatTable"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatReplyResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatReply"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversationItem",
 *     type="object",
 *
 *     @OA\Property(property="id", type="string", example="0198f2c4-7a3e-7d1b-9c55-3d2f8a6b1e40"),
 *     @OA\Property(property="title", type="string", description="Primera frase de la persona, recortada.", example="¿Qué tengo programado hoy en corte?"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversationList",
 *     type="object",
 *
 *     @OA\Property(property="conversations", type="array", @OA\Items(ref="#/components/schemas/AssistantChatConversationItem")),
 *     @OA\Property(property="pagination", ref="#/components/schemas/PaginationMeta")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversationListResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatConversationList"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversationMessage",
 *     type="object",
 *
 *     @OA\Property(property="id", type="string"),
 *     @OA\Property(property="role", type="string", enum={"user","assistant"}),
 *     @OA\Property(property="text", type="string"),
 *     @OA\Property(property="tables", type="array", @OA\Items(ref="#/components/schemas/AssistantChatTableSummary")),
 *     @OA\Property(property="links", type="array", description="Documentos y fotos que Blessi mostró, con la dirección generada al abrir la conversación.", @OA\Items(ref="#/components/schemas/AssistantChatLink")),
 *     @OA\Property(property="created_at", type="string", format="date-time")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatLink",
 *     type="object",
 *
 *     @OA\Property(property="type", type="string", enum={"technical_sheet","process_sheet","production_order","photo_front","photo_back"}, example="technical_sheet"),
 *     @OA\Property(property="kind", type="string", enum={"pdf","photo"}, description="pdf: botón que abre o descarga el documento. photo: imagen que se dibuja en la burbuja.", example="pdf"),
 *     @OA\Property(property="label", type="string", example="Ficha técnica"),
 *     @OA\Property(property="reference", type="string", description="Referencia con su lote cuando aplica.", example="ZA462046-A"),
 *     @OA\Property(property="lot", type="string", nullable=true, example="A"),
 *     @OA\Property(property="file_name", type="string", nullable=true, example="TS-ZA462046-A.pdf"),
 *     @OA\Property(property="url", type="string", nullable=true, description="Los PDF llevan la firma permanente de siempre (sin vencimiento, como los códigos QR); las fotos, la dirección pública del almacenamiento. null si ya no hay permiso o dato (ver `error`)."),
 *     @OA\Property(property="error", type="string", nullable=true, example="No tienes permiso para ver este documento en Kanri. Pídeselo a un administrador.")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversation",
 *     type="object",
 *
 *     @OA\Property(property="id", type="string"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="messages", type="array", @OA\Items(ref="#/components/schemas/AssistantChatConversationMessage")),
 *     @OA\Property(property="pagination", ref="#/components/schemas/PaginationMeta")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatConversationResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatConversation"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatUsage",
 *     type="object",
 *
 *     @OA\Property(property="used", type="integer", example=4),
 *     @OA\Property(property="limit", type="integer", example=30),
 *     @OA\Property(property="resets_at", type="string", format="date-time", description="Medianoche, hora de Colombia.")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatUsageResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatUsage"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatQueued",
 *     type="object",
 *
 *     @OA\Property(property="conversation_id", type="string", example="0198f2c4-7a3e-7d1b-9c55-3d2f8a6b1e40"),
 *     @OA\Property(property="run_id", type="string", example="5f0a3c1e-9d4b-4e71-8c2a-1b7d6e5f4a30"),
 *     @OA\Property(property="channel", type="string", description="Canal privado donde llega el evento assistant.reply.", example="App.Models.User.2")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatQueuedResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatQueued"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatRun",
 *     type="object",
 *
 *     @OA\Property(property="run_id", type="string"),
 *     @OA\Property(property="conversation_id", type="string"),
 *     @OA\Property(property="status", type="string", enum={"queued","running","done","failed"}),
 *     @OA\Property(property="reply", type="object", nullable=true,
 *         @OA\Property(property="type", type="string", example="text"),
 *         @OA\Property(property="text", type="string")
 *     ),
 *     @OA\Property(property="usage", ref="#/components/schemas/AssistantChatUsage", nullable=true),
 *     @OA\Property(property="error", type="object", nullable=true,
 *         @OA\Property(property="message", type="string")
 *     )
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatRunResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatRun"),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatSuggestion",
 *     type="object",
 *
 *     @OA\Property(property="icon", type="string", example="calendar"),
 *     @OA\Property(property="title", type="string", example="Programación del día"),
 *     @OA\Property(property="description", type="string", example="Mira qué lotes hay programados hoy."),
 *     @OA\Property(property="question", type="string", example="¿Qué hay programado hoy en corte?")
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatSuggestionsResponse",
 *     type="object",
 *
 *     @OA\Property(property="data", type="object", @OA\Property(property="suggestions", type="array", @OA\Items(ref="#/components/schemas/AssistantChatSuggestion"))),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 */
class AssistantChatController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Post(
     *     path="/assistant/chat/messages",
     *     tags={"Assistant › Chat"},
     *     summary="Enviar un mensaje a Blessi",
     *     description="Recibe lo que la persona escribe, guarda la conversación a nombre de quien escribe y encola la respuesta de Blessi, que redacta Claude con la clave de la empresa. Responde 202 con `conversation_id` y `run_id`; la respuesta se recibe por el evento `assistant.reply` del canal privado del usuario o consultando `GET /assistant/chat/runs/{run_id}`. Solo se atiende un mensaje a la vez por persona.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/AssistantChatMessageRequest")),
     *
     *     @OA\Response(response=202, description="Mensaje recibido; la respuesta se prepara en segundo plano", @OA\JsonContent(ref="#/components/schemas/AssistantChatQueuedResponse")),
     *     @OA\Response(response=409, description="Blessi todavía está respondiendo el mensaje anterior."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=429, description="Llegó al tope de mensajes de hoy. Trae `data.reply.type = limit`, el texto y `resets_at`."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function message(AssistantChatMessageStoreRequest $request)
    {
        $user = $request->user();
        $service = new AssistantChatService();
        $conversation_id = $request->input('conversation_id');
        $is_new = ! $conversation_id;

        if ($service->limitReached($user)) {
            $usage = $service->usage($user);

            return response()->json([
                'data' => new AssistantChatReplyResource([
                    'conversation_id' => $conversation_id,
                    'reply' => ['type' => 'limit', 'text' => $service->limitText(), 'resets_at' => $usage['resets_at']],
                    'usage' => $usage,
                ]),
                'message' => $service->limitText(),
                'error' => true,
            ], 429);
        }

        $run_id = (string) Str::uuid();

        if (! $service->acquireRun($user, $run_id)) {
            return $this->errorResponse(['message' => 'Blessi todavía está respondiendo tu mensaje anterior. Espera un momento.'], 409);
        }

        $images = [];
        $text = trim((string) $request->input('message')) ?: '¿Qué es esto?';

        try {
            $images = app(AssistantAttachmentService::class)->store($request->file('images', []));

            if ($is_new) {
                $conversation_id = $service->startConversation($user, $text);
            }

            $service->putRun($run_id, ['user_id' => $user->id, 'conversation_id' => $conversation_id, 'status' => 'queued']);

            RunAssistantTurn::dispatch($run_id, $user->id, $conversation_id, $text, $is_new, $request->input('model'), $images);

            return response()->json([
                'data' => ['conversation_id' => $conversation_id, 'run_id' => $run_id, 'channel' => 'App.Models.User.'.$user->id],
                'message' => $this->getMessage('Success'),
                'error' => false,
            ], 202);
        } catch (\Throwable $e) {
            app(AssistantAttachmentService::class)->delete($images);
            $service->releaseRun($user, $run_id);

            if ($is_new && $conversation_id) {
                Conversation::query()->whereKey($conversation_id)->doesntHave('messages')->delete();
            }

            $service->logFailure($user, $e);

            return $this->errorResponse(['message' => 'No pude enviar tu mensaje en este momento. Intenta de nuevo.', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * @OA\Get(
     *     path="/assistant/chat/runs/{run_id}",
     *     tags={"Assistant › Chat"},
     *     summary="Consultar la respuesta de Blessi a un mensaje",
     *     description="Devuelve el estado (`queued`, `running`, `done` o `failed`) de la respuesta que Blessi prepara en segundo plano y, al terminar, el texto o el mensaje de error. Solo la persona que envió el mensaje puede consultarla; el estado dura 10 minutos.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="run_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Estado de la respuesta", @OA\JsonContent(ref="#/components/schemas/AssistantChatRunResponse")),
     *     @OA\Response(response=404, description="La respuesta no existe o ya venció."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function run(AssistantChatRunRequest $request, $run_id)
    {
        try {
            $run = (new AssistantChatService())->findRun($run_id);

            if (! $run || $run['user_id'] !== $request->user()->id) {
                return $this->errorResponse(['message' => 'La respuesta ya no está disponible.'], 404);
            }

            return $this->successResponse(
                new AssistantChatRunResource($run + ['run_id' => $run_id]),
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
     *     path="/assistant/chat/messages/{message_id}/tables/{index}",
     *     tags={"Assistant › Chat"},
     *     summary="Abrir una tabla de una respuesta de Blessi",
     *     description="Devuelve las columnas y todas las filas (hasta 5.000) de una de las tablas que Blessi mostró en un mensaje suyo. Usa las filas guardadas unos minutos; si ya vencieron, vuelve a ejecutar la consulta guardada con los permisos actuales de la persona (`refreshed = true`) y trae el total de cuando Blessi respondió (`original_total`, `answered_at`). Solo el dueño de la conversación.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Parameter(name="index", in="path", required=true, description="Posición de la tabla en el mensaje, desde 0 (máximo 3 por respuesta).", @OA\Schema(type="integer", minimum=0, maximum=2)),
     *
     *     @OA\Response(response=200, description="Tabla cargada", @OA\JsonContent(ref="#/components/schemas/AssistantChatTableResponse")),
     *     @OA\Response(response=404, description="El mensaje o la tabla no existen."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación o la consulta ya no es válida", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function table(AssistantChatTableRequest $request, $message_id, $index)
    {
        try {
            return $this->successResponse(
                new AssistantChatTableResource(app(AssistantTableService::class)->load($request->user(), $message_id, $request->integer('index'))),
                $this->getMessage('Success'),
                200
            );
        } catch (McpFailure $e) {
            return $this->errorResponse(['message' => $e->getMessage()], ($e->payload['type'] ?? null) === 'permission' ? 403 : 422);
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
     *     path="/assistant/chat/suggestions",
     *     tags={"Assistant › Chat"},
     *     summary="Preguntas sugeridas para quien consulta",
     *     description="Devuelve hasta 3 preguntas sugeridas que a esta persona sí le van a funcionar: salen de las guías de negocio, solo si tiene permiso para leer lo que piden, y se llenan con uno de sus procesos asignados (al azar). Siempre cierra con una pregunta general.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(response=200, description="Sugerencias cargadas", @OA\JsonContent(ref="#/components/schemas/AssistantChatSuggestionsResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function suggestions(AssistantChatSuggestionRequest $request)
    {
        try {
            return $this->successResponse(
                new AssistantChatSuggestionResource(app(AssistantGuideService::class)->suggestionsFor($request->user())),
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
     *     path="/assistant/chat/usage/me",
     *     tags={"Assistant › Chat"},
     *     summary="Consultar mi uso diario de Blessi",
     *     description="Devuelve cuántos mensajes ha enviado quien consulta hoy, su tope diario y cuándo se reinicia (medianoche, hora de Colombia).",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(response=200, description="Uso cargado", @OA\JsonContent(ref="#/components/schemas/AssistantChatUsageResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function usage(AssistantChatUsageRequest $request)
    {
        try {
            return $this->successResponse(
                new AssistantChatUsageResource((new AssistantChatService())->usage($request->user())),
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
     *     path="/assistant/chat/conversations",
     *     tags={"Assistant › Chat"},
     *     summary="Listar mis conversaciones con Blessi",
     *     description="Devuelve, de la más reciente a la más antigua, solo las conversaciones de quien consulta.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *
     *     @OA\Response(response=200, description="Conversaciones cargadas", @OA\JsonContent(ref="#/components/schemas/AssistantChatConversationListResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function conversations(AssistantChatConversationAllRequest $request)
    {
        try {
            $conversations = Conversation::query()
                ->where('participant_type', Conversation::participantType($request->user()))
                ->where('participant_id', Conversation::participantKey($request->user()))
                ->orderByDesc('updated_at')
                ->paginate($request->integer('per_page', 30));

            return $this->successResponse(
                new AssistantChatConversationCollection($conversations),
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
     *     path="/assistant/chat/conversations/{id}",
     *     tags={"Assistant › Chat"},
     *     summary="Abrir una conversación con Blessi",
     *     description="Devuelve los mensajes visibles (de la persona y de Blessi), del más antiguo al más reciente. Solo abre conversaciones propias.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *
     *     @OA\Response(response=200, description="Conversación cargada", @OA\JsonContent(ref="#/components/schemas/AssistantChatConversationResponse")),
     *     @OA\Response(response=404, description="La conversación no existe."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function conversation(AssistantChatConversationFindRequest $request, $id)
    {
        try {
            $conversation = Conversation::query()
                ->where('participant_type', Conversation::participantType($request->user()))
                ->where('participant_id', Conversation::participantKey($request->user()))
                ->findOrFail($id);

            $messages = $conversation->messages()
                ->select(['id', 'role', 'content', 'attachments', 'meta', 'created_at'])
                ->whereIn('role', ['user', 'assistant'])
                ->where('status', 'completed')
                ->where('content', '!=', '')
                ->orderBy('id')
                ->paginate($request->integer('per_page', 100));

            return $this->successResponse(
                new AssistantChatConversationResource(['conversation' => $conversation, 'messages' => $messages]),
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
