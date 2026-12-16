<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\RunsAssistantTool;
use App\Models\User;
use App\Services\AssistantActionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeAction implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user, private string $run_id, private string $conversation_id) {}

    public function name(): string
    {
        return 'propose_action';
    }

    public function description(): Stringable|string
    {
        return 'Prepara una acción de escritura para que la persona la confirme en una tarjeta en la pantalla. No guarda nada: la persona decide con los botones. Úsala SOLO cuando la persona pida de forma explícita aprobar, rechazar o cancelar un traslado y ya identificaste cuál con tus consultas. Una sola acción por mensaje. Nunca inventes datos: si falta algo (por ejemplo el motivo de un rechazo o de una cancelación), pregúntaselo antes. Después de usarla termina tu turno con UNA frase corta.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(array_keys(app(AssistantActionService::class)->enabled()))->description('approve_transfer aprueba un traslado pendiente; decline_transfer lo rechaza (lo hace quien lo recibe); cancel_transfer lo cancela (lo hace quien lo envió, mientras sigue pendiente).')->required(),
            'movement_detail_id' => $schema->integer()->description('Identificador interno del traslado pendiente (sale de tus consultas; nunca se lo muestres a la persona).')->required(),
            'quantities' => $schema->array()->items($schema->object([
                'size_id' => $schema->integer()->description('Identificador interno de la talla.')->required(),
                'quantity' => $schema->integer()->description('Unidades aceptadas de esa talla (0 si no llegó nada).')->required(),
            ]))->description('Solo al aprobar y solo si la persona dijo que llegó una cantidad distinta en alguna talla. Las tallas que no menciones se aceptan completas.'),
            'observation' => $schema->string()->description('Observación del traslado. Al rechazar o cancelar es el motivo y lo debe haber dicho la persona: nunca lo inventes.'),
            'show_curve' => $schema->boolean()->description('true SOLO si la persona pidió ver o alterar la curva (por ejemplo «muéstrame la curva» o «quiero cambiar las cantidades»): la tarjeta muestra entonces la tabla de tallas editable. Si no, déjalo en false: la tarjeta es compacta y se confirma tal como la propones.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $action = (string) ($request['action'] ?? '');
        $data = array_filter([
            'movement_detail_id' => $request['movement_detail_id'] ?? null,
            'quantities' => $request['quantities'] ?? null,
            'observation' => $request['observation'] ?? null,
        ], fn ($value) => $value !== null);
        $show_curve = $request->boolean('show_curve');

        return $this->execute($this->user, 'propose_action', ['accion' => $action], function () use ($action, $data, $show_curve) {
            $card = app(AssistantActionService::class)->propose($this->user, $this->run_id, $this->conversation_id, $action, $data, $show_curve);

            $needs_reason = $card['observation_required'] && blank($card['observation']);

            return [
                'ok' => true,
                'message' => 'La tarjeta ya está en la pantalla y no se ha guardado nada.'.($needs_reason ? ' La tarjeta pide el motivo: dile que lo escriba allí.' : '').' Ahora escribe un mensaje corto que cuente qué va a pasar con estos datos (referencia, de dónde a dónde y la curva como queda) y pídele que confirme con los botones. No nombres ids.',
                'referencia' => $card['reference'],
                'de' => $card['from'],
                'a' => $card['to'],
                'resumen' => $card['summary'],
                'tallas' => collect($card['sizes'])->map(fn ($size) => 'Talla '.$size['name'].': '.($size['accepted'] ?? $size['sent']).($size['accepted'] !== null && $size['accepted'] < $size['sent'] ? ' de '.$size['sent'] : ''))->all(),
            ];
        });
    }
}
