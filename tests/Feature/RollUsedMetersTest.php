<?php

namespace Tests\Feature;

use App\Http\Resources\Productivity\ProductivityDetail\ProductivityDetailResource;
use App\Models\ProductionOrderDetail;
use App\Models\Supply;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Tela realmente utilizada de un rollo: lo comprometido de un rollo cuenta lo real (`settings.used`) donde el primer
 * proceso ya lo registró y lo asignado (`settings.quantity`) donde no; lo que una orden no gastó queda libre para otra.
 */
class RollUsedMetersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Supply $roll;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->makeLot();
        $this->roll = Supply::create(['name' => 'ROLLO DE PRUEBA', 'description' => 'ROLLO DE PRUEBA', 'settings' => ['values' => ['meters' => 100]]]);
    }

    private function assign(int $production_order_id, array $settings): ProductionOrderDetail
    {
        return ProductionOrderDetail::create([
            'production_order_id' => $production_order_id,
            'model_type' => Supply::class,
            'model_id' => $this->roll->id,
            'settings' => $settings,
        ]);
    }

    public function test_without_real_meters_the_assigned_ones_are_committed(): void
    {
        $this->assign($this->order->id, ['quantity' => 100]);

        $this->assertSame(100.0, $this->roll->committedMeters());
        $this->assertSame(0.0, $this->roll->committedMeters($this->order->id));
    }

    public function test_real_meters_release_what_was_not_used(): void
    {
        $this->assign($this->order->id, ['quantity' => 100, 'used' => 40]);

        $this->assertSame(40.0, $this->roll->committedMeters());
    }

    public function test_real_meters_of_one_order_and_assigned_of_another_add_up(): void
    {
        $other = $this->order->replicate()->fill(['cut' => 'ZZ', 'consecutive' => 'ZTROLLO2']);
        $other->save();
        $this->assign($this->order->id, ['quantity' => 100, 'used' => 40]);
        $this->assign($other->id, ['quantity' => 35.5]);

        $this->assertSame(75.5, $this->roll->committedMeters());
        $this->assertSame(35.5, $this->roll->committedMeters($this->order->id));
        $this->assertSame(40.0, $this->roll->committedMeters($other->id));
    }

    public function test_the_order_keeps_its_roll_among_its_rolls_with_the_real_meters(): void
    {
        $production_order_detail = $this->assign($this->order->id, ['quantity' => 100, 'used' => 0]);

        $this->assertTrue($this->order->rolls()->whereKey($production_order_detail->id)->exists());
        $this->assertSame(0.0, $this->roll->committedMeters());
    }

    public function test_the_station_that_registers_the_curve_receives_the_rolls_of_the_order(): void
    {
        $production_order_detail = $this->assign($this->order->id, ['quantity' => 100]);
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        $payload = (new ProductivityDetailResource($this->makeWork()))->toArray(request())['productivity_detail'];

        $this->assertTrue($payload['creates_ingress']);
        $this->assertSame([$production_order_detail->id], $payload['rolls']->pluck('id')->all());
        $this->assertSame($this->roll->id, $payload['rolls'][0]->model->id);
        $this->assertTrue($payload['rolls'][0]->model->relationLoaded('production_order_details'));
    }
}
