<?php

namespace Tests\Feature;

use App\Models\Movement;
use App\Models\Product;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesTransfers;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La búsqueda de movimientos encuentra la referencia con su corte aunque la referencia ya traiga guion (MV2444-SH-A).
 */
class MovementSearchTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesTransfers, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->makeTransfer();

        Product::query()->findOrFail($this->curve->model_id)->update(['code' => 'ZT7771-SH']);
    }

    private function found(string $search): int
    {
        return Movement::query()
            ->where('production_order_detail_id', $this->curve->id)
            ->search($search)
            ->count();
    }

    public function test_a_reference_with_suffix_and_cut_is_found(): void
    {
        $this->assertSame(2, $this->found('ZT7771-SH-A'));
    }

    public function test_a_reference_with_suffix_is_found_without_the_cut(): void
    {
        $this->assertSame(2, $this->found('ZT7771-SH'));
    }

    public function test_the_reference_without_suffix_is_still_found(): void
    {
        $this->assertSame(2, $this->found('ZT7771'));
    }

    public function test_a_different_cut_does_not_match(): void
    {
        $this->assertSame(0, $this->found('ZT7771-SH-B'));
    }

    public function test_the_combined_reference_and_cut_search_keeps_working(): void
    {
        Product::query()->findOrFail($this->curve->model_id)->update(['code' => 'ZT7772']);

        $this->assertSame(2, $this->found('ZT7772-A'));
        $this->assertSame(0, $this->found('ZT7772-B'));
    }
}
