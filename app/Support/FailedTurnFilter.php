<?php

namespace App\Support;

/**
 * Deja fuera de los mensajes de una conversación los turnos que fallaron: la respuesta de Blessi guardada como `failed` (a
 * medias) y también la pregunta de la persona que la originó, que laravel/ai guarda como `completed`. Así, al reintentar, ni la
 * pantalla ni Claude ven la pregunta repetida ni una respuesta incompleta.
 */
class FailedTurnFilter
{
    public static function apply($query, string $table = 'agent_conversation_messages')
    {
        return $query
            ->where($table.'.status', '!=', 'failed')
            ->where(fn ($rows) => $rows
                ->where($table.'.role', '!=', 'user')
                ->orWhereNotExists(fn ($failed) => $failed->selectRaw('1')
                    ->from($table.' as failed_turn')
                    ->whereColumn('failed_turn.conversation_id', $table.'.conversation_id')
                    ->where('failed_turn.role', 'assistant')
                    ->where('failed_turn.status', 'failed')
                    ->whereColumn('failed_turn.id', '>', $table.'.id')
                    ->whereNotExists(fn ($between) => $between->selectRaw('1')
                        ->from($table.' as between_turn')
                        ->whereColumn('between_turn.conversation_id', $table.'.conversation_id')
                        ->where('between_turn.role', 'user')
                        ->whereColumn('between_turn.id', '>', $table.'.id')
                        ->whereColumn('between_turn.id', '<', 'failed_turn.id'))));
    }
}
