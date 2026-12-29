<?php

namespace App\Assistant\Tools;

use App\Assistant\Tools\Concerns\RunsAssistantTool;
use App\Models\User;
use App\Services\AssistantGuideService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class BusinessContext implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user) {}

    public function name(): string
    {
        return 'business_context';
    }

    public function description(): Stringable|string
    {
        return 'Devuelve la guía de negocio de un tema: cómo está guardado el dato, los nombres reales y las consultas de ejemplo para query_data. Léela antes de consultar datos de ese tema. No consulta datos y no se la muestres a la persona.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'topic' => $schema->string()->enum(app(AssistantGuideService::class)->topics())->description('Tema de la guía.')->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $topic = (string) ($request['topic'] ?? null);

        return $this->execute($this->user, 'business_context', ['topic' => $topic], function () use ($topic) {
            $guide = app(AssistantGuideService::class)->guide($topic);

            return $guide === null
                ? ['ok' => false, 'type' => 'not_found', 'message' => 'Ese tema no tiene guía. Temas disponibles: '.implode(', ', app(AssistantGuideService::class)->topics()).'.']
                : ['ok' => true, 'topic' => $topic, 'guide' => $guide];
        });
    }
}
