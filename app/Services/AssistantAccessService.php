<?php

namespace App\Services;

use App\Mcp\McpFailure;
use App\Models\Process;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Qué puede ver una persona desde Blessi, calculado en Kanri con sus permisos directos y sus procesos asignados (Claude no lo deduce).
 * Hay dos programaciones: la de Gestión de producción (la fecha de un lote en un proceso; quien tiene su permiso ve todos los procesos)
 * y la del turno (lo que se trabaja en productividad). El turno, la trazabilidad y lo producido son solo de los procesos asignados.
 * Los permisos de cada tipo están en config assistant_chat.access.
 */
class AssistantAccessService
{
    public const MANAGEMENT = 'gestion';

    public const SHIFT = 'turno';

    public const TRACEABILITY = 'trazabilidad';

    public const PRODUCED = 'producido';

    public const PROGRAMMING = 'programacion';

    public const KINDS = [self::PROGRAMMING, self::MANAGEMENT, self::SHIFT, self::TRACEABILITY, self::PRODUCED];

    private const BY_PROCESS = [self::SHIFT, self::TRACEABILITY, self::PRODUCED];

    /**
     * ¿La persona tiene alguno de los permisos de ese tipo de dato (o de «programar_turno»)? No mira los procesos.
     */
    public function can(User $user, string $kind): bool
    {
        return $user->getDirectPermissions()->pluck('name')->intersect((array) config("assistant_chat.access.{$kind}", []))->isNotEmpty();
    }

    /**
     * Lo que la persona puede ver de un proceso, por su nombre (sin distinguir mayúsculas ni tildes); null si el proceso no existe.
     *
     * @return array<int, string>|null
     */
    public function kindsFor(User $user, string $process_name): ?array
    {
        $process = $this->processNamed($process_name);

        if (! $process) {
            return null;
        }

        $assigned = $this->assigned($user)->has($process->id);

        return array_values(array_filter(
            [self::MANAGEMENT, ...self::BY_PROCESS],
            fn (string $kind) => $this->can($user, $kind) && ($kind === self::MANAGEMENT || $assigned),
        ));
    }

    /**
     * Lo que se le dice a la persona cuando no puede ver nada de lo pedido de un proceso: si tiene el permiso y lo que falta es el
     * proceso, que no lo tiene asignado; si no tiene ningún permiso, que no tiene permiso.
     *
     * @param  array<int, string>  $kinds
     */
    public function denial(User $user, string $process_name, array $kinds): string
    {
        $kinds = collect($kinds)->flatMap(fn (string $kind) => $kind === self::PROGRAMMING ? [self::MANAGEMENT, self::SHIFT] : [$kind]);
        $name = $this->processNamed($process_name)?->name ?? trim($process_name);

        return $kinds->contains(fn (string $kind) => in_array($kind, self::BY_PROCESS, true) && $this->can($user, $kind))
            ? "No tienes asignado el proceso {$name} en Kanri. Pídeselo a un administrador."
            : 'No tienes permiso para ver esa información en Kanri. Pídeselo a un administrador.';
    }

    /**
     * El resumen que va en el contexto de la conversación: por cada tipo de dato, de qué procesos puede verlo la persona.
     */
    public function context(User $user): string
    {
        $assigned = $this->assigned($user)->values()->implode(', ');
        $by_process = fn (string $kind) => match (true) {
            ! $this->can($user, $kind) => 'no tiene permiso',
            $assigned === '' => 'ningún proceso (no tiene procesos asignados)',
            default => 'solo '.$assigned,
        };

        return ' Lo que esta persona puede ver (lo calculó Kanri con sus permisos y sus procesos asignados; úsalo tal cual, no lo deduzcas ni lo amplíes).'
            .' Programación de Gestión de producción: '.match (true) {
                $this->can($user, self::MANAGEMENT) => 'todos los procesos',
                $this->can($user, 'programar_turno') && $assigned !== '' => 'no la consulta como tal, pero SÍ puede ver lo que la programadora dejó para sus procesos ('.$assigned.') y lo que le falta programar en el turno, con la guía de turnos',
                default => 'no tiene permiso',
            }.'.'
            .' Programación del turno: '.$by_process(self::SHIFT).'.'
            .' Lo que llegó, salió o hay en un proceso: '.$by_process(self::TRACEABILITY).'.'
            .' Lo producido: '.$by_process(self::PRODUCED).'.';
    }

