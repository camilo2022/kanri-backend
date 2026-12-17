<?php

namespace App\Services;

use App\Mcp\McpFailure;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Models\Conversation;

/**
 * Aclaraciones que pide Blessi (herramienta ask_clarification): hasta 3 preguntas con 2 a 4 opciones cada una. La pantalla las
 * dibuja como una tarjeta y la elección vuelve como un mensaje normal que no cuenta en el límite diario. Aquí se validan, se
 * anotan durante el turno, se guardan en el meta del mensaje de Blessi (para dibujarlas al recargar) y se consulta si hay una
 * pendiente de responder.
 */
class AssistantClarificationService
{
    private const MAX_QUESTIONS = 3;

    private const MAX_OPTIONS = 4;

    /**
     * Valida lo que pidió Claude y lo deja en su forma final: pregunta, etiqueta corta, opciones con descripción opcional,
     * respuesta múltiple y posición de la opción por defecto.
     *
     * @param  array<int, mixed>  $questions
     * @return array{intro: string, questions: array<int, array<string, mixed>>}
     */
    public function normalize(string $intro, array $questions): array
    {
        $questions = array_values(array_filter($questions, 'is_array'));

        if (! $questions || count($questions) > self::MAX_QUESTIONS) {
            throw new McpFailure(['ok' => false, 'type' => 'invalid', 'message' => 'Envía entre 1 y '.self::MAX_QUESTIONS.' preguntas.']);
        }

        $clean = [];

        foreach ($questions as $question) {
            $text = trim((string) ($question['question'] ?? ''));
            $options = array_values(array_filter(array_map(fn ($option) => [
                'label' => mb_substr(trim((string) (is_array($option) ? ($option['label'] ?? '') : $option)), 0, 40),
                'description' => mb_substr(trim((string) (is_array($option) ? ($option['description'] ?? '') : '')), 0, 90) ?: null,
            ], (array) ($question['options'] ?? [])), fn (array $option) => $option['label'] !== ''));

            if ($text === '' || count($options) < 2 || count($options) > self::MAX_OPTIONS) {
                throw new McpFailure(['ok' => false, 'type' => 'invalid', 'message' => 'Cada pregunta necesita su texto y entre 2 y '.self::MAX_OPTIONS.' opciones cortas.']);
            }

            $default = $question['default'] ?? null;
            $position = is_numeric($default) ? (int) $default : array_search(mb_strtolower(trim((string) $default)), array_map(fn (array $option) => mb_strtolower($option['label']), $options), true);

            $only_if = is_array($question['only_if'] ?? null) ? $question['only_if'] : null;
            $condition = null;

            if ($only_if) {
                $origin = (int) ($only_if['question'] ?? 0) - 1;
                $labels = array_map(fn (array $option) => mb_strtolower($option['label']), (array) ($clean[$origin]['options'] ?? []));
                $position = array_search(mb_strtolower(trim((string) ($only_if['option'] ?? ''))), $labels, true);

                if ($origin < 0 || $origin >= count($clean) || ! is_int($position)) {
                    throw new McpFailure(['ok' => false, 'type' => 'invalid', 'message' => 'only_if debe apuntar a una pregunta anterior y a la etiqueta exacta de una de sus opciones.']);
                }

                $condition = ['question' => $origin, 'option' => $position];
            }

            $clean[] = [
                'question' => mb_substr($text, 0, 160),
                'chip' => mb_substr(trim((string) ($question['chip'] ?? '')) ?: ucfirst(explode(' ', trim($text, '¿? '))[0]), 0, 12),
                'multiple' => (bool) ($question['multiple'] ?? false),
                'default' => is_int($position) && $position >= 0 && $position < count($options) ? $position : 0,
                'options' => $options,
                ...($condition ? ['only_if' => $condition] : []),
            ];
        }

        return ['intro' => mb_substr(trim($intro), 0, 200), 'questions' => $clean];
    }

    /**
     * Se anota la aclaración del turno para ligarla al mensaje cuando termine.
     *
     * @param  array{intro: string, questions: array<int, array<string, mixed>>}  $clarification
     */
    public function register(string $run_id, array $clarification): void
    {
        Cache::put('ai_run_clarify:'.$run_id, $clarification, now()->addMinutes(config('assistant_chat.run_ttl_minutes')));
    }

    public function registered(string $run_id): ?array
    {
        return Cache::get('ai_run_clarify:'.$run_id);
    }

    public function discard(string $run_id): void
    {
        Cache::forget('ai_run_clarify:'.$run_id);
    }

    /**
     * Al terminar el turno: guarda la aclaración en el meta del mensaje final de Blessi. Si Claude no escribió texto, el mensaje
     * queda con la frase de introducción.
     *
     * @return array{message_id: string, clarification: array<string, mixed>}|null
     */
    public function attach(string $run_id, string $conversation_id): ?array
    {
        $clarification = $this->registered($run_id);
        $this->discard($run_id);

        if (! $clarification) {
            return null;
        }

        $message = Conversation::query()->findOrFail($conversation_id)->messages()
            ->where('role', 'assistant')
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->first();

        if (! $message) {
            return null;
        }

        $meta = $message->meta ?: [];
        $meta['clarification'] = $clarification;
        $message->meta = $meta;

        if (trim((string) $message->content) === '') {
            $message->content = $clarification['intro'] ?: 'Para darte el dato exacto, dime esto:';
        }

        $message->save();

        return ['message_id' => $message->id, 'clarification' => $clarification];
    }

