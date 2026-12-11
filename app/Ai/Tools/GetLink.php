<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\RunsAssistantTool;
use App\Mcp\McpFailure;
use App\Models\User;
use App\Services\AssistantLinkService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetLink implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user) {}

    public function name(): string
    {
        return 'get_link';
    }

    public function description(): Stringable|string
    {
        return 'Le muestra a la persona un botón para abrir un documento de Kanri o una foto de una referencia: la ficha técnica de un lote (technical_sheet), la ficha de procesos de una referencia (process_sheet), la orden de producción de un lote (production_order), la foto delantera (photo_front) o la trasera (photo_back). Úsala siempre que la persona pida un PDF, una ficha, una orden o una foto para ver o descargar: el documento nunca se pide con read_data ni se pega en el chat. Tú no ves la dirección: el botón o la foto aparecen en la pantalla debajo de tu respuesta y tú solo confirmas lo que se muestra (por ejemplo «Ahí tienes la ficha técnica del lote ZA462046-A»). Kanri genera el PDF cuando la persona hace clic y el enlace vale 30 minutos: si pasa ese tiempo o lo pide otra vez, vuelve a llamar esta herramienta. La referencia puede venir con su lote (BO001-A) o separada en reference y lot; la ficha de procesos y las fotos no llevan lote. Si la referencia tiene varios lotes y no dijo cuál, pregúntaselo. Puedes pedir varios documentos en la misma vuelta (por ejemplo las dos fotos).';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'type' => $schema->string()->enum(app(AssistantLinkService::class)->types())->description('technical_sheet: ficha técnica de un lote. process_sheet: ficha de procesos de una referencia. production_order: orden de producción de un lote. photo_front: foto delantera. photo_back: foto trasera.')->required(),
            'reference' => $schema->string()->description('Referencia que pide la persona, con su lote si lo dijo. Ejemplos: ZA462046-A o ZA462046.')->required(),
            'lot' => $schema->string()->description('Lote (A, B…) cuando la referencia viene sin él. No aplica a la ficha de procesos ni a las fotos.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $parameters = ['type' => (string) ($request['type'] ?? ''), 'reference' => (string) ($request['reference'] ?? ''), 'lot' => $request['lot'] ?? null];
        $service = app(AssistantLinkService::class);

        return $this->execute($this->user, 'get_link', $parameters, function () use ($service, $parameters) {
            if (count($service->registered($this->user)) >= config('assistant_chat.link_max_per_answer')) {
                throw new McpFailure(['ok' => false, 'type' => 'limit', 'message' => 'Ya mostraste '.config('assistant_chat.link_max_per_answer').' enlaces en esta respuesta. Dile a la persona que pida el resto aparte.']);
            }

            $link = $service->resolve($this->user, $parameters['type'], $parameters['reference'], $parameters['lot']);

            $service->register($this->user, ['type' => $link['type'], 'reference' => $link['code'], 'lot' => $link['lot']]);

            return [
                'ok' => true,
                'document' => $link['label'],
                'reference' => $link['reference'],
                'message' => $link['kind'] === 'photo'
                    ? 'La foto ya se muestra en la pantalla debajo de tu respuesta. Dile a la persona qué ve, sin pegar ninguna dirección.'
                    : 'El botón para abrir el PDF ya está en la pantalla debajo de tu respuesta (el enlace vale '.config('assistant_chat.link_minutes').' minutos). Dile a la persona qué documento es, sin pegar ninguna dirección.',
            ];
        });
    }
}