    /**
     * Deja en la tarjeta de aclaración solo lo que la persona puede ver. Una pregunta que trae `process` y opciones con `kind` pierde
     * las opciones que no puede ver de ese proceso: si no queda ninguna, no hay tarjeta y Blessi dice qué le falta; si queda una, esa
     * pregunta se resuelve sola. Las preguntas que dependían (only_if) de una opción quitada se van con ella, y las que dependían de
     * la única opción que quedó salen siempre. Las preguntas sin `process` (destino de un traslado, colección, curva) no se tocan.
     *
     * @param  array<int, mixed>  $questions
     * @return array{questions: array<int, array<string, mixed>>, resolved: array<int, array{process: string, label: string, kind: string}>}
     */
    public function scopeCard(User $user, array $questions): array
    {
        $kept = [];
        $resolved = [];
        $positions = [];
        $answered = [];
        $removed = [];

        foreach (array_values(array_filter($questions, 'is_array')) as $index => $question) {
            $number = $index + 1;

            if (is_array($question['only_if'] ?? null)) {
                $origin = (int) ($question['only_if']['question'] ?? 0);
                $option = $this->key((string) ($question['only_if']['option'] ?? ''));

                if (array_key_exists($origin, $answered)) {
                    if ($answered[$origin] !== $option) {
                        $answered[$number] = null;

                        continue;
                    }

                    unset($question['only_if']);
                } elseif (in_array($option, $removed[$origin] ?? [], true)) {
                    $answered[$number] = null;

                    continue;
                } elseif (isset($positions[$origin])) {
                    $question['only_if']['question'] = $positions[$origin];
                }
            }

            $process = trim((string) ($question['process'] ?? ''));
            $kinds = $process !== '' ? $this->kindsFor($user, $process) : null;

            if ($kinds !== null) {
                $options = array_values(array_filter((array) ($question['options'] ?? []), 'is_array'));
                $asked = array_values(array_filter(array_map(fn (array $option) => (string) ($option['kind'] ?? ''), $options)));
                $visible = array_values(array_filter($options, fn (array $option) => $this->allows($kinds, (string) ($option['kind'] ?? ''))));

                if ($asked !== [] && $visible === []) {
                    throw new McpFailure(['ok' => false, 'type' => 'not_visible', 'message' => 'No muestres la tarjeta ni consultes: esta persona no puede ver eso de ese proceso. Respóndele exactamente esto, con tus palabras y sin tecnicismos: «'.$this->denial($user, $process, $asked).'»']);
                }

                if ($asked !== [] && count($visible) === 1) {
                    $resolved[] = ['process' => $this->processNamed($process)->name, 'label' => trim((string) ($visible[0]['label'] ?? '')), 'kind' => (string) ($visible[0]['kind'] ?? '')];
                    $answered[$number] = $this->key((string) ($visible[0]['label'] ?? ''));

                    continue;
                }

                $labels = array_map(fn (array $option) => $this->key((string) ($option['label'] ?? '')), $visible);
                $removed[$number] = array_values(array_diff(array_map(fn (array $option) => $this->key((string) ($option['label'] ?? '')), $options), $labels));

                if ($asked !== []) {
                    $question['options'] = $visible;

                    if (! in_array($this->key((string) ($question['default'] ?? '')), $labels, true)) {
                        $question['default'] = $visible[0]['label'] ?? null;
                    }
                }
            }

            $kept[] = $question;
            $positions[$number] = count($kept);
        }

        return ['questions' => $kept, 'resolved' => $resolved];
    }

    /**
     * @param  array<int, string>  $kinds
     */
    private function allows(array $kinds, string $kind): bool
    {
        return match ($kind) {
            '' => true,
            self::PROGRAMMING => in_array(self::MANAGEMENT, $kinds, true) || in_array(self::SHIFT, $kinds, true),
            default => in_array($kind, $kinds, true),
        };
    }

    /**
     * Procesos asignados a la persona: id => nombre, por nombre.
     *
     * @return Collection<int, string>
     */
    private function assigned(User $user): Collection
    {
        return $user->processes()->orderBy('name')->pluck('subitems.name', 'subitems.id');
    }

    private function processNamed(string $name): ?Process
    {
        $key = $this->key($name);

        return $key === '' ? null : Process::query()->get()->first(fn (Process $process) => $this->key($process->name) === $key);
    }

    private function key(string $text): string
    {
        return Str::upper(Str::ascii(trim($text)));
    }
}
