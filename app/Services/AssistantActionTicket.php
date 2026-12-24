<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Ticket de una acción que Blessi propone (aprobar o rechazar un traslado…). Es propio del chat: el código lleva una firma HMAC de
 * su id, de la persona y de la conversación, y lo que se va a ejecutar queda en caché con vencimiento, así que ni Claude ni el
 * navegador pueden cambiarlo después de que la persona lo vio, ni usar el ticket de otra persona. Se gasta una sola vez.
 */
class AssistantActionTicket
{
    /**
     * @param  array<string, mixed>  $data  Lo que se enviará a la ruta (solo los campos de la lista blanca)
     * @param  string|null  $path  La ruta ya resuelta con su identificador (si no, se usa la de la configuración)
     * @param  int|null  $process_id  El proceso que debe tener asignado la persona al confirmar
     * @param  array<string, mixed>|null  $guard  Lo que debe seguir igual al confirmar (por ejemplo la fecha de un proceso y el estado de un lote)
     * @return array{code: string, expires_at: string}
     */
    public function issue(User $user, string $conversation_id, string $action, array $data, ?string $path = null, ?int $process_id = null, ?array $guard = null): array
    {
        $id = Str::random(40);
        $minutes = (int) config('assistant_chat.write.ticket_minutes');
        $expires = now()->addMinutes($minutes);

        Cache::put($this->key($id), [
            'user_id' => $user->id,
            'conversation_id' => $conversation_id,
            'action' => $action,
            'data' => $data,
        ] + array_filter(['path' => $path, 'process_id' => $process_id, 'guard' => $guard], fn ($value) => $value !== null), $expires);

        return ['code' => $id.'.'.$this->signature($id, $user->id, $conversation_id), 'expires_at' => $expires->toIso8601String()];
    }

    /**
     * Lo guardado en el ticket sin gastarlo, o null si la firma no es de esta persona o el ticket venció o ya se usó.
     *
     * @return array<string, mixed>|null
     */
    public function peek(string $code, User $user): ?array
    {
        [$id, $ticket] = $this->open($code, $user);

        return $id && ! Cache::has($this->key($id).':used') ? $ticket : null;
    }

    /**
     * Gasta el ticket (una sola vez) y devuelve lo que guardaba, o null si no sirve.
     *
     * @return array<string, mixed>|null
     */
    public function claim(string $code, User $user): ?array
    {
        [$id, $ticket] = $this->open($code, $user);

        if (! $id || ! $ticket) {
            return null;
        }

        if (! Cache::add($this->key($id).':used', true, now()->addMinutes((int) config('assistant_chat.write.ticket_minutes') + 1))) {
            return null;
        }

        Cache::forget($this->key($id));

        return $ticket;
    }

    /**
     * @return array{0: ?string, 1: ?array<string, mixed>}
     */
    private function open(string $code, User $user): array
    {
        [$id, $signature] = array_pad(explode('.', trim($code), 2), 2, '');

        if ($id === '') {
            return [null, null];
        }

        $ticket = Cache::get($this->key($id));

        if (! $ticket || (int) $ticket['user_id'] !== $user->id || ! hash_equals($this->signature($id, $user->id, (string) $ticket['conversation_id']), $signature)) {
            return [null, null];
        }

        return [$id, $ticket];
    }

    private function signature(string $id, int $user_id, string $conversation_id): string
    {
        return hash_hmac('sha256', $id.'|'.$user_id.'|'.$conversation_id, (string) config('app.key'));
    }

    private function key(string $id): string
    {
        return 'assistant_action:'.hash('sha256', $id);
    }
}
