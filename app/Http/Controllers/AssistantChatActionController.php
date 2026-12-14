<?php

namespace App\Http\Controllers;

use App\Exceptions\AssistantActionInvalid;
use App\Http\Requests\Assistant\Chat\AssistantChatActionCancelRequest;
use App\Http\Requests\Assistant\Chat\AssistantChatActionConfirmRequest;
use App\Services\AssistantActionService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

class AssistantChatActionController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Post(
     *     path="/assistant/chat/messages/{message_id}/action/confirm",
     *     tags={"Assistant › Chat"},
     *     summary="Confirmar la acción que propuso Blessi",
     *     description="Ejecuta la acción de la tarjeta del mensaje (aprobar o rechazar un traslado) con la misma ruta, los mismos permisos y las mismas reglas que la pantalla; en la auditoría el origen es «Asistente». No pasa por Claude y no cuenta en el límite diario de mensajes. `ticket` es el de la tarjeta. Al aprobar se pueden mandar `quantities` (las cantidades aceptadas por talla; ninguna puede superar lo enviado) y `observation`; al rechazar `observation` es obligatoria. La tarjeta pasa a `confirmed` o, si la ruta no la acepta (por ejemplo el traslado ya no está pendiente), a `error`; nunca vuelve a `pending`. Una tarjeta que ya se resolvió o venció devuelve su estado sin ejecutar nada.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(name="message_id", in="path", required=true, description="Mensaje de Blessi que trae la tarjeta.", @OA\Schema(type="string")),
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"ticket"},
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
}
