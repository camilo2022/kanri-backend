<?php

namespace App\Services;

use App\Mcp\McpFailure;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Laravel\Ai\Models\Conversation;

/**
 * Enlaces a documentos y fotos que Blessi le muestra a la persona como botones. Claude nunca ve la dirección: recibe solo la
 * confirmación, y la dirección viaja a la pantalla. En el mensaje queda guardado qué se pidió (tipo, referencia y lote), no la
 * dirección: al abrir la conversación se genera una nueva, con la firma vigente y revisando el permiso otra vez.
 *
 * La búsqueda de la referencia y del lote es la misma de App\Mcp\Tools\Pdf\GetPdfLinkTool (duplicada a propósito para no tocar el
 * MCP): si una cambia, hay que cambiar la otra. Las rutas de los PDF son las que ya existen, pero con firma temporal.
 */
class AssistantLinkService
{
    // Los mismos permisos que pide la pantalla para mostrar el botón de cada documento
    private const DOCUMENTS = [
        'technical_sheet' => ['label' => 'Ficha técnica', 'kind' => 'pdf', 'permissions' => ['products.find', 'products.update']],
        'process_sheet' => ['label' => 'Ficha de procesos', 'kind' => 'pdf', 'permissions' => ['products.find']],
        'production_order' => ['label' => 'Orden de producción', 'kind' => 'pdf', 'permissions' => ['products.find', 'products.update']],
        'photo_front' => ['label' => 'Foto delantera', 'kind' => 'photo', 'permissions' => ['products.find']],
        'photo_back' => ['label' => 'Foto trasera', 'kind' => 'photo', 'permissions' => ['products.find']],
    ];

    public function types(): array
    {
        return array_keys(self::DOCUMENTS);
    }

    /**
     * @return array<int, string>
     */
    public function permissionsOf(string $type): array
    {
        return self::DOCUMENTS[$type]['permissions'];
    }

    /**
     * Busca el documento o la foto y arma su enlace (los PDF con firma temporal).
     *
     * @return array{type: string, kind: string, label: string, reference: string, lot: ?string, file_name: ?string, url: string, expires_at: ?string}
     */
    public function resolve(User $user, string $type, string $reference, ?string $lot = null): array
    {
        if (! array_key_exists($type, self::DOCUMENTS)) {
            throw McpFailure::invalid(['type' => ['Debe ser '.implode(', ', $this->types()).'.']], 'No sé qué documento quieres: la ficha técnica, la ficha de procesos, la orden de producción o una foto.');
        }

        $this->authorize($user, $type);

        [$code, $lot] = $this->reference($reference, $lot);
        $product = Product::where('code', $code)->first();
        $technical_sheet = $product?->technical_sheet ?? $product?->technical_sheets->first();

        if (! $technical_sheet) {
            throw McpFailure::notFound("No encontré la referencia {$code} con su ficha técnica en Kanri.");
        }

        $document = self::DOCUMENTS[$type];
        $expires_at = now()->addMinutes(config('assistant_chat.link_minutes'));

        if ($document['kind'] === 'photo') {
            $file = $type === 'photo_front' ? $technical_sheet->photo_d : $technical_sheet->photo_t;

            if (! $file?->path) {
                throw McpFailure::notFound("La referencia {$code} no tiene ".mb_strtolower($document['label']).' en Kanri.');
            }

            return $this->link($type, $document, $code, null, null, $file->path, null);
        }

        if ($type === 'process_sheet') {
            if (! $technical_sheet->uuid) {
                throw McpFailure::notFound("La referencia {$code} no tiene ficha de procesos para descargar.");
            }

            $file_name = $technical_sheet::processPdfName($product->code).'.pdf';

            return $this->link($type, $document, $code, null, $file_name, URL::temporarySignedRoute('technical_sheets.process_pdf', $expires_at, ['uuid' => $technical_sheet->uuid, 'name' => $file_name]), $expires_at);
        }

        $lots = $technical_sheet->production_orders()->orderBy('cut')->pluck('cut')->all();

        if ($lots === []) {
            throw McpFailure::notFound("La referencia {$code} todavía no tiene lotes (órdenes de producción).");
        }

        if ($lot === null && count($lots) > 1) {
            throw McpFailure::invalid(['lot' => ['La referencia tiene varios lotes: '.implode(', ', $lots).'.']], "La referencia {$code} tiene varios lotes (".implode(', ', $lots).'). Pregúntale a la persona de cuál lote quiere el documento.');
        }

        $production_order = $technical_sheet->production_orders()->where('cut', $lot ?? $lots[0])->first();

        if (! $production_order?->uuid) {
            throw McpFailure::notFound("No encontré el lote {$lot} de la referencia {$code}. Los lotes que tiene son: ".implode(', ', $lots).'.');
        }

        if ($type === 'technical_sheet') {
            $file_name = $production_order->technicalSheetPdfName().'.pdf';
            $url = URL::temporarySignedRoute('technical_sheets.pdf', $expires_at, ['uuid' => $production_order->uuid, 'name' => $file_name]);
        } else {
            $file_name = $production_order->pdfName().'.pdf';
            $url = URL::temporarySignedRoute('production_orders.technical_sheets.pdf', $expires_at, ['uuid' => $production_order->uuid, 'name' => $file_name]);
        }

        return $this->link($type, $document, $code, $production_order->cut, $file_name, $url, $expires_at);
    }

