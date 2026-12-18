<?php

namespace App\Services;

use App\Exceptions\AssistantActionInvalid;
use App\Mcp\McpFailure;
use App\Mcp\Support\RouteGateway;
use App\Mcp\Support\WriteTicket;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Productivity;
use App\Models\Size;
use App\Models\TechnicalSheet;
use App\Models\User;
use App\Support\AuditOrigin;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Acciones de escritura de Blessi: solo las de la lista blanca (config assistant_chat.write.actions). Blessi propone con la
 * herramienta propose_action, el servidor valida con el FormRequest real de la ruta y arma el resumen (nunca lo escribe Claude),
 * y la persona confirma o cancela en una tarjeta. Confirmar ejecuta la misma petición que haría la pantalla, con los permisos de
 * la persona y la auditoría «Asistente»; no pasa por Claude y no cuenta en el límite de mensajes. La tarjeta vive en el meta del
 * mensaje de Blessi (así sobrevive a recargar) y su resultado se anota ahí mismo, sin agregar mensajes a la conversación.
 */
class AssistantActionService
{
    public const PENDING = 'pending';

    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const ERROR = 'error';

    public const EXPIRED = 'expired';

    /** Llaves de las tarjetas de lotes pendientes mientras se prepara una lista (null fuera de ella). */
    private ?array $known_pending = null;

    // -------- Común: lista cerrada, proceso asignado, simulación, ticket, confirmación y ejecución ----

    /**
     * Acciones de la lista blanca que están activas.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabled(): array
    {
        return array_filter((array) config('assistant_chat.write.actions'), fn (array $action) => $action['enabled'] ?? false);
    }

    /**
     * Las acciones activas que esta persona puede proponer: las que piden un permiso propio (como programar lotes) solo salen si lo tiene.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabledFor(User $user): array
    {
        return array_filter($this->enabled(), fn (array $action) => ! isset($action['permission']) || $user->getDirectPermissions()->contains('name', $action['permission']));
    }

    public function canWrite(User $user): bool
    {
        return $user->getDirectPermissions()->contains('name', config('assistant_chat.write.permission'));
    }

    /**
     * ¿Blessi puede proponer acciones en este turno? Con el permiso de escribir, con cualquier modelo y sin adjuntos.
     */
    public function available(User $user, bool $with_files): bool
    {
        return $this->enabled() !== [] && $this->canWrite($user) && ! $with_files;
    }

    /**
     * La primera tarjeta anotada en el turno, o null (los traslados y turnos tienen una sola; las de lotes pueden ser muchas).
     *
     * @return array<string, mixed>|null
     */
    public function registered(string $run_id): ?array
    {
        return $this->registeredCards($run_id)[0] ?? null;
    }

    /**
     * Todas las tarjetas anotadas en el turno.
     *
     * @return array<int, array<string, mixed>>
     */
    public function registeredCards(string $run_id): array
    {
        $stored = Cache::get('ai_run_action:'.$run_id);

        if (! is_array($stored) || $stored === []) {
            return [];
        }

        return isset($stored['ticket']) ? [$stored] : array_values($stored);
    }

    public function discard(string $run_id): void
    {
        Cache::forget('ai_run_action:'.$run_id);
        Cache::forget('ai_run_failures:'.$run_id);
        Cache::forget('ai_run_pending:'.$run_id);
        Cache::forget('ai_run_pending_source:'.$run_id);
    }

    /**
     * Las tarjetas de un mensaje: la lista actual o, en los mensajes guardados antes de las listas, la tarjeta única.
     *
     * @param  array<string, mixed>|null  $meta
     * @return array<int, array<string, mixed>>
     */
    public function cardsOf(?array $meta): array
    {
        $meta ??= [];

        if (isset($meta['actions']) && is_array($meta['actions'])) {
            return array_values($meta['actions']);
        }

        return isset($meta['action']) && is_array($meta['action']) ? [$meta['action']] : [];
    }

    private function isLotKind(?string $kind): bool
    {
        return in_array($kind, ['lot_schedule', 'lot_unschedule', 'lot_approve'], true);
    }

    /**
     * Valida la propuesta, arma la tarjeta y la anota para el turno. Si algo falla lanza un McpFailure con el motivo, que Blessi
     * le cuenta a la persona; entonces no hay tarjeta.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function propose(User $user, string $run_id, string $conversation_id, string $action, array $data, bool $show_curve = false): array
    {
        $config = $this->configFor($user, $action);

        $this->ensureRoom($run_id, $action, $config);

        return $this->build($user, $run_id, $conversation_id, $action, $config, $data, $show_curve);
    }

    /**
     * La configuración de la acción si está activa y la persona puede proponerla.
     *
     * @return array<string, mixed>
     */
    private function configFor(User $user, string $action): array
    {
        $config = $this->enabled()[$action] ?? null;

        if (! $config) {
            throw $this->failure('invalid', 'Esa acción no está disponible desde el chat. Dile a la persona que la haga en Kanri.');
        }

        if (isset($config['permission']) && ! $user->getDirectPermissions()->contains('name', $config['permission'])) {
            throw $this->failure('permission', 'La persona no tiene permiso para programar fechas de lotes en Gestión de producción. Díselo con palabras simples (que se lo pida a un administrador) y no propongas la acción.');
        }

        return $config;
    }

