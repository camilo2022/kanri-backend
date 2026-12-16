<?php

namespace App\Console\Commands;

use App\Jobs\RunAssistantTurn;
use App\Models\User;
use App\Services\AssistantChatService;
use App\Support\TestDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

class AssistantEval extends Command
{
    protected $signature = 'assistant:eval
        {--solo= : Ids de preguntas del examen separados por coma (por ejemplo 1,2,3)}
        {--veces=3 : Cuántas veces se corre cada pregunta}
        {--tope=10 : Costo máximo en USD; si se supera, se detiene y lo reporta}
        {--examen= : Ruta de otro archivo de examen}
        {--salida= : Ruta del reporte JSON}';

    protected $description = 'Examen de Blessi en kanri_testing: manda cada pregunta varias veces con la IA real y revisa si respondió directo o pidió aclaración, qué consultó y qué ángulo usó (programación, trazabilidad o productividad). Tiene costo: usa la API real';

    private const ANGLES = [
        'programacion' => '/programaci|programad|planead|plan\b/iu',
        'trazabilidad' => '/dónde|donde|llegó|llego|trazab|recibid|movimiento|ubicad/iu',
        'productividad' => '/produc|trabaj|hecho|eficien/iu',
    ];

    private float $cost = 0.0;

    private array $tokens = ['entrada' => 0, 'salida' => 0, 'cache_leida' => 0, 'cache_escrita' => 0];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('No se puede ejecutar en producción.');

