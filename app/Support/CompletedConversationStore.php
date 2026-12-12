<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Laravel\Ai\Storage\DatabaseConversationStore;

/**
 * Igual que el almacén de laravel/ai, pero el historial que se reenvía a Claude no incluye los turnos que fallaron (ver
 * FailedTurnFilter). Solo se usa para leer el historial de KanriAssistant; guardar sigue como lo hace el SDK.
 */
class CompletedConversationStore extends DatabaseConversationStore
{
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
