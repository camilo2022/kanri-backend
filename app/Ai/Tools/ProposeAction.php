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
        return 'Prepara una acción de escritura para que la persona la confirme en una tarjeta en la pantalla. No guarda nada: la persona decide con los botones. Úsala SOLO cuando la persona pida de forma explícita aprobar, rechazar, cancelar o enviar un traslado, o crear, ajustar o desactivar un turno, o aprobar un lote, o programar, reprogramar o quitar la fecha de un lote en un proceso (Gestión de producción), y ya identificaste cuál con tus consultas o tienes todos los datos. Una sola acción por mensaje, salvo los lotes: varios lotes van en una sola llamada con items. Nunca inventes datos: si falta algo (por ejemplo el motivo de un rechazo o de una cancelación), pregúntaselo antes. Después de usarla termina tu turno con UNA frase corta.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(array_keys(app(AssistantActionService::class)->enabledFor($this->user)))->description('approve_lot aprueba un lote pendiente (Pendiente → Aprobado) para poder programarlo; schedule_lot pone o cambia la fecha de un lote en un proceso de Gestión de producción (programar y reprogramar son lo mismo); unschedule_lot quita esa fecha. approve_transfer aprueba un traslado pendiente; decline_transfer lo rechaza (lo hace quien lo recibe); cancel_transfer lo cancela (lo hace quien lo envió, mientras sigue pendiente); send_transfer envía unidades de un lote desde un proceso de la persona a otro proceso; create_shift crea un turno de un proceso suyo; update_shift ajusta la fecha, las horas o la meta de un turno; delete_shift desactiva un turno que todavía no inició y no tiene trabajos.')->required(),
            'reference' => $schema->string()->description('Solo en approve_lot, schedule_lot y unschedule_lot: el lote como lo dijo la persona, la referencia con su corte (por ejemplo «ZC172031-A»). No busques ids: Kanri lo encuentra. Si dijo la referencia sin el corte, mándala así: si tiene un solo lote no cancelado Kanri lo toma y, si tiene varios, te lo dice y preguntas cuál con ask_clarification.'),
            'production_order_id' => $schema->integer()->description('Solo en approve_lot, schedule_lot y unschedule_lot y solo si ya conoces el identificador interno del lote por tus consultas (nunca se lo muestres a la persona); si no, manda reference.'),
            'items' => $schema->array()->items($schema->object([
                'reference' => $schema->string()->description('La referencia con su corte, como la dijo la persona (por ejemplo «ZC172031-A»), o sin el corte si tiene un solo lote.'),
                'production_order_id' => $schema->integer()->description('Solo si ya conoces el identificador interno del lote por tus consultas (nunca se lo muestres a la persona); si no, manda reference.'),
                'process' => $schema->string()->description('El NOMBRE del proceso. No va en approve_lot.'),
                'date' => $schema->string()->description('La fecha como AAAA-MM-DD. Solo en schedule_lot; nunca la supongas.'),
            ]))->description('Solo en approve_lot, schedule_lot y unschedule_lot cuando la persona pide VARIOS lotes: manda aquí TODOS en una sola llamada (sin tope de lotes; si todos comparten el proceso o la fecha, repítelos en cada uno) y Kanri arma una tarjeta por lote. No hagas una llamada por lote. Si un mismo lote va en varios procesos, mándalos en el orden de la línea de procesos. Con items no mandes reference, process ni date sueltos.'),
            'continue_pending' => $schema->boolean()->description('true SOLO cuando la persona dice «continúa» (o algo equivalente) y en tu respuesta anterior te avisaron de lotes que quedaron sin preparar: Kanri los procesa sin que los reenvíes. Manda la misma action de antes.'),
            'process' => $schema->string()->description('Solo en create_shift, update_shift y delete_shift: el NOMBRE del proceso del turno, tal como la persona lo dijo (por ejemplo «CORTE»); tiene que ser uno de los que tiene asignados. Si tiene varios y no lo dijo, pregúntaselo; nunca mandes ids.'),
            'date' => $schema->string()->description('Solo en turnos: la fecha del turno como AAAA-MM-DD, calculada con la fecha de hoy del contexto (nunca la adivines: si la persona no la dijo, pregúntala). En ajustar y desactivar identifica el turno que ya existe.'),
            'start_time' => $schema->string()->description('Solo en turnos, en HH:MM de 24 horas. En crear es la hora de inicio y NUNCA se supone: pregúntala. En ajustar y desactivar sirve para identificar el turno solo cuando ese día hay varios del mismo proceso.'),
            'end_time' => $schema->string()->description('Solo en create_shift: la hora de fin del turno en HH:MM de 24 horas. Nunca se supone: pregúntala.'),
            'hourly_goal' => $schema->integer()->description('Solo en turnos: la meta por hora (entero de 1 en adelante). En crear es opcional, pero es OBLIGATORIA cuando el proceso se mide por lotes: si Kanri responde que es obligatoria, pregúntasela a la persona y vuelve a proponer. En ajustar, solo si quiere cambiarla.'),
            'new_date' => $schema->string()->description('Solo en update_shift: la nueva fecha del turno como AAAA-MM-DD, solo si la persona quiere cambiarla.'),
            'new_start_time' => $schema->string()->description('Solo en update_shift: la nueva hora de inicio en HH:MM de 24 horas, solo si la persona quiere cambiarla.'),
            'new_end_time' => $schema->string()->description('Solo en update_shift: la nueva hora de fin en HH:MM de 24 horas, solo si la persona quiere cambiarla. Es lo único que se puede cambiar en un turno que ya está en curso.'),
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

    /**
     * Lo que Blessi debe decir después de una lista de tarjetas: una frase corta, sin repetir lo que la pantalla ya muestra (las tarjetas y la
     * tabla de lotes que no se pudieron preparar).
     *
     * @param  array{prepared: int, failures: array<int, array<string, string>>, remaining: int}  $result
     */
    private function batchMessage(array $result): string
    {
        $failed = count($result['failures']);
        $text = $result['prepared'] > 0
            ? "Las {$result['prepared']} tarjetas ya están en la pantalla y no se ha guardado nada. Escribe UNA sola frase corta que le pida revisar y confirmar con los botones (hay uno para confirmar todas)."
            : 'No se preparó ninguna tarjeta. Escribe UNA sola frase corta que lo diga.';

        if ($failed > 0) {
            $text .= " Los {$failed} lotes que no se pudieron preparar ya aparecen en una tabla con su motivo: NO los repitas ni los listes en el texto, solo di cuántos son.";
        }

        if ($result['remaining'] > 0) {
            $text .= " Faltan {$result['remaining']} lotes por preparar (se acabó el tiempo): dile que escriba «continúa» y los preparas sin que los repita.";
        }

        return $text.' No repitas lo que dicen las tarjetas ni nombres ids.';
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
            'process' => $request['process'] ?? null,
            'reference' => $request['reference'] ?? null,
            'production_order_id' => $request['production_order_id'] ?? null,
            'date' => $request['date'] ?? null,
            'start_time' => $request['start_time'] ?? null,
            'end_time' => $request['end_time'] ?? null,
            'hourly_goal' => $request['hourly_goal'] ?? null,
            'new_date' => $request['new_date'] ?? null,
            'new_start_time' => $request['new_start_time'] ?? null,
            'new_end_time' => $request['new_end_time'] ?? null,
        ], fn ($value) => $value !== null);
        $show_curve = $request->boolean('show_curve');
        $items = is_array($request['items'] ?? null) ? $request['items'] : [];
        $continue = $request->boolean('continue_pending');

        if ($continue || $items !== []) {
            return $this->execute($this->user, 'propose_action', ['accion' => $action, 'lotes' => count($items), 'continua' => $continue], function () use ($action, $items, $continue) {
                $service = app(AssistantActionService::class);
                $result = $continue
                    ? $service->continuePending($this->user, $this->run_id, $this->conversation_id)
                    : $service->proposeMany($this->user, $this->run_id, $this->conversation_id, $action, $items);

                return [
                    'ok' => true,
                    'tarjetas_preparadas' => $result['prepared'],
                    'lotes_que_no_se_pudieron_preparar' => count($result['failures']),
                    'lotes_por_preparar' => $result['remaining'],
                    'message' => $this->batchMessage($result),
                ];
            });
        }

        return $this->execute($this->user, 'propose_action', ['accion' => $action], function () use ($action, $data, $show_curve) {
            $card = app(AssistantActionService::class)->propose($this->user, $this->run_id, $this->conversation_id, $action, $data, $show_curve);

            $needs_reason = $card['observation_required'] && blank($card['observation']);

            return [
                'ok' => true,
                'message' => in_array($card['kind'], ['lot_schedule', 'lot_unschedule', 'lot_approve'], true) ? 'La tarjeta del lote ya está en la pantalla y no se ha guardado nada. Escribe UNA sola frase corta que le pida revisar la tarjeta y confirmar con el botón; si la persona pidió más lotes, di cuántos faltan y que sigues con el siguiente cuando confirme. No repitas lo que dice la tarjeta (lote, proceso ni fechas). No nombres ids.' : (in_array($card['kind'], ['create', 'update', 'deactivate'], true) ? 'La tarjeta del turno ya está en la pantalla y no se ha guardado nada. Escribe UNA sola frase corta que le pida revisar la tarjeta y confirmar con el botón. No repitas lo que dice la tarjeta (proceso, fecha, horas ni cambios). No nombres ids.' : ($card['kind'] === 'send' ? 'La tarjeta ya está en la pantalla con las tallas y las unidades y no se ha guardado nada. Escribe UNA sola frase corta que le pida revisar la tarjeta y confirmar con el botón. No repitas las tallas, las unidades ni cómo queda la curva: ya están en la tarjeta. No nombres ids.' : 'La tarjeta ya está en la pantalla y no se ha guardado nada.'.($needs_reason ? ' La tarjeta pide el motivo: dile que lo escriba allí.' : '').' Ahora escribe un mensaje corto que cuente qué va a pasar con estos datos (referencia, de dónde a dónde y la curva como queda) y pídele que confirme con los botones. No nombres ids.')),
                'referencia' => $card['reference'],
                'de' => $card['from'],
                'a' => $card['to'],
                'resumen' => $card['summary'],
                'tallas' => collect($card['sizes'])->map(fn ($size) => 'Talla '.$size['name'].': '.($size['accepted'] ?? $size['sent']).($size['accepted'] !== null && $size['accepted'] < $size['sent'] ? ' de '.$size['sent'] : ''))->all(),
            ];
        });
    }
}
