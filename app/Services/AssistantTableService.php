<?php

namespace App\Services;

use App\Mcp\McpFailure;
use App\Mcp\Support\SqlGate;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Throwable;

/**
 * Tablas completas del chat de Blessi. Las filas van en archivos propios (prefijo ds_chat_, aparte de los ds_ de la tabla del
 * MCP) y solo a la pantalla; Claude recibe el total, las columnas y una muestra. Lo que queda guardado de forma permanente es
 * la consulta, en el meta del mensaje de Blessi: al vencer las filas se vuelve a ejecutar con los permisos de la persona.
 */
class AssistantTableService
{
    public function __construct(private SqlGate $gate, private AssistantSqlLimit $limit) {}

    private function dir(): string
    {
        return storage_path('app/temp/assistant');
    }

    private function path(string $token): string
    {
        return $this->dir().'/ds_chat_'.preg_replace('/[^a-f0-9]/', '', $token);
    }

    /**
     * Ejecuta la consulta y guarda sus filas (hasta el tope) para la pantalla.
     *
     * @return array{token: string, columns: array<int, string>, row_count: int, truncated: bool}
     */
    public function create(User $user, string $sql, bool $include_deleted = false): array
    {
        $max = config('assistant_chat.table_max_rows');
        $raised = $this->limit->raise($sql, $max);

        if ($raised['original'] !== null) {
            Log::channel('ai')->info('tabla_limit_ajustado', ['limit_original' => $raised['original'], 'limit_nuevo' => $max]);
        }

        $prepared = $this->gate->prepare($user, $raised['sql'], $include_deleted);
        $connection = $this->connection();

        if (! is_dir($this->dir())) {
            mkdir($this->dir(), 0777, true);
        }

        $this->clean();

        $token = bin2hex(random_bytes(20));
        $handle = fopen($this->path($token).'.jsonl', 'w');
        $columns = [];
        $count = 0;
        $truncated = false;

        try {
            foreach ($connection->cursor($prepared['sql']) as $row) {
                if ($count >= $max) {
                    $truncated = true;
                    break;
                }

                $row = (array) $row;
                $columns = $columns ?: array_keys($row);
                fwrite($handle, json_encode(array_map(fn ($value) => $this->cell($value), array_values($row)), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                $count++;
            }
        } catch (Throwable $e) {
            fclose($handle);
            $this->forget($token);

            throw $this->failure($e);
        }

        fclose($handle);

        if ($count === 0) {
            $this->forget($token);

            return ['token' => null, 'columns' => [], 'row_count' => 0, 'truncated' => false];
        }

        file_put_contents($this->path($token).'.json', json_encode([
            'columns' => $columns,
            'row_count' => $count,
            'truncated' => $truncated,
            'user_id' => $user->id,
            'created_at' => now()->timestamp,
        ], JSON_UNESCAPED_UNICODE));

        return ['token' => $token, 'columns' => $columns, 'row_count' => $count, 'truncated' => $truncated];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function sample(string $token, int $limit): array
    {
        $rows = [];
        $handle = fopen($this->path($token).'.jsonl', 'r');

        while (count($rows) < $limit && ($line = fgets($handle)) !== false) {
            $rows[] = json_decode(rtrim($line, "\r\n"), true);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Filas guardadas de la persona, o null si ya vencieron.
     *
     * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>, row_count: int, truncated: bool}|null
     */
    private function read(string $token, User $user): ?array
    {
        $meta = json_decode((string) @file_get_contents($this->path($token).'.json'), true);

        if (! is_array($meta) || ($meta['user_id'] ?? null) !== $user->id || ! is_file($this->path($token).'.jsonl')
            || ($meta['created_at'] ?? 0) < now()->subMinutes(config('assistant_chat.table_minutes'))->timestamp) {
            return null;
        }

        $rows = [];
        $handle = fopen($this->path($token).'.jsonl', 'r');

        while (($line = fgets($handle)) !== false) {
            $rows[] = json_decode(rtrim($line, "\r\n"), true);
        }

        fclose($handle);

        return ['columns' => $meta['columns'], 'rows' => $rows, 'row_count' => $meta['row_count'], 'truncated' => $meta['truncated']];
    }

    private function forget(string $token): void
    {
        @unlink($this->path($token).'.jsonl');
        @unlink($this->path($token).'.json');
    }

    /**
     * La tabla que Claude acaba de crear en este turno; se anota para ligarla al mensaje cuando termine.
     *
     * @param  array<string, mixed>  $table
     */
    public function register(string $run_id, array $table): void
    {
        $tables = $this->registered($run_id);
        $tables[] = $table;

        Cache::put('ai_run_tables:'.$run_id, $tables, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    /**
     * Descarta las tablas anotadas de un turno que no llegó a terminar (y borra sus filas).
     */
    public function discard(string $run_id): void
    {
        foreach ($this->registered($run_id) as $table) {
            $this->forget($table['token']);
        }

        Cache::forget('ai_run_tables:'.$run_id);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function registered(string $run_id): array
    {
        return Cache::get('ai_run_tables:'.$run_id, []);
    }

    /**
     * Al terminar el turno: guarda las consultas de las tablas en el meta del mensaje final de Blessi (con el total y la fecha de
     * la respuesta) y deja las filas disponibles para la pantalla.
     *
     * @return array{message_id: string, tables: array<int, array<string, mixed>>}|null
     */
    public function attach(string $run_id, string $conversation_id): ?array
    {
        $tables = $this->registered($run_id);
        Cache::forget('ai_run_tables:'.$run_id);

        if (! $tables) {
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

        $answered_at = now()->toIso8601String();
        $saved = [];

        foreach ($tables as $index => $table) {
            $saved[] = [
                'title' => $table['title'],
                'sql' => $table['sql'],
                'include_deleted' => $table['include_deleted'],
                'groups' => $table['groups'] ?? [],
                'merge' => $table['merge'] ?? [],
                'filters' => $table['filters'] ?? [],
                'total' => $table['row_count'],
                'display' => $this->displayFor($table['row_count']),
                'truncated' => $table['truncated'],
                'answered_at' => $answered_at,
            ];

            Cache::put("ai_table:{$message->id}:{$index}", $table['token'], now()->addMinutes(config('assistant_chat.table_minutes')));
        }

        $meta = $message->meta ?: [];
        $meta['tables'] = $saved;
        $message->meta = $meta;
        $message->save();

        return ['message_id' => $message->id, 'tables' => $this->summary($saved)];
    }

    /**
     * Grupos de columnas con título común que pidió Claude, dejando solo los válidos: columnas que existen en el resultado,
     * dos o más por grupo y sin repetir una columna en dos grupos.
     *
     * @param  array<int, mixed>  $groups
     * @param  array<int, string>  $columns
     * @return array<int, array{title: string, columns: array<int, string>}>
     */
    public function groupsFor(array $groups, array $columns): array
    {
        $used = [];
        $valid = [];

        foreach ($groups as $group) {
            $title = trim((string) ($group['title'] ?? ''));
            $names = array_values(array_unique(array_filter(
                (array) ($group['columns'] ?? []),
                fn ($name) => is_string($name) && in_array($name, $columns, true) && ! in_array($name, $used, true)
            )));

            if ($title === '' || count($names) < 2) {
                continue;
            }

            $used = array_merge($used, $names);
            $valid[] = ['title' => mb_substr($title, 0, 60), 'columns' => $names];
        }

        return $valid;
    }

    /**
     * Dónde se dibuja una tabla según sus filas: inline (directo en el chat) hasta el máximo de la config, window (tarjeta que
     * abre una ventana) con más.
     */
    public function displayFor(int $rows): string
    {
        return $rows <= $this->inlineMax() ? 'inline' : 'window';
    }

    /**
     * Máximo de filas que se dibujan directo en el chat; con una fila más el resultado pasa a tabla.
     */
    public function inlineMax(): int
    {
        return (int) config('assistant_chat.table_inline_max_rows', 10);
    }

    /**
     * Crea la tabla de una consulta y, si trae filas, la anota para ligarla a la respuesta del turno. Es lo que hacen show_table
     * y query_data cuando el resultado supera las filas de un listado en texto.
     *
     * @param  array{groups?: array<int, mixed>, merge?: array<int, mixed>, filters?: array<int, mixed>}  $layout  cómo se dibuja:
     *                                                                                                             grupos de columnas, columnas combinadas y filtros
     * @return array{token: string|null, columns: array<int, string>, row_count: int, truncated: bool}
     */
    public function publish(User $user, string $run_id, string $sql, string $title, bool $include_deleted = false, array $layout = []): array
    {
        $table = $this->create($user, $sql, $include_deleted);

        if ($table['row_count']) {
            $this->register($run_id, [
                'token' => $table['token'], 'title' => $title, 'sql' => $sql, 'include_deleted' => $include_deleted,
                'groups' => $this->groupsFor((array) ($layout['groups'] ?? []), $table['columns']),
                'merge' => $this->mergeFor((array) ($layout['merge'] ?? []), $table['columns']),
                'filters' => $this->filtersFor((array) ($layout['filters'] ?? []), $table['columns']),
                'row_count' => $table['row_count'], 'truncated' => $table['truncated'],
            ]);
        }

        return $table;
    }

    /**
     * Columnas que se combinan (rowspan) cuando su valor se repite en filas seguidas: solo las del resultado y solo las iniciales,
     * de corrido desde la primera columna.
     *
     * @param  array<int, mixed>  $merge
     * @param  array<int, string>  $columns
     * @return array<int, string>
     */
    public function mergeFor(array $merge, array $columns): array
    {
        $valid = [];

        foreach ($columns as $name) {
            if (! in_array($name, $merge, true)) {
                break;
            }

            $valid[] = $name;
        }

        return $valid;
    }

    /**
     * Columnas por las que la persona puede filtrar en la ventana: solo las del resultado, sin repetir y hasta el máximo de la config.
     *
     * @param  array<int, mixed>  $filters
     * @param  array<int, string>  $columns
     * @return array<int, string>
     */
    public function filtersFor(array $filters, array $columns): array
    {
        $valid = array_values(array_unique(array_filter($filters, fn ($name) => is_string($name) && in_array($name, $columns, true))));

        return array_slice($valid, 0, (int) config('assistant_chat.table_max_filters', 6));
    }

    /**
     * @param  array<int, array<string, mixed>>  $saved
     * @return array<int, array<string, mixed>>
     */
    public function summary(array $saved): array
    {
        return array_map(fn (array $table, int $index) => [
            'index' => $index,
            'title' => $table['title'],
            'total' => $table['total'],
            'display' => $table['display'] ?? $this->displayFor((int) $table['total']),
            'truncated' => $table['truncated'],
            'answered_at' => $table['answered_at'],
        ], $saved, array_keys($saved));
    }

    /**
     * Las tablas guardadas de un mensaje (sin la consulta).
     *
     * @return array<int, array<string, mixed>>
     */
    public function summaryOf(?array $meta): array
    {
        return $this->summary($meta['tables'] ?? []);
    }

    /**
     * La tabla de un mensaje de la persona: desde las filas guardadas o, si vencieron, volviendo a ejecutar la consulta.
     *
     * @return array<string, mixed>
     */
    public function load(User $user, string $message_id, int $index): array
    {
        $conversation = Conversation::query()
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))
            ->whereHas('messages', fn ($query) => $query->whereKey($message_id))
            ->firstOrFail();

        $message = $conversation->messages()->findOrFail($message_id);
        $saved = ($message->meta ?: [])['tables'][$index] ?? null;

        if (! $saved) {
            throw new ModelNotFoundException('La tabla de este mensaje ya no está disponible.');
        }

        $key = "ai_table:{$message_id}:{$index}";
        $token = Cache::get($key);
        $data = $token ? $this->read($token, $user) : null;
        $refreshed = false;

        if (! $data) {
            $created = $this->create($user, $saved['sql'], $saved['include_deleted']);

            if ($created['token']) {
                Cache::put($key, $created['token'], now()->addMinutes(config('assistant_chat.table_minutes')));
            }

            $data = $created['token'] ? $this->read($created['token'], $user) : ['columns' => [], 'rows' => [], 'row_count' => 0, 'truncated' => false];
            $refreshed = true;
        }

        return [
            'title' => $saved['title'],
            'columns' => $data['columns'],
            'groups' => $saved['groups'] ?? [],
            'merge' => $saved['merge'] ?? [],
            'filters' => $saved['filters'] ?? [],
            'rows' => $data['rows'],
            'total' => $data['row_count'],
            'truncated' => $data['truncated'],
            'original_total' => $saved['total'],
            'answered_at' => $saved['answered_at'],
            'loaded_at' => now()->toIso8601String(),
            'refreshed' => $refreshed,
        ];
    }

    private function connection()
    {
        $name = config('assistant.sql_connection');

        if (! config("database.connections.{$name}.username")) {
            throw McpFailure::server('Las consultas SQL del asistente no están configuradas en este servidor.');
        }

        $connection = DB::connection($name);
        $connection->statement('SET SESSION TRANSACTION READ ONLY');

        return $connection;
    }

    private function failure(Throwable $e): McpFailure
    {
        if ($e instanceof McpFailure) {
            return $e;
        }

        $message = $e->getMessage();

        if (str_contains($message, 'maximum statement execution time')) {
            return McpFailure::server('La consulta tardó más de '.config('assistant.sql_timeout_seconds').' segundos y se canceló. Pide un filtro más estrecho o menos columnas.');
        }

        if (preg_match('/Unknown column|Unknown table|doesn\'t exist|syntax|ambiguous/i', $message)) {
            return McpFailure::invalidSql('La base de datos rechazó la consulta: '.preg_replace('/\s*\(Connection:.*$/s', '', $message));
        }

        return McpFailure::server('Kanri no pudo ejecutar la consulta en este momento.');
    }

    private function cell(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        if (is_scalar($value)) {
            return Str::limit((string) $value, 2000, '…');
        }

        return Str::limit((string) json_encode($value, JSON_UNESCAPED_UNICODE), 2000, '…');
    }

    private function clean(): void
    {
        foreach (glob($this->dir().'/ds_chat_*') ?: [] as $old) {
            if (filemtime($old) < now()->subMinutes(config('assistant_chat.table_minutes') * 2)->getTimestamp()) {
                @unlink($old);
            }
        }
    }
}
