<?php

namespace App\Http\Controllers;

use App\Exceptions\AssistantActionInvalid;
use App\Http\Requests\Assistant\Chat\AssistantChatActionCancelRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatActionConfirmRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatAttachmentRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatConversationAllRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatConversationDeleteRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatConversationFindRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatMessageStoreRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatRunCancelRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatRunRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatSuggestionRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatTableRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatTransferRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatUsageRequest;
use App\Http\Resources\Assistant\Chat\AssistantChatConversationCollection;
use App\Http\Resources\Assistant\Chat\AssistantChatConversationResource;
use App\Http\Resources\Assistant\Chat\AssistantChatQueuedResource;
use App\Http\Resources\Assistant\Chat\AssistantChatReplyResource;
use App\Http\Resources\Assistant\Chat\AssistantChatRunResource;
use App\Http\Resources\Assistant\Chat\AssistantChatSuggestionResource;
use App\Http\Resources\Assistant\Chat\AssistantChatTableResource;
use App\Http\Resources\Assistant\Chat\AssistantChatUsageResource;
use App\Jobs\RunAssistantTurn;
use App\Mcp\McpFailure;
use App\Services\AssistantActionService;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use App\Services\AssistantClarificationService;
use App\Services\AssistantGuideService;
use App\Services\AssistantTableService;
use App\Services\AssistantTransferService;
use App\Support\FailedTurnFilter;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;

