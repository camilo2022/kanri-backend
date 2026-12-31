<?php

namespace Tests\Feature;

use App\Http\Requests\Management\Collection\CollectionFindRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderAllRequest;
use Illuminate\Database\Eloquent\Model;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use Tests\TestCase;

/**
 * Lo que una persona puede ver en una pantalla de Kanri también lo puede consultar con Blessi: cada tabla y cada catálogo de
 * config/assistant_tables.php se abre, como mínimo, con los mismos permisos que acepta su ruta `all`. Si a una ruta se le agrega un
 * permiso y no se agrega aquí, esta prueba falla y dice cuál falta.
 */
class AssistantTablePermissionsTest extends TestCase
{
    /**
     * Tablas y catálogos que una ruta entrega por dentro (como relaciones) sin que tengan una ruta `all` que los liste: se declaran
     * a mano. El árbol de una colección (Gestión de producción y Gestión de colecciones) trae fichas, productos, lotes y sus catálogos.
     * La lista de lotes de la programación del turno trae cada lote con su referencia, sus unidades y la fecha que le puso Gestión.
     */
    private const NESTED = [
        CollectionFindRequest::class => [
            'tables' => ['technical_sheets', 'technical_sheet_details', 'products', 'model_has_product', 'production_orders', 'production_order_details', 'production_order_detail_quantities', 'model_has_subitems'],
            'catalogs' => [11, 12, 13, 15, 16, 17, 18, 22, 23, 24, 29, 31, 37, 41],
        ],
        ProductionOrderAllRequest::class => [
            'tables' => ['production_order_details', 'production_order_detail_quantities', 'technical_sheets', 'products'],
            'catalogs' => [],
        ],
    ];

    /**
     * Las rutas `all` por el nombre de su modelo (ProductAllRequest → Product).
     *
     * @return array<string, array<int, class-string>>
     */
    private function allRequests(): array
    {
        $root = app_path('Http/Requests');
        $requests = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (str_ends_with($file->getFilename(), 'AllRequest.php')) {
                $path = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
                $requests[substr($file->getFilename(), 0, -strlen('AllRequest.php'))][] = 'App\\Http\\Requests\\'.str_replace(['/', '.php'], ['\\', ''], $path);
            }
        }

        return $requests;
    }

    /**
     * Los modelos por lo que representan: los de un catálogo, por su item_id; los demás, por su tabla.
     *
     * @return array{items: array<int, string>, tables: array<string, string>}
     */
    private function models(): array
    {
        $models = ['items' => [], 'tables' => []];

        foreach (glob(app_path('Models/*.php')) as $path) {
            $name = basename($path, '.php');
            $class = 'App\\Models\\'.$name;

            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }

            if (defined($class.'::ITEM_ID')) {
                $models['items'][constant($class.'::ITEM_ID')] = $name;
            } else {
                $models['tables'][(new $class)->getTable()] = $name;
            }
        }

        return $models;
    }

    /**
     * @param  array<int, class-string>  $requests
     * @param  array<int, string>  $permissions
     * @return array<int, string>
     */
    private function missing(array $requests, array $permissions): array
    {
        return array_values(array_unique(array_diff(array_merge([], ...array_map(fn (string $request) => (new $request)->permissions(), $requests)), $permissions)));
    }

    public function test_every_catalog_opens_with_the_permissions_of_its_route(): void
    {
        $requests = $this->allRequests();
        $models = $this->models();
        $missing = [];

        foreach (config('assistant_tables.catalogs') as $item_id => $catalog) {
            $routes = $requests[$models['items'][$item_id] ?? ''] ?? [];

            foreach (self::NESTED as $request => $delivered) {
                if (in_array($item_id, $delivered['catalogs'], true)) {
                    $routes[] = $request;
                }
            }

            if ($lack = $this->missing($routes, $catalog['permissions'])) {
                $missing[] = $catalog['name'].': '.implode(', ', $lack);
            }
        }

        $this->assertSame([], $missing, 'Catálogos que en Kanri se ven con un permiso que Blessi no acepta (agrégalo en config/assistant_tables.php)');
    }

    public function test_every_table_opens_with_the_permissions_of_its_route(): void
    {
        $requests = $this->allRequests();
        $models = $this->models();
        $missing = [];

        foreach (config('assistant_tables.tables') as $table => $permissions) {
            $routes = $requests[$models['tables'][$table] ?? ''] ?? [];

            foreach (self::NESTED as $request => $delivered) {
                if (in_array($table, $delivered['tables'], true)) {
                    $routes[] = $request;
                }
            }

            if ($lack = $this->missing($routes, $permissions)) {
                $missing[] = $table.': '.implode(', ', $lack);
            }
        }

        $this->assertSame([], $missing, 'Tablas que en Kanri se ven con un permiso que Blessi no acepta (agrégalo en config/assistant_tables.php)');
    }

    public function test_management_alone_opens_what_its_screen_shows(): void
    {
        foreach (['production_orders', 'production_order_details', 'production_order_detail_quantities', 'technical_sheets', 'technical_sheet_details', 'products'] as $table) {
            $this->assertContains('management.production.find', config("assistant_tables.tables.{$table}"), $table);
        }

        foreach ([15 => 'Marcas', 24 => 'Procesos', 30 => 'Colección'] as $item_id => $name) {
            $this->assertNotEmpty(array_intersect(['management.production.find', 'management.production.save'], config("assistant_tables.catalogs.{$item_id}.permissions")), $name);
        }
    }
}
