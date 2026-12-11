<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\RunsAssistantTool;
use App\Models\User;
use App\Services\AssistantGuideService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ContextoNegocio implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user) {}

    public function name(): string
    {
        return 'contexto_negocio';
    }

    public function description(): Stringable|string
    {
        return 'Devuelve la guía de negocio de un tema: cómo está guardado el dato, los nombres reales y las consultas de ejemplo para query_data. Léela antes de consultar datos de ese tema. No consulta datos y no se la muestres a la persona.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tema' => $schema->string()->enum(app(AssistantGuideService::class)->topics())->description('Tema de la guía.')->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $topic = (string) ($request['tema'] ?? null);

        return $this->execute($this->user, 'contexto_negocio', ['tema' => $topic], function () use ($topic) {
            $guide = app(AssistantGuideService::class)->guide($topic);

            return $guide === null
                ? ['ok' => false, 'type' => 'not_found', 'message' => 'Ese tema no tiene guía. Temas disponibles: '.implode(', ', app(AssistantGuideService::class)->topics()).'.']
                : ['ok' => true, 'tema' => $topic, 'guia' => $guide];
        });
    }
}