/**
 * @OA\Schema(
 *     schema="AssistantChatMessageRequest",
 *     type="object",
 *
 *     @OA\Property(property="conversation_id", type="string", nullable=true, maxLength=64, description="Conversación a la que pertenece el mensaje. Vacío para empezar una nueva; si se envía, debe ser una conversación de quien escribe.", example=null),
 *     @OA\Property(property="message", type="string", maxLength=2000, description="Lo que la persona le escribe a Blessi. Obligatorio salvo que se envíen adjuntos (imágenes o archivos); sin texto el mensaje es «¿Qué es esto?».", example="¿Qué tengo programado hoy en corte?"),
 *     @OA\Property(property="clarification_reply", type="boolean", nullable=true, description="true cuando el mensaje responde la tarjeta de aclaración que Blessi acaba de mostrar (la última respuesta de la conversación trae `clarification`). Esa respuesta no cuenta en el límite diario de mensajes ni se bloquea si el límite ya se alcanzó.", example=false),
 *     @OA\Property(property="clarification_answers", type="array", nullable=true, description="Lo que la persona eligió en la tarjeta de aclaración (solo con `clarification_reply = true`): por cada pregunta, su posición (`question`), las posiciones de las opciones elegidas (`options`) o su propia respuesta escrita (`text`, máximo 120 caracteres). Con adjuntos va como texto JSON. Sirve para guardar la elección como dato en el mensaje; si no llega, el mensaje funciona igual con el texto de `message`.", @OA\Items(type="object")),
 *     @OA\Property(property="context", type="string", nullable=true, maxLength=500, description="Datos de la pantalla que acompañan al mensaje (por ejemplo ids de proceso o fechas ISO de una tarjeta con opciones). Claude los recibe junto al mensaje, pero no se guardan en el historial ni se muestran: el mensaje queda solo con su texto.", example="proceso CORTE = id 918; fecha 2026-12-11"),
 *     @OA\Property(property="images", type="array", description="Imágenes (JPG, PNG, WebP o GIF, máximo 5 MB cada una y 6.000 px por lado). Si se envían adjuntos, la petición va como `multipart/form-data` (`images[]` y `files[]`) y el mensaje se responde siempre con Sonnet. Máximo 3 adjuntos por mensaje entre imágenes y archivos y 15 MB en total (valores en `config/assistant_chat.php`). Los adjuntos se guardan 7 días: se pueden volver a ver con `GET /assistant/chat/messages/{message_id}/attachments/{index}`.", @OA\Items(type="string", format="binary")),
 *     @OA\Property(property="files", type="array", description="Archivos: PDF (máximo 10 MB cada uno y 20 páginas sumando todos los PDF del mensaje; los escaneados se permiten) o Excel/CSV (`.xlsx`, `.xls`, `.csv`, máximo 2 MB, 2.000 filas en total y 30 columnas; se leen todas las hojas con datos y se convierten a texto). Un PDF con contraseña para abrirlo, o que no se pueda leer (no se logra contar sus páginas), se rechaza con 422 y un mensaje para mostrar; uno con solo restricciones (copiar, imprimir) se acepta. El tipo se decide por el contenido del archivo, no por su nombre; un `.csv` solo se acepta si el contenido es texto, y los `.txt`, `.json` y otros textos se rechazan con 422. Entre imágenes y archivos, máximo 3 adjuntos por mensaje y 15 MB en total.", @OA\Items(type="string", format="binary")),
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
 *         @OA\Property(property="type", type="string", enum={"text","limit"}, description="`text`: respuesta normal. `limit`: la persona llegó al tope de mensajes de hoy (solo en la respuesta 429, con `resets_at`).", example="text"),
 *         @OA\Property(property="text", type="string", description="Texto de la respuesta de Blessi.", example="Hola, soy Blessi. ¿En qué te ayudo hoy?"),
 *         @OA\Property(property="resets_at", type="string", format="date-time", nullable=true, description="Solo con `type = limit`: cuándo se reinicia el contador (medianoche, hora de Colombia)."),
 *         @OA\Property(property="clarification", ref="#/components/schemas/AssistantChatClarification", nullable=true, description="Tarjeta de preguntas con opciones que Blessi pide antes de responder (solo si la pidió)."),
 *         @OA\Property(property="message_id", type="string", description="Mensaje de Blessi que lleva las tablas (solo si mostró alguna).", example="0198f2c4-7a3e-7d1b-9c55-3d2f8a6b1e41"),
 *         @OA\Property(property="tables", type="array", description="Tablas que Blessi mostró en esta respuesta (máximo 3).", @OA\Items(ref="#/components/schemas/AssistantChatTableSummary")),
 *         @OA\Property(property="links", type="array", description="Documentos y fotos que Blessi mostró en esta respuesta (máximo 6).", @OA\Items(ref="#/components/schemas/AssistantChatLink"))
 *     ),
 *     @OA\Property(property="usage", ref="#/components/schemas/AssistantChatUsage", nullable=true)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatClarification",
 *     type="object",
 *     description="Aclaración que pide Blessi (herramienta `ask_clarification`): de 1 a 3 preguntas con 2 a 4 opciones. Se responde enviando un mensaje con `clarification_reply = true`.",
 *
 *     @OA\Property(property="intro", type="string", example="Para darte el dato exacto, dime esto:"),
 *     @OA\Property(property="questions", type="array", @OA\Items(type="object",
 *         @OA\Property(property="question", type="string", example="¿La curva en total o por lote?"),
 *         @OA\Property(property="chip", type="string", example="Curva"),
 *         @OA\Property(property="multiple", type="boolean"),
 *         @OA\Property(property="default", type="integer", description="Posición (desde 0) de la opción por defecto.", example=0),
 *         @OA\Property(property="options", type="array", @OA\Items(type="object", @OA\Property(property="label", type="string", example="Total"), @OA\Property(property="description", type="string", nullable=true)))
 *     ))
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatLimitResponse",
 *     type="object",
 *     description="Respuesta 429 cuando la persona llegó al tope de mensajes de hoy (el tope se configura con `ASSISTANT_CHAT_MESSAGES_PER_DAY`).",
 *     example={"data": {"conversation_id": null, "reply": {"type": "limit", "text": "Llegaste al tope de consultas de hoy. Se reinicia a la medianoche.", "resets_at": "2026-12-13T00:00:00-05:00"}, "usage": {"used": 100, "limit": 100, "resets_at": "2026-12-13T00:00:00-05:00"}}, "message": "Llegaste al tope de consultas de hoy. Se reinicia a la medianoche.", "error": true},
 *
 *     @OA\Property(property="data", ref="#/components/schemas/AssistantChatReply"),
 *     @OA\Property(property="message", type="string"),
 *     @OA\Property(property="error", type="boolean", example=true)
 * )
 *
 * @OA\Schema(
 *     schema="AssistantChatTableSummary",
 *     type="object",
 *
 *     @OA\Property(property="index", type="integer", example=0),
 *     @OA\Property(property="title", type="string", example="Lotes programados en corte hoy"),
 *     @OA\Property(property="total", type="integer", description="Filas que tenía cuando Blessi respondió.", example=42),
 *     @OA\Property(property="display", type="string", enum={"inline","window"}, description="Cómo se muestra: `inline` (hasta 10 filas, la tabla va directo bajo la respuesta, sin buscador ni ampliar, con botón de Excel) o `window` (solo una tarjeta con el título y «N filas»; los datos se piden al abrir la ventana con buscador, orden y Excel). Siempre viene: en mensajes guardados antes de existir se calcula con `total`.", example="window"),
 *     @OA\Property(property="available", type="boolean", description="false cuando las filas ya no están guardadas (pasaron los días de conservación o el mensaje es anterior a que se guardaran): la pantalla muestra la tarjeta «ya no está disponible» sin pedir la tabla."),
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
 *     @OA\Property(property="groups", type="array", description="Columnas con un título común: la tabla se dibuja con el encabezado en dos filas (el título del grupo arriba y las columnas debajo; las demás columnas ocupan las dos filas) y las columnas de un grupo se muestran juntas.", @OA\Items(type="object",
 *         @OA\Property(property="title", type="string", example="Curva"),
 *         @OA\Property(property="columns", type="array", @OA\Items(type="string"), example={"T06","T08","T10"})
 *     )),
 *     @OA\Property(property="merge", type="array", description="Primeras columnas que se combinan (rowspan) cuando su valor se repite en filas seguidas; se calcula sobre las filas visibles. En el Excel cada fila lleva su valor.", @OA\Items(type="string")),
 *     @OA\Property(property="rows", type="array", @OA\Items(type="array", @OA\Items(type="object"))),
 *     @OA\Property(property="total", type="integer", description="Filas de la tabla."),
 *     @OA\Property(property="truncated", type="boolean"),
 *     @OA\Property(property="original_total", type="integer", description="Filas cuando Blessi respondió (igual a total)."),
 *     @OA\Property(property="answered_at", type="string", format="date-time"),
 *     @OA\Property(property="loaded_at", type="string", format="date-time", description="Igual a answered_at: las filas son las de la respuesta."),
 *     @OA\Property(property="refreshed", type="boolean", description="Siempre false: la consulta no se vuelve a ejecutar.")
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
 *     @OA\Property(property="attachments", type="array", description="Adjuntos que la persona envió con el mensaje. Se pueden ver (`GET /assistant/chat/messages/{message_id}/attachments/{index}`) mientras `available` sea verdadero, hasta `available_until`.", @OA\Items(type="object",
 *         @OA\Property(property="kind", type="string", enum={"image","pdf","excel"}),
 *         @OA\Property(property="name", type="string", example="lista.xlsx"),
 *         @OA\Property(property="available", type="boolean"),
 *         @OA\Property(property="available_until", type="string", format="date", nullable=true, example="2026-12-18")
 *     )),
 *     @OA\Property(property="clarification", type="object", nullable=true, description="Aclaración que pidió Blessi (herramienta ask_clarification): tarjeta de 1 a 3 preguntas con opciones. Si es la última respuesta de la conversación y la persona aún no contesta, está pendiente.",
 *         @OA\Property(property="intro", type="string", example="Para darte el dato exacto, dime esto:"),
 *         @OA\Property(property="questions", type="array", @OA\Items(type="object",
 *             @OA\Property(property="question", type="string", example="¿La curva en total o por lote?"),
 *             @OA\Property(property="chip", type="string", example="Curva"),
 *             @OA\Property(property="multiple", type="boolean"),
 *             @OA\Property(property="default", type="integer", description="Posición (desde 0) de la opción por defecto.", example=0),
 *             @OA\Property(property="options", type="array", @OA\Items(type="object", @OA\Property(property="label", type="string", example="Total"), @OA\Property(property="description", type="string", nullable=true)))
 *         ))
 *     ),
 *     @OA\Property(property="clarification_answers", type="array", nullable=true, description="En el mensaje de la persona que respondió una aclaración: lo que eligió, como lo mandó. La pantalla no dibuja ese mensaje como burbuja: marca la tarjeta anterior como respondida con estas opciones. Los mensajes anteriores a este campo no lo traen y se ven como un mensaje normal.", @OA\Items(type="object",
 *         @OA\Property(property="question", type="integer", description="Posición (desde 0) de la pregunta en la tarjeta.", example=0),
 *         @OA\Property(property="options", type="array", description="Posiciones (desde 0) de las opciones elegidas; vacío si escribió su propia respuesta.", @OA\Items(type="integer", example=1)),
 *         @OA\Property(property="text", type="string", nullable=true, description="Respuesta escrita por la persona («Otra respuesta»).")
 *     )),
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
 *     @OA\Property(property="limit", type="integer", description="Mensajes por día por persona (se configura con `ASSISTANT_CHAT_MESSAGES_PER_DAY`).", example=100),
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
 *     @OA\Property(property="conversation_id", type="string", description="Conversación del turno. Viene siempre (también en `queued`, `running` y `failed`): guárdala apenas llegue el 202 para que «Reintentar» use la misma conversación."),
 *     @OA\Property(property="status", type="string", enum={"queued","running","done","failed"}, description="`queued`: espera en la cola (la pantalla muestra «En cola, ya casi…»). `running`: Blessi está respondiendo. `done`: hay `reply`. `failed`: hay `error.message` para mostrar con «Reintentar»."),
 *     @OA\Property(property="reply", type="object", nullable=true, description="Solo con `status = done`.",
 *         @OA\Property(property="type", type="string", example="text"),
 *         @OA\Property(property="text", type="string"),
 *         @OA\Property(property="message_id", type="string", description="Mensaje de Blessi que lleva las tablas, los enlaces o la aclaración (solo si hay alguno)."),
 *         @OA\Property(property="tables", type="array", @OA\Items(ref="#/components/schemas/AssistantChatTableSummary")),
 *         @OA\Property(property="links", type="array", @OA\Items(ref="#/components/schemas/AssistantChatLink")),
 *         @OA\Property(property="clarification", ref="#/components/schemas/AssistantChatClarification", nullable=true)
 *     ),
 *     @OA\Property(property="usage", ref="#/components/schemas/AssistantChatUsage", nullable=true),
 *     @OA\Property(property="error", type="object", nullable=true, description="Solo con `status = failed`. Ejemplos: «La consulta tomó demasiado tiempo. Intenta acotarla: un proceso, una fecha o menos referencias.», «Uno de los PDF está protegido con contraseña…», «El asistente está ocupado, intenta en un minuto.»",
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
 *     @OA\Property(property="question", type="string", example="¿Qué hay programado hoy en corte?", description="Pregunta lista para enviar (se usa cuando la tarjeta no trae `flow`)."),
 *     @OA\Property(property="flow", type="object", nullable=true, description="Opciones que la pantalla muestra antes de enviar, sin pasar por Claude. `template` lleva `{clave}` donde va el `text` de la opción elegida en cada paso (`steps[].key`). Tipos de paso: `choice` (opciones; `depends_on` filtra las opciones por `process` del paso indicado), `date` (opciones con `text`, `from` y `to`; la opción `custom` abre un calendario y su texto se arma con `custom_text`) y `text` (cuadro de texto validado con `pattern`; `error` es el mensaje).",
 *         @OA\Property(property="template", type="string", example="¿Qué hay programado en {proceso} para {fecha}, agrupado por {agrupar}?"),
 *         @OA\Property(property="steps", type="array", @OA\Items(type="object",
 *             @OA\Property(property="key", type="string", example="proceso"),
 *             @OA\Property(property="type", type="string", enum={"choice","date","text"}),
 *             @OA\Property(property="label", type="string", example="Proceso"),
 *             @OA\Property(property="default", type="string", nullable=true, example="hoy"),
 *             @OA\Property(property="depends_on", type="string", nullable=true),
 *             @OA\Property(property="options", type="array", @OA\Items(type="object",
 *                 @OA\Property(property="value", type="string", example="918"),
 *                 @OA\Property(property="label", type="string", example="CORTE"),
 *                 @OA\Property(property="text", type="string", example="CORTE (proceso 918)"),
 *                 @OA\Property(property="process", type="string", nullable=true),
 *                 @OA\Property(property="from", type="string", format="date", nullable=true),
 *                 @OA\Property(property="to", type="string", format="date", nullable=true),
 *                 @OA\Property(property="custom", type="boolean", nullable=true)
 *             )),
 *             @OA\Property(property="custom_text", type="string", nullable=true, example="el {fecha_larga} ({fecha_iso})"),
 *             @OA\Property(property="placeholder", type="string", nullable=true),
 *             @OA\Property(property="pattern", type="string", nullable=true),
 *             @OA\Property(property="error", type="string", nullable=true)
 *         ))
 *     )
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
     *     description="Recibe lo que la persona escribe, guarda la conversación a nombre de quien escribe y encola la respuesta de Blessi, que redacta Claude con la clave de la empresa. Responde 202 con `conversation_id` y `run_id`; la respuesta se recibe por el evento `assistant.reply` del canal privado del usuario o consultando `GET /assistant/chat/runs/{run_id}`. Solo se atiende un mensaje a la vez por persona: mientras haya un turno en cola o respondiendo, otro envío recibe 409. Con adjuntos (`images[]`, `files[]`) la petición es `multipart/form-data`; los límites (3 adjuntos, 5 MB por imagen, 10 MB y 20 páginas por PDF, 2 MB por Excel, 15 MB en total) están en la descripción de cada campo.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(required=true,
     *
     *         @OA\JsonContent(ref="#/components/schemas/AssistantChatMessageRequest"),
     *
     *         @OA\MediaType(mediaType="multipart/form-data", @OA\Schema(ref="#/components/schemas/AssistantChatMessageRequest"))
     *     ),
     *
     *     @OA\Response(response=202, description="Mensaje recibido; la respuesta se prepara en segundo plano. Guarda de inmediato el `conversation_id`.", @OA\JsonContent(ref="#/components/schemas/AssistantChatQueuedResponse")),
     *     @OA\Response(response=409, description="Blessi todavía está respondiendo (o tiene en cola) el mensaje anterior de esta persona.", @OA\JsonContent(example={"message": "Blessi todavía está respondiendo tu mensaje anterior. Espera un momento.", "error": true})),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación. Los adjuntos devuelven el texto listo para mostrar en `errors.files` o `errors.images`: más páginas de las permitidas («Los PDF suman 25 páginas y el máximo es 20 por mensaje.»), PDF cuyas páginas no se pueden contar («No pude leer cuántas páginas tiene «x.pdf»…»), PDF con contraseña para abrirlo (««x.pdf» está protegido con contraseña…»), adjuntos que suman más del tope total («Los adjuntos suman más de 15 MB por mensaje…»), Excel con demasiadas filas o columnas, o una conversación que no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse", example={"message": "Error de validación.", "errors": {"files": {"«informe.pdf» está protegido con contraseña. Quítale la protección (o ábrelo e imprímelo como un PDF nuevo) y vuelve a enviarlo."}}, "error": true})),
     *     @OA\Response(response=429, description="Llegó al tope de mensajes de hoy. Trae `data.reply.type = limit`, el texto y `resets_at`. Responder una aclaración (`clarification_reply = true`) no cuenta ni se bloquea por el tope.", @OA\JsonContent(ref="#/components/schemas/AssistantChatLimitResponse")),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function message(AssistantChatMessageStoreRequest $request)
    {
        $user = $request->user();
        $service = new AssistantChatService;
        $conversation_id = $request->input('conversation_id');
        $is_new = ! $conversation_id;

        $free = $request->boolean('clarification_reply') && $conversation_id && app(AssistantClarificationService::class)->pending($conversation_id);

        if (! $free && $service->limitReached($user)) {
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
            if ($is_new) {
                $conversation_id = $service->startConversation($user, $text);
            }

            $images = app(AssistantAttachmentService::class)->store($user->id, $conversation_id, $request->file('images', []), $request->file('files', []), $request->prepared);

            $service->putRun($run_id, ['user_id' => $user->id, 'conversation_id' => $conversation_id, 'status' => 'queued']);

            RunAssistantTurn::dispatch($run_id, $user->id, $conversation_id, $text, $is_new, $request->input('model'), $images, $request->input('context'), $free, $request->input('clarification_answers'));

            return $this->successResponse(
                new AssistantChatQueuedResource(['conversation_id' => $conversation_id, 'run_id' => $run_id, 'channel' => 'App.Models.User.'.$user->id]),
                $this->getMessage('Success'),
                202
            );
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
     *     description="Devuelve el estado (`queued`, `running`, `done` o `failed`) de la respuesta que Blessi prepara en segundo plano y, al terminar, el texto o el mensaje de error. Solo la persona que envió el mensaje puede consultarla; el estado dura 10 minutos. `conversation_id` viene en todos los estados, también en `failed`. Se consulta cada 2 s mientras no sea `done` o `failed`.",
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
            $run = (new AssistantChatService)->findRun($run_id);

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
     *     description="Devuelve las columnas y todas las filas (hasta 5.000) de una de las tablas que Blessi mostró en un mensaje suyo. Son las filas que se guardaron al responder: la tabla se ve siempre como se respondió y la consulta no se vuelve a ejecutar. Las filas se conservan `table_days` días (90); después, o si la conversación se eliminó, responde 404 («ya no está disponible»). Solo el dueño de la conversación.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Parameter(name="index", in="path", required=true, description="Posición de la tabla en el mensaje, desde 0 (máximo 3 por respuesta).", @OA\Schema(type="integer", minimum=0, maximum=2)),
     *
     *     @OA\Response(response=200, description="Tabla cargada", @OA\JsonContent(ref="#/components/schemas/AssistantChatTableResponse")),
     *     @OA\Response(response=404, description="El mensaje o la tabla no existen, o la tabla ya no está disponible (sus filas se borraron)."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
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
     *     path="/assistant/chat/messages/{message_id}/attachments/{index}",
     *     tags={"Assistant › Chat"},
     *     summary="Ver un adjunto enviado a Blessi",
     *     description="Devuelve el archivo (imagen, PDF o Excel/CSV) que la persona adjuntó en uno de sus mensajes. Los adjuntos se guardan en una carpeta privada durante `ASSISTANT_CHAT_ATTACHMENT_DAYS` días (7 por defecto) y después se borran: pasado ese tiempo responde 404. Solo el dueño de la conversación puede verlo.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, description="Id del mensaje de la persona.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="index", in="path", required=true, description="Posición del adjunto dentro del mensaje (desde 0).", @OA\Schema(type="integer", minimum=0, maximum=2)),
     *
     *     @OA\Response(response=200, description="Archivo del adjunto", @OA\MediaType(mediaType="application/octet-stream", @OA\Schema(type="string", format="binary"))),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=404, description="El adjunto ya no está disponible o no existe"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function attachment(AssistantChatAttachmentRequest $request, $message_id, $index)
    {
        try {
            $user = $request->user();
            $conversation = Conversation::query()
                ->where('participant_type', Conversation::participantType($user))
                ->where('participant_id', Conversation::participantKey($user))
                ->whereHas('messages', fn ($query) => $query->whereKey($message_id))
                ->first();
            $message = $conversation?->messages()->where('role', 'user')->find($message_id);
            $stored = collect($message?->attachments)->values()->get($request->integer('index'));
            $path = $stored ? app(AssistantAttachmentService::class)->resolve($user->id, $conversation->id, $stored['path'] ?? null) : null;

            if (! $path) {
                return $this->errorResponse(['message' => 'El adjunto ya no está disponible.'], 404);
            }

            return response()->file($path, ['Cache-Control' => 'private, no-store']);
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
     *     description="Devuelve hasta 3 preguntas sugeridas que a esta persona sí le van a funcionar: salen de las guías de negocio, solo si tiene permiso para leer lo que piden, y se llenan con uno de sus procesos asignados (al azar). Siempre cierra con una pregunta general. Cada tarjeta puede traer `flow`: los pasos (`steps`) y sus opciones, que la pantalla muestra antes de enviar, sin pasar por Claude (0 tokens); `template` y las opciones elegidas arman la pregunta, y los datos internos (ids, fechas) viajan en el campo `context` de `POST /assistant/chat/messages`.",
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
                new AssistantChatUsageResource((new AssistantChatService)->usage($request->user())),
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
     *     description="Devuelve, de la más reciente a la más antigua, solo las conversaciones de quien consulta que tienen al menos una respuesta de Blessi. Una conversación cuyo primer mensaje falló no aparece (se borra sola a las 24 horas), aunque la conversación activa en pantalla sigue abierta por su id.",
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
                ->whereHas('messages', fn ($messages) => $messages->where('role', 'assistant')->where('status', 'completed')->where('content', '!=', ''))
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
     * @OA\Delete(
     *     path="/assistant/chat/conversations/{id}",
     *     tags={"Assistant › Chat"},
     *     summary="Eliminar una conversación con Blessi",
     *     description="Borra de forma definitiva una conversación de quien consulta: sus mensajes, los archivos que adjuntó y las filas guardadas de las tablas que Blessi mostró. No se puede recuperar. No borra nada de lo que Blessi haya hecho en Kanri desde esa conversación (programaciones, traslados) ni devuelve mensajes al límite diario. No se puede eliminar mientras Blessi está respondiendo en ella.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Conversación eliminada", @OA\JsonContent(
     *
     *         @OA\Property(property="data", type="object"),
     *         @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *         @OA\Property(property="error", type="boolean", example=false)
     *     )),
     *
     *     @OA\Response(response=404, description="La conversación no existe."),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=422, description="Error de validación o Blessi está respondiendo en la conversación", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete_conversation(AssistantChatConversationDeleteRequest $request, $id)
    {
        try {
            $conversation = Conversation::query()
                ->where('participant_type', Conversation::participantType($request->user()))
                ->where('participant_id', Conversation::participantKey($request->user()))
                ->findOrFail($id);

            foreach ($conversation->messages()->whereNotNull('meta')->get(['id', 'meta']) as $message) {
                app(AssistantTableService::class)->forgetTables($message->meta);
            }

            app(AssistantAttachmentService::class)->purgeConversation((int) $conversation->participant_id, $conversation->id);
            $conversation->messages()->delete();
            $conversation->delete();

            return $this->successResponse(
                ['id' => $id],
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
     *     description="Devuelve los mensajes visibles (de la persona y de Blessi), del más antiguo al más reciente, sin los turnos que fallaron (la respuesta a medias ni la pregunta que la originó). Cada mensaje trae sus adjuntos (`available` y `available_until`), tablas, enlaces y la aclaración pendiente. Solo abre conversaciones propias; una conversación sin respuestas se abre igual, con la lista de mensajes vacía.",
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

            $messages = FailedTurnFilter::apply($conversation->messages())
                ->select(['agent_conversation_messages.id', 'role', 'content', 'attachments', 'meta', 'created_at'])
                ->whereIn('role', ['user', 'assistant'])
                ->where('content', '!=', '')
                ->orderBy('agent_conversation_messages.id')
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

    /**
     * @OA\Post(
     *     path="/assistant/chat/messages/{message_id}/action/confirm",
     *     tags={"Assistant › Chat"},
     *     summary="Confirmar la acción que propuso Blessi",
     *     description="Ejecuta la acción de la tarjeta del mensaje (aprobar o rechazar un traslado) con la misma ruta, los mismos permisos y las mismas reglas que la pantalla; en la auditoría el origen es «Asistente». No pasa por Claude y no cuenta en el límite diario de mensajes. `ticket` es el de la tarjeta. Al aprobar se pueden mandar `quantities` (las cantidades aceptadas por talla; ninguna puede superar lo enviado) y `observation`; al rechazar `observation` es obligatoria. La tarjeta pasa a `confirmed` o, si la ruta no la acepta (por ejemplo el traslado ya no está pendiente), a `error`; nunca vuelve a `pending`. Una tarjeta que ya se resolvió o venció devuelve su estado sin ejecutar nada.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, description="Mensaje de Blessi que trae la tarjeta.", @OA\Schema(type="string")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"ticket"},
     *
     *             @OA\Property(property="ticket", type="string", description="Ticket de la tarjeta (viene en la propia tarjeta)."),
     *             @OA\Property(property="quantities", type="array", nullable=true, description="Solo al aprobar: cantidades aceptadas por talla.", @OA\Items(type="object", @OA\Property(property="size_id", type="integer"), @OA\Property(property="quantity", type="integer", minimum=0))),
     *             @OA\Property(property="observation", type="string", nullable=true, maxLength=255),
     *             example={"ticket": "q8Zr…", "quantities": {{"size_id": 101, "quantity": 12}}, "observation": "LLEGARON 12"}
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="La tarjeta con su estado final (`confirmed`, `error`, `expired` o el que ya tenía).", @OA\JsonContent(type="object", @OA\Property(property="data", type="object"), @OA\Property(property="message", type="string"), @OA\Property(property="error", type="boolean"))),
     *     @OA\Response(response=422, description="Lo editado no es válido (cantidad mayor a la enviada, falta el motivo del rechazo) o la tarjeta no existe; el ticket no se gasta.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function confirm(AssistantChatActionConfirmRequest $request, $message_id)
    {
        try {
            $card = app(AssistantActionService::class)->confirm(
                $request->user(),
                (string) $message_id,
                $request->input('ticket'),
                $request->only(['quantities', 'observation'])
            );

            return $this->successResponse($this->present($card), $this->getMessage('Success'), 200);
        } catch (AssistantActionInvalid $e) {
            return response()->json(['message' => 'Error de validación.', 'errors' => collect($e->errors)->map(fn ($message) => [$message])->all()], 422);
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
     *     path="/assistant/chat/messages/{message_id}/action/cancel",
     *     tags={"Assistant › Chat"},
     *     summary="Cancelar la acción que propuso Blessi",
     *     description="Cancela la tarjeta del mensaje: no se hace ningún cambio en Kanri. No cuenta en el límite diario de mensajes. Una tarjeta que ya se resolvió o venció devuelve su estado.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, @OA\Schema(type="string")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"ticket"}, @OA\Property(property="ticket", type="string"))),
     *
     *     @OA\Response(response=200, description="La tarjeta cancelada.", @OA\JsonContent(type="object", @OA\Property(property="data", type="object"), @OA\Property(property="message", type="string"), @OA\Property(property="error", type="boolean"))),
     *     @OA\Response(response=422, description="La tarjeta no existe o no es de esta persona.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel(AssistantChatActionCancelRequest $request, $message_id)
    {
        try {
            $card = app(AssistantActionService::class)->cancel($request->user(), (string) $message_id, $request->input('ticket'));

            return $this->successResponse($this->present($card), $this->getMessage('Success'), 200);
        } catch (AssistantActionInvalid $e) {
            return response()->json(['message' => 'Error de validación.', 'errors' => collect($e->errors)->map(fn ($message) => [$message])->all()], 422);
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
     * La tarjeta sin la línea que se agrega al historial de Claude.
     *
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function present(array $card): array
    {
        return collect(app(AssistantActionService::class)->view($card))->except(['history_line'])->all();
    }

    /**
     * @OA\Get(
     *     path="/assistant/chat/messages/{message_id}/transfers",
     *     tags={"Assistant › Chat"},
     *     summary="Traslados pendientes de un mensaje de Blessi",
     *     description="Devuelve los traslados pendientes que Blessi mostró en ese mensaje, consultados de nuevo con lo que hay ahora y con los permisos de la persona: cada uno con su referencia, de dónde a dónde, bodega, fecha, total y la curva (unidades por talla). No trae identificadores internos. `count` es lo que hay ahora y `original_count` lo que había cuando Blessi contestó.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, description="Mensaje de Blessi que trae los traslados.", @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Los traslados pendientes.", @OA\JsonContent(type="object", @OA\Property(property="data", type="object"), @OA\Property(property="message", type="string"), @OA\Property(property="error", type="boolean"))),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=404, description="El mensaje no existe, no es de esta persona o ya no trae traslados."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function transfers(AssistantChatTransferRequest $request, $message_id)
    {
        try {
            return $this->successResponse(
                app(AssistantTransferService::class)->load($request->user(), $message_id),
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
     * @OA\Post(
     *     path="/assistant/chat/runs/{run_id}/cancel",
     *     tags={"Assistant › Chat"},
     *     summary="Detener la respuesta de Blessi",
     *     description="Detiene una respuesta que está en cola o en curso. El trabajo se corta antes de la próxima llamada a Claude, no se guarda nada de ese turno (la pregunta y la respuesta se borran de la conversación) y no cuenta en el límite diario. Libera de inmediato a la persona para que pregunte otra vez. Es idempotente: si la respuesta ya terminó (`done` o `failed`) o ya estaba detenida (`cancelled`), devuelve ese estado sin cambiar nada. Una llamada a Claude que ya está en curso termina en segundo plano y su resultado se descarta.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="run_id", in="path", required=true, description="Respuesta que se quiere detener (la de `POST /assistant/chat/messages`).", @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="Estado de la respuesta: `cancelled` si se detuvo, o el que ya tenía.", @OA\JsonContent(type="object", @OA\Property(property="data", type="object", @OA\Property(property="run_id", type="string"), @OA\Property(property="status", type="string", enum={"cancelled", "done", "failed"})), @OA\Property(property="message", type="string"), @OA\Property(property="error", type="boolean"))),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=404, description="La respuesta no existe, venció o es de otra persona."),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function cancel_run(AssistantChatRunCancelRequest $request, $run_id)
    {
        try {
            $service = new AssistantChatService;
            $run = $service->findRun($run_id);

            if (! $run || $run['user_id'] !== $request->user()->id) {
                return $this->errorResponse(['message' => 'La respuesta ya no está disponible.'], 404);
            }

            return $this->successResponse(
                ['run_id' => $run_id, 'status' => $service->cancelRun($request->user(), $run_id)],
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
