<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Models\Conversation;

/**
 * Rastro de un turno de Blessi: qué herramientas usó, de dónde salió cada consulta (la guía del tema o armada por Claude) y
 * cuántas filas devolvió. Se anota mientras corre el turno y, al terminar, se guarda en el meta del mensaje de Blessi junto con
 * el id del turno, el mismo que lleva el log `assistant`, para poder unir el mensaje con sus líneas del log.
 */
class AssistantTraceService
{
    /**
     * @param  array{tool: string, origen: ?string, consulta_guia: ?string, sql: ?string, filas: ?int, tipo: string}  $entry
     */
    public function register(string $run_id, array $entry): void
    {
        $entries = Cache::get('ai_run_trace:'.$run_id, []);
        $entries[] = $entry;

        Cache::put('ai_run_trace:'.$run_id, $entries, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    public function discard(string $run_id): void
    {
        Cache::forget('ai_run_trace:'.$run_id);
    }

    /**
     * Al terminar el turno: guarda en el meta del mensaje final de Blessi el id del turno y lo que consultó.
     */
    public function attach(string $run_id, string $conversation_id): void
    {
        $entries = Cache::get('ai_run_trace:'.$run_id, []);
        $this->discard($run_id);

        $message = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->first();

        if (! $message) {
            return;
        }

        $meta = $message->meta ?: [];
        $meta['turno'] = $run_id;
        $meta['queries'] = $entries;
        $message->meta = $meta;
        $message->save();
    }
}
