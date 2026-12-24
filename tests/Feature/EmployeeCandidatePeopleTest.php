<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Para ser empleado, la persona tiene que ser NATURAL y no estar asociada a un proveedor.
 */
class EmployeeCandidatePeopleTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private int $natural_document_type;

    private int $legal_document_type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->natural_document_type = $this->documentType('ZTEST NATURAL');
        $this->legal_document_type = $this->documentType('ZTEST JURIDICO');

        DocumentType::find($this->natural_document_type)->person_type()->sync([$this->make('PersonType', ['name' => 'NATURAL', 'description' => 'NATURAL'])->id]);
        DocumentType::find($this->legal_document_type)->person_type()->sync([$this->make('PersonType', ['name' => 'JURÍDICA', 'description' => 'JURÍDICA'])->id]);
    }

    private function supplierPerson()
    {
        $person = $this->person(['document_type_id' => $this->natural_document_type, 'names' => 'ZTESTPROVEEDOR']);
        $supplier = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR', 'description' => 'ZTEST PROVEEDOR', 'settings' => ['code' => '99999']]);
        $person->supplier()->attach($supplier->id);

        return $person;
    }

    public function test_the_list_only_brings_natural_people_without_supplier(): void
    {
        $this->actingAs($this->makeUser(['employees.store']), 'sanctum');
        $natural = $this->person(['document_type_id' => $this->natural_document_type, 'names' => 'ZTESTNATURAL']);
        $legal = $this->person(['document_type_id' => $this->legal_document_type, 'names' => 'ZTESTJURIDICA']);
        $supplier_person = $this->supplierPerson();

        $ids = collect($this->getJson('/api/people/all?with_trashed=0&with_employee=0&for_employee=1&per_page=10000')->assertOk()->json('data.people'))->pluck('id');

        $this->assertTrue($ids->contains($natural->id));
        $this->assertFalse($ids->contains($legal->id));
        $this->assertFalse($ids->contains($supplier_person->id));
    }

    public function test_without_the_filter_the_list_still_brings_everyone(): void
    {
        $this->actingAs($this->makeUser(['employees.store']), 'sanctum');
        $legal = $this->person(['document_type_id' => $this->legal_document_type, 'names' => 'ZTESTJURIDICA']);

        $ids = collect($this->getJson('/api/people/all?with_trashed=0&per_page=10000')->assertOk()->json('data.people'))->pluck('id');

        $this->assertTrue($ids->contains($legal->id));
    }

    public function test_creating_an_employee_rejects_a_legal_person_and_a_supplier_person(): void
    {
        $this->actingAs($this->makeUser(['employees.store']), 'sanctum');
        $legal = $this->person(['document_type_id' => $this->legal_document_type]);
        $supplier_person = $this->supplierPerson();

        foreach ([$legal, $supplier_person] as $person) {
            $this->postJson('/api/employees/store', ['person_id' => $person->id])
                ->assertStatus(422)
                ->assertJsonPath('errors.person_id.0', 'La persona debe ser natural y no estar asociada a un proveedor.');
        }
    }

    public function test_creating_an_employee_accepts_a_natural_person_without_supplier(): void
    {
        $this->actingAs($this->makeUser(['employees.store']), 'sanctum');
        $natural = $this->person(['document_type_id' => $this->natural_document_type]);

        $this->postJson('/api/employees/store', ['person_id' => $natural->id])
            ->assertStatus(422)
            ->assertJsonMissingPath('errors.person_id');
    }
}
