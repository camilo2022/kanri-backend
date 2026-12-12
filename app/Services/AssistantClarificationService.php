<?php

namespace App\Services;

use App\Mcp\McpFailure;
use App\Models\User;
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

            $clean[] = [
                'question' => mb_substr($text, 0, 160),
                'chip' => mb_substr(trim((string) ($question['chip'] ?? '')) ?: ucfirst(explode(' ', trim($text, '¿? '))[0]), 0, 12),
                'multiple' => (bool) ($question['multiple'] ?? false),
                'default' => is_int($position) && $position >= 0 && $position < count($options) ? $position : 0,
                'options' => $options,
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
}
