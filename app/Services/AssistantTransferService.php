<?php

namespace App\Services;

use App\Mcp\McpFailure;
use App\Mcp\Support\SchemaCatalog;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\Product;
use App\Models\User;
use App\Support\Like;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Models\Conversation;

/**
 * Los traslados pendientes que Blessi le muestra a la persona como tablas de curva (en el mensaje o en una ventana). Todo lo arma
 * Kanri con lo que hay en la base: Claude solo pide verlos y recibe un resumen, nunca las cifras que se dibujan. En el mensaje queda
 * guardado qué se pidió (alcance y referencia); al abrirlo se consultan de nuevo, con los permisos de la persona.
 */
class AssistantTransferService
{
    public const MINE = 'mine';

    public const ALL = 'all';

    public function scopes(): array
    {
        return [self::MINE, self::ALL];
    }

    public function authorize(User $user): void
    {
        if (! app(SchemaCatalog::class)->canRead($user, 'movement_details')) {
            throw McpFailure::forbidden(['movements.all'], 'No tienes permiso para ver los traslados en Kanri. Pídeselo a un administrador.');
        }
    }

    /**
     * Los traslados pendientes, uno por fila, ordenados por referencia. `mine` deja solo los que llegan a un proceso de la persona
     * (si no tiene procesos asignados, son todos); `reference` filtra por referencia o por lote (CK363002 o CK363002-A).
     *
     * @return array<int, array<string, mixed>>
     */
    public function find(User $user, string $scope = self::MINE, ?string $reference = null): array
    {
        $this->authorize($user);

        $query = MovementDetail::query()
            ->where('status', MovementDetail::PENDING)
            ->with([
                'movement' => ['model', 'production_order_detail' => ['model', 'production_order' => ['technical_sheet' => ['collection']]]],
                'model' => ['model'],
                'movement_detail_quantities' => fn ($quantities) => $quantities->whereNotNull('size_id')->with('size'),
            ]);

        $processes = $scope === self::MINE ? $user->processes()->get()->modelKeys() : [];

        if ($processes !== []) {
            $query->whereHas('movement', fn ($movement) => $movement->where('model_type', Process::class)->whereIn('model_id', $processes));
        }

        if ($reference = trim((string) $reference)) {
            $position = strrpos($reference, '-');
            [$code, $cut] = $position === false ? [$reference, null] : [substr($reference, 0, $position), substr($reference, $position + 1)];

            $query->whereHas('movement.production_order_detail', function ($detail) use ($code, $cut) {
                $detail->whereHasMorph('model', [Product::class], fn ($product) => $product->where('code', 'like', Like::escape($code).'%'))
                    ->when($cut, fn ($detail) => $detail->whereHas('production_order', fn ($order) => $order->where('cut', $cut)));
            });
        }

        $details = $query->orderBy('id')->get();
        $trademarks = Product::with('trademark')
            ->whereIn('id', $details->map(fn (MovementDetail $detail) => $detail->movement?->production_order_detail?->model instanceof Product ? $detail->movement->production_order_detail->model_id : null)->filter()->unique()->all())
            ->get()
            ->mapWithKeys(fn (Product $product) => [$product->id => (string) $product->trademark?->name]);

        return $details
            ->map(fn (MovementDetail $detail) => $this->row($detail, $trademarks))
            ->sortBy(fn (array $row) => [$row['reference'], $row['date'], $row['id']])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(MovementDetail $detail, Collection $trademarks): array
    {
        $order_detail = $detail->movement?->production_order_detail;
        $sizes = $detail->movement_detail_quantities
            ->groupBy('size_id')
            ->map(fn ($rows) => ['order' => (int) $rows->first()->size_id, 'name' => (string) $rows->first()->size?->name, 'units' => (int) $rows->sum('quantity')])
            ->sortBy('order')
            ->map(fn (array $size) => ['id' => $size['order'], 'name' => $size['name'], 'units' => $size['units']])
            ->values()
            ->all();

        return [
            'id' => $detail->id,
            'reference' => collect([$order_detail?->model?->code, $order_detail?->production_order?->cut])->filter()->implode('-'),
            'collection' => (string) $order_detail?->production_order?->technical_sheet?->collection?->name,
            'trademark' => (string) $trademarks->get($order_detail?->model_id),
            'from' => (string) $detail->model?->model?->name,
            'to' => (string) $detail->movement?->model?->name,
            'bodega' => (string) $order_detail?->destination,
            'date' => $detail->created_at?->format('Y-m-d'),
            'total' => array_sum(array_column($sizes, 'units')),
            'sizes' => $sizes,
        ];
    }

    /**
     * Lo pedido en este turno; se anota para ligarlo al mensaje cuando termine. Una sola vista por respuesta: la última pedida.
     *
     * @param  array{scope: string, reference: ?string, count: int, references: int, units: int}  $request
     */
    public function register(string $run_id, array $request): void
    {
        Cache::put('ai_run_transfers:'.$run_id, $request, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    public function registered(string $run_id): ?array
    {
        return Cache::get('ai_run_transfers:'.$run_id);
    }

    public function discard(string $run_id): void
    {
        Cache::forget('ai_run_transfers:'.$run_id);
    }

    /**
     * Al terminar el turno: guarda lo pedido en el meta del mensaje final de Blessi.
     *
     * @return array{message_id: string, transfers: array<string, mixed>}|null
     */
    public function attach(string $run_id, string $conversation_id): ?array
    {
        $request = $this->registered($run_id);
        $this->discard($run_id);

        if (! $request) {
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

        $request['answered_at'] = now()->toIso8601String();
        $meta = $message->meta ?: [];
        $meta['transfers'] = $request;
        $message->meta = $meta;
        $message->save();

        return ['message_id' => $message->id, 'transfers' => $request];
    }

    /**
     * Lo guardado en un mensaje, para dibujar el botón o las tablas (sin consultar los traslados).
     *
     * @return array<string, mixed>|null
     */
    public function summaryOf(?array $meta): ?array
    {
        return $meta['transfers'] ?? null;
    }

    /**
     * Los traslados de un mensaje de esta persona, consultados de nuevo (con lo que hay ahora y sus permisos de hoy).
     *
     * @return array<string, mixed>
     */
    public function load(User $user, string $message_id): array
    {
        $conversation = Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->whereHas('messages', fn ($query) => $query->whereKey($message_id))
            ->firstOrFail();

        $saved = ($conversation->messages()->findOrFail($message_id)->meta ?: [])['transfers'] ?? null;

        if (! $saved) {
            throw new ModelNotFoundException('Los traslados de este mensaje ya no están disponibles.');
        }

        $rows = $this->find($user, $saved['scope'], $saved['reference'] ?? null);

        return [
            'transfers' => array_map(fn (array $row) => array_diff_key($row, ['id' => 0]), $rows),
            'count' => count($rows),
            'units' => array_sum(array_column($rows, 'total')),
            'answered_at' => $saved['answered_at'] ?? null,
            'loaded_at' => now()->toIso8601String(),
            'original_count' => $saved['count'],
        ];
    }
}
