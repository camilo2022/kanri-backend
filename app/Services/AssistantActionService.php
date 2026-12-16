<?php

namespace App\Services;

use App\Exceptions\AssistantActionInvalid;
use App\Mcp\McpFailure;
use App\Mcp\Support\RouteGateway;
use App\Mcp\Support\WriteTicket;
use App\Models\MovementDetail;
use App\Models\User;
use App\Support\AuditOrigin;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Acciones de la lista blanca que están activas.
     *
     * @return array<string, array<string, mixed>>
     */
    public function enabled(): array
    {
        return array_filter((array) config('assistant_chat.write.actions'), fn (array $action) => $action['enabled'] ?? false);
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

    public function registered(string $run_id): ?array
    {
        return Cache::get('ai_run_action:'.$run_id);
    }

    public function discard(string $run_id): void
    {
        Cache::forget('ai_run_action:'.$run_id);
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
        $config = $this->enabled()[$action] ?? null;

        if (! $config) {
            throw $this->failure('invalid', 'Esa acción no está disponible desde el chat. Dile a la persona que la haga en Kanri.');
        }

        if ($this->registered($run_id)) {
            throw $this->failure('limit', 'Solo puedes proponer una acción por mensaje. Termina tu turno y dile a la persona que confirme la tarjeta.');
        }

        $data = Arr::only($data, $config['fields']);

        if ((int) ($data['movement_detail_id'] ?? 0) < 1) {
            throw $this->failure('invalid', 'Falta identificar el traslado. Búscalo con las consultas y vuelve a proponer.');
        }

        $data['movement_detail_id'] = (int) $data['movement_detail_id'];

        if (array_key_exists('observation', $data) && trim((string) $data['observation']) === '') {
            unset($data['observation']);
        }

        // El FormRequest real de la ruta comprueba el permiso y las reglas; el ticket del MCP que deja se descarta
        $prepared = app(RouteGateway::class)->prepare($user, $config['method'], $config['path'], $data);
        app(WriteTicket::class)->claim($prepared['code'], $user);

        $detail = MovementDetail::with(['movement' => ['model', 'production_order_detail' => ['model', 'production_order']], 'model' => ['model'], 'movement_detail_quantities' => ['size']])->find($data['movement_detail_id']);

        $ticket = app(AssistantActionTicket::class)->issue($user, $conversation_id, $action, $data);
        $card = $this->card($action, $config, $detail, $data, $ticket, $show_curve);

        Cache::put('ai_run_action:'.$run_id, $card, now()->addMinutes((int) config('assistant_chat.run_ttl_minutes')));

        return $card;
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
     * Al terminar el turno: guarda la tarjeta en el meta del mensaje final de Blessi.
     *
     * @return array{message_id: string, action: array<string, mixed>}|null
     */
    public function attach(string $run_id, string $conversation_id): ?array
    {
        $card = $this->registered($run_id);
        $this->discard($run_id);

        if (! $card) {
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
        $meta['action'] = $card;
        $message->meta = $meta;

        if (trim((string) $message->content) === '') {
            $message->content = 'Revisa la tarjeta y confirma si todo está bien.';
        }

        $message->save();

        return ['message_id' => $message->id, 'action' => $card];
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
            return $this->resolve($message, self::EXPIRED, 'La tarjeta venció sin confirmarse. Pídemelo de nuevo si todavía lo necesitas.');
        }

        $config = $this->enabled()[$ticket['action']] ?? null;

        if (! $config || ! $this->canWrite($user)) {
            $tickets->claim($code, $user);

            return $this->resolve($message, self::ERROR, 'Esta acción ya no está disponible desde el chat. Hazla en Kanri.');
        }

        $detail = MovementDetail::with(['movement_detail_quantities'])->find($ticket['data']['movement_detail_id']);
        $data = $this->executable($config, $ticket['data'], $input, $detail, $card['editable'] ?? $config['editable']);

        if (! $tickets->claim($code, $user)) {
            return $this->resolve($message, self::EXPIRED, 'La tarjeta ya se usó o venció.');
        }

        app()->instance(AuditOrigin::CHAT, true);

        try {
            app(RouteGateway::class)->write($user, $config['method'], $config['path'], $data);
        } catch (McpFailure $failure) {
            return $this->resolve($message, self::ERROR, $this->failureText($failure));
        } finally {
            app()->forgetInstance(AuditOrigin::CHAT);
        }

        $units = isset($data['quantities'])
            ? collect($data['quantities'])->sum(fn ($row) => (int) $row['quantity'])
            : (int) $detail?->movement_detail_quantities->sum('quantity');

        return $this->resolve($message, self::CONFIRMED, str_replace('{reference}', (string) ($card['reference'] ?? ''), (string) $card['done']), ['units' => $units]);
    }

    public function cancel(User $user, string $message_id, string $code): array
    {
        [$message, $card] = $this->open($user, $message_id, $code);

        if (($card['status'] ?? null) !== self::PENDING) {
            return $card;
        }

        app(AssistantActionTicket::class)->claim($code, $user);

        return $this->resolve($message, self::CANCELLED, 'Cancelaste la acción: no se hizo ningún cambio.');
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
        $card = $message ? (($message->meta ?: [])['action'] ?? null) : null;

        if (! $card || ($card['ticket'] ?? null) !== $code) {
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
    private function resolve(ConversationMessage $message, string $status, string $result, array $extra = []): array
    {
        $meta = $message->meta ?: [];
        $card = $meta['action'] ?? [];
        $card['status'] = $status;
        $card['result'] = $result;
        $card = $extra + $card;
        $card['history_line'] = match ($status) {
            self::CONFIRMED => 'Resultado de la tarjeta: la persona la confirmó y la acción se ejecutó. '.$result,
            self::CANCELLED => 'Resultado de la tarjeta: la persona la canceló; no se hizo ningún cambio.',
            self::EXPIRED => 'Resultado de la tarjeta: venció sin confirmarse; no se hizo ningún cambio.',
            default => 'Resultado de la tarjeta: la persona la confirmó pero no se pudo ejecutar. '.$result,
        };

        $meta['action'] = $card;
        $message->meta = $meta;
        $message->save();

        return $card;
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
}
