<?php

namespace App\Services;

use App\Models\DispatchOrder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Seguimiento de la guía de una orden de despacho en la API de su transportadora. Cómo consultarla vive en el `settings`
 * de la transportadora (`settings.tracking`), así que cada una se configura sin código:
 *
 * - `current`: estado actual de la guía. `method` (GET o POST), `url` y `body` (para POST) con `{guide}` donde va el
 *   número de guía, y `fields`: nombre del dato => ruta (con puntos) dentro de la respuesta. El dato `status` es obligatorio.
 * - `history`: pasos que ha tenido la guía. Igual que `current`, más `list` (ruta de la lista dentro de la respuesta) y
 *   `fields` por evento (`event` es obligatorio; además `description`, `location`, `date`…).
 */
class CarrierTrackingService
{
    public const METHODS = ['GET', 'POST'];

    /**
     * Reglas de validación de `settings.tracking` para crear y editar una transportadora.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        $rules = ['settings.tracking' => ['sometimes', 'nullable', 'array']];

        foreach (['current' => 'status', 'history' => 'event'] as $kind => $required) {
            $p = "settings.tracking.{$kind}";
            $rules += [
                $p => ['sometimes', 'nullable', 'array'],
                "$p.method" => ["required_with:$p", 'string', 'in:'.implode(',', self::METHODS)],
                "$p.url" => ["required_with:$p", 'string', 'max:500', 'regex:#^https://#'],
                "$p.body" => ['sometimes', 'nullable', 'array'],
                "$p.body.*" => ['nullable', 'string', 'max:255'],
                "$p.fields" => ["required_with:$p", 'array'],
                "$p.fields.$required" => ["required_with:$p", 'string', 'max:100'],
                "$p.fields.*" => ['nullable', 'string', 'max:100'],
            ];
        }

        $rules['settings.tracking.history.list'] = ['required_with:settings.tracking.history', 'string', 'max:100'];

        return $rules;
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return [
            'settings.tracking' => 'Seguimiento',
            'settings.tracking.current' => 'Consulta del estado actual',
            'settings.tracking.current.method' => 'Método del estado actual',
            'settings.tracking.current.url' => 'Dirección del estado actual',
            'settings.tracking.current.body' => 'Cuerpo del estado actual',
            'settings.tracking.current.fields' => 'Datos del estado actual',
            'settings.tracking.current.fields.status' => 'Dato del estado actual',
            'settings.tracking.history' => 'Consulta del historial',
            'settings.tracking.history.method' => 'Método del historial',
            'settings.tracking.history.url' => 'Dirección del historial',
            'settings.tracking.history.body' => 'Cuerpo del historial',
            'settings.tracking.history.list' => 'Lista de eventos del historial',
            'settings.tracking.history.fields' => 'Datos de cada evento',
            'settings.tracking.history.fields.event' => 'Dato del evento',
        ];
    }

    /**
     * Mensaje de error si en una consulta de `settings.tracking` no está `{guide}` ni en la dirección ni en el cuerpo
     * (sin ese marcador la consulta no puede llevar el número de guía).
     *
     * @param  array<string, mixed>  $tracking
     */
    public static function placeholderError(array $tracking): ?string
    {
        foreach (['current' => 'estado actual', 'history' => 'historial'] as $kind => $label) {
            $config = $tracking[$kind] ?? null;

            if (! is_array($config) || $config === []) {
                continue;
            }

            if (! str_contains((string) ($config['url'] ?? ''), '{guide}') && ! collect($config['body'] ?? [])->contains(fn ($value) => str_contains((string) $value, '{guide}'))) {
                return "La consulta del {$label} debe llevar {guide} en la dirección o en el cuerpo, donde va el número de guía.";
            }
        }

        return null;
    }

    /**
     * Estado actual e historial de la guía de la orden, según la configuración de su transportadora. Lo que no se pueda
     * consultar sale con `ok = false` y el motivo, sin romper lo demás.
     *
     * @return array{guide: string, carrier: ?string, current: ?array<string, mixed>, history: ?array<string, mixed>}
     */
    public function track(DispatchOrder $order): array
    {
        $tracking = (array) data_get($order->carrier?->settings, 'tracking', []);
        $tracking = json_decode(json_encode($tracking), true) ?: [];

        return [
            'guide' => (string) $order->guide,
            'carrier' => $order->carrier?->name,
            'current' => isset($tracking['current']) ? $this->current($tracking['current'], (string) $order->guide) : null,
            'history' => isset($tracking['history']) ? $this->history($tracking['history'], (string) $order->guide) : null,
        ];
    }

    /** @param  array<string, mixed>  $config */
    public function current(array $config, string $guide): array
    {
        return $this->query($config, $guide, function (array $json) use ($config) {
            return ['ok' => true, 'data' => $this->map($json, (array) ($config['fields'] ?? []))];
        });
    }

    /** @param  array<string, mixed>  $config */
    public function history(array $config, string $guide): array
    {
        return $this->query($config, $guide, function (array $json) use ($config) {
            $events = collect((array) data_get($json, $config['list'] ?? 'data', []))
                ->filter(fn ($event) => is_array($event))
                ->map(fn (array $event) => $this->map($event, (array) ($config['fields'] ?? [])))
                ->values()
                ->all();

            return ['ok' => true, 'data' => $events];
        });
    }

    /** @param  array<string, mixed>  $config */
    private function query(array $config, string $guide, callable $map): array
    {
        try {
            $response = $this->request($config, $guide);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'No se pudo consultar a la transportadora.', 'data' => null];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'message' => $response->json('message') ?: 'La transportadora no devolvió información para la guía.', 'data' => null];
        }

        return $map((array) $response->json());
    }

    /** @param  array<string, mixed>  $config */
    private function request(array $config, string $guide): Response
    {
        $url = str_replace('{guide}', rawurlencode($guide), (string) $config['url']);
        $body = collect($config['body'] ?? [])->map(fn ($value) => str_replace('{guide}', $guide, (string) $value))->all();
        $http = Http::timeout(20)->acceptJson();

        return strtoupper((string) $config['method']) === 'POST' ? $http->post($url, $body) : $http->get($url, $body);
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  array<string, string>  $fields  nombre => ruta dentro de la respuesta
     * @return array<string, mixed>
     */
    private function map(array $source, array $fields): array
    {
        return collect($fields)->filter(fn ($path) => filled($path))->map(fn ($path) => data_get($source, $path))->all();
    }
}
