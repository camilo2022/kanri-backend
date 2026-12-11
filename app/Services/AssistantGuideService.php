<?php

namespace App\Services;

use App\Mcp\Support\SchemaCatalog;
use App\Models\Process;
use App\Models\User;
use Illuminate\Support\Collection;

class AssistantGuideService
{
    private const SUGGESTIONS_HEADING = "\n## Sugerencias";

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

        $text = trim(file_get_contents(resource_path("assistant/guias/{$topic}.md")));
        $cut = strpos($text, self::SUGGESTIONS_HEADING);

        return $cut === false ? $text : trim(substr($text, 0, $cut));
    }

    /**
     * Mapa de datos general (cómo se unen las tablas y los catálogos) para las preguntas que ninguna guía cubre.
     */
    public function dataMap(): string
    {
        return trim(file_get_contents(resource_path('assistant/mapa-de-datos.md')));
    }

    /**
     * Consultas de ejemplo de todas las guías: nombre => SQL normalizado (los valores quedan como ?).
     */
    public function queries(): array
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
                ];
            }
        }

        return array_slice(array_merge($suggestions, config('assistant_chat.suggestions_always')), 0, $max);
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
