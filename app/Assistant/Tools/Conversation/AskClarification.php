<?php

namespace App\Assistant\Tools\Conversation;

use App\Assistant\Tools\Concerns\RunsAssistantTool;
use App\Mcp\McpFailure;
use App\Models\User;
use App\Services\AssistantAccessService;
use App\Services\AssistantClarificationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class AskClarification implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user, private string $run_id, private ?string $conversation_id = null) {}

    public function name(): string
    {
        return 'ask_clarification';
    }

    public function description(): Stringable|string
    {
        return 'Le muestra a la persona una tarjeta con preguntas de opciones para tocar cuando su pregunta es genérica o ambigua y la respuesta cambia el resultado (falta el proceso, la fecha, cómo agrupar, si la curva es en total o por lote, de qué lote o referencia habla). Úsala en lugar de adivinar. Máximo 3 preguntas; cada una con 2 a 4 opciones cortas (1 a 4 palabras) y una por defecto (la más probable). Las opciones deben salir de datos reales: consulta antes los procesos, lotes o referencias que vas a ofrecer y nunca los inventes. Solo se permite UNA ronda de aclaración por pregunta: si en el turno anterior ya preguntaste, no vuelvas a llamar esta herramienta; usa la opción por defecto y dilo en tu respuesta. Si la pregunta ya es clara, responde directo sin llamarla. Al llamarla, NO hagas más consultas: termina tu turno con UNA frase corta («Para darte el dato exacto, dime esto:») sin repetir las preguntas ni las opciones: la tarjeta las muestra. La persona siempre puede escribir su propia respuesta. Una pregunta puede salir solo si en otra anterior eligieron cierta opción (only_if), como una segunda cara de la tarjeta. Cuando la pregunta es qué ver de un proceso (programación, dónde está, trabajo hecho, o cuál programación), manda process en la pregunta y kind en cada opción: Kanri quita las opciones que la persona no puede ver de ese proceso; si solo queda una no hay tarjeta y te dice con cuál responder, y si no queda ninguna te dice qué responderle.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'intro' => $schema->string()->description('Frase corta que acompaña a la tarjeta, por ejemplo «Para darte el dato exacto, dime esto:».')->required(),
            'questions' => $schema->array()->items($schema->object([
                'question' => $schema->string()->description('La pregunta, en lenguaje del negocio, por ejemplo «¿La curva en total o por lote?».')->required(),
                'chip' => $schema->string()->description('Etiqueta de una palabra o dos (máximo 12 caracteres) que ubica la pregunta, por ejemplo «Curva» o «Proceso».')->required(),
                'process' => $schema->string()->description('Solo cuando la pregunta es qué ver de UN proceso: el nombre de ese proceso (por ejemplo «LAVANDERIA»). No lo mandes en preguntas cuyas opciones son procesos (a cuál enviar, cuál de mis procesos).'),
                'options' => $schema->array()->items($schema->object([
                    'label' => $schema->string()->description('Opción corta, de 1 a 4 palabras.')->required(),
                    'description' => $schema->string()->description('Aclaración opcional de la opción, solo si la etiqueta es ambigua.'),
                    'kind' => $schema->string()->enum(AssistantAccessService::KINDS)->description('Solo en preguntas con process: qué dato es la opción. programacion (cualquiera de las dos), gestion (Gestión de producción), turno (lo programado en el turno), trazabilidad (dónde está: lo que llegó, salió o hay) o producido (trabajo hecho).'),
                ]))->description('De 2 a 4 opciones reales.')->required(),
                'multiple' => $schema->boolean()->description('true si la persona puede marcar varias opciones.'),
                'default' => $schema->string()->description('Etiqueta exacta de la opción por defecto (la más probable).')->required(),
                'only_if' => $schema->object([
                    'question' => $schema->integer()->description('Número (desde 1) de una pregunta ANTERIOR de esta misma tarjeta.')->required(),
                    'option' => $schema->string()->description('Etiqueta exacta de la opción de esa pregunta que hace que ESTA pregunta se muestre.')->required(),
                ])->description('Opcional: esta pregunta solo sale si en la pregunta indicada se eligió esa opción (segunda cara de la tarjeta).'),
            ]))->description('De 1 a 3 preguntas.')->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $intro = (string) ($request['intro'] ?? '');
        $questions = (array) ($request['questions'] ?? []);
        $service = app(AssistantClarificationService::class);

        return $this->execute($this->user, 'ask_clarification', ['preguntas' => count($questions)], function () use ($service, $intro, $questions) {
            if ($service->askedBefore($this->conversation_id)) {
                throw new McpFailure(['ok' => false, 'type' => 'limit', 'message' => 'Ya hiciste una ronda de aclaración en esta conversación. No vuelvas a preguntar: usa la opción por defecto, responde con lo que tienes y dile a la persona qué supusiste.']);
            }

            $card = app(AssistantAccessService::class)->scopeCard($this->user, $questions);
            $known = implode(' ', array_map(fn (array $answer) => "De {$answer['process']} esta persona solo puede ver «{$answer['label']}»".($answer['kind'] === AssistantAccessService::SHIFT ? ' (el turno; al final de tu respuesta ofrece en una frase ver lo que dejó la programadora para ese proceso)' : '').'.', $card['resolved']));

            if ($card['questions'] === []) {
                throw new McpFailure(['ok' => false, 'type' => 'single_option', 'message' => 'No hace falta la tarjeta. '.$known.' Responde directo con eso ahora, sin preguntar: consulta y contesta.']);
            }

            $service->register($this->run_id, $service->normalize($intro, $card['questions']));

            return [
                'ok' => true,
                'message' => 'La tarjeta de preguntas ya está en la pantalla. Termina tu turno con UNA frase corta, sin repetir las preguntas ni las opciones y sin más consultas.'.($known !== '' ? ' Ya quedó resuelto sin preguntar: '.$known : ''),
            ];
        });
    }
}
