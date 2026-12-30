<?php

namespace App\Assistant\Tools\Routes;

use App\Assistant\Tools\Concerns\RunsAssistantTool;
use App\Mcp\Support\RouteCatalog;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchRoutes implements Tool
{
    use RunsAssistantTool;

    private const LIMIT = 15;

    private const DETAIL_LIMIT = 3;

    public function __construct(private User $user) {}

    public function name(): string
    {
        return 'search_routes';
    }

    public function description(): Stringable|string
    {
        return 'Busca las rutas de lectura del API de Kanri por texto o por grupo y las describe: método, ruta, resumen y permisos. Úsala para consultar UN registro o su historial con read_data (rutas /find y /audit). Los listados se hacen con query_data. No consulta datos del negocio. Nunca le muestres rutas a la persona.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Texto a buscar en la ruta o el resumen; cada palabra debe aparecer.'),
            'group' => $schema->string()->description('Primer segmento de la ruta, por ejemplo technical_sheets o movements.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $query = Str::lower(trim((string) ($request['query'] ?? '')));
        $group = Str::lower(trim((string) ($request['group'] ?? '')));

        return $this->execute($this->user, 'search_routes', ['query' => $query, 'group' => $group], function () use ($query, $group) {
            $catalog = app(RouteCatalog::class);

            if ($query === '' && $group === '') {
                return ['ok' => true, 'groups' => $catalog->groups()];
            }

            $words = array_filter(explode(' ', $query));

            $matches = $catalog->entries()
                ->filter(fn ($entry) => $entry['method'] === 'GET')
                ->when($group !== '', fn ($entries) => $entries->filter(fn ($entry) => Str::lower($entry['group']) === $group))
                ->filter(fn ($entry) => collect($words)->every(fn ($word) => str_contains(Str::lower($entry['method'].' '.$entry['path'].' '.$entry['group'].' '.$entry['summary']), $word)))
                ->values();

            $detailed = $matches->count() <= self::DETAIL_LIMIT;

            return [
                'ok' => true,
                'total' => $matches->count(),
                'routes' => $matches->take(self::LIMIT)->map(function ($entry) use ($catalog, $detailed) {
                    $described = $catalog->describe($entry);

                    return array_filter([
                        'method' => $entry['method'],
                        'path' => $entry['path'],
                        'summary' => $entry['summary'],
                        'permissions' => $described['permissions'],
                        'fields' => $detailed ? $described['fields'] : null,
                    ], fn ($value) => $value !== null);
                })->all(),
            ];
        });
    }
}
