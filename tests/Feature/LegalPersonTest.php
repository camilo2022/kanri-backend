<?php

namespace Tests\Feature;

use App\Models\BloodType;
use App\Models\DocumentType;
use App\Models\Gender;
use App\Models\Person;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Personas jurídicas (documento de tipo JURÍDICA): sin apellidos, fecha de nacimiento, género ni sangre; la razón social va
 * en `names`, en mayúsculas y con números y signos.
 */
class LegalPersonTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private int $legal_document_type;

    private int $natural_document_type;

    protected function setUp(): void
    {
        parent::setUp();

        $legal = $this->make('PersonType', ['name' => 'JURÍDICA', 'description' => 'JURÍDICA']);
        $natural = $this->make('PersonType', ['name' => 'NATURAL', 'description' => 'NATURAL']);
        $this->legal_document_type = $this->documentType('ZTEST NIT');
        $this->natural_document_type = $this->documentType('ZTEST CEDULA');
        DocumentType::find($this->legal_document_type)->person_type()->sync([$legal->id]);
        DocumentType::find($this->natural_document_type)->person_type()->sync([$natural->id]);

        foreach ([[Gender::class, 'Gender'], [BloodType::class, 'BloodType']] as [$class, $entity]) {
            if (! $class::where('name', 'NO APLICA')->exists()) {
                $this->catalog($entity, 'NO APLICA');
            }
        }
    }

    public function test_a_legal_person_does_not_require_surnames_birth_date_gender_or_blood(): void
    {
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');

        $this->postJson('/api/people/store', ['document_type_id' => $this->legal_document_type])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['names', 'document'])
            ->assertJsonMissingValidationErrors(['last_names', 'gender_id', 'birth_date', 'blood_type_id']);

        $this->postJson('/api/people/store', ['document_type_id' => $this->natural_document_type])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['names', 'last_names', 'gender_id', 'birth_date', 'blood_type_id']);
    }

    public function test_business_name_accepts_numbers_and_signs_only_for_legal_persons(): void
    {
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');

        $this->postJson('/api/people/store', ['document_type_id' => $this->legal_document_type, 'names' => 'C & I 2000 (S.A.S.) / CIA, LTDA-1'])
            ->assertJsonMissingValidationErrors(['names']);

        $this->postJson('/api/people/store', ['document_type_id' => $this->natural_document_type, 'names' => 'C & I 2000'])
            ->assertJsonValidationErrors(['names']);
    }

    public function test_editing_a_legal_person_clears_the_not_applicable_surname(): void
    {
        $this->actingAs($this->makeUser(['people.update']), 'sanctum');
        $person = $this->person(['document_type_id' => $this->legal_document_type, 'names' => 'SANDRA', 'last_names' => 'NO APLICA']);

        $this->putJson("/api/people/update/{$person->id}", ['names' => 'sandra y cia sas', 'last_names' => ''])->assertOk();

        $person = Person::find($person->id);
        $this->assertSame('SANDRA Y CIA SAS', $person->names);
        $this->assertSame('', $person->last_names);
    }

    public function test_supplier_person_follows_the_same_rule(): void
    {
        $this->actingAs($this->makeUser(['supplier_types.suppliers.store']), 'sanctum');
        $type = $this->make('SupplierType', ['name' => 'ZTEST TIPO PROV JUR', 'description' => 'ZTEST', 'settings' => ['has_person' => true, 'has_account_bank' => false, 'in_production_order' => false, 'paragraph' => null]]);

        $this->postJson('/api/typification/supplier_types/suppliers/store', ['supplier_type_id' => $type->id, 'person' => ['document_type_id' => $this->legal_document_type]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['person.names'])
            ->assertJsonMissingValidationErrors(['person.last_names', 'person.gender_id', 'person.birth_date', 'person.blood_type_id']);

        $this->postJson('/api/typification/supplier_types/suppliers/store', ['supplier_type_id' => $type->id, 'person' => ['document_type_id' => $this->natural_document_type]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['person.last_names', 'person.gender_id', 'person.birth_date', 'person.blood_type_id']);
    }

    public function test_names_and_surnames_are_saved_in_uppercase(): void
    {
        $this->actingAs($this->makeUser(['people.update']), 'sanctum');
        $person = $this->person(['document_type_id' => $this->natural_document_type, 'names' => 'JUAN', 'last_names' => 'PEREZ']);

        $this->putJson("/api/people/update/{$person->id}", ['names' => 'pamela', 'last_names' => 'gomez'])->assertOk();

        $person = Person::find($person->id);
        $this->assertSame('PAMELA', $person->names);
        $this->assertSame('GOMEZ', $person->last_names);
    }

    public function test_names_and_surnames_are_saved_without_edge_spaces(): void
    {
        $this->actingAs($this->makeUser(['people.update']), 'sanctum');
        $person = $this->person(['document_type_id' => $this->natural_document_type, 'names' => 'JUAN', 'last_names' => 'PEREZ']);

        $this->putJson("/api/people/update/{$person->id}", ['names' => "  ana sofia\u{00A0}", 'last_names' => "\u{200B} soto "])->assertOk();

        $person = Person::find($person->id);
        $this->assertSame('ANA SOFIA', $person->names);
        $this->assertSame('SOTO', $person->last_names);
    }

    public function test_creation_audit_skips_empty_fields(): void
    {
        $audit = new Audit;
        $audit->event = 'created';
        $audit->auditable_type = Person::class;
        $audit->old_values = [];
        $audit->new_values = ['names' => 'ARSENAL SAS', 'last_names' => '', 'birth_date' => null];

        $changes = AuditChanges::of($audit, []);

        $this->assertSame(['Nombres'], array_keys($changes['new']));
    }
}
