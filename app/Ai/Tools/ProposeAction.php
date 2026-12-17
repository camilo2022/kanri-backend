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
        return 'Prepara una acción de escritura para que la persona la confirme en una tarjeta en la pantalla. No guarda nada: la persona decide con los botones. Úsala SOLO cuando la persona pida de forma explícita aprobar, rechazar, cancelar o enviar un traslado y ya identificaste cuál con tus consultas. Una sola acción por mensaje. Nunca inventes datos: si falta algo (por ejemplo el motivo de un rechazo o de una cancelación), pregúntaselo antes. Después de usarla termina tu turno con UNA frase corta.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(array_keys(app(AssistantActionService::class)->enabled()))->description('approve_transfer aprueba un traslado pendiente; decline_transfer lo rechaza (lo hace quien lo recibe); cancel_transfer lo cancela (lo hace quien lo envió, mientras sigue pendiente); send_transfer envía unidades de un lote desde un proceso de la persona a otro proceso.')->required(),
            'movement_detail_id' => $schema->integer()->description('Identificador interno del traslado pendiente (sale de tus consultas; nunca se lo muestres a la persona). Solo en aprobar, rechazar y cancelar.'),
            'movement_id' => $schema->integer()->description('Solo en send_transfer: identificador interno del movimiento del lote (y destino) en el proceso que ENVÍA, que sea un proceso asignado a la persona y donde el lote tenga inventario. Nunca se lo muestres.'),
            'destination_process_id' => $schema->integer()->description('Solo en send_transfer: identificador interno del proceso al que va el traslado. Si no sabes a cuál va, pregúntaselo antes de proponer. Si pasan las unidades a OTRA referencia en el mismo proceso, no lo mandes.'),
            'destination_reference' => $schema->string()->description('Solo en send_transfer y solo si la persona quiere pasar las unidades a OTRA referencia: esa referencia tal como la dijo, con su corte (por ejemplo «ZA462047-A»). Kanri busca el lote y destino; no necesitas ningún identificador. No mandes destination_process_id si va al mismo proceso.'),
            'destination_destination' => $schema->string()->enum(['NACIONAL', 'MEDELLIN', 'STARA'])->description('Solo con destination_reference: el destino de la referencia que recibe (NACIONAL, MEDELLIN o STARA), si la persona lo dijo. Si la referencia tiene varios y no lo dijo, la herramienta te lo avisa y le preguntas.'),
            'destination_detail_id' => $schema->integer()->description('Solo en send_transfer y solo si la persona quiere pasar las unidades a OTRA referencia (por ejemplo «pasa todo de MV663073-A a ZA462047-A»): identificador interno del lote y destino de la referencia que recibe (sale de tu consulta; nunca se lo muestres). Si no dijo proceso, es el mismo proceso. Si es la misma referencia, no lo mandes.'),
            'quantities' => $schema->array()->items($schema->object([
                'size_id' => $schema->integer()->description('Identificador interno de la talla.')->required(),
                'quantity' => $schema->integer()->description('Unidades aceptadas de esa talla (0 si no llegó nada).')->required(),
            ]))->description('Al aprobar: solo si la persona dijo que llegó una cantidad distinta en alguna talla (las que no menciones se aceptan completas). Al enviar: solo las tallas que la persona nombró con su cantidad (las demás se envían completas, salvo only_listed); si no dijo cantidades, no lo mandes y se propone todo lo disponible. Más de lo disponible en una talla solo se puede si otra talla cubre la falta (redistributions); si pasa, la herramienta te dice cómo preguntarlo.'),
            'only_listed' => $schema->boolean()->description('Solo en send_transfer: true SOLO si la persona dijo que envía únicamente las tallas que nombró («solo la 16», «nada más la 14»). Si no, déjalo en false: las tallas que no nombró se envían completas.'),
            'redistributions' => $schema->array()->items($schema->object([
                'from_size_id' => $schema->integer()->description('Identificador interno de la talla que da las unidades (le sobran).')->required(),
                'to_size_id' => $schema->integer()->description('Identificador interno de la talla que se cubre (pidieron más de lo que tiene).')->required(),
                'quantity' => $schema->integer()->description('Unidades que pasan de una talla a la otra.')->required(),
            ]))->description('Solo en send_transfer y solo cuando la persona pidió más unidades de una talla de las que hay: las que faltan las cubre otra talla con unidades de sobra (se llama redistribuir). La talla que da la elige la persona; si no la dijo, pregúntasela antes. Cada talla pedida debe quedar cubierta exactamente.'),
            'observation' => $schema->string()->description('Observación del traslado (no aplica al enviar). Al rechazar o cancelar es el motivo y lo debe haber dicho la persona: nunca lo inventes.'),
            'show_curve' => $schema->boolean()->description('Al enviar la curva siempre se muestra. true SOLO si la persona pidió ver o alterar la curva (por ejemplo «muéstrame la curva» o «quiero cambiar las cantidades»): la tarjeta muestra entonces la tabla de tallas editable. Si no, déjalo en false: la tarjeta es compacta y se confirma tal como la propones.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $action = (string) ($request['action'] ?? '');
        $data = array_filter([
            'movement_detail_id' => $request['movement_detail_id'] ?? null,
            'movement_id' => $request['movement_id'] ?? null,
            'destination_process_id' => $request['destination_process_id'] ?? null,
            'destination_reference' => $request['destination_reference'] ?? null,
            'destination_destination' => $request['destination_destination'] ?? null,
            'quantities' => $request['quantities'] ?? null,
            'redistributions' => $request['redistributions'] ?? null,
            'only_listed' => $request['only_listed'] ?? null,
            'observation' => $request['observation'] ?? null,
        ], fn ($value) => $value !== null);
        $show_curve = $request->boolean('show_curve');

        return $this->execute($this->user, 'propose_action', ['accion' => $action], function () use ($action, $data, $show_curve) {
            $card = app(AssistantActionService::class)->propose($this->user, $this->run_id, $this->conversation_id, $action, $data, $show_curve);

            $needs_reason = $card['observation_required'] && blank($card['observation']);

            return [
                'ok' => true,
                'message' => $card['kind'] === 'send' ? 'La tarjeta ya está en la pantalla con las tallas y las unidades y no se ha guardado nada. Escribe UNA sola frase corta que le pida revisar la tarjeta y confirmar con el botón. No repitas las tallas, las unidades ni cómo queda la curva: ya están en la tarjeta. No nombres ids.' : 'La tarjeta ya está en la pantalla y no se ha guardado nada.'.($needs_reason ? ' La tarjeta pide el motivo: dile que lo escriba allí.' : '').' Ahora escribe un mensaje corto que cuente qué va a pasar con estos datos (referencia, de dónde a dónde y la curva como queda) y pídele que confirme con los botones. No nombres ids.',
                'referencia' => $card['reference'],
                'de' => $card['from'],
                'a' => $card['to'],
                'resumen' => $card['summary'],
                'tallas' => collect($card['sizes'])->map(fn ($size) => 'Talla '.$size['name'].': '.($size['accepted'] ?? $size['sent']).($size['accepted'] !== null && $size['accepted'] < $size['sent'] ? ' de '.$size['sent'] : ''))->all(),
            ];
        });
    }
}