    /**
     * El enlace que Claude acaba de pedir en este turno; se anota para ligarlo al mensaje cuando termine.
     *
     * @param  array{type: string, reference: string, lot: ?string}  $link
     */
    public function register(User $user, array $link): void
    {
        $links = $this->registered($user);

        if (! collect($links)->contains(fn (array $saved) => $saved === $link)) {
            $links[] = $link;
        }

        Cache::put('ai_run_links:'.$user->id, $links, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    /**
     * Descarta lo anotado de un turno anterior que no llegó a terminar, para que no se pegue a la respuesta de este.
     */
    public function discard(User $user): void
    {
        Cache::forget('ai_run_links:'.$user->id);
    }

    /**
     * @return array<int, array{type: string, reference: string, lot: ?string}>
     */
    public function registered(User $user): array
    {
        return Cache::get('ai_run_links:'.$user->id, []);
    }

    /**
     * Al terminar el turno: guarda qué se pidió en el meta del mensaje final de Blessi. Devuelve lo pedido, no las direcciones: estas
     * se generan cuando la pantalla consulta la respuesta, para que lleven el dominio y la firma de esa petición (el worker no tiene
     * petición web).
     *
     * @return array{message_id: string, links: array<int, array{type: string, reference: string, lot: ?string}>}|null
     */
    public function attach(User $user, string $conversation_id): ?array
    {
        $links = $this->registered($user);
        Cache::forget('ai_run_links:'.$user->id);

        if (! $links) {
            return null;
        }

        $message = Conversation::query()->findOrFail($conversation_id)->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->where('content', '!=', '')
            ->orderByDesc('id')
            ->first();

        if (! $message) {
            return null;
        }

        $meta = $message->meta ?: [];
        $meta['links'] = $links;
        $message->meta = $meta;
        $message->save();

        return ['message_id' => $message->id, 'links' => $links];
    }

    /**
     * Los enlaces de un mensaje, generados de nuevo con la firma vigente. Si la persona ya no tiene permiso o el dato cambió, el
     * botón viene sin dirección y con el motivo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function summaryOf(?array $meta, User $user): array
    {
        return array_map(function (array $saved) use ($user) {
            try {
                return Arr::except($this->resolve($user, $saved['type'], $saved['reference'], $saved['lot']), ['code']) + ['error' => null];
            } catch (McpFailure $failure) {
                return [
                    'type' => $saved['type'],
                    'kind' => self::DOCUMENTS[$saved['type']]['kind'],
                    'label' => self::DOCUMENTS[$saved['type']]['label'],
                    'reference' => $saved['reference'].($saved['lot'] ? '-'.$saved['lot'] : ''),
                    'lot' => $saved['lot'],
                    'file_name' => null,
                    'url' => null,
                    'expires_at' => null,
                    'error' => $failure->payload['message'] ?? 'Ya no se puede abrir este documento.',
                ];
            }
        }, $meta['links'] ?? []);
    }

    private function link(string $type, array $document, string $code, ?string $lot, ?string $file_name, string $url, $expires_at): array
    {
        return [
            'type' => $type,
            'kind' => $document['kind'],
            'label' => $document['label'],
            'code' => $code,
            'reference' => $code.($lot ? '-'.$lot : ''),
            'lot' => $lot,
            'file_name' => $file_name,
            'url' => $url,
            'expires_at' => $expires_at?->toIso8601String(),
        ];
    }

    private function authorize(User $user, string $type): void
    {
        foreach (self::DOCUMENTS[$type]['permissions'] as $permission) {
            try {
                app(PermissionService::class)->authorize($user, [$permission]);
            } catch (HttpResponseException) {
                throw McpFailure::forbidden([$permission], 'No tienes permiso para ver este documento en Kanri. Pídeselo a un administrador.');
            }
        }
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function reference(string $reference, mixed $lot): array
    {
        $reference = strtoupper(trim($reference));
        $lot = strtoupper(trim((string) $lot));

        if ($reference === '') {
            throw McpFailure::invalid(['reference' => ['Falta la referencia.']], 'Dime de qué referencia quieres el documento.');
        }

        if (preg_match('/^(.+)-([A-Z]{1,2})$/', $reference, $matches)) {
            return [$matches[1], $lot ?: $matches[2]];
        }

        return [$reference, $lot ?: null];
    }
}
