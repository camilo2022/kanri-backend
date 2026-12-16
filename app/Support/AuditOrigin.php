<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

/**
 * Desde dónde se hizo una acción auditada. La IA (mcp) y el chat de Blessi (assistant) se detectan en el servidor y no se pueden
 * declarar desde fuera; web y móvil lo dicen en la cabecera X-Kanri-Client de cada petición.
 */
class AuditOrigin
{
    public const HEADER = 'X-Kanri-Client';

    /**
     * Marca que el trabajo en curso es un turno del chat de Blessi (lo pone RunAssistantTurn mientras el agente trabaja).
     */
    public const CHAT = 'assistant.chat.turn';

    private const CLIENTS = ['web', 'mobile'];

    public static function current(): string
    {
        if (app()->bound(self::CHAT)) {
            return 'assistant';
        }

        $request = request();

        if (! $request->route()) {
            return 'system';
        }

        if ($request->is('mcp', 'mcp/*') || Auth::guard('mcp')->hasUser()) {
            return 'mcp';
        }

        $client = strtolower((string) $request->header(self::HEADER));

        return in_array($client, self::CLIENTS, true) ? $client : 'api';
    }
}
