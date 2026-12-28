<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Country;
use App\Models\DispatchOrder;
use App\Models\DispatchOrderDetail;
use App\Models\Headquarter;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\User;
use App\Models\Visit;
use App\Models\Warehouse;
use App\Services\SiesaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Del pedido que sale de una visita a la orden de despacho despachada: vendedor, cartera, filtro, alistamiento, empaque y facturas.
 */
class OrderFlowTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private User $user;

    private Headquarter $headquarter;

    private Warehouse $warehouse;

    private Product $product;

    private Branch $branch;

    /** @var array<int, int> */
    private array $sizes = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $country = $this->country();
        $this->user = $this->makeUser([
            'visits.all.seller', 'visits.store.seller', 'visits.start', 'visits.finish', 'orders.seller', 'orders.store', 'orders.seller_approve.seller', 'orders.all',
            'orders.managed_approve', 'orders.managed_suspend', 'orders.managed_reject', 'orders.managed_cancel', 'orders.seller_pending.seller', 'orders.details.cancel.seller', 'orders.details.reject', 'orders.details.approve', 'orders.managed_authorize', 'orders.dispatch', 'orders.seller_cancel.seller', 'filter.references', 'filter.inventory', 'filter.orders', 'filter.store',
            'dispatch_orders.all', 'dispatch_orders.find', 'dispatch_orders.picking', 'dispatch_orders.update', 'dispatch_orders.dispatch', 'dispatch_orders.details.pending',
            'picking_orders.store', 'picking_orders.update', 'picking_orders.approve', 'picking_orders.review', 'picking_orders.lead', 'packing_orders.store', 'packing_orders.approve',
            'packing_orders.packages.store', 'packing_orders.packages.close', 'packing_orders.packages.details.save',
        ]);
        $this->user->employee_id = $this->employee()->id;
        $this->user->save();

        $enterprise = $this->make('Enterprise', ['document_type_id' => $this->documentType('ZTEST NIT'), 'document' => '900111222', 'name' => 'ZTEST EMPRESA', 'country_id' => $country->id, 'legal_representative_id' => $this->person()->id, 'address' => 'CALLE 1', 'neighborhood' => 'CENTRO']);
        $this->headquarter = $this->make('Headquarter', ['enterprise_id' => $enterprise->id, 'code' => 'ZT', 'name' => 'ZTEST SEDE', 'location_type' => Country::class, 'location_id' => $country->id, 'address' => 'CALLE 1', 'neighborhood' => 'CENTRO', 'settings' => ['syncs' => [['system' => 'siesa', 'code' => '001']]]]);
        $this->warehouse = $this->make('Warehouse', ['name' => 'ZTEST BODEGA', 'description' => 'ZTEST BODEGA', 'settings' => ['code' => 'ZTB']]);
        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA', 'description' => 'ZTEST MARCA']);
        $this->product = $this->make('Product', ['code' => 'ZTEST001', 'trademark_id' => $trademark->id, 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA')]);
        $color = $this->catalog('Color', 'ZTEST COLOR');

        foreach (['ZT06', 'ZT08', 'ZT10', 'ZT12'] as $name) {
            $this->sizes[] = $id = $this->catalog('Size', $name);
            $trademark->sizes()->attach($id);
            $this->make('Inventory', ['warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'size_id' => $id, 'color_id' => $color, 'quantity' => 20]);
        }

        $this->headquarter->warehouses()->attach($this->warehouse->id);
        $this->user->employee->headquarters()->attach($this->headquarter->id);
        $this->user->employee->warehouses()->attach($this->warehouse->id);
        $this->user->employee->zones()->attach($this->catalog('Zone', 'ZTEST ZONA'));
        $this->make('Collection', ['name' => 'ZTEST CORRERIA', 'settings' => ['code' => 'ZT', 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString()]]);

        $customer = $this->make('Customer', ['name' => 'ZTEST CLIENTE']);
        $company = $this->make('Company', ['customer_id' => $customer->id, 'document_type_id' => $this->documentType('ZTEST NIT CLIENTE'), 'document' => '900123456', 'name' => 'ZTEST RAZON']);
        $this->branch = $this->make('Branch', ['company_id' => $company->id, 'code' => '001', 'name' => 'ZTEST SUCURSAL', 'address' => 'CALLE 1 # 2-3', 'location_type' => Country::class, 'location_id' => $country->id]);

        $this->user = User::findOrFail($this->user->id);
        $this->actingAs($this->user, 'sanctum');
        $this->mock(SiesaService::class)->shouldReceive('invoiceExists')->andReturnUsing(fn (string $prefix) => $prefix === 'FVE');
    }

    /** @return array<int, array{size_id: int, quantity: int}> */
    private function quantities(int ...$units): array
    {
        return array_map(fn (int $size_id, int $quantity) => compact('size_id', 'quantity'), $this->sizes, $units);
    }

    private function order(array $data = [])
    {
        return $this->postJson('/api/orders/store', $data + [
            'headquarter_id' => $this->headquarter->id,
            'branch_id' => $this->branch->id,
            'dispatch_type' => Order::IMMEDIATE,
            'details' => [['product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id, 'quantities' => $this->quantities(2, 3, 3, 2)]],
        ]);
    }

    private function filter(int $detail_id, int ...$units)
    {
        return $this->postJson('/api/filter/store', ['headquarter_id' => $this->headquarter->id, 'product_id' => $this->product->id, 'details' => [['order_detail_id' => $detail_id, 'quantities' => $this->quantities(...$units)]]]);
    }

    private function approvedDetail(): OrderDetail
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertOk();

        return OrderDetail::where('order_id', $id)->firstOrFail();
    }

    public function test_the_result_of_a_sellers_visit_comes_from_its_orders(): void
    {
        $point = ['latitude' => 6.24, 'longitude' => -75.57];
        $start = function () use ($point) {
            $id = $this->postJson('/api/visits/store', ['visited_type' => Branch::class, 'visited_id' => $this->branch->id, 'scheduled_date' => now()->toDateString()])->assertCreated()->json('data.visit.id');
            $this->postJson("/api/visits/start/$id", $point)->assertOk();

            return $id;
        };

        $empty = $start();
        $this->postJson("/api/visits/finish/$empty", $point + ['status' => Visit::EFFECTIVE])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson("/api/visits/finish/$empty", $point + ['status' => Visit::INEFFECTIVE])->assertOk()->assertJsonPath('data.visit.status', Visit::INEFFECTIVE);
        $this->order(['visit_id' => $empty])->assertStatus(422)->assertJsonValidationErrors('visit_id');

        $sold = $start();
        $this->order(['visit_id' => $sold])->assertCreated();

        // El mismo cliente puede pedir para otra de sus razones sociales; otro cliente, no
        $other = fn (int $customer_id, string $code) => $this->make('Branch', [
            'company_id' => $this->make('Company', ['customer_id' => $customer_id, 'document_type_id' => $this->documentType('ZTEST NIT '.$code), 'document' => '90055566'.$code, 'name' => 'ZTEST RAZON '.$code])->id,
            'code' => '001', 'name' => 'ZTEST SUCURSAL '.$code, 'address' => 'CALLE 1 # 2-3', 'location_type' => Country::class, 'location_id' => $this->branch->location_id,
        ])->id;
        $this->order(['visit_id' => $sold, 'branch_id' => $other($this->branch->company->customer_id, '2')])->assertCreated();
        $this->order(['visit_id' => $sold, 'branch_id' => $other($this->make('Customer', ['name' => 'ZTEST OTRO'])->id, '3')])->assertStatus(422)->assertJsonValidationErrors('visit_id');
        $this->postJson("/api/visits/finish/$sold", $point + ['status' => Visit::INEFFECTIVE])->assertStatus(422)->assertJsonValidationErrors('status');
        $this->postJson("/api/visits/finish/$sold", $point + ['status' => Visit::EFFECTIVE])->assertOk()->assertJsonCount(2, 'data.visit.orders');
    }

    public function test_an_order_ends_dispatched_through_the_filter_and_the_warehouse(): void
    {
        $detail = $this->approvedDetail();
        $this->assertSame(OrderDetail::APPROVED, $detail->status);

        $query = '?headquarter_id='.$this->headquarter->id.'&warehouse_ids[]='.$this->warehouse->id;
        $this->getJson('/api/filter/references'.$query)->assertOk()->assertJsonPath('data.references.0.units', 10);
        $this->getJson('/api/filter/inventory'.$query.'&product_id='.$this->product->id)->assertOk()->assertJsonPath('data.warehouses.0.available.'.$this->sizes[0], 20);
        $this->getJson('/api/filter/orders'.$query.'&product_id='.$this->product->id)->assertOk()->assertJsonPath('data.order_details.0.id', $detail->id);

        $this->filter($detail->id, 21, 0, 0, 0)->assertStatus(422)->assertJsonValidationErrors('details');
        $this->filter($detail->id, 2, 3, 3, 1)->assertCreated();
        $this->filter($detail->id, 1, 1, 1, 1)->assertStatus(422);
        $this->assertSame(OrderDetail::COMMITTED, $detail->fresh()->status);
        $this->getJson('/api/filter/inventory'.$query.'&product_id='.$this->product->id)->assertOk()->assertJsonPath('data.warehouses.0.available.'.$this->sizes[0], 18);

        $dispatch = DispatchOrder::where('branch_id', $this->branch->id)->firstOrFail();
        $line = $dispatch->details()->firstOrFail();
        $this->assertSame(DispatchOrder::PREPARING, $dispatch->status);

        // Alistamiento: con una unidad menos va a revisión y el líder lo aprueba así
        $this->postJson("/api/dispatch_orders/picking/{$dispatch->id}")->assertOk();
        $picking = $this->postJson('/api/dispatch_orders/picking_orders/store', ['dispatch_order_id' => $dispatch->id])->assertCreated()->json('data.picking_order');
        foreach ($this->quantities(2, 3, 2, 1) as $quantity) {
            $this->postJson('/api/dispatch_orders/picking_orders/details/save', $quantity + ['picking_order_id' => $picking['id'], 'dispatch_order_detail_id' => $line->id])->assertOk();
        }
        $this->postJson("/api/dispatch_orders/picking_orders/approve/{$picking['id']}")->assertStatus(422);
        $this->postJson("/api/dispatch_orders/picking_orders/review/{$picking['id']}")->assertOk();
        $this->postJson("/api/dispatch_orders/picking_orders/approve/{$picking['id']}")->assertOk();
        $this->assertSame(DispatchOrder::PACKING, $dispatch->fresh()->status);

        // Empaque: no finaliza con unidades por fuera
        $packing = $this->postJson('/api/dispatch_orders/packing_orders/store', ['dispatch_order_id' => $dispatch->id])->assertCreated()->json('data.packing_order.id');
        $package = $this->postJson('/api/dispatch_orders/packing_orders/packages/store', ['packing_order_id' => $packing, 'package_type_id' => $this->catalog('PackageType', 'ZTEST CAJA')])->assertCreated()->json('data.package.id');
        $save = fn (int ...$units) => $this->postJson('/api/dispatch_orders/packing_orders/packages/details/save', ['packing_order_package_id' => $package, 'dispatch_order_detail_id' => $line->id, 'quantities' => $this->quantities(...$units)]);
        $save(2, 3, 3, 1)->assertStatus(422);
        $save(2, 3, 2, 1)->assertOk();
        $this->postJson("/api/dispatch_orders/packing_orders/approve/$packing")->assertStatus(422);
        $this->postJson("/api/dispatch_orders/packing_orders/packages/close/$package", ['weight' => 4.5])->assertOk();
        $this->postJson("/api/dispatch_orders/packing_orders/approve/$packing")->assertOk();
        $this->assertSame(DispatchOrder::INVOICING, $dispatch->fresh()->status);

        // Facturas verificadas, transportadora y guía; después se despacha
        $this->postJson("/api/dispatch_orders/dispatch/{$dispatch->id}")->assertStatus(422);
        $invoice = fn (string $number) => $this->putJson("/api/dispatch_orders/update/{$dispatch->id}", ['invoices' => [['system' => 'siesa', 'number' => $number]], 'carrier_id' => $this->catalog('Carrier', 'ZTEST TRANSPORTADORA '.$number), 'guide' => 'G-1']);
        $invoice('NOE1')->assertStatus(422)->assertJsonValidationErrors('invoices.0.number');
        $invoice('FVE10')->assertOk();
        $this->postJson("/api/dispatch_orders/details/pending/{$line->id}")->assertStatus(422);
        $this->postJson("/api/dispatch_orders/dispatch/{$dispatch->id}")->assertOk()->assertJsonPath('data.dispatch_order.status', DispatchOrder::DISPATCHED);

        // El pedido conserva lo pedido y la orden de despacho lo que salió
        $this->assertSame(OrderDetail::DISPATCHED, $detail->fresh()->status);
        $this->assertSame(10, (int) $detail->quantities()->sum('quantity'));
        $this->assertSame(8, (int) $line->quantities()->sum('quantity'));
        $this->getJson('/api/dispatch_orders/all?headquarter_id='.$this->headquarter->id.'&status=Despachado')->assertOk()->assertJsonCount(1, 'data.dispatch_orders');
    }

    public function test_only_the_portfolio_cancels_an_order_approved_by_the_seller(): void
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $detail = OrderDetail::where('order_id', $id)->sole();
        $this->postJson("/api/orders/details/reject/{$detail->id}")->assertStatus(422);
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->postJson("/api/orders/seller/cancel/$id")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/details/cancel/{$detail->id}")->assertForbidden();
        $this->assertSame(OrderDetail::PENDING, $detail->fresh()->status);

        $this->postJson("/api/orders/seller/pending/$id")->assertOk();
        $this->postJson("/api/orders/seller/cancel/$id")->assertOk()->assertJsonPath('data.order.status_seller', Order::CANCELLED);

        // El vendedor lo devuelve a pendiente con las referencias que se cancelaron con él
        $this->assertSame(OrderDetail::CANCELLED, $detail->fresh()->status);
        $this->postJson("/api/orders/seller/pending/$id")->assertOk()->assertJsonPath('data.order.status_seller', Order::PENDING);
        $this->assertSame(OrderDetail::PENDING, $detail->fresh()->status);

        // La que canceló aparte sigue cancelada
        $this->postJson("/api/orders/details/cancel/{$detail->id}")->assertOk();
        $this->postJson("/api/orders/seller/cancel/$id")->assertOk();
        $this->postJson("/api/orders/seller/pending/$id")->assertOk();
        $this->assertSame(OrderDetail::CANCELLED, $detail->fresh()->status);
    }

    public function test_a_suspended_order_waits_until_the_portfolio_approves_or_rejects_it(): void
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $this->postJson("/api/orders/managed/suspend/$id")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->postJson("/api/orders/managed/suspend/$id")->assertOk()->assertJsonPath('data.order.status_managed', Order::SUSPENDED)->assertJsonPath('data.order.details.0.status', OrderDetail::SUSPENDED);
        $this->postJson("/api/orders/managed/suspend/$id")->assertStatus(422);
        $this->postJson("/api/orders/seller/pending/$id")->assertStatus(422);
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertOk()->assertJsonPath('data.order.status_managed', Order::APPROVED)->assertJsonPath('data.order.details.0.status', OrderDetail::APPROVED);

        $id = $this->order()->assertCreated()->json('data.order.id');
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->postJson("/api/orders/managed/suspend/$id")->assertOk();
        $this->postJson("/api/orders/managed/reject/$id")->assertOk()->assertJsonPath('data.order.status_managed', Order::REJECTED)->assertJsonPath('data.order.details.0.status', OrderDetail::REJECTED);
    }

    public function test_the_list_shows_only_the_orders_of_the_current_collection(): void
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $url = '/api/orders/all?headquarter_id='.$this->headquarter->id;
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.orders')->assertJsonPath('data.orders.0.id', $id)->assertJsonPath('data.orders.0.units', (int) Order::find($id)->quantities()->sum('quantity'));
        OrderDetail::where('order_id', $id)->update(['status' => OrderDetail::CANCELLED]);
        $this->assertGreaterThan(0, $this->getJson($url)->json('data.orders.0.units'));

        $past = $this->make('Collection', ['name' => 'ZTEST CORRERIA PASADA', 'settings' => ['code' => 'ZP', 'start_date' => now()->subDays(9)->toDateString(), 'end_date' => now()->subDays(5)->toDateString()]]);
        Order::whereKey($id)->update(['collection_id' => $past->id]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.orders');
    }

    public function test_a_line_left_pending_can_be_filtered_again_without_duplicating_it(): void
    {
        $detail = $this->approvedDetail();
        $this->filter($detail->id, 2, 3, 3, 2)->assertCreated();
        $dispatch = DispatchOrder::where('branch_id', $this->branch->id)->firstOrFail();

        $this->postJson('/api/dispatch_orders/details/pending/'.$dispatch->details()->value('id'))->assertOk();
        $this->assertSame(OrderDetail::APPROVED, $detail->fresh()->status);
        $this->filter($detail->id, 1, 1, 1, 1)->assertCreated();
        $this->assertSame(1, $dispatch->details()->count());
    }

    public function test_a_line_that_leaves_the_order_is_not_required_to_finish_the_picking(): void
    {
        $first = $this->approvedDetail();
        $second = $this->approvedDetail();
        $this->filter($first->id, 1, 1, 1, 1)->assertCreated();
        $this->filter($second->id, 1, 1, 1, 1)->assertCreated();
        $dispatch = DispatchOrder::where('branch_id', $this->branch->id)->sole();
        [$kept, $removed] = $dispatch->details()->orderBy('id')->get();

        $this->postJson("/api/dispatch_orders/picking/{$dispatch->id}")->assertOk();
        $id = $this->postJson('/api/dispatch_orders/picking_orders/store', ['dispatch_order_id' => $dispatch->id])->assertCreated()->json('data.picking_order.id');
        $this->postJson("/api/dispatch_orders/details/pending/{$removed->id}")->assertOk();
        foreach ($this->quantities(1, 1, 1, 1) as $quantity) {
            $this->postJson('/api/dispatch_orders/picking_orders/details/save', $quantity + ['picking_order_id' => $id, 'dispatch_order_detail_id' => $kept->id])->assertOk();
        }
        $this->postJson("/api/dispatch_orders/picking_orders/approve/$id")->assertOk()->assertJsonPath('data.picking_order.matches', true);
        $this->assertSame(DispatchOrder::PACKING, $dispatch->fresh()->status);
    }

    public function test_an_authorized_order_is_dispatched_without_the_filter(): void
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->postJson("/api/orders/managed/authorize/$id")->assertOk();
        $detail = OrderDetail::where('order_id', $id)->firstOrFail();

        $this->filter($detail->id, 2, 3, 3, 2)->assertStatus(422);
        $this->postJson("/api/orders/dispatch/$id")->assertStatus(422);
        $this->postJson("/api/orders/dispatch/$id", ['invoices' => [['system' => 'siesa', 'number' => 'FVE11']]])->assertOk();
        $this->assertSame(OrderDetail::DISPATCHED, $detail->fresh()->status);
        $this->assertSame(DispatchOrder::DISPATCHED, DispatchOrder::where('branch_id', $this->branch->id)->value('status'));

        // Con todo despachado no queda nada por aprobar ni por autorizar
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/managed/authorize/$id")->assertStatus(422)->assertJsonValidationErrors('id');
    }

    public function test_an_approved_order_is_never_authorized(): void
    {
        $detail = $this->approvedDetail();
        $this->postJson("/api/orders/managed/approve/{$detail->order_id}", ['partial' => false])->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/managed/authorize/{$detail->order_id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->assertSame(Order::APPROVED, Order::findOrFail($detail->order_id)->status_managed);
    }

    public function test_the_portfolio_approves_again_a_suspended_cancelled_or_rejected_reference(): void
    {
        $detail = $this->approvedDetail();

        foreach ([OrderDetail::SUSPENDED, OrderDetail::CANCELLED, OrderDetail::REJECTED] as $status) {
            $detail->status = $status;
            $detail->save();
            $this->postJson("/api/orders/details/approve/{$detail->id}")->assertOk();
            $this->assertSame(OrderDetail::APPROVED, $detail->fresh()->status);
            $detail->refresh();
        }

        $detail->order->status_managed = Order::REJECTED;
        $detail->order->save();
        $detail->status = OrderDetail::REJECTED;
        $detail->save();
        $this->postJson("/api/orders/details/approve/{$detail->id}")->assertStatus(422);
    }

    public function test_the_portfolio_suspends_cancels_or_rejects_an_approved_order(): void
    {
        $detail = $this->approvedDetail();
        $id = $detail->order_id;
        $this->filter($detail->id, 1, 1, 1, 1)->assertCreated();
        $line = $detail->dispatch_lines()->sole();

        // Suspender detiene lo comprometido y aprobar lo reactiva
        $this->postJson("/api/orders/managed/suspend/$id")->assertOk()->assertJsonPath('data.order.status_managed', Order::SUSPENDED)->assertJsonPath('data.order.details.0.status', OrderDetail::SUSPENDED);
        $this->assertSame(DispatchOrderDetail::CANCELLED, $line->fresh()->status);
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertOk()->assertJsonPath('data.order.details.0.status', OrderDetail::APPROVED);

        // Cancelar cancela también la línea de la orden de despacho
        $this->filter($detail->id, 1, 1, 1, 1)->assertCreated();
        $this->postJson("/api/orders/managed/cancel/$id")->assertOk()->assertJsonPath('data.order.status_managed', Order::CANCELLED)->assertJsonPath('data.order.details.0.status', OrderDetail::CANCELLED);
        $this->assertSame(DispatchOrderDetail::CANCELLED, $line->fresh()->status);

        // Lo despachado y lo agotado no cambian; con todo despachado no queda nada por cancelar
        $detail = $this->approvedDetail();
        $detail->status = OrderDetail::DISPATCHED;
        $detail->save();
        $this->postJson("/api/orders/managed/reject/{$detail->order_id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->assertSame(OrderDetail::DISPATCHED, $detail->fresh()->status);
    }

    public function test_a_committed_reference_is_approved_again_only_after_it_leaves_its_dispatch_order(): void
    {
        $detail = $this->approvedDetail();
        $this->filter($detail->id, 1, 1, 1, 1)->assertCreated();
        $line = $detail->dispatch_lines()->sole();

        // Comprometida no se aprueba: seguiría en su orden de despacho y se filtraría dos veces
        $this->postJson("/api/orders/details/approve/{$detail->id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->assertSame(OrderDetail::COMMITTED, $detail->fresh()->status);

        // Rechazada sale de la orden de despacho; aprobada otra vez, se vuelve a filtrar en la misma línea
        $this->postJson("/api/orders/details/reject/{$detail->id}")->assertOk();
        $this->assertSame(DispatchOrderDetail::CANCELLED, $line->fresh()->status);
        $this->postJson("/api/orders/details/approve/{$detail->id}")->assertOk();
        $this->filter($detail->id, 1, 1, 1, 1)->assertCreated();
        $this->assertSame(DispatchOrderDetail::PREPARED, $line->fresh()->status);
        $this->assertSame(1, $detail->dispatch_lines()->count());

        // Con facturas en la orden de despacho, cartera ya no la saca ni sola ni con el pedido
        $dispatch = $line->dispatch_order;
        $dispatch->settings = ['invoices' => [['system' => 'siesa', 'prefix' => 'FVE', 'number' => '10', 'verified' => true, 'message' => null]]];
        $dispatch->save();
        $this->postJson("/api/orders/details/reject/{$detail->id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/managed/suspend/{$detail->order_id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->postJson("/api/orders/managed/cancel/{$detail->order_id}")->assertStatus(422)->assertJsonValidationErrors('id');
        $this->assertSame(OrderDetail::COMMITTED, $detail->fresh()->status);
        $this->assertSame(DispatchOrderDetail::PREPARED, $line->fresh()->status);
    }

    public function test_the_portfolio_manages_only_orders_approved_by_the_seller_and_leaves_sold_out_references(): void
    {
        $other = $this->make('Product', ['code' => 'ZTEST002', 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);
        foreach ($this->sizes as $size_id) {
            $this->make('Inventory', ['warehouse_id' => $this->warehouse->id, 'product_id' => $other->id, 'size_id' => $size_id, 'color_id' => $this->catalog('Color', 'ZTEST COLOR'), 'quantity' => 20]);
        }
        $id = $this->order(['details' => [
            ['product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id, 'quantities' => $this->quantities(1, 1, 1, 1)],
            ['product_id' => $other->id, 'warehouse_id' => $this->warehouse->id, 'quantities' => $this->quantities(1, 1, 1, 1)],
        ]])->assertCreated()->json('data.order.id');
        [$kept, $sold_out] = OrderDetail::where('order_id', $id)->orderBy('id')->get();

        // Con el permiso .managed, cartera no toca el pedido que el vendedor no ha aprobado
        $portfolio = $this->makeUser(['orders.managed', 'orders.managed_cancel.managed', 'orders.details.cancel.managed']);
        $this->actingAs($portfolio, 'sanctum');
        $this->postJson("/api/orders/managed/cancel/$id")->assertForbidden();
        $this->postJson("/api/orders/details/cancel/{$kept->id}")->assertForbidden();

        $this->actingAs($this->user, 'sanctum');
        $this->postJson("/api/orders/seller/approve/$id", ['sold_out' => [$sold_out->id]])->assertOk();
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertOk();
        $this->assertSame(OrderDetail::SOLD_OUT, $sold_out->fresh()->status);

        $this->actingAs($portfolio, 'sanctum');
        $this->postJson("/api/orders/managed/cancel/$id", ['observation_managed' => 'Lo pidió el cliente'])->assertOk()->assertJsonPath('data.order.status_managed', Order::CANCELLED)->assertJsonPath('data.order.observation_managed', 'Lo pidió el cliente');
        $this->assertSame(OrderDetail::CANCELLED, $kept->fresh()->status);
        $this->assertSame(OrderDetail::SOLD_OUT, $sold_out->fresh()->status);

        // Un pedido que cartera canceló no vuelve al vendedor: lo reactiva cartera, y lo agotado sigue agotado
        $this->actingAs($this->user, 'sanctum');
        $this->postJson("/api/orders/seller/pending/$id")->assertStatus(422);
        $this->postJson("/api/orders/details/approve/{$kept->id}")->assertStatus(422);
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => false])->assertOk()->assertJsonPath('data.order.status_managed', Order::APPROVED);
        $this->assertSame(OrderDetail::APPROVED, $kept->fresh()->status);
        $this->assertSame(OrderDetail::SOLD_OUT, $sold_out->fresh()->status);
    }

    public function test_a_partial_approval_of_a_suspended_order_leaves_its_references_suspended(): void
    {
        $detail = $this->approvedDetail();
        $id = $detail->order_id;
        $this->postJson("/api/orders/managed/suspend/$id")->assertOk();
        $this->postJson("/api/orders/details/approve/{$detail->id}")->assertStatus(422);
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => true])->assertOk()->assertJsonPath('data.order.status_managed', Order::APPROVED)->assertJsonPath('data.order.details.0.status', OrderDetail::SUSPENDED);
        $this->postJson("/api/orders/details/approve/{$detail->id}")->assertOk();
        $this->assertSame(OrderDetail::APPROVED, $detail->fresh()->status);
    }

    public function test_the_portfolio_changes_only_its_observation_of_an_approved_order(): void
    {
        $id = $this->order()->assertCreated()->json('data.order.id');
        $this->user->givePermissionTo('orders.update.managed');
        $this->postJson("/api/orders/seller/approve/$id")->assertOk();
        $this->putJson("/api/orders/update/$id", ['observation_managed' => 'Contado'])->assertStatus(422)->assertJsonValidationErrors('observation_managed');
        $this->postJson("/api/orders/managed/approve/$id", ['partial' => true, 'observation_managed' => 'Crédito'])->assertOk()->assertJsonPath('data.order.observation_managed', 'Crédito');
        $this->putJson("/api/orders/update/$id", ['observation_managed' => 'Contado', 'dispatch_type' => 'Inmediato'])->assertStatus(422);
        $this->putJson("/api/orders/update/$id", ['observation_managed' => 'Contado'])->assertOk()->assertJsonPath('data.order.observation_managed', 'Contado');
    }

    public function test_a_closed_order_is_reactivated_with_the_references_closed_with_it(): void
    {
        $other = $this->make('Product', ['code' => 'ZTEST002', 'trademark_id' => $this->product->trademark_id, 'subcategory_id' => $this->product->subcategory_id]);

        foreach (['suspend', 'reject', 'cancel'] as $close) {
            foreach (['approve' => Order::APPROVED, 'authorize' => Order::AUTHORIZED] as $open => $status) {
                $detail = $this->approvedDetail();
                $apart = $detail->replicate();
                $apart->product_id = $other->id;
                $apart->status = OrderDetail::CANCELLED;
                $apart->save();

                $this->postJson("/api/orders/managed/$close/{$detail->order_id}")->assertOk();
                $this->assertNotSame(OrderDetail::APPROVED, $detail->fresh()->status);
                $this->postJson("/api/orders/managed/$open/{$detail->order_id}", ['partial' => false])->assertOk()->assertJsonPath('data.order.status_managed', $status);
                $this->assertSame(OrderDetail::APPROVED, $detail->fresh()->status);
                $this->assertNotSame(OrderDetail::APPROVED, $apart->fresh()->status);
            }
        }
    }
}
