<?php

namespace Tests\Feature;

use App\Models\Supply;
use App\Models\SupplyType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Desactivar un tipo de insumo desactiva sus insumos activos con el mismo deleted_at; al activarlo solo vuelven esos.
 */
class SupplyTypeCascadeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function supply(SupplyType $type, string $name): Supply
    {
        $supply = $this->make('Supply', ['name' => $name, 'description' => $name, 'settings' => ['code' => random_int(1, 99999)]]);
        $supply->supply_type()->attach($type->id);

        return $supply;
    }

    public function test_deactivating_and_activating_a_type_follows_its_supplies_by_deleted_at(): void
    {
        $this->actingAs($this->makeUser(['supply_types.delete', 'supply_types.restore']), 'sanctum');
        $type = $this->make('SupplyType', ['name' => 'ZTEST TIPO INSUMO', 'description' => 'ZTEST TIPO INSUMO', 'settings' => ['form' => []]]);
        $active = $this->supply($type, 'ZTEST INSUMO ACTIVO');
        $before = $this->supply($type, 'ZTEST INSUMO DESDE ANTES');
        $before->delete();
        Supply::withTrashed()->whereKey($before->id)->toBase()->update(['deleted_at' => now()->subDay()]);
        $before_deleted_at = Supply::withTrashed()->find($before->id)->deleted_at;

        $this->deleteJson('/api/typification/supply_types/delete/'.$type->id)->assertSuccessful();

        $this->assertEquals(SupplyType::withTrashed()->find($type->id)->deleted_at, Supply::withTrashed()->find($active->id)->deleted_at);

        $this->patchJson('/api/typification/supply_types/restore/'.$type->id)->assertSuccessful();

        $this->assertNull(SupplyType::find($type->id)->deleted_at);
        $this->assertNotNull(Supply::find($active->id));
        $this->assertNull(Supply::find($before->id));
        $this->assertEquals($before_deleted_at, Supply::withTrashed()->find($before->id)->deleted_at);
    }
}
