<?php

namespace App\Ai\Tools\Concerns;

use App\Mcp\McpFailure;
use App\Models\User;
use App\Services\AssistantChatService;
use Illuminate\Support\Facades\Log;
use Throwable;

trait RunsAssistantTool
{
    /**
     * Ejecuta la herramienta con el usuario del chat, registra el uso en el log `ai` y devuelve el JSON que lee Claude.
     * Los fallos esperados (permiso, SQL inválido) llegan a Claude como datos, igual que en el MCP.
     */
    protected function execute(User $user, string $tool, array $parameters, callable $callback, array $extra = []): string
    {
        $start = microtime(true);

        try {
            $result = $callback();
            $type = 'ok';
        } catch (McpFailure $failure) {
            $result = $failure->payload;
            $type = $failure->payload['type'] ?? 'error';
        } catch (Throwable $e) {
            Log::error('Herramienta del chat: '.$tool, ['error' => $e->getMessage()]);

            $result = ['ok' => false, 'type' => 'server', 'message' => 'Kanri no pudo ejecutar la consulta en este momento.'];
            $type = 'server';
        }

        (new AssistantChatService())->logTool($user, $tool, $parameters, $result['row_count'] ?? null, $type, (int) round((microtime(true) - $start) * 1000), $extra);

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
