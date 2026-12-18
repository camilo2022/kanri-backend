<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Storage\DatabaseConversationStore;

/**
 * Igual que el almacén de laravel/ai, pero el historial que se reenvía a Claude no incluye los turnos que fallaron (ver
 * FailedTurnFilter). Solo se usa para leer el historial de KanriAssistant; guardar sigue como lo hace el SDK.
 */
class CompletedConversationStore extends DatabaseConversationStore
{
    /**
     * El resultado de la tarjeta de una acción (confirmada, cancelada, vencida o con error) se anota en el meta del mensaje que la
     * propuso y aquí se agrega como una línea al final de ese mismo mensaje: así Claude lo ve sin que la conversación tenga dos
     * mensajes de Blessi seguidos (la API espera que se alternen).
     */
    /**
     * La línea del historial de las tarjetas ya resueltas del mensaje: la de su única tarjeta o, si son varias, un resumen por estado con el
     * motivo de las que fallaron.
     *
     * @param  array<string, mixed>  $meta
     */
    private function historyLine(array $meta): ?string
    {
        $cards = isset($meta['actions']) && is_array($meta['actions']) ? $meta['actions'] : (isset($meta['action']) && is_array($meta['action']) ? [$meta['action']] : []);
        $cards = array_values(array_filter($cards, fn ($card) => ! empty($card['history_line'])));

        if (count($cards) <= 1) {
            return $cards[0]['history_line'] ?? null;
        }

        $labels = ['confirmed' => 'confirmadas', 'cancelled' => 'canceladas', 'expired' => 'vencidas', 'error' => 'con error'];
        $parts = [];

        foreach ($labels as $status => $label) {
            $count = count(array_filter($cards, fn ($card) => ($card['status'] ?? null) === $status));

            if ($count > 0) {
                $parts[] = "{$count} {$label}";
            }
        }

        $errors = array_slice(array_values(array_filter($cards, fn ($card) => ($card['status'] ?? null) === 'error')), 0, 5);
        $detail = $errors === [] ? '' : ' Errores: '.implode('; ', array_map(fn ($card) => ($card['reference'] ?? 'lote').': '.($card['result'] ?? ''), $errors)).'.';

        return 'Resultado de las tarjetas: '.implode(', ', $parts).'.'.$detail;
    }

    protected function assistantTurnFrom(object $record): array
    {
        $messages = parent::assistantTurnFrom($record);
        $line = $this->historyLine($this->decoded($record->meta));

        if (! $line) {
            return $messages;
        }

        for ($i = count($messages) - 1; $i >= 0; $i--) {
            if ($messages[$i] instanceof AssistantMessage && $messages[$i]->toolCalls->isEmpty() && trim($messages[$i]->content) !== '') {
                $last = $messages[$i];
                $messages[$i] = new AssistantMessage($last->content."\n\n[".$line.']', $last->toolCalls, $last->replayBlocks, $last->replayBlocksProvider);

                break;
            }
        }

        return $messages;
    }

    public function getLatestConversationMessages(string $conversationId, int $limit): Collection
    {
        $table = $this->messagesTable();

        $records = FailedTurnFilter::apply($this->table($table)->where($table.'.conversation_id', $conversationId), $table)
            ->orderByDesc($table.'.id')
            ->limit($limit)
            ->get($table.'.*')
            ->reverse()
            ->values();

        return $records->flatMap(fn (object $record): array => $record->role === 'user'
            ? [$this->userMessageFrom($record)]
            : $this->assistantTurnFrom($record));
    }
}
