<?php

namespace Tests\Feature;

use App\Models\Movement;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El listado de movimientos se filtra por los valores de sus columnas (`filters[clave][]`). Marca y categoría salen del
 * producto del detalle de la orden (relación polimórfica); colección, tipo de prenda y color, de la ficha de la orden.
 */
class MovementAllColumnFiltersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeLot();

        $user = $this->makeUser(['movements.all']);
        $user->processes()->sync([$this->process->id]);

        $this->actingAs($user, 'sanctum');
    }

    private function listed(array $filters): array
    {
        return $this->getJson('/api/movements/all?'.http_build_query(['per_page' => 50, 'filters' => $filters]))
            ->assertStatus(200)
            ->json('data.movements.*.id');
    }

    public function test_each_filter_finds_the_movement_by_its_own_value_and_hides_it_with_another(): void
    {
        $detail = $this->movement->production_order_detail;
        $product = $detail->model;
        $sheet = $detail->production_order->technical_sheet;
        $category = $this->make('Category', ['name' => 'ZTEST CATEGORIA MOVIMIENTO', 'description' => 'ZTEST']);
        $product->subcategory->category()->sync([$category->id]);

        $values = [
            'process' => $this->process->id,
            'trademark' => $product->trademark_id,
            'category' => $category->id,
            'collection' => $sheet->collection_id,
            'garment_type' => $sheet->garment_type_id,
            'destination' => 'NACIONAL',
            'status' => $this->movement->fresh()->status,
        ];

        $this->assertSame(array_values(array_diff(array_keys(Movement::filterable_columns()), ['color'])), array_keys($values));

        foreach ($values as $key => $value) {
            $this->assertSame([$this->movement->id], $this->listed([$key => [$value]]), $key);
        }

        $this->assertSame([$this->movement->id], $this->listed(array_map(fn ($value) => [$value], $values)));
        $this->assertSame([], $this->listed(['trademark' => [$product->trademark_id], 'destination' => ['STARA']]));
        $this->assertSame([], $this->listed(['collection' => [0]]));
        $this->assertSame([], $this->listed(['color' => [0]]));
    }

    public function test_an_unknown_filter_or_a_wrong_value_is_rejected(): void
    {
        $this->getJson('/api/movements/all?filters[reference][]=1')->assertStatus(422)->assertJsonValidationErrors(['filters']);
        $this->getJson('/api/movements/all?filters[trademark][]=abc')->assertStatus(422)->assertJsonValidationErrors(['filters.trademark.0']);
        $this->getJson('/api/movements/all?filters[destination][]=OTRO')->assertStatus(422)->assertJsonValidationErrors(['filters.destination.0']);
        $this->getJson('/api/movements/all?filters[status][]=Otro')->assertStatus(422)->assertJsonValidationErrors(['filters.status.0']);
    }
}
