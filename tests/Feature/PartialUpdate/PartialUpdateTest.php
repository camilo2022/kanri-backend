<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\MakesUsers;
use Tests\Support\PartialUpdateCatalog;
use Tests\TestCase;

/**
 * Edición parcial de cada catálogo: con un solo campo cambia solo ese y todo lo demás (campos, settings y relaciones)
 * queda igual; con el cuerpo completo funciona como antes; un campo vacío o ninguno da 422; el único no falla contra
 * el propio registro; y la auditoría solo muestra lo que cambió.
 */
class PartialUpdateTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public static function entities(): array
    {
        // El nombre de los tipos de archivo y de persona no se edita: se prueban en TypeWithChildrenCascadeTest
        $names = array_values(array_diff(PartialUpdateCatalog::names(), ['FileType', 'PersonType']));

        return array_combine($names, array_map(fn (string $name) => [$name], $names));
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function model(string $name): string
    {
        return 'App\\Models\\'.$name;
    }

    private function resolve(mixed $value): mixed
    {
        return $value instanceof \Closure ? $value() : $value;
    }

    private function create(string $name, array $attributes, array $parents = []): Model
    {
        $record = new ($this->model($name));

        foreach ($attributes as $key => $value) {
            $record->{$key} = $this->resolve($value);
        }

        $record->save();

        foreach ($parents as $relation => $parent) {
            $record->{$relation}()->sync(array_values(array_filter((array) $this->resolve($parent), fn ($id) => $id !== null)));
        }

        return $record;
    }

    private function userFor(string $name): User
    {
        $controller = 'App\\Http\\Controllers\\'.$name.'Controller@update';
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->getActionName() === $controller && in_array('PUT', $route->methods(), true));
        $request = (new ReflectionMethod($route->getControllerClass(), 'update'))->getParameters()[0]->getType()->getName();
        $permissions = (new ReflectionClass($request))->newInstanceWithoutConstructor()->permissions();

        return $this->makeUser($permissions);
    }

    private function uri(string $name, Model $record): string
    {
        $controller = 'App\\Http\\Controllers\\'.$name.'Controller@update';
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->getActionName() === $controller && in_array('PUT', $route->methods(), true));

        return '/'.preg_replace('/\{\w+\}/', (string) $record->getKey(), $route->uri());
    }

    private function snapshot(string $name, Model $record, array $definition): array
    {
        $attributes = $record->fresh()->getAttributes();
        unset($attributes['updated_at']);

        $relations = [];

        foreach (array_keys($definition['parents'] ?? []) as $relation) {
            $relations[$relation] = $record->{$relation}()->pluck('subitems.id')->sort()->values()->all();
        }

        return ['attributes' => $attributes, 'relations' => $relations];
    }

    private function body(array $definition, array $fields): array
    {
        $body = [];

        foreach ($fields as $field) {
            $body[$field] = $this->resolve($definition['changes'][$field] ?? $definition['request_parents'][$field]);
        }

        return $body;
    }

    private function fields(array $definition): array
    {
        return array_merge(array_keys($definition['changes']), array_keys($definition['request_parents'] ?? []));
    }

    private function prepare(string $name): array
    {
        $definition = PartialUpdateCatalog::get($name);

        if (isset($definition['before'])) {
            ($definition['before'])();
        }

        $record = $this->create($name, $definition['attributes'], $definition['parents'] ?? []);
        $this->create($name, $definition['other']);
        $this->actingAs($this->userFor($name), 'sanctum');

        return [$definition, $record];
    }

    #[DataProvider('entities')]
    public function test_editing_a_single_field_changes_only_that_field(string $name): void
    {
        [$definition, $record] = $this->prepare($name);

        foreach ($this->fields($definition) as $field) {
            $before = $this->snapshot($name, $record, $definition);

            $response = $this->putJson($this->uri($name, $record), $this->body($definition, [$field]));
            $response->assertOk();

            $after = $this->snapshot($name, $record, $definition);
            $changed = array_keys(array_diff_assoc($after['attributes'], $before['attributes']));

            if (isset($definition['request_parents'][$field])) {
                $this->assertSame([], $changed, "Cambió {$field} por error en {$name}");
                $this->assertNotSame($before['relations'], $after['relations'], "{$name}: la relación de {$field} no cambió");
                $record->{array_key_first($definition['parents'])}()->sync($before['relations'][array_key_first($definition['parents'])]);

                continue;
            }

            $expected = isset($definition['lists'][$field]) ? [] : [$field];
            $this->assertSame($expected, $changed, "{$name}: al enviar solo {$field} cambiaron otros atributos");

            foreach ($before['relations'] as $relation => $ids) {
                if (($definition['lists'][$field] ?? null) !== $relation) {
                    $this->assertSame($ids, $after['relations'][$relation], "{$name}: al enviar solo {$field} cambió la relación {$relation}");
                }
            }

            DB::table($record->getTable())->where('id', $record->getKey())->update($before['attributes']);
            foreach ($before['relations'] as $relation => $ids) {
                $record->{$relation}()->sync($ids);
            }
        }
    }

    #[DataProvider('entities')]
    public function test_the_full_body_the_frontend_used_to_send_still_works(string $name): void
    {
        [$definition, $record] = $this->prepare($name);

        $this->putJson($this->uri($name, $record), $this->body($definition, $this->fields($definition)))->assertOk();

        foreach ($definition['changes'] as $field => $value) {
            if (isset($definition['lists'][$field])) {
                $this->assertSame(array_values($this->resolve($value)), $record->{$definition['lists'][$field]}()->pluck('subitems.id')->sort()->values()->all());

                continue;
            }

            $stored = $record->fresh()->{$field};
            $this->assertEquals($this->resolve($value), is_object($stored) ? json_decode(json_encode($stored), true) : $stored, "{$name}: {$field}");
        }
    }

    #[DataProvider('entities')]
    public function test_sending_a_required_field_empty_is_rejected_and_nothing_changes(string $name): void
    {
        [$definition, $record] = $this->prepare($name);
        $before = $this->snapshot($name, $record, $definition);

        foreach (array_diff(array_keys($definition['changes']), $definition['lenient'] ?? []) as $field) {
            $empty = isset($definition['lists'][$field]) ? [] : (is_array($definition['changes'][$field]) ? [] : '');

            $this->putJson($this->uri($name, $record), [$field => $empty])
                ->assertStatus(422)
                ->assertJsonValidationErrors([$field]);

            $this->assertSame($before, $this->snapshot($name, $record, $definition), "{$name}: {$field} vacío cambió algo");
        }
    }

    #[DataProvider('entities')]
    public function test_sending_no_field_returns_the_notice_under_fields(string $name): void
    {
        [$definition, $record] = $this->prepare($name);

        $this->putJson($this->uri($name, $record), [])
            ->assertStatus(422)
            ->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
    }

    #[DataProvider('entities')]
    public function test_unique_name_ignores_the_record_itself_but_not_other_records(string $name): void
    {
        [$definition, $record] = $this->prepare($name);
        $other = $definition['other']['name'];
        $own = $definition['attributes']['name'];

        $field = array_values(array_diff(array_keys($definition['changes']), ['name']))[0];

        $this->putJson($this->uri($name, $record), array_merge(['name' => $own], $this->body($definition, [$field])))->assertOk();
        $this->putJson($this->uri($name, $record), ['name' => $other])->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    #[DataProvider('entities')]
    public function test_the_audit_only_records_the_field_that_changed(string $name): void
    {
        [$definition, $record] = $this->prepare($name);

        foreach (array_keys($definition['changes']) as $field) {
            if (isset($definition['lists'][$field])) {
                continue;
            }

            $this->putJson($this->uri($name, $record), $this->body($definition, [$field]))->assertOk();

            $audit = $record->audits()->where('event', 'updated')->latest('id')->first();
            $this->assertNotNull($audit, "{$name}: sin auditoría al editar {$field}");
            $this->assertSame([$field], array_keys($audit->new_values), "{$name}: la auditoría de {$field}");

            $this->putJson($this->uri($name, $record), [$field => $definition['attributes'][$field]])->assertOk();
            $record->audits()->delete();
        }
    }

    #[DataProvider('entities')]
    public function test_values_equal_to_the_stored_ones_are_reported_as_no_change(string $name): void
    {
        [$definition, $record] = $this->prepare($name);
        $fresh = $record->fresh();
        $same = [];

        foreach ($this->fields($definition) as $field) {
            if (isset($definition['lists'][$field])) {
                $same[$field] = $record->{$definition['lists'][$field]}()->pluck('subitems.id')->all();
            } elseif (isset($definition['request_parents'][$field])) {
                $same[$field] = $record->{array_key_first($definition['parents'])}()->pluck('subitems.id')->first();
            } else {
                $stored = $fresh->{$field};
                $same[$field] = is_object($stored) ? json_decode(json_encode($stored), true) : $stored;
            }
        }

        $this->putJson($this->uri($name, $record), $same)
            ->assertStatus(422)
            ->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $spaced = array_map(fn ($value) => is_string($value) ? " {$value} " : $value, $same);

        $this->putJson($this->uri($name, $record), $spaced)
            ->assertStatus(422)
            ->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->assertSame($fresh->getRawOriginal('name'), $record->fresh()->getRawOriginal('name'));
    }

    #[DataProvider('entities')]
    public function test_one_changed_field_among_unchanged_ones_is_saved(string $name): void
    {
        [$definition, $record] = $this->prepare($name);
        $field = array_values(array_diff($this->fields($definition), array_keys($definition['request_parents'] ?? []), array_keys($definition['lists'] ?? [])))[0];
        $other = array_values(array_diff(array_keys($definition['changes']), [$field, ...array_keys($definition['lists'] ?? [])]))[0] ?? null;

        $body = $this->body($definition, [$field]);

        if ($other) {
            $stored = $record->fresh()->{$other};
            $body[$other] = is_object($stored) ? json_decode(json_encode($stored), true) : $stored;
        }

        $this->putJson($this->uri($name, $record), $body)->assertOk();
    }
}
