<?php

namespace App\Services;

use App\Mcp\Support\SchemaCatalog;
use App\Models\Process;
use App\Models\User;
use Illuminate\Support\Collection;

class AssistantGuideService
{
    private const SUGGESTIONS_HEADING = "\n## Sugerencias";

    /**
     * Lo ya procesado de las guías, por proceso del worker. Cada entrada guarda la firma de los archivos de los que salió (su
     * fecha de modificación): si una guía se edita, la firma cambia y se vuelve a leer sin reiniciar el worker.
     *
     * @var array<string, array{signature: string, value: mixed}>
     */
    private static array $memo = [];

    /**
     * @param  array<int, string>  $files
     */
    private function remember(string $key, array $files, callable $build): mixed
    {
        clearstatcache();

        $signature = md5(implode('|', array_map(fn (string $file) => $file.':'.(@filemtime($file) ?: 0), $files)));

        if ((self::$memo[$key]['signature'] ?? null) !== $signature) {
            self::$memo[$key] = ['signature' => $signature, 'value' => $build()];
        }

        return self::$memo[$key]['value'];
    }

    /**
     * @return array<int, string>
     */
    private function files(): array
    {
        return array_merge(glob(resource_path('assistant/guias/*.md')) ?: [], [resource_path('assistant/mapa-de-datos.md')]);
    }