    /**
     * Traslados y turnos: una tarjeta por mensaje. Las de lotes pueden ser varias, pero todas de la misma acción.
     *
     * @param  array<string, mixed>  $config
     */
    private function ensureRoom(string $run_id, string $action, array $config): void
    {
        $cards = $this->registeredCards($run_id);

        if ($cards === []) {
            return;
        }

        if (! $this->isLotKind($config['kind']) || collect($cards)->contains(fn (array $card) => ! $this->isLotKind($card['kind'] ?? null))) {
            throw $this->failure('limit', 'Solo puedes proponer una acción por mensaje. Termina tu turno y dile a la persona que confirme la tarjeta.');
        }

        if (collect($cards)->contains(fn (array $card) => ($card['action'] ?? null) !== $action)) {
            throw $this->failure('limit', 'Las tarjetas de una misma respuesta son de la misma acción: propón la otra acción cuando la persona confirme estas.');
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function build(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data, bool $show_curve): array
    {
        return match ($config['kind']) {
            'send' => $this->proposeSend($user, $run_id, $conversation_id, $action, $config, $data),
            'create' => $this->proposeCreateShift($user, $run_id, $conversation_id, $action, $config, $data),
            'update' => $this->proposeUpdateShift($user, $run_id, $conversation_id, $action, $config, $data),
            'deactivate' => $this->proposeDeleteShift($user, $run_id, $conversation_id, $action, $config, $data),
            'lot_schedule' => $this->proposeScheduleLot($user, $run_id, $conversation_id, $action, $config, $data),
            'lot_unschedule' => $this->proposeUnscheduleLot($user, $run_id, $conversation_id, $action, $config, $data),
            'lot_approve' => $this->proposeApproveLot($user, $run_id, $conversation_id, $action, $config, $data),
            default => $this->proposeDecision($user, $run_id, $conversation_id, $action, $config, $data, $show_curve),
        };
    }

    /**
     * Pasa el cuerpo por el FormRequest real de la ruta sin ejecutarla (permiso y reglas); el ticket del MCP que deja se descarta.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function simulate(User $user, string $method, string $path, array $body): array
    {
        $prepared = app(RouteGateway::class)->prepare($user, $method, $path, $body);
        app(WriteTicket::class)->claim($prepared['code'], $user);

        return $prepared;
    }

    /**
     * Anota la tarjeta para el turno: al terminar, attach() la guarda en el mensaje de Blessi.
     *
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function register(string $run_id, array $card): array
    {
        Cache::put('ai_run_action:'.$run_id, [...$this->registeredCards($run_id), $card], now()->addMinutes((int) config('assistant_chat.run_ttl_minutes')));

        return $card;
    }

    /**
     * La ruta de la acción con su identificador: «/productivity/update/{id}» + ['id' => 12] = «/productivity/update/12». Es el path
     * que se guarda en el ticket y el que ejecuta la confirmación, porque la puerta de rutas necesita el path ya resuelto.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, int|string>  $parameters
     */
    public function pathOf(array $config, array $parameters = []): string
    {
        return collect($parameters)->reduce(fn (string $path, $value, $name) => str_replace('{'.$name.'}', (string) $value, $path), (string) $config['path']);
    }

    /**
     * Las rutas de turnos y programación no validan el proceso asignado: lo exige el chat, al proponer y otra vez al confirmar.
     */
    public function ensureProcessAssigned(User $user, int $process_id): void
    {
        if (! app(ProcessAccessService::class)->allows($user, [$process_id])) {
            $name = Process::query()->whereKey($process_id)->value('name');

            throw $this->failure('invalid', 'La persona no tiene asignado el proceso '.($name ?: 'de esta acción').', así que no puede hacer cambios ahí. Díselo y no propongas la acción.');
        }
    }

    /**
     * Al terminar el turno: guarda las tarjetas (y las filas que no se pudieron preparar y los items que faltan) en el meta del mensaje
     * final de Blessi.
     *
     * @return array{message_id: string, action: array<string, mixed>|null, actions: array<int, array<string, mixed>>, failures: array<int, array<string, string>>, pending: int}|null
     */
    public function attach(string $run_id, string $conversation_id): ?array
    {
        $cards = $this->registeredCards($run_id);
        $failures = (array) Cache::get('ai_run_failures:'.$run_id, []);
        $pending = Cache::get('ai_run_pending:'.$run_id);
        $source = Cache::get('ai_run_pending_source:'.$run_id);
        $this->discard($run_id);

        if ($cards === [] && $failures === [] && ! $pending) {
            return null;
        }

        $message = Conversation::query()->findOrFail($conversation_id)->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->first();

        if (! $message) {
            return null;
        }

        $meta = $message->meta ?: [];

        if ($cards !== []) {
            // `action` es la primera tarjeta (la única en traslados y turnos): lo que ya leía la app y lo guardado antes de las listas
            $meta['actions'] = $cards;
            $meta['action'] = $cards[0];
        }

        if ($failures !== []) {
            $meta['action_failures'] = $failures;
        }

        if ($pending) {
            $meta['pending_items'] = $pending;
        }

        $message->meta = $meta;

        if (trim((string) $message->content) === '') {
            $message->content = $cards !== [] ? 'Revisa las tarjetas y confirma si todo está bien.' : 'No pude preparar las tarjetas.';
        }

        $message->save();

        // Los items que se procesaron en este turno ya no están pendientes en el mensaje donde estaban
        if ($source && $source !== $message->id && ($old = ConversationMessage::query()->find($source))) {
            $old_meta = $old->meta ?: [];
            unset($old_meta['pending_items']);
            $old->meta = $old_meta;
            $old->save();
        }

        return [
            'message_id' => $message->id,
            'action' => $cards[0] ?? null,
            'actions' => $cards,
            'failures' => $failures,
            'pending' => $pending ? count($pending['items'] ?? []) : 0,
        ];
    }

    /**
     * La tarjeta tal como se muestra: una pendiente que ya venció se ve vencida.
     *
     * @param  array<string, mixed>|null  $card
     * @return array<string, mixed>|null
     */
    public function view(?array $card): ?array
    {
        if (! $card) {
            return null;
        }

        if (($card['status'] ?? null) === self::PENDING && now()->greaterThan($card['expires_at'] ?? now())) {
            $card['status'] = self::EXPIRED;
            $card['result'] = 'La tarjeta venció sin confirmarse. Pídemelo de nuevo si todavía lo necesitas.';
        }

        return $card;
    }

    /**
     * Confirma la tarjeta: valida lo que la persona editó, gasta el ticket y ejecuta la ruta como lo haría la pantalla. Una tarjeta
     * que ya se resolvió (o venció) no vuelve a pendiente ni se ejecuta otra vez.
     *
     * @param  array<string, mixed>  $input  Lo editable de la tarjeta (cantidades, observación)
     * @return array<string, mixed> La tarjeta con su estado final
     */
    public function confirm(User $user, string $message_id, string $code, array $input): array
    {
        [$message, $card] = $this->open($user, $message_id, $code);

        if (($card['status'] ?? null) !== self::PENDING) {
            return $card;
        }

        $tickets = app(AssistantActionTicket::class);
        $ticket = $tickets->peek($code, $user);

        if (! $ticket) {
            return $this->resolve($message, $code, self::EXPIRED, 'La tarjeta venció sin confirmarse. Pídemelo de nuevo si todavía lo necesitas.');
        }

        $config = $this->enabled()[$ticket['action']] ?? null;

        if (! $config || ! $this->canWrite($user)) {
            $tickets->claim($code, $user);

            return $this->resolve($message, $code, self::ERROR, 'Esta acción ya no está disponible desde el chat. Hazla en Kanri.');
        }

        if (isset($ticket['process_id']) && ! app(ProcessAccessService::class)->allows($user, [$ticket['process_id']])) {
            $tickets->claim($code, $user);

            return $this->resolve($message, $code, self::ERROR, 'Ya no tienes asignado el proceso de esta acción. Hazla en Kanri.');
        }

        // Gestión: si la fecha de ese proceso o el estado del lote cambiaron desde la propuesta, no se ejecuta (un cambio en otros campos no cuenta)
        if (isset($ticket['guard']) && ! $this->guardHolds($ticket['guard'])) {
            $tickets->claim($code, $user);

            return $this->resolve($message, $code, self::ERROR, 'La fecha de ese proceso o el estado del lote cambió después de proponerlo. Pídeme la programación de nuevo para que la revise otra vez.');
        }

        $detail = isset($ticket['data']['movement_detail_id']) ? MovementDetail::with(['movement_detail_quantities'])->find($ticket['data']['movement_detail_id']) : null;
        $data = $this->executable($config, $ticket['data'], $input, $detail, $card['editable'] ?? $config['editable']);

        if (! $tickets->claim($code, $user)) {
            return $this->resolve($message, $code, self::EXPIRED, 'La tarjeta ya se usó o venció.');
        }

        app()->instance(AuditOrigin::CHAT, true);

        try {
            app(RouteGateway::class)->write($user, $config['method'], $ticket['path'] ?? $config['path'], $data);
        } catch (McpFailure $failure) {
            return $this->resolve($message, $code, self::ERROR, $this->failureText($failure));
        } finally {
            app()->forgetInstance(AuditOrigin::CHAT);
        }

        // Las unidades son de los traslados; un turno no las lleva
        $units = isset($data['quantities'])
            ? collect($data['quantities'])->sum(fn ($row) => (int) $row['quantity'])
            : (int) $detail?->movement_detail_quantities->sum('quantity');
        $extra = in_array($config['kind'], ['approve', 'decline', 'cancel', 'send'], true) ? ['units' => $units] : [];

        return $this->resolve($message, $code, self::CONFIRMED, str_replace('{reference}', (string) ($card['reference'] ?? ''), (string) $card['done']), $extra);
    }

    public function cancel(User $user, string $message_id, string $code): array
    {
        [$message, $card] = $this->open($user, $message_id, $code);

        if (($card['status'] ?? null) !== self::PENDING) {
            return $card;
        }

        app(AssistantActionTicket::class)->claim($code, $user);

        return $this->resolve($message, $code, self::CANCELLED, 'Cancelaste la acción: no se hizo ningún cambio.');
    }

    /**
     * El mensaje de Blessi con la tarjeta, si es de esta persona y el ticket es el de la tarjeta.
     *
     * @return array{0: ConversationMessage, 1: array<string, mixed>}
     */
    private function open(User $user, string $message_id, string $code): array
    {
        $conversations = Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->pluck('id');

        $message = ConversationMessage::query()->whereKey($message_id)->whereIn('conversation_id', $conversations)->first();
        $card = $message ? collect($this->cardsOf($message->meta ?: []))->first(fn (array $item) => ($item['ticket'] ?? null) === $code) : null;

        if (! $card) {
            throw new AssistantActionInvalid(['ticket' => 'La tarjeta no existe o no es tuya.']);
        }

        return [$message, $card];
    }

    /**
     * Deja la tarjeta en su estado final (no vuelve a pendiente) y anota el resultado en el mensaje: la línea del historial se
     * agrega al armar lo que se envía a Claude, sin crear otro mensaje de Blessi.
     *
     * @return array<string, mixed>
     */
    private function resolve(ConversationMessage $message, string $code, string $status, string $result, array $extra = []): array
    {
        // Se relee el mensaje: otra tarjeta del mismo mensaje pudo resolverse mientras tanto
        $message->refresh();
        $meta = $message->meta ?: [];
        $cards = $this->cardsOf($meta);
        $index = collect($cards)->search(fn (array $item) => ($item['ticket'] ?? null) === $code);
        $card = $cards[$index] ?? [];
        $card['status'] = $status;
        $card['result'] = $result;
        $card = $extra + $card;
        $card['history_line'] = match ($status) {
            self::CONFIRMED => 'Resultado de la tarjeta: la persona la confirmó y la acción se ejecutó. '.$result,
            self::CANCELLED => 'Resultado de la tarjeta: la persona la canceló; no se hizo ningún cambio.',
            self::EXPIRED => 'Resultado de la tarjeta: venció sin confirmarse; no se hizo ningún cambio.',
            default => 'Resultado de la tarjeta: la persona la confirmó pero no se pudo ejecutar. '.$result,
        };

        if ($index !== false) {
            $cards[$index] = $card;
        }

        $meta['actions'] = $cards;
        $meta['action'] = $cards[0] ?? $card;
        $message->meta = $meta;
        $message->save();

        return $card;
    }

    private function failureText(McpFailure $failure): string
    {
        $payload = $failure->payload;

        if (($payload['type'] ?? null) === 'validation') {
            return collect($payload['errors'] ?? [])->flatten()->first() ?: 'Kanri no aceptó la acción.';
        }

        if (($payload['type'] ?? null) === 'permission') {
            return 'No tienes permiso para realizar esta acción en Kanri.';
        }

        return 'Kanri no pudo completar la acción en este momento. Inténtalo de nuevo en Kanri.';
    }

    private function failure(string $type, string $message): McpFailure
    {
        return new McpFailure(['ok' => false, 'type' => $type, 'message' => $message]);
    }

    // -------- Traslados: aprobar, rechazar, cancelar y enviar ------------------------------------

    /**
     * Aprobar, rechazar o cancelar un traslado que ya existe: Blessi solo identifica el traslado (y la observación o las cantidades).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeDecision(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data, bool $show_curve): array
    {
        $data = Arr::only($data, $config['fields']);

        if ((int) ($data['movement_detail_id'] ?? 0) < 1) {
            throw $this->failure('invalid', 'Falta identificar el traslado. Búscalo con las consultas y vuelve a proponer.');
        }

        $data['movement_detail_id'] = (int) $data['movement_detail_id'];

        if (array_key_exists('observation', $data) && trim((string) $data['observation']) === '') {
            unset($data['observation']);
        }

        // El FormRequest real de la ruta comprueba el permiso y las reglas
        $this->simulate($user, $config['method'], $config['path'], $data);

        $detail = MovementDetail::with(['movement' => ['model', 'production_order_detail' => ['model', 'production_order']], 'model' => ['model'], 'movement_detail_quantities' => ['size']])->find($data['movement_detail_id']);

        $ticket = app(AssistantActionTicket::class)->issue($user, $conversation_id, $action, $data);

        return $this->register($run_id, $this->card($action, $config, $detail, $data, $ticket, $show_curve));
    }

    /**
     * Enviar un traslado: Blessi solo dice qué lote (movimiento del proceso que envía), a qué proceso y, si la persona lo dijo,
     * cuántas unidades por talla. Kanri arma el cuerpo completo de la ruta con lo disponible que calcula el modelo (la misma cuenta
     * que valida el FormRequest), el destino siempre es el mismo lote y destino, y sin cantidades se propone todo lo disponible.
     * Nunca se manda más de lo disponible en una talla ni se compensa con otra.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeSend(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $origin = Movement::with(['model', 'production_order_detail' => ['model' => ['trademark' => ['sizes']], 'production_order']])->find((int) ($data['movement_id'] ?? 0));

        if (! $origin || $origin->model_type !== Process::class) {
            throw $this->failure('invalid', 'Falta identificar el lote en el proceso que envía. Búscalo con las consultas y vuelve a proponer.');
        }

        // Pasar las unidades a OTRA referencia («reasignar» en la pantalla): el lote y destino de la otra referencia; sin proceso, el mismo
        $target = $this->targetOf($origin, (int) ($data['destination_detail_id'] ?? 0) ?: $this->detailOfReference($origin, (string) ($data['destination_reference'] ?? ''), (string) ($data['destination_destination'] ?? '')));
        $valid = $this->destinations($origin->model);

        if ($target) {
            $valid = $valid->prepend($origin->model)->unique('id')->values();
            $data['destination_process_id'] = (int) ($data['destination_process_id'] ?? 0) ?: $origin->model_id;
        }

        $destination = $valid->firstWhere('id', (int) ($data['destination_process_id'] ?? 0));

        if (! $destination) {
            throw $this->failure('invalid', 'Ese proceso no es un destino válido para un traslado de otro proceso desde '.$origin->model->name.'. Los destinos válidos son: '.$valid->pluck('name')->implode(', ').'. Pasar unidades a OTRA referencia sin cambiar de proceso SÍ se puede: en ese caso manda destination_reference con esa referencia (por ejemplo «ZA462047-A») y no mandes destination_process_id. Si no es eso, pregúntale a la persona a cuál proceso va; no propongas hasta que lo diga.');
        }

        $available = $origin->availableBySize()->filter(fn (int $units) => $units > 0);

        if ($available->isEmpty()) {
            throw $this->failure('invalid', 'Ese lote no tiene unidades disponibles para enviar desde '.$origin->model->name.'. Díselo a la persona.');
        }

        $requested = collect($data['quantities'] ?? [])->mapWithKeys(fn ($row) => [(int) ($row['size_id'] ?? 0) => (int) ($row['quantity'] ?? 0)]);
        $redistributions = collect($data['redistributions'] ?? [])
            ->map(fn ($row) => ['output_size_id' => (int) ($row['from_size_id'] ?? 0), 'input_size_id' => (int) ($row['to_size_id'] ?? 0), 'quantity' => (int) ($row['quantity'] ?? 0)])
            ->filter(fn (array $row) => $row['quantity'] > 0)
            ->values();
        $names = Size::query()->whereKey($available->keys()->merge($requested->keys())->merge($redistributions->pluck('output_size_id'))->merge($redistributions->pluck('input_size_id'))->all())->pluck('name', 'id');

        $to_send = $this->quantitiesToSend($available, $requested, $redistributions, $names, filter_var($data['only_listed'] ?? false, FILTER_VALIDATE_BOOLEAN));

        if ($to_send->sum() < 1) {
            throw $this->failure('invalid', 'No hay unidades para enviar con esas cantidades. Pregúntale a la persona cuántas quiere enviar.');
        }

        $this->checkTargetSizes($target, $to_send, $names);

        $order = $origin->production_order_detail?->model?->trademark?->sizes?->pluck('id') ?? collect();

        $body = [
            'movement_origin_id' => $origin->id,
            'origin' => ['production_order_detail_id' => $origin->production_order_detail_id, 'process' => ['model_type' => Process::class, 'model_id' => $origin->model_id]],
            'destination' => ['production_order_detail_id' => $target?->id ?? $origin->production_order_detail_id, 'process' => ['model_type' => Process::class, 'model_id' => $destination->id]],
            'quantities' => $to_send->map(fn (int $units, int $size_id) => ['size_id' => $size_id, 'quantity' => $units])->values()->all(),
        ];

        if ($redistributions->isNotEmpty()) {
            $body['redistributions'] = $redistributions->all();
        }

        // El FormRequest real de la ruta comprueba el permiso, el proceso asignado y el disponible
        $this->simulate($user, $config['method'], $config['path'], $body);

        $sizes = $available->keys()->merge($to_send->keys())->unique()
            ->sortBy(fn (int $size_id) => $order->search($size_id) === false ? PHP_INT_MAX : $order->search($size_id))
            ->map(fn (int $size_id) => [
                'size_id' => $size_id,
                'name' => $names[$size_id] ?? null,
                'sent' => (int) $available->get($size_id, 0),
                'accepted' => (int) $to_send->get($size_id, 0),
            ])->values()->all();

        $ticket = app(AssistantActionTicket::class)->issue($user, $conversation_id, $action, $body);

        $card = [
            'ticket' => $ticket['code'],
            'action' => $action,
            'kind' => $config['kind'],
            'title' => $config['title'],
            'confirm_label' => $config['confirm_label'],
            'status' => self::PENDING,
            'expires_at' => $ticket['expires_at'],
            'reference' => collect([$origin->production_order_detail?->model?->code, $origin->production_order_detail?->production_order?->cut])->filter()->implode('-'),
            'from' => $origin->model->name,
            'to' => $destination->name,
            'target' => $target ? collect([$target->model?->code, $target->production_order?->cut])->filter()->implode('-').' · '.$target->destination : null,
            'show_curve' => false,
            'sizes' => $sizes,
            'summary' => $this->summary($config['kind'], $sizes),
            'observation' => null,
            'observation_required' => false,
            'editable' => $config['editable'],
            'done' => str_replace('{destination}', $destination->name, (string) $config['done']),
        ];

        return $this->register($run_id, $card);
    }

    /**
     * Resuelve en Kanri la referencia que dijo la persona («ZA462047-A»: el código del producto y, tras el último guion, el corte) al lote y
     * destino que recibe, para que Blessi no tenga que buscar identificadores. Se descarta el lote y destino donde ya están las unidades; si quedan
     * varios destinos y la persona no dijo cuál, Blessi tiene que preguntarlo.
     */
    private function detailOfReference(Movement $origin, string $reference, string $destination): int
    {
        $reference = trim($reference);

        if ($reference === '') {
            return 0;
        }

        $dash = strrpos($reference, '-');
        $code = trim($dash === false ? $reference : substr($reference, 0, $dash));
        $cut = $dash === false ? '' : trim(substr($reference, $dash + 1));

        $details = ProductionOrderDetail::query()
            ->where('model_type', Product::class)
            ->whereNotNull('destination')
            ->whereKeyNot($origin->production_order_detail_id)
            ->whereHasMorph('model', [Product::class], fn ($query) => $query->where('code', $code))
            ->when($cut !== '', fn ($query) => $query->whereHas('production_order', fn ($order) => $order->where('cut', $cut)))
            ->when(trim($destination) !== '', fn ($query) => $query->where('destination', mb_strtoupper(trim($destination))))
            ->orderBy('destination')
            ->get();

        if ($details->isEmpty()) {
            throw $this->failure('invalid', "No encontré la referencia $reference para recibir unidades (con ese destino, distinta de donde están). Díselo a la persona y pídele que la revise.");
        }

        // Sin destino dicho, se asume el mismo destino donde ya están las unidades (de NACIONAL a NACIONAL); la tarjeta lo muestra
        $same = trim($destination) === '' ? $details->where('destination', $origin->production_order_detail?->destination) : collect();

        if ($same->count() === 1) {
            return (int) $same->first()->id;
        }

        if ($details->count() > 1) {
            throw $this->failure('invalid', "La referencia $reference tiene varios destinos: ".$details->pluck('destination')->implode(', ').'. Pregúntale a la persona a cuál con ask_clarification (una pregunta, una opción por destino) y vuelve a proponer con destination_destination.');
        }

        return (int) $details->first()->id;
    }

    /**
     * El lote y destino de OTRA referencia a la que se pasan las unidades (reasignar). Tiene que ser el lote y destino de un producto
     * (no un insumo), distinto de donde están las unidades; en la pantalla salen las mismas opciones (reassignment_options).
     */
    private function targetOf(Movement $origin, int $detail_id): ?ProductionOrderDetail
    {
        if ($detail_id < 1) {
            return null;
        }

        $target = ProductionOrderDetail::with(['model' => ['trademark' => ['sizes']], 'production_order'])->find($detail_id);

        if (! $target || $target->model_type !== Product::class || blank($target->destination)) {
            throw $this->failure('invalid', 'Esa referencia con su destino no existe para recibir unidades. Búscala de nuevo con la consulta de referencias y destinos.');
        }

        if ((int) $target->id === (int) $origin->production_order_detail_id) {
            throw $this->failure('invalid', 'Esa es la misma referencia y destino donde ya están las unidades. Si quiere moverlas de proceso, no mandes destination_detail_id.');
        }

        return $target;
    }

    /**
     * Las tallas que se pasan a otra referencia tienen que ser tallas de su marca (como en la pantalla, que apaga las que no).
     *
     * @param  Collection<int, int>  $to_send
     * @param  Collection<int, string>  $names
     */
    private function checkTargetSizes(?ProductionOrderDetail $target, Collection $to_send, Collection $names): void
    {
        $allowed = $target?->model?->trademark?->sizes?->pluck('id');

        if (! $allowed || $allowed->isEmpty()) {
            return;
        }

        $missing = $to_send->keys()->reject(fn (int $size_id) => $allowed->contains($size_id))->map(fn (int $size_id) => $names[$size_id] ?? $size_id)->implode(', ');

        if ($missing !== '') {
            throw $this->failure('invalid', 'La referencia '.collect([$target->model?->code, $target->production_order?->cut])->filter()->implode('-')." no maneja las tallas $missing. Dile a la persona cuáles tallas sí puede pasar y pregúntale si pasa solo esas (only_listed).");
        }
    }

    /**
     * Lo que se envía de cada talla. La persona dice las tallas que le importan; las demás van completas (lo disponible), salvo que haya
     * dicho que solo esas (`only_listed`). Sin cantidades se envía todo lo disponible. Si una talla pide más de lo que hay, la falta la
     * cubre otra talla (redistribución, igual que en la pantalla): una talla que la persona nombró solo puede dar lo que le sobra de lo que
     * pidió y una que no nombró da de lo suyo y entonces se envía menos de esa. Lo que recibe una talla es exactamente lo que le falta.
     *
     * @param  Collection<int, int>  $available  Unidades disponibles por talla (solo las que tienen)
     * @param  Collection<int, int>  $requested  Lo que la persona pidió por talla (puede traer ceros)
     * @param  Collection<int, array{output_size_id: int, input_size_id: int, quantity: int}>  $redistributions
     * @param  Collection<int, string>  $names
     * @return Collection<int, int> Unidades a enviar por talla, sin ceros
     */
    private function quantitiesToSend(Collection $available, Collection $requested, Collection $redistributions, Collection $names, bool $only_listed): Collection
    {
        if ($redistributions->isNotEmpty() && $requested->isEmpty()) {
            throw $this->failure('invalid', 'Para cubrir una talla con otra primero tienes que saber cuántas unidades por talla quiere enviar la persona.');
        }

        if ($redistributions->contains(fn (array $row) => $row['output_size_id'] < 1 || $row['input_size_id'] < 1 || $row['output_size_id'] === $row['input_size_id'])) {
            throw $this->failure('invalid', 'Cada cambio entre tallas necesita dos tallas distintas: la que da las unidades (from_size_id) y la que cubre (to_size_id).');
        }

        $donated = $redistributions->groupBy('output_size_id')->map->sum('quantity');
        $received = $redistributions->groupBy('input_size_id')->map->sum('quantity');
        $implicit = $requested->isEmpty() || ! $only_listed ? $available->reject(fn (int $units, int $size_id) => $requested->has($size_id)) : collect();
        $have = fn (int $size_id) => (int) $available->get($size_id, 0);
        $can_give = fn (int $size_id) => $requested->has($size_id) ? max(0, $have($size_id) - (int) $requested->get($size_id)) : ($implicit->has($size_id) ? $have($size_id) : 0);
        $name = fn (int $size_id) => $names[$size_id] ?? '';

        foreach ($requested->keys()->merge($implicit->keys())->merge($donated->keys())->merge($received->keys())->unique() as $size_id) {
            if ($donated->get($size_id, 0) > $can_give($size_id)) {
                throw $this->failure('invalid', 'La talla '.$name($size_id).' solo puede dar '.$can_give($size_id).' unidades a otra talla. Díselo a la persona y pregúntale de cuál otra talla las toma.');
            }

            if (! $requested->has($size_id)) {
                if ($received->get($size_id, 0) > 0) {
                    throw $this->failure('invalid', 'La talla '.$name($size_id).' no tiene unidades pedidas, así que no necesita que la cubran con otra.');
                }

                continue;
            }

            $short = max(0, (int) $requested->get($size_id) - $have($size_id));
            $got = (int) $received->get($size_id, 0);

            if ($got > $short) {
                throw $this->failure('invalid', 'La talla '.$name($size_id).' no necesita que la cubran con otra: tiene '.$have($size_id).' y piden '.(int) $requested->get($size_id).'.');
            }

            if ($got < $short) {
                $donors = $available->keys()->reject(fn (int $other) => $other === $size_id)->filter(fn (int $other) => $can_give($other) - (int) $donated->get($other, 0) > 0)
                    ->map(fn (int $other) => 'talla '.$name($other).': hasta '.($can_give($other) - (int) $donated->get($other, 0)))->implode(', ');

                $size = $name($size_id);
                $lacks = $short - $got;
                $stock = $have($size_id);

                throw $this->failure('invalid', "En la talla $size piden ".(int) $requested->get($size_id)." pero solo hay $stock: faltan $lacks. NO propongas todavía y no preguntes en texto. Dile a la persona en una frase que no se puede enviar eso porque en la talla $size solo hay $stock y llama ask_clarification UNA sola vez con DOS preguntas. La 1 (chip «Envío»): «¿Cómo lo hago?» con las opciones «Enviar solo las {$stock}» y «Redistribuir unidades por tallas» (por defecto la primera). ".($donors === ''
                    ? 'Ninguna otra talla puede darlas, así que no hagas la pregunta 2: ofrece solo las dos opciones y, si elige redistribuir, dile que no hay de dónde. '
                    : "La 2 (chip «Talla»): «Faltan $lacks unidades: ¿de cuál talla las tomo?» con una opción por talla que puede dar (máximo 4; con su cuántas hay en la descripción): $donors; y con only_if = {question: 1, option: «Redistribuir unidades por tallas»} para que solo salga si elige redistribuir. ").
                    "Con la respuesta vuelve a proponer: si eligió enviar solo lo que hay, quantities con la talla $size en $stock; si redistribuye, quantities con la talla $size en ".(int) $requested->get($size_id).' y redistributions (from_size_id = la talla elegida, to_size_id = la talla '.$size.', quantity = '.$lacks.'). Si ninguna talla sola alcanza, pregúntale en texto cuántas toma de cada una.');
            }
        }

        return $requested->filter(fn (int $units) => $units > 0)
            ->union($implicit->map(fn (int $units, int $size_id) => $units - (int) $donated->get($size_id, 0))->filter(fn (int $units) => $units > 0));
    }

    /**
     * Procesos a los que puede enviar uno que envía: los anteriores y los siguientes de la cadena y los de resguardo (DISEÑO, EXTRAVIADO); desde un
     * resguardo, los de la cadena menos el primero. Es la misma regla de MovementSaveRequest y de la pantalla (reasignar otro lote queda fuera).
     *
     * @return Collection<int, Process>
     */
    private function destinations(Process $origin): Collection
    {
        if ($origin->isHolding()) {
            return Process::where('settings->in_production_order', true)->whereHas('before_processes')->get()->reject->isHolding()->values();
        }

        return $origin->after_processes->merge($origin->before_processes)->merge(Process::holding()->get())->unique('id')->reject(fn (Process $process) => $process->id === $origin->id)->values();
    }

    /**
     * La tarjeta que ve la persona: todo sale de Kanri, nada lo escribe Claude.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @param  array{code: string, expires_at: string}  $ticket
     * @return array<string, mixed>
     */
    private function card(string $action, array $config, MovementDetail $detail, array $data, array $ticket, bool $show_curve): array
    {
        $order_detail = $detail->movement?->production_order_detail;
        $proposed = collect($data['quantities'] ?? [])->mapWithKeys(fn ($row) => [(int) ($row['size_id'] ?? 0) => (int) ($row['quantity'] ?? 0)]);
        $approves = $config['kind'] === 'approve';

        $sizes = $detail->movement_detail_quantities->map(fn ($row) => [
            'size_id' => $row->size_id,
            'name' => $row->size?->name,
            'sent' => (int) $row->quantity,
            'accepted' => $approves ? min((int) $row->quantity, (int) ($proposed[$row->size_id] ?? $row->quantity)) : null,
        ])->values()->all();

        return [
            'ticket' => $ticket['code'],
            'action' => $action,
            'kind' => $config['kind'],
            'title' => $config['title'],
            'confirm_label' => $config['confirm_label'],
            'status' => self::PENDING,
            'expires_at' => $ticket['expires_at'],
            'reference' => collect([$order_detail?->model?->code, $order_detail?->production_order?->cut])->filter()->implode('-'),
            'from' => $detail->model?->model?->name,
            'to' => $detail->movement?->model?->name,
            'show_curve' => $show_curve,
            'sizes' => $sizes,
            'summary' => $this->summary($config['kind'], $sizes),
            'observation' => $data['observation'] ?? null,
            'observation_required' => $this->needsReason($config['kind']),
            'editable' => $show_curve ? $config['editable'] : array_values(array_diff($config['editable'], ['quantities'])),
            'done' => $config['done'],
        ];
    }

    /**
     * El resumen que Kanri arma con las cantidades del ticket (nunca con el texto de Blessi): el total aceptado de lo enviado, cada
     * talla que cambia y, si no cambia ninguna, que todas van completas.
     *
     * @param  array<int, array{name: ?string, sent: int, accepted: ?int}>  $sizes
     * @return array<int, string>
     */
    private function summary(string $kind, array $sizes): array
    {
        $sent = array_sum(array_column($sizes, 'sent'));

        if ($kind === 'cancel') {
            return ["Cancelas el traslado completo ($sent unidades)"];
        }

        if ($kind === 'send') {
            $total = array_sum(array_column($sizes, 'accepted'));
            $lines = array_map(
                fn ($size) => 'Talla '.$size['name'].': '.$size['accepted'].' '.($size['accepted'] === 1 ? 'unidad' : 'unidades'),
                array_values(array_filter($sizes, fn ($size) => $size['accepted'] > 0))
            );

            return [...$lines, "Total: $total ".($total === 1 ? 'unidad' : 'unidades')];
        }

        if ($kind !== 'approve') {
            return ["Rechazas el traslado completo ($sent unidades)"];
        }

        $changes = array_values(array_filter($sizes, fn ($size) => $size['accepted'] < $size['sent']));

        if ($changes === []) {
            return ["Todas las tallas completas ($sent)"];
        }

        return array_merge(
            ['Aceptas '.array_sum(array_column($sizes, 'accepted'))." de $sent"],
            array_map(fn ($size) => 'Talla '.$size['name'].": {$size['accepted']} de {$size['sent']}", $changes)
        );
    }

    /**
     * Lo que se envía a la ruta: lo del ticket y, de lo editable, lo que la persona cambió. Cada talla aceptada no puede superar lo
     * enviado y rechazar exige el motivo; si no, lanza una validación y el ticket sigue sirviendo.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $editable  Lo que la tarjeta dejó editar (sin las cantidades si no se mostró la curva).
     * @return array<string, mixed>
     */
    private function executable(array $config, array $data, array $input, ?MovementDetail $detail, array $editable): array
    {
        $errors = [];

        if (in_array('observation', $editable, true) && array_key_exists('observation', $input)) {
            $observation = trim((string) $input['observation']);

            if ($observation === '') {
                unset($data['observation']);
            } else {
                $data['observation'] = $observation;
            }
        }

        if (mb_strlen((string) ($data['observation'] ?? '')) > 255) {
            $errors['observation'] = 'El texto es muy largo (máximo 255 caracteres).';
        }

        if ($this->needsReason($config['kind']) && trim((string) ($data['observation'] ?? '')) === '') {
            $errors['observation'] = $config['kind'] === 'cancel' ? 'Escribe el motivo de la cancelación.' : 'Escribe el motivo del rechazo.';
        }

        if ($config['kind'] === 'approve' && in_array('quantities', $editable, true) && is_array($input['quantities'] ?? null)) {
            $sent = $detail?->movement_detail_quantities->mapWithKeys(fn ($row) => [(int) $row->size_id => (int) $row->quantity]) ?? collect();
            $quantities = [];

            foreach ($input['quantities'] as $row) {
                $size = (int) ($row['size_id'] ?? 0);
                $quantity = $row['quantity'] ?? null;

                if (! $sent->has($size) || ! is_numeric($quantity) || (int) $quantity < 0 || (int) $quantity > $sent[$size]) {
                    $errors['quantities'] = 'Las cantidades aceptadas no pueden superar lo enviado.';

                    break;
                }

                $quantities[] = ['size_id' => $size, 'quantity' => (int) $quantity];
            }

            $data['quantities'] = $quantities;
        }

        if ($errors) {
            throw new AssistantActionInvalid($errors);
        }

        return $data;
    }

    /**
     * Rechazar y cancelar un traslado exigen el motivo en la tarjeta (la ruta de cancelar lo deja opcional, pero quien lo cancela debe explicarlo).
     */
    private function needsReason(string $kind): bool
    {
        return in_array($kind, ['decline', 'cancel'], true);
    }

    // -------- Turnos: crear, ajustar y desactivar -----------------------------------------------------

    /**
     * Crear un turno: Blessi dice el proceso (por nombre), la fecha, las horas y, si la persona la dio, la meta por hora. Kanri busca el
     * proceso entre los que la persona tiene asignados y arma el cuerpo de la ruta; el FormRequest real revisa todo lo demás (fechas
     * pasadas, cruces con otros turnos y la meta, que es obligatoria cuando el proceso se mide por lotes).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeCreateShift(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $process = $this->shiftProcess($user, (string) ($data['process'] ?? ''));
        $date = $this->shiftDate($data['date'] ?? null);
        $start = $this->shiftTime($data['start_time'] ?? null, 'la hora de inicio');
        $end = $this->shiftTime($data['end_time'] ?? null, 'la hora de fin');
        $goal = $this->shiftGoal($data['hourly_goal'] ?? null);

        $body = [
            'model_type' => Process::class,
            'model_id' => $process->id,
            'date' => $date->toDateString(),
            'start_time' => $start,
            'end_time' => $end,
            'settings' => ['goal_hour' => $goal],
        ];

        $this->simulate($user, $config['method'], $config['path'], $body);

        $summary = array_values(array_filter(["Horario: {$start} a {$end}", $goal !== null ? 'Meta por hora: '.$goal : null]));

        return $this->shiftCard($user, $run_id, $conversation_id, $action, $config, $config['path'], $body, $process, $date, "{$start} a {$end}", $summary);
    }

    /**
     * Ajustar un turno: Blessi identifica el turno (proceso + fecha y, si hay varios ese día, la hora de inicio) y manda solo lo que
     * cambia. Kanri completa el id y la ruta, y la tarjeta muestra cada cambio como «antes → después» y avisa si la programación del turno
     * se mueve con él. Un turno en curso solo admite cambiar la hora de fin (la misma regla de la pantalla).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeUpdateShift(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $process = $this->shiftProcess($user, (string) ($data['process'] ?? ''));
        $shift = $this->shiftOf($process, $this->shiftDate($data['date'] ?? null), $data['start_time'] ?? null);

        $body = [];
        $summary = [];
        $date = $shift->date;
        $start = substr((string) $shift->start_time, 0, 5);
        $end = substr((string) $shift->end_time, 0, 5);

        if (filled($data['new_date'] ?? null)) {
            $date = $this->shiftDate($data['new_date']);
            $body['date'] = $date->toDateString();
            $summary[] = 'Fecha: '.$this->dayLabel($shift->date).' → '.$this->dayLabel($date);
        }

        if (filled($data['new_start_time'] ?? null)) {
            $start = $this->shiftTime($data['new_start_time'], 'la nueva hora de inicio');
            $body['start_time'] = $start;
            $summary[] = 'Hora de inicio: '.substr((string) $shift->start_time, 0, 5).' → '.$start;
        }

        if (filled($data['new_end_time'] ?? null)) {
            $end = $this->shiftTime($data['new_end_time'], 'la nueva hora de fin');
            $body['end_time'] = $end;
            $summary[] = 'Hora de fin: '.substr((string) $shift->end_time, 0, 5).' → '.$end;
        }

        if (array_key_exists('hourly_goal', $data) && $data['hourly_goal'] !== null && $data['hourly_goal'] !== '') {
            $goal = $this->shiftGoal($data['hourly_goal']);
            $body['settings'] = ['goal_hour' => $goal];
            $summary[] = 'Meta por hora: '.($shift->settings->goal_hour ?? 'sin meta').' → '.$goal;
        }

        if ($body === []) {
            throw $this->failure('invalid', 'No dijiste qué cambiar del turno. Pregúntale qué quiere cambiar: la fecha, la hora de inicio, la hora de fin o la meta por hora.');
        }

        if ($shift->status === Productivity::IN_PROGRESS && array_diff(array_keys($body), ['end_time']) !== []) {
            throw $this->failure('invalid', 'Ese turno ya está en curso: solo se puede cambiar la hora de fin. Díselo a la persona.');
        }

        $scheduled = $shift->productivity_details()->scheduled()->count();

        if ($scheduled > 0 && (isset($body['date']) || isset($body['start_time']))) {
            $summary[] = ($scheduled === 1 ? 'El trabajo programado del turno se mueve' : "Los {$scheduled} trabajos programados del turno se mueven").' con el nuevo horario. Si alguno queda fuera del turno o con su gente ocupada, Kanri no deja guardar.';
        } elseif ($scheduled > 0 && isset($body['end_time'])) {
            $summary[] = 'La programación del turno no cambia; si algún trabajo queda fuera del nuevo horario, Kanri no deja guardar.';
        }

        $path = $this->pathOf($config, ['id' => $shift->id]);

        $this->simulate($user, $config['method'], $path, $body);

        return $this->shiftCard($user, $run_id, $conversation_id, $action, $config, $path, $body, $process, $shift->date, substr((string) $shift->start_time, 0, 5).' a '.substr((string) $shift->end_time, 0, 5), $summary);
    }

    /**
     * Desactivar un turno (en la pantalla se llama «Desactivar»; se puede volver a activar): solo uno que todavía no inició y sin trabajos.
     * Blessi identifica el turno por proceso + fecha (+ hora de inicio si hay varios); el FormRequest real dice por qué no se puede.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeDeleteShift(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $process = $this->shiftProcess($user, (string) ($data['process'] ?? ''));
        $shift = $this->shiftOf($process, $this->shiftDate($data['date'] ?? null), $data['start_time'] ?? null);
        $path = $this->pathOf($config, ['id' => $shift->id]);

        $this->simulate($user, $config['method'], $path, []);

        $hours = substr((string) $shift->start_time, 0, 5).' a '.substr((string) $shift->end_time, 0, 5);

        return $this->shiftCard($user, $run_id, $conversation_id, $action, $config, $path, [], $process, $shift->date, $hours, [
            "Horario: {$hours}",
            'El turno se desactiva; se puede volver a activar desde Turnos.',
        ]);
    }

    /**
     * La tarjeta de un turno: el proceso y el día arriba, las líneas que arma Kanri y el texto de «hecho» ya con el proceso y el día.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @param  array<int, string>  $summary
     * @return array<string, mixed>
     */
    private function shiftCard(User $user, string $run_id, string $conversation_id, string $action, array $config, string $path, array $body, Process $process, Carbon $date, string $hours, array $summary): array
    {
        $ticket = app(AssistantActionTicket::class)->issue($user, $conversation_id, $action, $body, $path, $process->id);
        $day = $this->dayLabel($date);

        return $this->register($run_id, [
            'ticket' => $ticket['code'],
            'action' => $action,
            'kind' => $config['kind'],
            'title' => $config['title'],
            'confirm_label' => $config['confirm_label'],
            'status' => self::PENDING,
            'expires_at' => $ticket['expires_at'],
            'reference' => "{$process->name} · {$day}",
            'detail' => $hours,
            'from' => null,
            'to' => null,
            'target' => null,
            'show_curve' => false,
            'sizes' => [],
            'summary' => $summary,
            'observation' => null,
            'observation_required' => false,
            'editable' => $config['editable'],
            'done' => str_replace(['{process}', '{date}'], [$process->name, $day], (string) $config['done']),
        ]);
    }

    /**
     * El proceso que dijo la persona, entre los que tiene asignados (sin importar mayúsculas ni tildes). Si no dijo ninguno y tiene uno solo,
     * es ese; si tiene varios, Blessi tiene que preguntar cuál.
     */
    private function shiftProcess(User $user, string $name): Process
    {
        $processes = $user->processes()->orderBy('name')->get();

        if ($processes->isEmpty()) {
            throw $this->failure('invalid', 'La persona no tiene procesos asignados, así que no puede hacer cambios en turnos. Díselo y no propongas la acción.');
        }

        if (trim($name) === '') {
            if ($processes->count() === 1) {
                return $processes->first();
            }

            throw $this->failure('invalid', 'Falta el proceso. Tiene asignados: '.$processes->pluck('name')->implode(', ').'. Pregúntale cuál con ask_clarification (una opción por proceso).');
        }

        $normalize = fn (string $text) => Str::upper(Str::ascii(trim($text)));
        $process = $processes->first(fn (Process $item) => $normalize($item->name) === $normalize($name));

        if (! $process) {
            throw $this->failure('invalid', "La persona no tiene asignado el proceso «{$name}», así que no puede hacer cambios ahí. Los que tiene: ".$processes->pluck('name')->implode(', ').'. Díselo y no propongas la acción.');
        }

        $this->ensureProcessAssigned($user, $process->id);

        return $process;
    }

    private function shiftDate(mixed $value): Carbon
    {
        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', trim($value)) : null;
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== trim((string) $value)) {
            throw $this->failure('invalid', 'Falta la fecha del turno o no es válida. Calcúlala con la fecha de hoy del contexto y mándala como AAAA-MM-DD; si la persona no la dijo, pregúntasela.');
        }

        return $date;
    }

    /**
     * La hora en formato HH:MM (24 horas). Si no la dijo la persona, Blessi tiene que preguntarla: nunca se asume.
     */
    private function shiftTime(mixed $value, string $what): string
    {
        if (! is_string($value) || ! preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $match) || (int) $match[1] > 23 || (int) $match[2] > 59) {
            throw $this->failure('invalid', "Falta {$what} o no es válida. Mándala como HH:MM en 24 horas (por ejemplo 08:00 o 17:30); si la persona no la dijo, pregúntasela: nunca la supongas.");
        }

        return sprintf('%02d:%02d', (int) $match[1], (int) $match[2]);
    }