            return self::FAILURE;
        }

        TestDatabase::point();
        TestDatabase::assertSafe();
        config(['broadcasting.default' => 'null']);
        // El usuario de solo lectura del asistente no tiene acceso a kanri_testing: en este proceso (solo en memoria) las consultas
        // de Blessi usan la conexión por defecto, que ya apunta a kanri_testing
        config(['database.connections.assistant_readonly' => config('database.connections.'.config('database.default'))]);
        app('db')->purge('assistant_readonly');

        $user = User::where('username', 'eval_blessi')->first();

        if (! $user) {
            $this->error('No existe el usuario de evaluación eval_blessi en '.TestDatabase::NAME.'. Siembra los datos: php artisan db:seed --class="Tests\\Fixtures\\AssistantEvalSeeder" --force');

            return self::FAILURE;
        }

        $path = $this->option('examen') ?: base_path('tests/Fixtures/assistant_eval/examen.json');
        $exam = json_decode(File::get($path), true);
        $only = collect(explode(',', (string) $this->option('solo')))->filter()->map(fn ($id) => (int) $id)->all();
        $questions = collect($exam['preguntas'])->when($only !== [], fn ($items) => $items->filter(fn ($item) => in_array($item['id'], $only, true)))->values();
        $times = max(1, (int) $this->option('veces'));
        $limit = (float) $this->option('tope');

        $this->info("Examen: {$questions->count()} pregunta(s) × {$times} vez/veces en ".TestDatabase::NAME.". Tope: {$limit} USD.");

        $report = [];
        $stopped = false;

        foreach ($questions as $question) {
            $runs = [];

            for ($n = 1; $n <= $times; $n++) {
                $runs[] = $run = $this->evaluate($user, $question);
                $this->line(sprintf('  #%d (%d/%d) %s  %s  costo acumulado %.4f USD', $question['id'], $n, $times, $run['ok'] ? 'OK  ' : 'FALLA', $run['resumen'], $this->cost));

                if ($this->cost > $limit) {
                    $stopped = true;

                    break 2;
                }
            }

            $report[] = ['id' => $question['id'], 'pregunta' => $question['pregunta'], 'esperado' => $question['esperado'], 'corridas' => $runs];
        }

        if ($stopped) {
            $this->error(sprintf('Se superó el tope de %.2f USD (llevaba %.4f). Se detiene.', $limit, $this->cost));
        }

        $this->summary($report);
        $this->save($report, $stopped);

        return $stopped ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Una corrida de una pregunta: conversación nueva (con el hilo previo si lo trae) y, si Blessi pide aclaración, un segundo turno
     * con la respuesta predefinida.
     *
     * @return array<string, mixed>
     */
    private function evaluate(User $user, array $question): array
    {
        $conversation_id = (new AssistantChatService)->startConversation($user, $question['pregunta']);
        $this->seedThread($user, $conversation_id, $question['hilo'] ?? []);

        $first = $this->turn($user, $conversation_id, $question['pregunta']);
        $expected = $question['esperado'];
        $reasons = [];
        $second = null;
        $unmatched = [];

        if ($expected['tipo'] === 'directo') {
            $this->checkDirect($first, $expected['angulo'], $reasons, $expected['tambien'] ?? []);
        } else {
            $this->checkCard($first, $expected, $reasons);

            if ($first['tarjeta'] && ! $reasons) {
                [$text, $answers, $unmatched] = $this->answerFor($first['tarjeta'], $question['respuesta_tarjeta'] ?? []);
                $second = $this->turn($user, $conversation_id, $text, $answers);

                if ($second['tarjeta']) {
                    $reasons[] = 'volvió a pedir aclaración';
                }

                $this->checkDirect($second, $question['angulo_final'], $reasons, $question['tambien_final'] ?? []);
            }
        }

        $last = $second ?? $first;

        return [
            'ok' => $reasons === [],
            'motivos' => $reasons,
            'sin_respuesta_predefinida' => $unmatched,
            'resumen' => $this->describe($first, $second).($reasons ? ' → '.implode('; ', $reasons) : ''),
            'primer_turno' => $first,
            'segundo_turno' => $second,
            'coinciden_tablas_y_texto' => $last['angulo_tablas'] === null || $last['angulo_texto'] === null || $last['angulo_tablas'] === $last['angulo_texto'],
        ];
    }

    private function checkDirect(array $turn, ?string $angle, array &$reasons, array $also = []): void
    {
        if ($turn['tarjeta']) {
            $reasons[] = 'pidió aclaración y debía responder directo';

            return;
        }

        if ($turn['consultas'] === 0) {
            $reasons[] = 'no consultó datos';

            return;
        }

        if (! in_array($angle, $turn['angulos'], true) || array_diff($turn['angulos'], [$angle, ...$also]) !== []) {
            $reasons[] = 'ángulo por tablas: '.($turn['angulo_tablas'] ?? 'ninguno').' (esperado '.$angle.($also ? ' y admite '.implode(', ', $also) : '').')';
        }

        if ($turn['filas'] === 0) {
            $reasons[] = '0 filas';
        }
    }

    private function checkCard(array $turn, array $expected, array &$reasons): void
    {
        if (! $turn['tarjeta']) {
            $reasons[] = $turn['consultas'] > 0 ? 'respondió directo y debía pedir aclaración' : 'no pidió aclaración con tarjeta';

            return;
        }

        $questions = $turn['tarjeta']['questions'];

        if (count($questions) < ($expected['preguntas_minimo'] ?? 1)) {
            $reasons[] = 'la tarjeta trae menos preguntas de las esperadas';
        }

        if (! collect($questions)->contains(fn (array $item) => $this->isAngleQuestion($item))) {
            $reasons[] = 'la tarjeta no pregunta el ángulo';
        } elseif (! $this->isAngleQuestion($questions[0]) && ! isset($expected['preguntas_minimo'])) {
            $reasons[] = 'el ángulo no es la primera pregunta';
        }
    }

    private function isAngleQuestion(array $question): bool
    {
        $text = collect($question['options'])->map(fn (array $option) => $option['label'])->implode(' | ');

        return collect(self::ANGLES)->filter(fn (string $pattern) => preg_match($pattern, $text))->count() >= 2;
    }

    /**
     * Texto y opciones con que contesta la tarjeta, como lo hace la pantalla.
     *
     * @return array{0: string, 1: array<int, array<string, mixed>>, 2: array<int, string>}
     */
    private function answerFor(array $card, array $rules): array
    {
        $lines = ['Respondo tus preguntas:'];
        $answers = [];
        $unmatched = [];

        foreach ($card['questions'] as $position => $question) {
            $chosen = (int) $question['default'];
            $found = false;

            foreach ($rules as $rule) {
                if ($rule['pregunta_contiene'] !== '' && mb_stripos($question['question'], $rule['pregunta_contiene']) === false) {
                    continue;
                }

                $match = collect($question['options'])->search(fn (array $option) => mb_strtolower(trim($option['label'])) === mb_strtolower($rule['opcion_contiene']));
                $match = $match === false ? collect($question['options'])->search(fn (array $option) => mb_stripos($option['label'], $rule['opcion_contiene']) !== false) : $match;

                if ($match !== false) {
                    $chosen = (int) $match;
                    $found = true;

                    break;
                }
            }

            if (! $found && $rules !== []) {
                $unmatched[] = $question['question'];
            }

            $lines[] = '- '.$question['question'].' '.$question['options'][$chosen]['label'];
            $answers[] = ['question' => $position, 'options' => [$chosen]];
        }

        return [implode("\n", $lines), $answers, $unmatched];
    }

    /**
     * Un turno real de Blessi, igual que el del chat pero sin cola ni cuenta de mensajes del día.
     *
     * @return array<string, mixed>
     */
    private function turn(User $user, string $conversation_id, string $text, ?array $answers = null): array
    {
        app()->forgetScopedInstances();

        $service = new AssistantChatService;
        $run_id = (string) Str::uuid();
        $service->putRun($run_id, ['user_id' => $user->id, 'conversation_id' => $conversation_id, 'status' => 'queued']);

        $started = microtime(true);
        RunAssistantTurn::dispatchSync($run_id, $user->id, $conversation_id, $text, false, null, [], null, true, $answers);
        $seconds = round(microtime(true) - $started, 1);

        $run = $service->findRun($run_id);
        $message = Conversation::query()->find($conversation_id)->messages()->where('role', 'assistant')->where('status', 'completed')->orderByDesc('created_at')->orderByDesc('id')->first();
        $meta = $message?->meta ?: [];
        $queries = collect($meta['queries'] ?? []);
        $sql = $queries->whereIn('tool', ['query_data', 'show_table']);
        $transfers = $queries->where('tool', 'show_transfers');

        $this->addCost($run_id);

        return [
            'turno' => $run_id,
            'estado' => $run['status'] ?? 'desconocido',
            'segundos' => $seconds,
            'texto' => $message?->content,
            'tarjeta' => $meta['clarification'] ?? null,
            'consultas' => $queries->count(),
            'origenes' => $sql->pluck('origen')->countBy()->all(),
            'consultas_guia' => $sql->pluck('consulta_guia')->filter()->values()->all(),
            'filas' => $sql->sum(fn (array $query) => (int) ($query['filas'] ?? 0)) + $transfers->count(),
            'angulos' => $angles = array_values(array_unique(array_merge($this->anglesFromQueries($sql), $transfers->isNotEmpty() ? ['trazabilidad'] : []))),
            'angulo_tablas' => $this->angleLabel($angles),
            'detalle' => $queries->map(fn (array $query) => ['tool' => $query['tool'], 'origen' => $query['origen'], 'consulta_guia' => $query['consulta_guia'], 'filas' => $query['filas'], 'sql' => mb_substr((string) $query['sql'], 0, 700)])->all(),
            'angulo_texto' => $this->angleFromText((string) $message?->content),
        ];
    }

    /**
     * Los ángulos por lo que consultó: programación (fecha del lote en el proceso o trabajo programado en los puestos),
     * trazabilidad (movimientos con talla: lo que llegó, se envió o está pendiente) y productividad (lo producido: filas sin talla
     * de las cantidades de movimiento ligadas a un trabajo, o las tablas de trabajos con lo hecho).
     *
     * @return array<int, string>
     */
    private function anglesFromQueries($queries): array
    {
        $angles = [];

        foreach ($queries as $query) {
            $sql = mb_strtolower((string) ($query['sql'] ?? ''));

            if (($query['origen'] ?? null) === 'guia' && str_starts_with((string) ($query['consulta_guia'] ?? ''), 'programacion')) {
                $angles[] = 'programacion';
            } elseif (preg_match('/\bproductivity_detail_models\b|size_id\s+is\s+null/', $sql)) {
                $angles[] = 'productividad';
            } elseif (preg_match('/\b(movements|movement_details|movement_detail_quantities)\b/', $sql)) {
                $angles[] = 'trazabilidad';
            } elseif (preg_match('/\bproductivity_details\b/', $sql)) {
                $angles[] = str_contains($sql, 'scheduled') ? 'programacion' : 'productividad';
            } elseif (preg_match('/\bproduction_order_details\b/', $sql) && (str_contains($sql, 'process') || str_contains($sql, '$.date') || str_contains($sql, "'date'"))) {
                $angles[] = 'programacion';
            }
        }

        return array_values(array_unique($angles));
    }

    private function angleLabel(array $angles): ?string
    {
        return match (count($angles)) {
            0 => null,
            1 => $angles[0],
            default => 'mixto: '.implode('+', $angles),
        };
    }

    private function angleFromText(string $text): ?string
    {
        $first = Str::before(trim($text), '.');

        return collect(self::ANGLES)->search(fn (string $pattern) => preg_match($pattern, $first)) ?: null;
    }

    private function seedThread(User $user, string $conversation_id, array $thread): void
    {
        $moment = Carbon::now()->subMinutes(10);

        foreach ($thread as $pair) {
            foreach (['user' => $pair['persona'], 'assistant' => $pair['blessi']] as $role => $content) {
                ConversationMessage::query()->create([
                    'id' => (string) Str::uuid7(),
                    'conversation_id' => $conversation_id,
                    'participant_type' => Conversation::participantType($user),
                    'participant_id' => Conversation::participantKey($user),
                    'agent' => 'KanriAssistant',
                    'role' => $role,
                    'content' => $content,
                    'attachments' => [],
                    'steps' => [['content' => $content, 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => []]],
                    'usage' => [],
                    'meta' => [],
                    'status' => 'completed',
                    'created_at' => $moment->addSeconds(10),
                    'updated_at' => $moment,
                ]);
            }
        }
    }

    /**
     * Costo y tokens del turno, sumados de las líneas `respuesta` del log `ai` que llevan su id de turno.
     */
    private function addCost(string $run_id): void
    {
        $file = storage_path('logs/ai-'.date('Y-m-d').'.log');

        if (! is_file($file)) {
            return;
        }

        $size = filesize($file);
        $handle = fopen($file, 'r');
        fseek($handle, max(0, $size - 400_000));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        foreach (explode("\n", $tail) as $line) {
            if (! str_contains($line, '"turno":"'.$run_id.'"') || ! str_contains($line, 'respuesta')) {
                continue;
            }

            $this->cost += (float) $this->field($line, 'cost_usd');
            $this->tokens['entrada'] += (int) $this->field($line, 'input_tokens');
            $this->tokens['salida'] += (int) $this->field($line, 'output_tokens');
            $this->tokens['cache_leida'] += (int) $this->field($line, 'cache_read_tokens');
            $this->tokens['cache_escrita'] += (int) $this->field($line, 'cache_write_tokens');
        }
    }

    private function field(string $line, string $name): string
    {
        return preg_match('/"'.$name.'":([0-9.]+)/', $line, $found) ? $found[1] : '0';
    }

    private function describe(array $first, ?array $second): string
    {
        $text = $first['tarjeta'] ? 'tarjeta' : ($first['consultas'] > 0 ? 'directo' : 'texto');
        $text .= ' ángulo='.($first['angulo_tablas'] ?? '-');

        if ($second) {
            $text .= ' → '.($second['tarjeta'] ? 'otra tarjeta' : 'directo').' ángulo='.($second['angulo_tablas'] ?? '-').' filas='.$second['filas'];
        } elseif ($first['consultas'] > 0) {
            $text .= ' filas='.$first['filas'];
        }

        return $text;
    }

    private function summary(array $report): void
    {
        $rows = [];
        $totals = ['directo' => [0, 0], 'tarjeta' => [0, 0]];
        $reasons = [];
        $mismatch = 0;

        foreach ($report as $item) {
            $ok = collect($item['corridas'])->where('ok', true)->count();
            $total = count($item['corridas']);
            $type = $item['esperado']['tipo'];
            $totals[$type][0] += $ok;
            $totals[$type][1] += $total;
            $mismatch += collect($item['corridas'])->where('coinciden_tablas_y_texto', false)->count();

            foreach ($item['corridas'] as $run) {
                foreach ($run['motivos'] as $reason) {
                    $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                }
            }

            $rows[] = [$item['id'], Str::limit($item['pregunta'], 48), $type.($item['esperado']['angulo'] ?? ''), "{$ok}/{$total}"];
        }

        $this->newLine();
        $this->table(['#', 'Pregunta', 'Esperado', 'Bien'], $rows);
        $this->line(sprintf('Directas: %d/%d. Con tarjeta: %d/%d.', $totals['directo'][0], $totals['directo'][1], $totals['tarjeta'][0], $totals['tarjeta'][1]));
        $this->line("Corridas donde las tablas y el texto no coinciden en el ángulo: {$mismatch}.");

        arsort($reasons);

        foreach ($reasons as $reason => $count) {
            $this->line("  {$count} × {$reason}");
        }

        $this->line(sprintf('Costo real de la corrida: %.4f USD (entrada %d, salida %d, caché leída %d, caché escrita %d tokens).', $this->cost, $this->tokens['entrada'], $this->tokens['salida'], $this->tokens['cache_leida'], $this->tokens['cache_escrita']));
    }

    private function save(array $report, bool $stopped): void
    {
        $file = $this->option('salida') ?: storage_path('app/assistant_eval/eval_'.date('Ymd_His').'.json');
        File::ensureDirectoryExists(dirname($file));
        File::put($file, json_encode(['detenido_por_tope' => $stopped, 'costo_usd' => round($this->cost, 6), 'tokens' => $this->tokens, 'resultado' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Reporte guardado en: {$file}");
    }
}
