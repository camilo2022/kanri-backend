<?php

namespace Tests\Feature;

use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Supply;
use App\Services\RollRedistributionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Saldo de un rollo: cada orden le cuenta lo utilizado si ya lo registró y, si no, lo asignado; un lote cancelado o eliminado
 * solo cuenta lo que utilizó. Lo que sobra se puede pasar a otras órdenes de la misma tela.
 */
class RollBalanceTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Supply $fabric;

    private Supply $roll;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $type = $this->make('SupplyType', ['name' => 'ZTEST TELA TIPO', 'description' => 'ZTEST', 'settings' => ['has_supplies' => true, 'paragraph' => 'fabric', 'form' => []]]);
        $this->fabric = $this->supply('ZTEST TELA', []);
        $this->fabric->supply_type()->sync([$type->id]);

        $this->roll = $this->supply('ZTEST ROLLO', ['meters' => 100]);
        $this->roll->related(Supply::class)->sync([$this->fabric->id]);
    }

    private function supply(string $name, array $values): Supply
    {
        return $this->make('Supply', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['values' => $values]]);
    }

    private function order(string $status, ?Supply $fabric = null): ProductionOrder
    {
        Schema::disableForeignKeyConstraints();
        $order = new ProductionOrder;
        $order->forceFill(['consecutive' => 'ZT'.random_int(100000, 999999), 'cut' => 'A', 'technical_sheet_id' => random_int(900000, 999999), 'uuid' => (string) Str::uuid(), 'status' => $status])->save();
        Schema::enableForeignKeyConstraints();

        $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => ($fabric ?? $this->fabric)->id]);

        return $order;
    }

    private function assign(ProductionOrder $order, float $quantity, ?float $used = null): ProductionOrderDetail
    {
        return $this->make('ProductionOrderDetail', ['production_order_id' => $order->id, 'model_type' => Supply::class, 'model_id' => $this->roll->id, 'settings' => array_filter(['quantity' => $quantity, 'used' => $used], fn ($value) => $value !== null)]);
    }

    public function test_what_an_order_did_not_use_is_free_and_cancelled_orders_only_count_what_they_used(): void
    {
        $first = $this->assign($this->order(ProductionOrder::APPROVED), 60);
        $this->assertSame(60.0, $this->roll->committedMeters());

        $first->settings = ['quantity' => 60, 'used' => 25];
        $first->save();
        $this->assertSame(25.0, $this->roll->committedMeters());

        $cancelled = $this->order(ProductionOrder::CANCELLED);
        $this->assign($cancelled, 40);
        $this->assertSame(25.0, $this->roll->committedMeters(), 'cancelado sin uso no cuenta');

        $this->assign($this->order(ProductionOrder::CANCELLED), 30, 10);
        $this->assertSame(35.0, $this->roll->committedMeters(), 'cancelado cuenta lo que utilizó');

        $deleted = $this->order(ProductionOrder::PENDING);
        $this->assign($deleted, 20);
        $this->assertSame(55.0, $this->roll->committedMeters());
        $deleted->delete();
        $this->assertSame(35.0, $this->roll->committedMeters(), 'eliminado sin uso no cuenta');
    }

    public function test_the_leftover_goes_to_other_orders_of_the_same_fabric(): void
    {
        $service = app(RollRedistributionService::class);
        $source = $this->order(ProductionOrder::APPROVED);
        $roll = $this->assign($source, 100);
        $target = $this->order(ProductionOrder::PENDING);
        $second_target = $this->order(ProductionOrder::APPROVED);
        $cancelled = $this->order(ProductionOrder::CANCELLED);
        $other_fabric = $this->order(ProductionOrder::PENDING, $this->supply('ZTEST OTRA TELA', []));

        $ids = $service->targets($roll)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$target->id, $second_target->id], $ids);

        $this->assertSame([], $service->errors($roll, 50, [['production_order_id' => $target->id, 'quantity' => 50]]));
        $this->assertArrayHasKey('redistribute', $service->errors($roll, 50, [['production_order_id' => $target->id, 'quantity' => 51]]));
        $this->assertArrayHasKey('redistribute.0.production_order_id', $service->errors($roll, 50, [['production_order_id' => $cancelled->id, 'quantity' => 10]]));
        $this->assertArrayHasKey('redistribute.0.production_order_id', $service->errors($roll, 50, [['production_order_id' => $other_fabric->id, 'quantity' => 10]]));

        $roll->settings = ['quantity' => 100, 'used' => 50];
        $roll->save();
        $service->apply($roll, [['production_order_id' => $target->id, 'quantity' => 30], ['production_order_id' => $second_target->id, 'quantity' => 20]]);

        $received = $target->rolls()->first();
        $this->assertSame(30.0, (float) $received->settings->quantity);
        $this->assertSame($source->id, $received->settings->from[0]->production_order_id);
        $this->assertSame(50.0, (float) $roll->fresh()->settings->quantity);
        $this->assertSame(50.0, (float) $roll->fresh()->settings->used);
        $this->assertSame(100.0, $this->roll->committedMeters(), '50 utilizados + 30 + 20 asignados');
    }
}
