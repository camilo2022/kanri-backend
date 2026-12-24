<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Size;
use App\Models\Trademark;
use App\Services\BuilderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Constructor de curvas (vive en caché): edición enviando solo las llaves que cambian.
 */
class BuilderTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private array $trademarks = [];

    private array $sizes = [];

    private array $categories = [];

    private array $subcategories = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('array', config('cache.default'), 'Las pruebas del constructor deben usar la caché en memoria');
        Cache::flush();

        foreach (['T1', 'T2', 'T3'] as $key) {
            $this->trademarks[$key] = $this->make('Trademark', ['name' => 'ZTEST MARCA '.$key, 'description' => 'ZTEST', 'settings' => ['code' => $key]]);
        }

        foreach (['S1', 'S2', 'S3'] as $key) {
            $this->sizes[$key] = $this->make('Size', ['name' => 'ZTEST TALLA '.$key, 'description' => 'ZTEST', 'settings' => ['code' => $key, 'finished_product' => false]]);
        }

        // Las tallas S1 y S2 son de las marcas T1 y T2; S3 solo de T3
        foreach (['S1', 'S2'] as $size) {
            $this->sizes[$size]->trademark()->sync([$this->trademarks['T1']->id, $this->trademarks['T2']->id]);
        }

        $this->sizes['S3']->trademark()->sync([$this->trademarks['T3']->id]);

        foreach (['C1', 'C2'] as $key) {
            $this->categories[$key] = $this->make('Category', ['name' => 'ZTEST CATEGORIA '.$key, 'description' => 'ZTEST']);
        }

        foreach (['C1' => 'SC1', 'C2' => 'SC2'] as $category => $key) {
            $this->subcategories[$key] = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA '.$key, 'description' => 'ZTEST']);
            $this->subcategories[$key]->category()->sync([$this->categories[$category]->id]);
        }
    }

    private function builder(string $uuid, array $trademarks, array $categories = [], array $subcategories = [], ?array $percentages = null): string
    {
        $builder = [
            'id' => $uuid,
            'trademark_ids' => array_map(fn ($key) => $this->trademarks[$key]->id, $trademarks),
            'category_ids' => array_map(fn ($key) => $this->categories[$key]->id, $categories),
            'subcategory_ids' => array_map(fn ($key) => $this->subcategories[$key]->id, $subcategories),
            'percentages' => $percentages ?? [$this->sizes['S1']->id => 60, $this->sizes['S2']->id => 40],
        ];

        Cache::forever("curve_builder:{$uuid}", $builder);
        Cache::forever('curve_builder:ids', array_values(array_unique([...Cache::get('curve_builder:ids', []), $uuid])));

        foreach (app(BuilderService::class)->indexKeys($builder) as $key) {
            Cache::forever($key, $uuid);
        }

        return $uuid;
    }

    private function edit(string $uuid, array $data)
    {
        return $this->putJson("/api/cache/builders/update/{$uuid}", $data);
    }

    private function stored(string $uuid): array
    {
        return Cache::get("curve_builder:{$uuid}");
    }

    private function ids(array $items, array $keys): array
    {
        return array_map(fn ($key) => $items[$key]->id, $keys);
    }

    private function actAs(): void
    {
        $this->actingAs($this->makeUser(['cache.builders.update']), 'sanctum');
    }

    public function test_each_key_changes_alone_and_the_rest_stays_as_stored(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1'], ['C1']);
        $this->actAs();

        $before = $this->stored($uuid);
        $this->edit($uuid, ['category_id' => $this->ids($this->categories, ['C2'])])->assertOk();
        $after = $this->stored($uuid);
        $this->assertSame($this->ids($this->categories, ['C2']), $after['category_ids']);
        $this->assertSame([$before['trademark_ids'], $before['subcategory_ids'], $before['percentages']], [$after['trademark_ids'], $after['subcategory_ids'], $after['percentages']]);

        $before = $after;
        $this->edit($uuid, ['subcategory_id' => $this->ids($this->subcategories, ['SC2'])])->assertOk();
        $after = $this->stored($uuid);
        $this->assertSame($this->ids($this->subcategories, ['SC2']), $after['subcategory_ids']);
        $this->assertSame([$before['trademark_ids'], $before['category_ids'], $before['percentages']], [$after['trademark_ids'], $after['category_ids'], $after['percentages']]);

        $before = $after;
        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T1', 'T2'])])->assertOk();
        $after = $this->stored($uuid);
        $this->assertSame($this->ids($this->trademarks, ['T1', 'T2']), $after['trademark_ids']);
        $this->assertSame([$before['category_ids'], $before['subcategory_ids'], $before['percentages']], [$after['category_ids'], $after['subcategory_ids'], $after['percentages']]);

        $before = $after;
        $percentages = [$this->sizes['S1']->id => 50, $this->sizes['S2']->id => 50];
        $this->edit($uuid, ['percentages' => $percentages])->assertOk();
        $after = $this->stored($uuid);
        $this->assertEquals($percentages, $after['percentages']);
        $this->assertSame([$before['trademark_ids'], $before['category_ids'], $before['subcategory_ids']], [$after['trademark_ids'], $after['category_ids'], $after['subcategory_ids']]);
    }

    public function test_the_index_keys_follow_the_edit(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1']);
        $this->actAs();
        $old_key = 'curve_builder:index:'.$this->trademarks['T1']->id;
        $new_key = 'curve_builder:index:'.$this->trademarks['T2']->id;

        $this->assertSame($uuid, Cache::get($old_key));

        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T2'])])->assertOk();

        $this->assertNull(Cache::get($old_key));
        $this->assertSame($uuid, Cache::get($new_key));
    }

    public function test_an_empty_list_sent_empties_it_and_a_list_not_sent_stays_intact(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1'], ['C1'], ['SC1']);
        $this->actAs();

        $this->edit($uuid, ['percentages' => [$this->sizes['S1']->id => 70, $this->sizes['S2']->id => 30]])->assertOk();
        $this->assertSame($this->ids($this->categories, ['C1']), $this->stored($uuid)['category_ids']);
        $this->assertSame($this->ids($this->subcategories, ['SC1']), $this->stored($uuid)['subcategory_ids']);

        $this->edit($uuid, ['category_id' => []])->assertStatus(422)->assertJsonValidationErrors(['subcategory_ids']);
        $this->assertSame($this->ids($this->categories, ['C1']), $this->stored($uuid)['category_ids']);

        $this->edit($uuid, ['subcategory_id' => []])->assertOk();
        $this->assertSame([], $this->stored($uuid)['subcategory_ids']);
        $this->assertSame($this->ids($this->categories, ['C1']), $this->stored($uuid)['category_ids']);

        $this->edit($uuid, ['category_id' => [], 'subcategory_id' => []])->assertOk();
        $this->assertSame([], $this->stored($uuid)['category_ids']);
        $this->assertSame($this->ids($this->trademarks, ['T1']), $this->stored($uuid)['trademark_ids']);
    }

    public function test_trademarks_and_percentages_cannot_be_emptied(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1']);
        $this->actAs();

        $this->edit($uuid, ['trademark_id' => []])->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->edit($uuid, ['percentages' => []])->assertStatus(422)->assertJsonValidationErrors(['percentages']);
        $this->assertSame($this->ids($this->trademarks, ['T1']), $this->stored($uuid)['trademark_ids']);
    }

    public function test_the_percentages_must_add_up_to_one_hundred_and_belong_to_the_trademarks(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1']);
        $this->actAs();

        $this->edit($uuid, ['percentages' => [$this->sizes['S1']->id => 50, $this->sizes['S2']->id => 40]])->assertStatus(422)->assertJsonValidationErrors(['percentages']);
        $this->edit($uuid, ['percentages' => [$this->sizes['S3']->id => 100]])->assertStatus(422)->assertJsonValidationErrors(['percentages']);

        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T3'])])->assertStatus(422)->assertJsonValidationErrors(['percentages']);
        $this->assertSame($this->ids($this->trademarks, ['T1']), $this->stored($uuid)['trademark_ids']);

        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T3']), 'percentages' => [$this->sizes['S3']->id => 100]])->assertOk();
        $this->assertSame($this->ids($this->trademarks, ['T3']), $this->stored($uuid)['trademark_ids']);
    }

    public function test_creating_with_bad_data_answers_validation_errors(): void
    {
        $this->actingAs($this->makeUser(['cache.builders.store', 'cache.builders.update']), 'sanctum');

        $store = fn (array $data) => $this->postJson('/api/cache/builders/store', $data + [
            'trademark_id' => $this->ids($this->trademarks, ['T1']),
            'category_id' => $this->ids($this->categories, ['C1']),
            'percentages' => [$this->sizes['S1']->id => 60, $this->sizes['S2']->id => 40],
        ]);

        $store(['subcategory_id' => [999999999]])->assertStatus(422)->assertJsonValidationErrors(['subcategory_id.0']);
        $store(['percentages' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['percentages']);
        $store(['trademark_id' => [[$this->trademarks['T1']->id]]])->assertStatus(422)->assertJsonValidationErrors(['trademark_id.0']);

        // Una subcategoría sin categoría asociada no es de las categorías elegidas
        $orphan = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA SIN CATEGORIA', 'description' => 'ZTEST']);
        $store(['subcategory_id' => [$orphan->id]])->assertStatus(422)->assertJsonValidationErrors(['subcategory_ids']);

        $uuid = $this->builder('ztest-uno', ['T1'], ['C1']);
        $this->edit($uuid, ['trademark_id' => [[$this->trademarks['T1']->id]]])->assertStatus(422)->assertJsonValidationErrors(['trademark_id.0']);

        $store(['subcategory_id' => $this->ids($this->subcategories, ['SC1'])])->assertSuccessful();
    }

    public function test_the_subcategories_need_their_categories(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1'], ['C1']);
        $this->actAs();

        $this->edit($uuid, ['subcategory_id' => $this->ids($this->subcategories, ['SC2'])])->assertStatus(422)->assertJsonValidationErrors(['subcategory_ids']);
        $this->edit($uuid, ['category_id' => [], 'subcategory_id' => $this->ids($this->subcategories, ['SC1'])])->assertStatus(422)->assertJsonValidationErrors(['subcategory_ids']);
    }

    public function test_a_combination_used_by_another_builder_is_rejected_but_the_own_one_is_not(): void
    {
        $this->builder('ztest-otro', ['T2']);
        $uuid = $this->builder('ztest-uno', ['T1']);
        $this->actAs();

        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T2'])])->assertStatus(422)->assertJsonValidationErrors(['trademark_ids']);
        $this->edit($uuid, ['trademark_id' => $this->ids($this->trademarks, ['T1']), 'category_id' => $this->ids($this->categories, ['C1'])])->assertOk();
    }

    public function test_no_keys_unchanged_values_and_a_missing_builder_are_reported(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1', 'T2'], ['C1']);
        $this->actAs();

        $this->edit($uuid, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($uuid, [
            'trademark_id' => array_reverse($this->ids($this->trademarks, ['T1', 'T2'])),
            'category_id' => $this->ids($this->categories, ['C1']),
            'percentages' => [$this->sizes['S2']->id => 40.0, $this->sizes['S1']->id => 60],
        ])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit('ztest-no-existe', ['category_id' => []])->assertStatus(422)->assertJsonValidationErrors(['builder']);
    }

    public function test_the_full_body_the_screen_used_to_send_still_works(): void
    {
        $uuid = $this->builder('ztest-uno', ['T1'], ['C1'], ['SC1']);
        $this->actAs();

        $this->edit($uuid, [
            'trademark_id' => $this->ids($this->trademarks, ['T1', 'T2']),
            'category_id' => $this->ids($this->categories, ['C2']),
            'subcategory_id' => $this->ids($this->subcategories, ['SC2']),
            'percentages' => [$this->sizes['S1']->id => 25, $this->sizes['S2']->id => 75],
        ])->assertOk();

        $stored = $this->stored($uuid);
        $this->assertSame($this->ids($this->trademarks, ['T1', 'T2']), $stored['trademark_ids']);
        $this->assertSame($this->ids($this->categories, ['C2']), $stored['category_ids']);
        $this->assertSame($this->ids($this->subcategories, ['SC2']), $stored['subcategory_ids']);
        $this->assertSame(Trademark::class, $this->trademarks['T1']::class);
        $this->assertInstanceOf(Size::class, $this->sizes['S1']);
    }
}
