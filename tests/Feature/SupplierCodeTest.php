<?php

namespace Tests\Feature;

use App\Models\Supplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El código del proveedor se busca y se ordena en el listado, y no puede repetir el de uno desactivado.
 */
class SupplierCodeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function supplier(string $name, int $code, $type): Supplier
    {
        $supplier = $this->make('Supplier', ['name' => $name, 'description' => $name, 'settings' => ['code' => $code]]);
        $supplier->supplier_type()->attach($type->id);

        return $supplier;
    }

    private function type()
    {
        return $this->make('SupplierType', ['name' => 'ZTEST TIPO CODIGO', 'description' => 'ZTEST TIPO CODIGO', 'settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => false]]);
    }

    public function test_a_deactivated_supplier_still_holds_its_code(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.suppliers.store']), 'sanctum');
        $type = $this->type();
        $this->supplier('ZTEST PROVEEDOR VIEJO', 54321, $type)->delete();

        $this->postJson('/api/typification/supplier_types/suppliers/store', [
            'supplier_type_id' => $type->id, 'name' => 'ZTEST PROVEEDOR NUEVO', 'description' => 'ZTEST PROVEEDOR NUEVO',
            'settings' => ['code' => 54321],
        ])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
    }

    public function test_the_list_searches_and_sorts_by_code(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.suppliers.all']), 'sanctum');
        $type = $this->type();
        $this->supplier('ZTEST PROVEEDOR A', 90002, $type);
        $this->supplier('ZTEST PROVEEDOR B', 90001, $type);

        $this->getJson('/api/typification/supplier_types/suppliers/all/'.$type->id.'?search=90001')
            ->assertSuccessful()->assertJsonCount(1, 'data.suppliers');

        $this->getJson('/api/typification/supplier_types/suppliers/all/'.$type->id.'?column=code&dir=asc')
            ->assertSuccessful()->assertJsonPath('data.suppliers.0.settings.code', 90001);
    }
}
