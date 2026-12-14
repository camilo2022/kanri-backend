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
    protected function assistantTurnFrom(object $record): array
    {
        $messages = parent::assistantTurnFrom($record);
        $line = $this->decoded($record->meta)['action']['history_line'] ?? null;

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
