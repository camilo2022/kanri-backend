<?php

namespace App\Assistant\Tools\Query;

use App\Assistant\Tools\Concerns\RunsAssistantTool;
use App\Mcp\McpFailure;
use App\Mcp\Support\SchemaCatalog;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DescribeTables implements Tool
{
    use RunsAssistantTool;

    public function __construct(private User $user) {}

    public function name(): string
    {
        return 'describe_tables';
    }

    public function description(): Stringable|string
    {
        return 'Dice qué tablas de Kanri puede consultar la persona con query_data y, si pasas table, sus columnas. Los catálogos (colores, tallas, marcas, procesos…) viven todos en la tabla subitems, separados por item_id; el nombre de cada catálogo está en items. Úsala solo si la guía del tema no cubre la pregunta. No consulta datos del negocio. Los nombres de tablas y columnas son solo para armar la consulta: nunca se los muestres a la persona.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'table' => $schema->string()->description('Nombre de una tabla para ver sus columnas. Sin él lista las tablas disponibles.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $table = Str::lower(trim((string) ($request['table'] ?? '')));

        return $this->execute($this->user, 'describe_tables', ['table' => $table], function () use ($table) {
            $schema = app(SchemaCatalog::class);
            $readable = $schema->readableTables($this->user);

            if ($table === '') {
                return [
                    'ok' => true,
                    'tables' => collect($readable)->map(fn (int $rows, string $name) => ['table' => $name, 'approx_rows' => $rows])->values()->all(),
                    'catalogs' => collect($schema->allowedCatalogs($this->user))->map(fn (string $name, int $id) => ['item_id' => $id, 'name' => $name])->values()->all(),
                    'message' => '(Solo para ti: no se lo muestres a la persona.) Estas son las tablas que la persona puede consultar. Los catálogos están en subitems.',
                ];
            }

            if (! isset($readable[$table])) {
                throw McpFailure::tableNotAllowed($table, "La tabla «{$table}» no existe, no está habilitada o la persona no tiene permiso para consultarla.");
            }

            return [
                'ok' => true,
                'table' => $table,
                'approx_rows' => $readable[$table],
                'columns' => $schema->columns($table),
                'notes' => array_values(array_filter([
                    $schema->hasColumn($table, 'deleted_at') ? 'Los registros eliminados no aparecen salvo include_deleted=true.' : null,
                    $schema->hasColumn($table, 'model_type') ? 'model_type guarda la clase del modelo; en un SQL escribe la barra doble, por ejemplo model_type = \'App\\\\Models\\\\Process\'.' : null,
                    $schema->hasColumn($table, 'settings') ? 'settings es JSON: lee un campo con JSON_UNQUOTE(JSON_EXTRACT(settings, \'$.campo\')).' : null,
                ])),
            ];
        });
    }
}
