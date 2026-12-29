<?php

namespace Tests\Feature;

use App\Models\Color;
use App\Models\Supply;
use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionProperty;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El listado de insumos se filtra por los campos de lista (selectdinamic) del formulario de su tipo (`filters[campo][]`).
 */
class SupplyAllColumnFiltersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private int $type_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser(['supply_types.supplies.all']), 'sanctum');

        $this->type_id = $this->make('SupplyType', ['name' => 'ZTEST TIPO FILTRO', 'description' => 'ZTEST', 'settings' => ['form' => [
            ['id' => 1, 'type' => 'selectdinamic', 'field' => 'color_id', 'label' => 'COLOR', 'model' => Color::class, 'path' => 'name', 'cardinality' => 'multiple', 'rules' => ['nullable']],
            ['id' => 2, 'type' => 'selectdinamic', 'field' => 'trademark_id', 'label' => 'MARCA', 'model' => Trademark::class, 'path' => 'name', 'cardinality' => 'single', 'rules' => ['nullable']],
            ['id' => 3, 'type' => 'text', 'field' => 'tone', 'label' => 'TONO', 'rules' => ['nullable']],
        ]]])->id;

        // Los campos de los formularios se consultan una vez por petición: se olvidan para que cuente el tipo de la prueba
        (new ReflectionProperty(Supply::class, 'form_fields'))->setValue(null, null);
    }

    private function supply(string $name, int $color_id, int $trademark_id): Supply
    {
        $supply = $this->make('Supply', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['values' => []]]);
        $supply->supply_type()->sync([$this->type_id]);
        $supply->related(Color::class)->sync([$color_id]);
        $supply->related(Trademark::class)->sync([$trademark_id]);

        return $supply;
    }

    private function listed(array $filters): array
    {
        $ids = $this->getJson('/api/typification/supply_types/supplies/all/'.$this->type_id.'?'.http_build_query(['with_trashed' => 'false', 'filters' => $filters]))
            ->assertStatus(200)
            ->json('data.supplies.*.id');

        sort($ids);

        return $ids;
    }

    public function test_supplies_are_filtered_by_the_list_fields_of_their_form(): void
    {
        $blue = $this->catalog('Color', 'ZTEST COLOR AZUL');
        $red = $this->catalog('Color', 'ZTEST COLOR ROJO');
        $first_trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA INSUMO 1', 'description' => 'ZTEST', 'settings' => ['code' => 'Z1']])->id;
        $second_trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA INSUMO 2', 'description' => 'ZTEST', 'settings' => ['code' => 'Z2']])->id;

        $first = $this->supply('ZTEST INSUMO 1', $blue, $first_trademark);
        $second = $this->supply('ZTEST INSUMO 2', $red, $first_trademark);
        $third = $this->supply('ZTEST INSUMO 3', $red, $second_trademark);

        $this->assertSame([$first->id], $this->listed(['color_id' => [$blue]]));
        $this->assertSame([$second->id, $third->id], $this->listed(['color_id' => [$red]]));
        $this->assertSame([$first->id, $second->id, $third->id], $this->listed(['color_id' => [$blue, $red]]));
        $this->assertSame([$second->id], $this->listed(['color_id' => [$red], 'trademark_id' => [$first_trademark]]));
        $this->assertSame([], $this->listed(['color_id' => [$blue], 'trademark_id' => [$second_trademark]]));
        // El id de una marca no vale como color, aunque los dos vivan en la misma tabla
        $this->assertSame([], $this->listed(['color_id' => [$first_trademark]]));
    }

    public function test_a_field_that_is_not_a_list_or_a_wrong_value_is_rejected(): void
    {
        $url = '/api/typification/supply_types/supplies/all/'.$this->type_id.'?with_trashed=false';

        $this->getJson($url.'&filters[tone][]=1')->assertStatus(422)->assertJsonValidationErrors(['filters']);
        $this->getJson($url.'&filters[color_id][]=abc')->assertStatus(422)->assertJsonValidationErrors(['filters.color_id.0']);
    }
}
