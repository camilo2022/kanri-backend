<?php

namespace App\Assistant\Tools\Concerns;

use App\Mcp\McpFailure;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Services\AssistantTraceService;
use App\Services\AssistantTurnClock;
use Illuminate\Support\Facades\Log;
use Throwable;

trait RunsAssistantTool
{
    /**
     * Ejecuta la herramienta con el usuario del chat, registra el uso en el log `assistant` y devuelve el JSON que lee Claude.
     * Los fallos esperados (permiso, SQL inválido) llegan a Claude como datos, igual que en el MCP.
     */
    protected function execute(User $user, string $tool, array $parameters, callable $callback, array $extra = []): string
    {
        $clock = app(AssistantTurnClock::class);

        if ($clock->toolsClosed()) {
            Log::channel('assistant')->warning('corte_herramientas', ['tool' => $tool, 'segundos' => round($clock->elapsed(), 1)]);

            return json_encode(['ok' => false, 'type' => 'time', 'message' => 'Se acabó el tiempo para consultar. Responde ya con lo que tienes y, si quedó incompleto, dile a la persona que acote la pregunta (un proceso, una fecha, menos referencias).'], JSON_UNESCAPED_UNICODE);
        }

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

        (new AssistantChatService)->logTool($user, $tool, $parameters, $result['row_count'] ?? null, $type, (int) round((microtime(true) - $start) * 1000), $extra);

        if ($run_id = $clock->runId()) {
            app(AssistantTraceService::class)->register($run_id, [
                'tool' => $tool,
                'origen' => $extra['origen'] ?? null,
                'consulta_guia' => $extra['consulta_guia'] ?? null,
                'sql' => isset($parameters['sql']) ? mb_substr((string) $parameters['sql'], 0, 3000) : null,
                'filas' => $result['row_count'] ?? null,
                'tipo' => $type,
            ]);
        }

        return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