    private function shiftGoal(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || (float) $value < 1 || (float) $value != (int) $value) {
            throw $this->failure('invalid', 'La meta por hora tiene que ser un número entero de 1 en adelante. Pregúntasela de nuevo a la persona.');
        }

        return (int) $value;
    }

    /**
     * El turno de un proceso en una fecha. Si ese día hay varios, hace falta la hora de inicio; si no existe o hay varios sin hora, Blessi
     * le cuenta a la persona (y pregunta con ask_clarification, una opción por turno).
     */
    private function shiftOf(Process $process, Carbon $date, mixed $start): Productivity
    {
        $shifts = Productivity::query()
            ->where('model_type', Process::class)
            ->where('model_id', $process->id)
            ->whereDate('date', $date->toDateString())
            ->orderBy('start_time')
            ->get();

        $label = fn (Productivity $shift) => substr((string) $shift->start_time, 0, 5).' a '.substr((string) $shift->end_time, 0, 5);

        if (filled($start)) {
            $wanted = $this->shiftTime($start, 'la hora de inicio del turno');
            $shifts = $shifts->filter(fn (Productivity $shift) => substr((string) $shift->start_time, 0, 5) === $wanted)->values();
        }

        if ($shifts->isEmpty()) {
            throw $this->failure('invalid', "No encontré un turno de {$process->name} para el ".$this->dayLabel($date).(filled($start) ? " que empiece a las {$wanted}" : '').'. Díselo a la persona; puede consultar los turnos con la guía de turnos.');
        }

        if ($shifts->count() > 1) {
            throw $this->failure('invalid', "Hay {$shifts->count()} turnos de {$process->name} ese día: ".$shifts->map($label)->implode(', ').'. Pregúntale cuál con ask_clarification (una opción por turno) y vuelve a proponer con start_time.');
        }

        return $shifts->first();
    }

    // -------- Gestión de producción: programar, reprogramar y quitar la fecha de un lote en un proceso ----

    /**
     * Programar o reprogramar: Blessi dice el lote (su referencia con el corte, o su id), el proceso por nombre y la fecha. Kanri resuelve el
     * lote, revisa lo que la pantalla bloquea (cancelado, pendiente, lugar de producción) y arma el cuerpo de la ruta con SOLO el detalle de
     * ese proceso: la cabecera, la tela, el color y la curva no viajan. El FormRequest real revisa lo demás (proceso ya trabajado, fecha
     * pasada, orden entre procesos, proceso sin aprobar en la ficha).
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeScheduleLot(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $process = $this->managementProcess((string) ($data['process'] ?? ''));
        $order = $this->lotOf($data);
        $date = $this->lotDate($data['date'] ?? null);
        $reference = $this->lotReference($order);
        [$detail, $current] = $this->lotDateOf($order->id, $process->id);

        if ($order->status === ProductionOrder::CANCELLED) {
            throw $this->failure('invalid', "El lote {$reference} está cancelado y un lote cancelado no se programa. Díselo a la persona.");
        }

        if ($order->status === ProductionOrder::PENDING) {
            $offer = isset($this->enabledFor($user)['approve_lot'])
                ? ' Ofrécele aprobarlo desde aquí con una pregunta corta («¿Lo apruebo y luego le pongo la fecha?»): si dice que sí, propón primero approve_lot y, cuando confirme esa tarjeta, propón la fecha.'
                : ' Eso por ahora se hace en la pantalla de Gestión de producción.';

            throw $this->failure('invalid', "El lote {$reference} está pendiente: primero hay que aprobarlo.{$offer} Díselo a la persona y no propongas la fecha todavía.");
        }

        if ($error = app(ProductivityDetailService::class)->branchError($order, $process)) {
            throw $this->failure('invalid', $error.' Díselo a la persona.');
        }

        if ($current === $date->toDateString()) {
            throw $this->failure('invalid', "{$reference} ya tiene esa fecha ({$this->dayLabel($date)}) en {$process->name}. Díselo a la persona: no hay nada que programar.");
        }

        $body = $this->lotBody($order, $process, $detail, $date->toDateString());
        $this->simulate($user, $config['method'], $config['path'], $body);

        $day = $this->dayLabel($date);
        $again = $current !== null;

        return $this->lotCard($user, $run_id, $conversation_id, $action, $config, $body, $order, $process, $reference, $current, [
            'title' => $again ? 'Reprogramar lote' : 'Programar lote',
            'confirm_label' => $again ? 'Reprogramar' : 'Programar',
            'to' => $day,
            'summary' => ['Lote '.$order->cut.' de la referencia '.$order->technical_sheet->product->code, 'Se notificará la programación a otras personas.'],
            'done' => "Listo: {$reference} quedó ".($again ? 'reprogramado' : 'programado')." en {$process->name} para el {$day}.",
        ]);
    }

    /**
     * Aprobar un lote (Pendiente → Aprobado): la misma ruta de la pantalla con solo el id y el estado. Kanri revisa antes lo que la ruta
     * prohíbe para avisar temprano: un lote ya aprobado, cancelado (no se reactiva), con la ficha técnica Pendiente o ya empezado a
     * trabajarse (su estado no cambia). Aprobarlo deja el lote listo para programarse y avisa del cambio a otras personas.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeApproveLot(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $order = $this->lotOf($data);
        $reference = $this->lotReference($order);

        if ($order->status === ProductionOrder::APPROVED) {
            throw $this->failure('invalid', "{$reference} ya está aprobado: no hay nada que aprobar. Díselo a la persona.");
        }

        if ($order->status === ProductionOrder::CANCELLED) {
            throw $this->failure('invalid', "{$reference} está cancelado y un lote cancelado no se reactiva. Díselo a la persona.");
        }

        if ($order->technical_sheet->status === TechnicalSheet::PENDING) {
            throw $this->failure('invalid', "No se puede aprobar {$reference}: su ficha técnica está Pendiente y debe estar En revisión o Aprobado. Díselo a la persona.");
        }

        if (app(ProductionOrderCurveService::class)->isStarted($order->id)) {
            throw $this->failure('invalid', "{$reference} ya se empezó a trabajar y su estado no se cambia. Díselo a la persona.");
        }

        $body = ['id' => $order->id, 'status' => ProductionOrder::APPROVED];
        $this->simulate($user, $config['method'], $config['path'], $body);

        return $this->lotCard($user, $run_id, $conversation_id, $action, $config, $body, $order, null, $reference, null, [
            'title' => $config['title'],
            'confirm_label' => $config['confirm_label'],
            'from' => $order->status,
            'to' => ProductionOrder::APPROVED,
            'summary' => ['Lote '.$order->cut.' de la referencia '.$order->technical_sheet->product->code, 'Aprobarlo lo deja listo para programarse.', 'Se notificará el cambio de estado a otras personas.'],
            'done' => "Listo: {$reference} quedó aprobado.",
        ]);
    }

    /**
     * Quitar la fecha de un lote en un proceso: la misma ruta con la fecha vacía. Si no tiene fecha ahí, no hay nada que quitar.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proposeUnscheduleLot(User $user, string $run_id, string $conversation_id, string $action, array $config, array $data): array
    {
        $data = Arr::only($data, $config['fields']);
        $process = $this->managementProcess((string) ($data['process'] ?? ''));
        $order = $this->lotOf($data);
        $reference = $this->lotReference($order);
        [$detail, $current] = $this->lotDateOf($order->id, $process->id);

        if ($current === null) {
            throw $this->failure('invalid', "{$reference} no tiene fecha en {$process->name}: no hay nada que quitar. Díselo a la persona.");
        }

        $body = $this->lotBody($order, $process, $detail, null);
        $this->simulate($user, $config['method'], $config['path'], $body);

        return $this->lotCard($user, $run_id, $conversation_id, $action, $config, $body, $order, $process, $reference, $current, [
            'title' => $config['title'],
            'confirm_label' => $config['confirm_label'],
            'to' => 'sin fecha',
            'summary' => ['Lote '.$order->cut.' de la referencia '.$order->technical_sheet->product->code, 'La fecha se quita; se puede volver a programar.'],
            'done' => "Listo: a {$reference} se le quitó la fecha de {$process->name}.",
        ]);
    }

    /**
     * La tarjeta de un lote: referencia y proceso arriba, la colección, la fecha de antes → la de después y las líneas que arma Kanri. El
     * ticket guarda la fecha actual del proceso y el estado del lote: si alguno cambia antes de confirmar, no se ejecuta.
     *
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    /**
     * Varias tarjetas de lotes de una sola vez (aprobar, programar o quitar la fecha): una tarjeta por item. Los items que no se pueden
     * proponer (lote cancelado, fecha pasada, tarjeta ya pendiente para ese lote y proceso…) no hacen tarjeta y quedan en una lista de
     * fallas con su motivo. El servidor dedica hasta `batch_seconds` a prepararlas; los items que no alcanza quedan guardados para
     * «continúa». No hay tope de lotes.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{prepared: int, failures: array<int, array{reference: string, process: string, reason: string}>, remaining: int}
     */
    public function proposeMany(User $user, string $run_id, string $conversation_id, string $action, array $items): array
    {
        $config = $this->configFor($user, $action);

        if (! $this->isLotKind($config['kind'])) {
            throw $this->failure('invalid', 'Las listas solo sirven para aprobar, programar o quitar la fecha de lotes. Los traslados y los turnos van de a uno por mensaje.');
        }

        $this->ensureRoom($run_id, $action, $config);

        $items = array_values(array_filter($items, 'is_array'));

        if ($items === []) {
            throw $this->failure('invalid', 'No mandaste ningún lote. Pregúntale a la persona cuáles quiere.');
        }

        $started = microtime(true);
        $budget = (int) config('assistant_chat.write.batch_seconds');
        $prepared = 0;
        $failures = [];
        $remaining = [];
        $this->known_pending = $this->pendingLotKeys($conversation_id, $run_id);

        try {
            foreach ($items as $index => $item) {
                if (microtime(true) - $started >= $budget) {
                    $remaining = array_slice($items, $index);

                    break;
                }

                try {
                    $this->build($user, $run_id, $conversation_id, $action, $config, $item, false);
                    $prepared++;
                } catch (McpFailure $failure) {
                    $failures[] = [
                        'reference' => (string) ($item['reference'] ?? 'lote '.($item['production_order_id'] ?? '?')),
                        'process' => (string) ($item['process'] ?? ''),
                        'reason' => $this->publicReason($failure),
                    ];
                }
            }
        } finally {
            $this->known_pending = null;
        }

        $ttl = now()->addMinutes((int) config('assistant_chat.run_ttl_minutes'));

        if ($failures !== []) {
            Cache::put('ai_run_failures:'.$run_id, [...(array) Cache::get('ai_run_failures:'.$run_id, []), ...$failures], $ttl);
        }

        if ($remaining !== []) {
            $kept = (array) Cache::get('ai_run_pending:'.$run_id, ['action' => $action, 'items' => []]);
            Cache::put('ai_run_pending:'.$run_id, ['action' => $action, 'items' => [...($kept['items'] ?? []), ...$remaining]], $ttl);
        }

        return ['prepared' => $prepared, 'failures' => $failures, 'remaining' => count($remaining)];
    }

    /**
     * «Continúa»: procesa los items que quedaron sin preparar en el último mensaje que los guardó, sin que Claude los reenvíe.
     *
     * @return array{prepared: int, failures: array<int, array{reference: string, process: string, reason: string}>, remaining: int}
     */
    public function continuePending(User $user, string $run_id, string $conversation_id): array
    {
        $message = Conversation::query()->findOrFail($conversation_id)->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->first(fn (ConversationMessage $item) => ! empty(($item->meta ?: [])['pending_items']['items'] ?? null));

        if (! $message) {
            throw $this->failure('invalid', 'No hay lotes pendientes de preparar en esta conversación. Díselo a la persona.');
        }

        $pending = ($message->meta ?: [])['pending_items'];
        Cache::put('ai_run_pending_source:'.$run_id, $message->id, now()->addMinutes((int) config('assistant_chat.run_ttl_minutes')));

        return $this->proposeMany($user, $run_id, $conversation_id, (string) $pending['action'], (array) $pending['items']);
    }

    /**
     * El motivo de una falla, como lo lee la persona: sin las instrucciones que van dirigidas a Blessi.
     */
    private function publicReason(McpFailure $failure): string
    {
        if (($failure->payload['type'] ?? null) === 'validation') {
            return $this->failureText($failure);
        }

        $message = (string) ($failure->payload['message'] ?? 'Kanri no pudo preparar esta tarjeta.');

        return trim((string) preg_replace('/\s+(Díselo|Ofrécele|Pregúntale|Pregúntaselo|Pregúntalo|Pídele|Calcúlala|Termina|No propongas|Si dijo)\b.*$/us', '', $message));
    }

    /**
     * Las llaves «lote:proceso» de las tarjetas que siguen pendientes (en este turno y en los últimos mensajes): para no crear otra tarjeta
     * del mismo lote y proceso mientras la anterior espera.
     *
     * @return array<int, string>
     */
    private function pendingLotKeys(string $conversation_id, string $run_id): array
    {
        $keys = collect($this->registeredCards($run_id))->pluck('lot_key')->filter()->all();

        $messages = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->limit(30)
            ->get() ?? collect();

        foreach ($messages as $message) {
            foreach ($this->cardsOf($message->meta ?: []) as $card) {
                if (isset($card['lot_key']) && ($this->view($card)['status'] ?? null) === self::PENDING) {
                    $keys[] = $card['lot_key'];
                }
            }
        }

        return array_values(array_unique($keys));
    }

    private function lotCard(User $user, string $run_id, string $conversation_id, string $action, array $config, array $body, ProductionOrder $order, ?Process $process, string $reference, ?string $current, array $card): array
    {
        $key = $order->id.':'.($process?->id ?? 0);

        if (in_array($key, $this->known_pending ?? $this->pendingLotKeys($conversation_id, $run_id), true)) {
            throw $this->failure('invalid', 'Ya hay una tarjeta pendiente para este lote y este proceso: confírmala o cancélala antes de pedir otra.');
        }

        $guard = ['production_order_id' => $order->id, 'process_id' => $process?->id, 'date' => $current, 'status' => $order->status];
        $ticket = app(AssistantActionTicket::class)->issue($user, $conversation_id, $action, $body, $config['path'], null, $guard);
        $collection = $order->technical_sheet->collection?->name;

        $registered = $this->register($run_id, [
            'ticket' => $ticket['code'],
            'action' => $action,
            'kind' => $config['kind'],
            'title' => $card['title'],
            'confirm_label' => $card['confirm_label'],
            'status' => self::PENDING,
            'expires_at' => $ticket['expires_at'],
            'lot_key' => $key,
            'lot' => ['reference' => $order->technical_sheet->product->code, 'cut' => $order->cut, 'process' => $process?->name],
            'reference' => $process ? "{$reference} · {$process->name}" : $reference,
            'detail' => $collection ? "Colección {$collection}" : null,
            'from' => $card['from'] ?? ($current ? $this->dayLabel(Carbon::createFromFormat('!Y-m-d', $current)) : 'sin fecha'),
            'to' => $card['to'],
            'target' => null,
            'show_curve' => false,
            'sizes' => [],
            'summary' => $card['summary'],
            'observation' => null,
            'observation_required' => false,
            'editable' => $config['editable'],
            'done' => $card['done'],
        ]);

        if ($this->known_pending !== null) {
            $this->known_pending[] = $key;
        }

        return $registered;
    }

    /**
     * El proceso que dijo la persona entre los que se programan en Gestión de producción (sin importar mayúsculas ni tildes). No exige que
     * la persona lo tenga asignado: la programación es de la programadora.
     */
    private function managementProcess(string $name): Process
    {
        $processes = Process::query()->where('settings->in_production_order', true)->orderBy('name')->get();

        if (trim($name) === '') {
            throw $this->failure('invalid', 'Falta el proceso. Los que se programan en Gestión de producción: '.$processes->pluck('name')->implode(', ').'. Pregúntale cuál con ask_clarification.');
        }

        $normalize = fn (string $text) => Str::upper(Str::ascii(trim($text)));
        $process = $processes->first(fn (Process $item) => $normalize($item->name) === $normalize($name));

        if (! $process) {
            throw $this->failure('invalid', "«{$name}» no es un proceso que se programe en Gestión de producción. Los que se programan: ".$processes->pluck('name')->implode(', ').'. Díselo a la persona.');
        }

        return $process;
    }

    /**
     * El lote que dijo la persona: por su referencia con el corte («ZC172031-A», también con una referencia Stara) o por su id.
     *
     * @param  array<string, mixed>  $data
     */
    private function lotOf(array $data): ProductionOrder
    {
        $with = ['technical_sheet' => ['product', 'collection']];

        if (filled($data['production_order_id'] ?? null)) {
            $order = ProductionOrder::with($with)->find((int) $data['production_order_id']);

            if (! $order) {
                throw $this->failure('invalid', 'No encontré ese lote. Díselo a la persona y pídele la referencia con su corte, por ejemplo ZC172031-A.');
            }

            return $order;
        }

        $reference = trim((string) ($data['reference'] ?? ''));
        $code = $reference;
        $cut = null;

        // «ZC172031-A» es la referencia con su corte; sin la letra final es solo la referencia
        if (preg_match('/^(.+)-([A-Za-z])$/', $reference, $parts)) {
            $code = $parts[1];
            $cut = Str::upper($parts[2]);
        }

        if ($code === '') {
            throw $this->failure('invalid', 'Falta el lote: pídele a la persona la referencia, por ejemplo ZC172031-A.');
        }

        $orders = ProductionOrder::with($with)
            ->when($cut, fn ($query) => $query->where('cut', $cut))
            ->whereHas('technical_sheet', fn ($sheet) => $sheet
                ->whereHas('product', fn ($product) => $product->where('code', $code))
                ->orWhereHas('products', fn ($product) => $product->where('code', $code)))
            ->orderBy('cut')
            ->get();

        if ($orders->isEmpty()) {
            throw $this->failure('invalid', "No encontré el lote {$reference}. Díselo a la persona y confirma la referencia y el corte.");
        }

        if ($cut === null) {
            // Sin corte: si la referencia tiene un solo lote no cancelado es ese; si tiene varios, Blessi pregunta cuál (con su estado)
            $open = $orders->reject(fn (ProductionOrder $order) => $order->status === ProductionOrder::CANCELLED)->values();

            if ($open->isEmpty()) {
                throw $this->failure('invalid', "Todos los lotes de {$code} están cancelados. Díselo a la persona.");
            }

            if ($open->count() > 1) {
                throw $this->failure('invalid', "La referencia {$code} tiene varios lotes: ".$open->map(fn (ProductionOrder $order) => "{$order->cut} ({$order->status})")->implode(', ').'. Pregúntale cuál con ask_clarification, una opción por lote que muestre el corte y su estado (por ejemplo «A · Pendiente»).');
            }

            return $open->first();
        }

        if ($orders->count() > 1) {
            throw $this->failure('invalid', "Hay más de un lote que coincide con {$reference}. Pídele a la persona que confirme la referencia.");
        }

        return $orders->first();
    }

    private function lotReference(ProductionOrder $order): string
    {
        return $order->technical_sheet->product->code.'-'.$order->cut;
    }

    /**
     * La fecha que dijo la persona como AAAA-MM-DD. Nunca se supone: si es ambigua, Blessi la pregunta.
     */
    private function lotDate(mixed $value): Carbon
    {
        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', trim($value)) : null;
        } catch (\Throwable) {
            $date = null;
        }

        if (! $date || $date->format('Y-m-d') !== trim((string) $value)) {
            throw $this->failure('invalid', 'Falta la fecha o no es válida. Calcúlala con la fecha de hoy del contexto y mándala como AAAA-MM-DD; si la persona no la dijo o es ambigua, pregúntasela y nunca propongas una fecha supuesta.');
        }

        return $date;
    }

    /**
     * El detalle del proceso en el lote y su fecha de hoy (AAAA-MM-DD, o null si no tiene).
     *
     * @return array{0: ?ProductionOrderDetail, 1: ?string}
     */
    private function lotDateOf(int $production_order_id, int $process_id): array
    {
        $detail = ProductionOrderDetail::query()
            ->where('production_order_id', $production_order_id)
            ->where('model_type', Process::class)
            ->where('model_id', $process_id)
            ->whereNull('destination')
            ->first();
        $date = $detail?->settings->date ?? null;

        return [$detail, filled($date) ? substr((string) $date, 0, 10) : null];
    }

    /**
     * El cuerpo de la ruta: el id del lote y solo el detalle del proceso con su fecha (null para quitarla).
     *
     * @return array<string, mixed>
     */
    private function lotBody(ProductionOrder $order, Process $process, ?ProductionOrderDetail $detail, ?string $date): array
    {
        return [
            'id' => $order->id,
            'production_order_details' => [[
                'id' => $detail?->id,
                'model_type' => Process::class,
                'model_id' => $process->id,
                'destination' => null,
                'settings' => ['date' => $date],
            ]],
        ];
    }

    /**
     * ¿Siguen igual la fecha de ese proceso y el estado del lote? Es lo único que invalida una tarjeta de lote.
     *
     * @param  array<string, mixed>  $guard
     */
    private function guardHolds(array $guard): bool
    {
        $order = ProductionOrder::find($guard['production_order_id']);

        if (! $order || $order->status !== $guard['status']) {
            return false;
        }

        if (($guard['process_id'] ?? null) === null) {
            return true;
        }

        return $this->lotDateOf($order->id, (int) $guard['process_id'])[1] === ($guard['date'] ?? null);
    }

    /**
     * «jueves 18 de diciembre» (con el año solo si no es el actual).
     */
    private function dayLabel(Carbon $date): string
    {
        $date = $date->copy()->locale('es');

        return $date->translatedFormat('l j \d\e F').($date->year !== now()->year ? ' de '.$date->year : '');
    }
}