    public function topics(): array
    {
        return collect(glob(resource_path('assistant/guias/*.md')))
            ->map(fn (string $path) => basename($path, '.md'))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Texto de la guía para Claude: sin la sección «Sugerencias», que es solo para la pantalla.
     */
    public function guide(string $topic): ?string
    {
        if (! in_array($topic, $this->topics(), true)) {
            return null;
        }

        $path = resource_path("assistant/guias/{$topic}.md");

        return $this->remember('guide.'.$topic, [$path], function () use ($path) {
            $text = trim(file_get_contents($path));
            $cut = strpos($text, self::SUGGESTIONS_HEADING);

            return $cut === false ? $text : trim(substr($text, 0, $cut));
        });
    }

    /**
     * Mapa de datos general (cómo se unen las tablas y los catálogos) para las preguntas que ninguna guía cubre.
     */
    public function dataMap(): string
    {
        $path = resource_path('assistant/mapa-de-datos.md');

        return $this->remember('map', [$path], fn () => trim(file_get_contents($path)));
    }

    /**
     * Consultas de ejemplo de todas las guías: nombre => SQL normalizado (los valores quedan como ?).
     */
    public function queries(): array
    {
        return $this->remember('queries', $this->files(), fn () => $this->buildQueries());
    }

    private function buildQueries(): array
    {
        $queries = [];

        foreach ($this->topics() as $topic) {
            preg_match_all('/^### (\w+)[^\n]*\n.*?```sql\n(.*?)\n```/ms', $this->guide($topic), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $queries[$topic.'.'.$match[1]] = $this->normalize($match[2]);
            }
        }

        return $queries;
    }

    /**
     * Nombre de la consulta de la guía que el SQL usa (cambiando solo los valores), o null si lo armó Claude.
     */
    public function match(string $sql): ?string
    {
        $normalized = $this->normalize($sql);

        return array_search($normalized, $this->queries(), true) ?: null;
    }

    public function normalize(string $sql): string
    {
        $sql = preg_replace_callback("/'(?:[^'\\\\]|\\\\.)*'/s", fn (array $text) => preg_match('/^\'(App\\\\\\\\|\\$\\.)/', $text[0]) ? $text[0] : '?', $sql);
        $sql = preg_replace('/\[[A-Z_]+\]/', '?', $sql);
        $sql = preg_replace('/\b\d+\b/', '?', $sql);
        $sql = str_replace('`', '', rtrim(trim($sql), ';'));

        return strtolower(preg_replace('/\s+/', ' ', $sql));
    }

    /**
     * Preguntas sugeridas que la persona puede hacer hoy: las de las guías para las que tiene permiso de lectura, llenadas con
     * uno de sus procesos (al azar), más las que sirven siempre. Máximo 3.
     *
     * @return array<int, array{icon: string, title: string, description: string, question: string}>
     */
    public function suggestionsFor(User $user, int $max = 3): array
    {
        $schema = app(SchemaCatalog::class);
        $catalogs = array_values($schema->allowedCatalogs($user));
        $processes = $user->processes()->with('subprocesses')->get()
            ->filter(fn (Process $process) => (bool) data_get($process->settings, 'in_production_order'))
            ->values();

        $suggestions = [];

        foreach ($this->suggestionDefinitions() as $definition) {
            $allowed = collect($definition['tablas'])->every(fn (string $table) => $schema->canRead($user, $table))
                && collect($definition['catalogos'])->every(fn (string $catalog) => in_array($catalog, $catalogs, true));

            $question = $allowed ? $this->fillSuggestion($definition, $processes) : null;

            if ($question !== null) {
                $suggestions[] = [
                    'icon' => $definition['icono'],
                    'title' => $definition['titulo'],
                    'description' => $definition['descripcion'],
                    'question' => $question,
                    'flow' => $this->flowFor($definition, $processes),
                ];
            }
        }

        return array_slice(array_merge($suggestions, config('assistant_chat.suggestions_always')), 0, $max);
    }

    /**
     * Opciones que la pantalla muestra al hacer clic en la tarjeta, sin pasar por Claude: los pasos que declara la guía
     * (`pasos`) con sus opciones reales (procesos y puestos de la persona, fechas, agrupaciones) y la plantilla de la
     * pregunta. Null si la tarjeta no declara pasos o la persona no tiene los procesos que necesita.
     *
     * @return array{template: string, steps: array<int, array<string, mixed>>}|null
     */
    private function flowFor(array $definition, Collection $processes): ?array
    {
        $keys = array_values(array_filter(array_map('trim', explode(',', $definition['pasos'] ?? ''))));

        if (! $keys || empty($definition['plantilla'])) {
            return null;
        }

        if (array_intersect($keys, ['proceso', 'puesto']) && $processes->isEmpty()) {
            return null;
        }

        return [
            'intro' => $definition['intro'] ?? null,
            'template' => $definition['plantilla'],
            'variants' => empty($definition['plantilla_puesto']) ? [] : [
                ['if' => ['key' => 'subproceso', 'not' => 'todo'], 'template' => $definition['plantilla_puesto']],
            ],
            'steps' => array_map(fn (string $key) => $this->step($key, $processes), $keys),
        ];
    }

    private function step(string $key, Collection $processes): array
    {
        return match ($key) {
            'proceso' => [
                'key' => 'proceso',
                'type' => 'choice',
                'chip' => 'Proceso',
                'label' => 'Proceso',
                'question' => '¿De qué proceso?',
                'required' => true,
                'options' => $processes->map(fn (Process $process) => [
                    'value' => (string) $process->id,
                    'label' => $process->name,
                    'text' => $process->name,
                    'context' => "proceso {$process->name} = id {$process->id}",
                ])->values()->all(),
            ],
            'subproceso' => [
                'key' => 'subproceso',
                'type' => 'choice',
                'chip' => 'Subproceso',
                'label' => 'Subproceso',
                'question' => '¿De qué subproceso de {proceso}?',
                'depends_on' => 'proceso',
                'default' => 'todo',
                'options' => array_merge(
                    [['value' => 'todo', 'label' => 'Todo el proceso', 'text' => 'todo el proceso', 'process' => '*', 'recommended' => true]],
                    $processes->flatMap(fn (Process $process) => $process->subprocesses->map(function ($subprocess) use ($process) {
                        $name = mb_strtolower($subprocess->name);
                        $text = str_contains($name, mb_strtolower($process->name)) ? $subprocess->name : "{$subprocess->name} de {$process->name}";

                        return [
                            'value' => (string) $subprocess->id,
                            'label' => $subprocess->name,
                            'process' => (string) $process->id,
                            'text' => $text,
                            'context' => "puesto {$text} = id {$subprocess->id}",
                        ];
                    }))->values()->all()
                ),
            ],
            'fecha' => [
                'key' => 'fecha',
                'type' => 'date',
                'chip' => 'Fecha',
                'label' => 'Fecha',
                'question' => '¿De qué día?',
                'default' => 'hoy',
                'options' => $this->dateOptions(),
                'custom_text' => 'el {fecha_larga}',
                'custom_context' => 'fecha {fecha_iso}',
            ],
            'agrupar' => [
                'key' => 'agrupar',
                'type' => 'choice',
                'chip' => 'Agrupar por',
                'label' => 'Agrupar por',
                'question' => '¿Cómo lo agrupo?',
                'default' => 'lote',
                'visible_if' => ['key' => 'subproceso', 'value' => 'todo'],
                'options' => [
                    ['value' => 'lote', 'label' => 'Lote', 'text' => 'lote', 'recommended' => true],
                    ['value' => 'referencia', 'label' => 'Referencia', 'text' => 'referencia (sumando sus lotes)', 'description' => 'Suma los lotes de cada referencia'],
                    ['value' => 'marca', 'label' => 'Marca', 'text' => 'marca'],
                ],
            ],
            'lote' => [
                'key' => 'lote',
                'type' => 'text',
                'chip' => 'Lote',
                'label' => 'Código del lote',
                'question' => '¿Qué lote quieres consultar?',
                'placeholder' => 'Ej. BL172051-A',
                'pattern' => '^[A-Za-z0-9]+(-[A-Za-z0-9]+)*$',
                'error' => 'Escribe el código como BL172051-A (referencia, guion y corte). Si no sabes el corte, escribe solo la referencia.',
            ],
        };
    }

    /**
     * Hoy, Mañana, Ayer y Esta semana (lunes a domingo) con la fecha de Bogotá, en palabras y en formato AAAA-MM-DD; «Elegir
     * fecha» (custom) la arma cada pantalla con el formato de `custom_text`.
     *
     * @return array<int, array<string, mixed>>
     */
    private function dateOptions(): array
    {
        $today = now(config('assistant_chat.timezone'))->locale('es');
        $long = fn ($date) => $date->translatedFormat('j \\d\\e F \\d\\e Y');
        $day = fn (string $word, $date) => "{$word}, {$long($date)}";
        $start = $today->copy()->startOfWeek();
        $end = $today->copy()->endOfWeek();
        $same_month = $start->format('Y-m') === $end->format('Y-m');
        $week_words = $same_month
            ? "del {$start->format('j')} al {$long($end)}"
            : "del {$start->translatedFormat('j \\d\\e F')} al {$long($end)}";

        return [
            ['value' => 'hoy', 'label' => 'Hoy', 'recommended' => true, 'text' => $day('hoy', $today), 'context' => "fecha {$today->format('Y-m-d')}", 'from' => $today->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            ['value' => 'ayer', 'label' => 'Ayer', 'text' => $day('ayer', $today->copy()->subDay()), 'context' => "fecha {$today->copy()->subDay()->format('Y-m-d')}", 'from' => $today->copy()->subDay()->format('Y-m-d'), 'to' => $today->copy()->subDay()->format('Y-m-d')],
            ['value' => 'manana', 'label' => 'Mañana', 'text' => $day('mañana', $today->copy()->addDay()), 'context' => "fecha {$today->copy()->addDay()->format('Y-m-d')}", 'from' => $today->copy()->addDay()->format('Y-m-d'), 'to' => $today->copy()->addDay()->format('Y-m-d')],
            ['value' => 'semana', 'label' => 'Esta semana', 'text' => "esta semana, {$week_words}", 'context' => "desde {$start->format('Y-m-d')} hasta {$end->format('Y-m-d')}", 'from' => $start->format('Y-m-d'), 'to' => $end->format('Y-m-d')],
            ['value' => 'custom', 'label' => 'Elegir fecha', 'custom' => true],
        ];
    }

    private function fillSuggestion(array $definition, Collection $processes): ?string
    {
        if ($definition['usa'] === 'proceso') {
            return $processes->isEmpty()
                ? $definition['pregunta_general']
                : str_replace('{proceso}', mb_strtolower($processes->random()->name), $definition['pregunta']);
        }

        if ($definition['usa'] === 'puesto') {
            $stations = $processes->flatMap(fn (Process $process) => $process->subprocesses->map(function ($subprocess) use ($process) {
                $name = mb_strtolower($subprocess->name);

                // Nombres como REVISIÓN existen en varios procesos: se aclara de cuál, salvo que el nombre ya lo diga
                return str_contains($name, mb_strtolower($process->name)) ? $name : $name.' de '.mb_strtolower($process->name);
            }))->values();

            return $stations->isEmpty()
                ? null
                : str_replace('{puesto}', $stations->random(), $definition['pregunta']);
        }

        return $definition['pregunta'];
    }

    /**
     * Sugerencias declaradas en la sección «Sugerencias» de cada guía (### id y líneas «- clave: valor»).
     *
     * @return array<int, array<string, mixed>>
     */
    private function suggestionDefinitions(): array
    {
        return $this->remember('suggestions', $this->files(), fn () => $this->buildSuggestionDefinitions());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildSuggestionDefinitions(): array
    {
        $definitions = [];

        foreach ($this->topics() as $topic) {
            $text = file_get_contents(resource_path("assistant/guias/{$topic}.md"));
            $cut = strpos($text, self::SUGGESTIONS_HEADING);

            if ($cut === false) {
                continue;
            }

            preg_match_all('/^### \w+\n((?:- [^\n]+\n?)+)/m', substr($text, $cut), $blocks, PREG_SET_ORDER);

            foreach ($blocks as $block) {
                $fields = [];

                foreach (explode("\n", trim($block[1])) as $line) {
                    if (preg_match('/^- (\w+): (.*)$/u', $line, $pair)) {
                        $fields[$pair[1]] = trim($pair[2]);
                    }
                }

                $definitions[] = array_merge(['usa' => 'ninguno', 'pregunta_general' => null], $fields, [
                    'tablas' => array_filter(array_map('trim', explode(',', $fields['tablas'] ?? ''))),
                    'catalogos' => array_filter(array_map('trim', explode(',', $fields['catalogos'] ?? ''))),
                ]);
            }
        }

        return $definitions;
    }
}
