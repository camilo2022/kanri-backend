<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Desactivar un tipo de proveedor desactiva sus proveedores activos con el mismo deleted_at; al activarlo solo vuelven esos.
 */
class SupplierTypeCascadeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function supplier(SupplierType $type, string $name): Supplier
    {
        $supplier = $this->make('Supplier', ['name' => $name, 'description' => $name, 'settings' => ['code' => random_int(1, 99999)]]);
        $supplier->supplier_type()->attach($type->id);

        return $supplier;
    }

    public function test_deactivating_and_activating_a_type_follows_its_suppliers_by_deleted_at(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.delete', 'supplier_types.restore']), 'sanctum');
        $type = $this->make('SupplierType', ['name' => 'ZTEST TIPO PROVEEDOR', 'description' => 'ZTEST TIPO PROVEEDOR', 'settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => false]]);
        $active = $this->supplier($type, 'ZTEST PROVEEDOR ACTIVO');
        $before = $this->supplier($type, 'ZTEST PROVEEDOR DESDE ANTES');
        $before->delete();
        Supplier::withTrashed()->whereKey($before->id)->toBase()->update(['deleted_at' => now()->subDay()]);
        $before_deleted_at = Supplier::withTrashed()->find($before->id)->deleted_at;

        $this->deleteJson('/api/typification/supplier_types/delete/'.$type->id)->assertSuccessful();

        $type_deleted_at = SupplierType::withTrashed()->find($type->id)->deleted_at;
        $this->assertNotNull($type_deleted_at);
        $this->assertEquals($type_deleted_at, Supplier::withTrashed()->find($active->id)->deleted_at);

        $this->patchJson('/api/typification/supplier_types/restore/'.$type->id)->assertSuccessful();

        $this->assertNull(SupplierType::find($type->id)->deleted_at);
        $this->assertNotNull(Supplier::find($active->id));
        $this->assertNull(Supplier::find($before->id));
        $this->assertEquals($before_deleted_at, Supplier::withTrashed()->find($before->id)->deleted_at);
    }
}