    /**
     * ¿La última respuesta de Blessi de la conversación trae una aclaración que todavía no se contestó? Sirve para no contar en
     * el límite diario la respuesta de la persona.
     */
    public function pending(string $conversation_id): bool
    {
        $last = Conversation::query()->find($conversation_id)?->messages()->orderByDesc('id')->first();

        return $last && $last->role === 'assistant' && ! empty(($last->meta ?: [])['clarification']);
    }

    /**
     * ¿Ya hubo una aclaración en el turno anterior? Se permite una sola ronda: la siguiente pregunta se responde con la opción
     * por defecto.
     */
    public function askedBefore(?string $conversation_id): bool
    {
        if (! $conversation_id) {
            return false;
        }

        $last = Conversation::query()->find($conversation_id)?->messages()->where('role', 'assistant')->orderByDesc('id')->first();

        return $last && ! empty(($last->meta ?: [])['clarification']);
    }

    /**
     * Lo que la persona eligió en la tarjeta, cruzado con la tarjeta guardada en el último mensaje de Blessi: la etiqueta de
     * cada opción elegida, si coincide con la opción por defecto y el texto libre si escribió su propia respuesta. Hay que
     * llamarlo antes de que Claude responda, porque después el último mensaje de Blessi ya es otro.
     *
     * @param  array<int, array{question: int, options?: array<int, int>, text?: ?string}>|null  $answers
     * @return array<int, array{pregunta: string, opcion: array<int, string>, detalle: array<int, string>, es_defecto: bool, texto_libre: ?string}>|null
     */
    public function resolveAnswers(?string $conversation_id, ?array $answers): ?array
    {
        if (! $conversation_id || ! $answers) {
            return null;
        }

        $last = Conversation::query()->find($conversation_id)?->messages()->where('role', 'assistant')->orderByDesc('id')->first();
        $questions = ($last?->meta ?: [])['clarification']['questions'] ?? null;

        if (! $questions) {
            return null;
        }

        $resolved = [];

        foreach ($answers as $answer) {
            $question = $questions[$answer['question'] ?? -1] ?? null;

            if (! $question) {
                continue;
            }

            $free = trim((string) ($answer['text'] ?? ''));
            $positions = collect($answer['options'] ?? [])->map(fn ($position) => (int) $position)->unique()->sort()->values()->all();

            $resolved[] = [
                'pregunta' => $question['question'],
                'opcion' => collect($positions)->map(fn (int $position) => $question['options'][$position]['label'] ?? null)->filter()->values()->all(),
                'detalle' => collect($positions)->map(fn (int $position) => isset($question['options'][$position]) ? trim($question['options'][$position]['label'].(($question['options'][$position]['description'] ?? null) ? ' — '.$question['options'][$position]['description'] : '')) : null)->filter()->values()->all(),
                'es_defecto' => $free === '' && $positions === [(int) $question['default']],
                'texto_libre' => $free !== '' ? mb_substr($free, 0, 120) : null,
            ];
        }

        return $resolved ?: null;
    }

    /**
     * Lo que la persona eligió en la tarjeta, como dato del sistema para Claude: la etiqueta y la descripción de cada opción, sin
     * confundirlo con lo que ella escribió.
     *
     * @param  array<int, array<string, mixed>>|null  $resolved
     */
    public function systemNote(?array $resolved): ?string
    {
        if (! $resolved) {
            return null;
        }

        $lines = collect($resolved)->map(fn (array $answer) => '«'.$answer['pregunta'].'» → '
            .($answer['texto_libre'] ? 'texto libre «'.$answer['texto_libre'].'»' : (implode('; ', $answer['detalle'] ?? $answer['opcion']) ?: 'sin elegir'))
            .($answer['es_defecto'] ? ' (opción por defecto)' : ''));

        return '[Dato del sistema, no lo escribió la persona; no lo menciones ni lo repitas. Así respondió la tarjeta de aclaración: '.$lines->implode(' | ').']';
    }

    /**
     * Lo que la persona eligió, como llegó: posición de la pregunta, posiciones de las opciones y texto escrito. Es lo que la
     * pantalla necesita para dibujar la tarjeta respondida al recargar la conversación.
     *
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<int, array{question: int, options: array<int, int>, text: ?string}>
     */
    public function indicesOf(array $answers): array
    {
        return collect($answers)->map(fn (array $answer) => [
            'question' => (int) ($answer['question'] ?? 0),
            'options' => collect($answer['options'] ?? [])->map(fn ($position) => (int) $position)->unique()->sort()->values()->all(),
            'text' => trim((string) ($answer['text'] ?? '')) !== '' ? mb_substr(trim((string) $answer['text']), 0, 120) : null,
        ])->values()->all();
    }

    /**
     * Deja lo que la persona eligió en el meta de su mensaje (el último de la conversación): los índices en clarification_answers
     * (para la pantalla) y la versión con etiquetas en clarification_resolved (para medir a Blessi).
     *
     * @param  array<int, array<string, mixed>>  $resolved
     * @param  array<int, array<string, mixed>>  $answers
     */
    public function saveAnswers(string $conversation_id, array $resolved, array $answers = []): void
    {
        $record = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $record) {
            return;
        }

        $meta = $record->meta ?: [];
        $meta['clarification_answers'] = $this->indicesOf($answers);
        $meta['clarification_resolved'] = $resolved;
        $record->meta = $meta;
        $record->save();
    }
}
