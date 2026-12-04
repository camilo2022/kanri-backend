<?php

namespace App\Services;

use App\Jobs\CheckExpoPushReceipts;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ExpoPushService
{
    private const CHUNK = 100;

    private const BODY_LIMIT = 150;

    /**
     * Manda el aviso a todos los celulares del usuario (una sesión de Sanctum con `push_token` por celular) por la Push API
     * de Expo. Nunca debe romper el envío de la notificación: si algo falla se deja en el log y el aviso ya quedó en la
     * lista y por Reverb.
     */
    public function send(Notification $notification): void
    {
        try {
            $sessions = $this->sessions($notification->user_id);

            if ($sessions->isEmpty()) {
                return;
            }

            $badge = Notification::where('user_id', $notification->user_id)
                ->where('status', Notification::SENT)
                ->whereNull('read_at')
                ->count();

            $body = $this->plainText($notification->message);

            foreach ($sessions->chunk(self::CHUNK) as $chunk) {
                $chunk = $chunk->values();

                $messages = $chunk->map(fn ($session) => [
                    'to' => $session->push_token,
                    'title' => $notification->title,
                    'body' => $body,
                    'data' => [
                        'id' => $notification->id,
                        'path' => $notification->path,
                        'model_type' => $notification->model_type,
                        'model_id' => $notification->model_id,
                    ],
                    'sound' => 'default',
                    'channelId' => 'kanri-notifications',
                    'priority' => 'high',
                    'badge' => $badge,
                ])->all();

                $tickets = $this->request()->post(config('services.expo.url').'/send', $messages)->json('data') ?? [];
                $pending = [];

                foreach ($chunk as $index => $session) {
                    $ticket = $tickets[$index] ?? null;

                    if (($ticket['status'] ?? null) === 'ok' && isset($ticket['id'])) {
                        $pending[$ticket['id']] = $session->id;
                    } elseif (($ticket['details']['error'] ?? null) === 'DeviceNotRegistered') {
                        $this->forget($session->id);
                    } elseif (($ticket['status'] ?? null) === 'error') {
                        Log::warning('Expo rechazó un push', ['ticket' => $ticket]);
                    }
                }

                if ($pending) {
                    CheckExpoPushReceipts::dispatch($pending)->delay(now()->addMinutes(15));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo enviar el push de la notificación '.$notification->id.': '.$e->getMessage());
        }
    }

    /**
     * Consulta los recibos de Expo y deja sin token las sesiones cuyo celular ya no existe (la sesión sigue valiendo para la API).
     */
    public function receipts(array $tickets): void
    {
        $receipts = $this->request()->post(config('services.expo.url').'/getReceipts', ['ids' => array_keys($tickets)])->json('data') ?? [];

        foreach ($receipts as $ticket_id => $receipt) {
            if (($receipt['status'] ?? null) === 'error' && ($receipt['details']['error'] ?? null) === 'DeviceNotRegistered' && isset($tickets[$ticket_id])) {
                $this->forget($tickets[$ticket_id]);
            }
        }
    }

    /**
     * El mensaje es HTML del editor: para el celular va en texto plano, con salto de línea al cerrar párrafos y viñetas.
     */
    public function plainText(?string $html): string
    {
        $text = preg_replace('/<\/(p|li)>|<br\s*\/?>/i', "\n", (string) $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
        $text = trim(preg_replace("/\n{2,}/", "\n", str_replace("\r", '', $text)));

        return Str::limit($text, self::BODY_LIMIT);
    }

    /**
     * Sesiones vigentes del usuario que tienen el token de un celular.
     */
    protected function sessions(int $user_id): Collection
    {
        return PersonalAccessToken::where('tokenable_type', User::class)
            ->where('tokenable_id', $user_id)
            ->whereNotNull('push_token')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->get();
    }

    protected function forget(int $session_id): void
    {
        PersonalAccessToken::whereKey($session_id)->update(['push_token' => null, 'push_platform' => null]);
    }

    private function request()
    {
        $request = Http::acceptJson()->asJson()->timeout(10);
        $token = config('services.expo.access_token');

        return $token ? $request->withToken($token) : $request;
    }
}
