<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Country;
use App\Models\Headquarter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Empresas y sedes del módulo comercial: crear, editar enviando solo lo que cambia, desactivar y restaurar.
 */
class CompanyHeadquarterTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const ALL_PERMISSIONS = [
        'companies.all', 'companies.find', 'companies.store', 'companies.update', 'companies.delete', 'companies.restore',
        'headquarters.all', 'headquarters.find', 'headquarters.store', 'headquarters.update', 'headquarters.delete', 'headquarters.restore',
    ];

    private int $document_type_id;

    private Country $country;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->document_type_id = $this->documentType('ZTEST NIT');
        $this->country = $this->country();
    }

    private function acting(array $permissions = self::ALL_PERMISSIONS): void
    {
        $this->actingAs($this->makeUser($permissions), 'sanctum');
    }

    private function companyPayload(array $override = []): array
    {
        return $override + [
            'document_type_id' => $this->document_type_id,
            'document' => '900123456',
            'name' => 'ZTEST ORGANIZACION S.A.S.',
            'trade_name' => 'ZTEST COMERCIAL',
            'country_id' => $this->country->id,
            'legal_representative_id' => $this->person()->id,
            'email' => 'contacto@ztest.test',
            'address' => 'CALLE 10 # 5-20',
            'neighborhood' => 'CENTRO',
            'phone_country_id' => $this->country->id,
            'phone' => '3104567812',
        ];
    }

    private function makeCompany(array $override = []): Company
    {
        return $this->make('Company', $this->companyPayload($override));
    }

    private function headquarterPayload(Company $company, array $override = []): array
    {
        return $override + [
            'company_id' => $company->id,
            'code' => 'N',
            'name' => 'ZTEST NACIONAL',
            'location_type' => 'country',
            'location_id' => $this->country->id,
            'address' => 'CARRERA 1 # 2-3',
            'neighborhood' => 'NORTE',
            'phone_country_id' => $this->country->id,
            'phone' => '3001112233',
        ];
    }

    private function makeHeadquarter(Company $company, array $override = []): Headquarter
    {
        $payload = $this->headquarterPayload($company, $override);
        $payload['location_type'] = Country::class;

        return $this->make('Headquarter', $payload);
    }

    // ---------------- Empresas ----------------

    public function test_a_company_is_created_with_its_country_and_legal_representative(): void
    {
        $this->acting();
        $payload = $this->companyPayload();

        $this->postJson('/api/companies/store', $payload)->assertCreated();

        $company = Company::where('document', '900123456')->firstOrFail();
        $this->assertSame($this->country->id, $company->country_id);
        $this->assertSame($payload['legal_representative_id'], $company->legal_representative_id);
        $this->assertSame('ZTEST ORGANIZACION S.A.S.', $company->name);
        $this->assertSame('ZTEST COMERCIAL', $company->trade_name);
    }

    public function test_a_company_needs_a_legal_representative_that_exists(): void
    {
        $this->acting();

        $this->postJson('/api/companies/store', $this->companyPayload(['legal_representative_id' => 99999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('legal_representative_id');

        $payload = $this->companyPayload();
        unset($payload['legal_representative_id']);

        $this->postJson('/api/companies/store', $payload)->assertStatus(422)->assertJsonValidationErrors('legal_representative_id');
    }

    public function test_the_document_of_a_company_is_unique(): void
    {
        $this->acting();
        $this->makeCompany();

        $this->postJson('/api/companies/store', $this->companyPayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('document');
    }

    public function test_the_document_must_follow_the_rules_of_its_type(): void
    {
        $this->acting();

        $this->postJson('/api/companies/store', $this->companyPayload(['document' => 'ABC']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('document');
    }

    public function test_a_company_cannot_change_its_country_while_a_headquarter_stays_outside_of_it(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $this->makeHeadquarter($company);
        $other = $this->country();

        $this->putJson("/api/companies/update/{$company->id}", ['country_id' => $other->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('country_id');
    }

    public function test_the_location_of_a_headquarter_must_be_the_last_level_available(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $this->department($this->country);

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company))
            ->assertStatus(422)
            ->assertJsonValidationErrors('location_id');
    }

    public function test_a_headquarter_must_be_inside_the_country_of_its_company(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $other = $this->country();

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company, ['location_id' => $other->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('location_id');
    }

    public function test_a_headquarter_in_a_city_of_the_country_of_its_company_is_accepted(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $city = $this->city($this->department($this->country));

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company, ['location_type' => 'city', 'location_id' => $city->id]))
            ->assertCreated();
    }

    public function test_a_single_field_changes_only_that_column(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $before = $company->fresh()->getAttributes();
        unset($before['updated_at']);

        $this->putJson("/api/companies/update/{$company->id}", ['trade_name' => 'ZTEST NUEVO NOMBRE'])->assertOk();

        $after = $company->fresh()->getAttributes();
        unset($after['updated_at']);

        $this->assertSame(['trade_name'], array_keys(array_diff_assoc($after, $before)));
        $this->assertSame('ZTEST NUEVO NOMBRE', $after['trade_name']);
    }

    public function test_editing_without_changes_is_rejected(): void
    {
        $this->acting();
        $company = $this->makeCompany();

        $this->putJson("/api/companies/update/{$company->id}", ['name' => $company->name])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');

        $this->putJson("/api/companies/update/{$company->id}", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');
    }

    public function test_the_company_can_change_its_legal_representative(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $new = $this->person();

        $this->putJson("/api/companies/update/{$company->id}", ['legal_representative_id' => $new->id])->assertOk();

        $this->assertSame($new->id, $company->fresh()->legal_representative_id);
    }

    public function test_a_company_with_active_headquarters_cannot_be_deleted(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $headquarter = $this->makeHeadquarter($company);

        $this->deleteJson("/api/companies/delete/{$company->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');

        $this->deleteJson("/api/headquarters/delete/{$headquarter->id}")->assertOk();
        $this->deleteJson("/api/companies/delete/{$company->id}")->assertOk();

        $this->assertSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_a_company_is_restored(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $company->delete();

        $this->patchJson("/api/companies/restore/{$company->id}")->assertOk();

        $this->assertNotSoftDeleted('companies', ['id' => $company->id]);
    }

    public function test_companies_are_listed_and_searched(): void
    {
        $this->acting();
        $this->makeCompany(['document' => '900111111', 'name' => 'ZTEST UNO']);
        $this->makeCompany(['document' => '900222222', 'name' => 'ZTEST DOS']);

        $response = $this->getJson('/api/companies/all?with_trashed=0&search=ZTEST UNO')->assertOk();

        $this->assertSame(['ZTEST UNO'], array_column($response->json('data.companies'), 'name'));
    }

    public function test_without_the_permission_a_company_cannot_be_created(): void
    {
        $this->acting(['companies.all']);

        $this->postJson('/api/companies/store', $this->companyPayload())->assertForbidden();
    }

    // ---------------- Sedes ----------------

    public function test_a_headquarter_is_created_under_a_company(): void
    {
        $this->acting();
        $company = $this->makeCompany();

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company))->assertCreated();

        $headquarter = Headquarter::where('company_id', $company->id)->firstOrFail();
        $this->assertSame('N', $headquarter->code);
        $this->assertSame('ZTEST NACIONAL', $headquarter->name);
    }

    public function test_the_code_and_name_are_unique_inside_the_company_but_not_across_companies(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $other = $this->makeCompany(['document' => '900999999']);
        $this->makeHeadquarter($company);

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name']);

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($other))->assertCreated();
    }

    public function test_the_code_must_be_uppercase(): void
    {
        $this->acting();
        $company = $this->makeCompany();

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company, ['code' => 'n']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_a_headquarter_cannot_be_created_in_a_deleted_company(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $company->delete();

        $this->postJson('/api/headquarters/store', $this->headquarterPayload($company))
            ->assertStatus(422)
            ->assertJsonValidationErrors('company_id');
    }

    public function test_editing_a_headquarter_to_a_taken_code_is_rejected(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $this->makeHeadquarter($company);
        $second = $this->makeHeadquarter($company, ['code' => 'M', 'name' => 'ZTEST MEDELLIN']);

        $this->putJson("/api/headquarters/update/{$second->id}", ['code' => 'N'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_a_headquarter_keeps_its_own_code_when_other_fields_change(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $headquarter = $this->makeHeadquarter($company);

        $this->putJson("/api/headquarters/update/{$headquarter->id}", ['name' => 'ZTEST OTRO NOMBRE', 'code' => 'N'])->assertOk();

        $fresh = $headquarter->fresh();
        $this->assertSame('ZTEST OTRO NOMBRE', $fresh->name);
        $this->assertSame('N', $fresh->code);
    }

    public function test_editing_a_headquarter_without_changes_is_rejected(): void
    {
        $this->acting();
        $headquarter = $this->makeHeadquarter($this->makeCompany());

        $this->putJson("/api/headquarters/update/{$headquarter->id}", ['name' => $headquarter->name])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');
    }

    public function test_a_headquarter_is_deleted_and_restored(): void
    {
        $this->acting();
        $headquarter = $this->makeHeadquarter($this->makeCompany());

        $this->deleteJson("/api/headquarters/delete/{$headquarter->id}")->assertOk();
        $this->assertSoftDeleted('headquarters', ['id' => $headquarter->id]);

        $this->patchJson("/api/headquarters/restore/{$headquarter->id}")->assertOk();
        $this->assertNotSoftDeleted('headquarters', ['id' => $headquarter->id]);
    }

    public function test_a_headquarter_cannot_be_restored_while_its_company_is_deleted(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $headquarter = $this->makeHeadquarter($company);
        $headquarter->delete();
        $company->delete();

        $this->patchJson("/api/headquarters/restore/{$headquarter->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');
    }

    public function test_headquarters_are_filtered_by_company(): void
    {
        $this->acting();
        $company = $this->makeCompany();
        $other = $this->makeCompany(['document' => '900999999']);
        $this->makeHeadquarter($company);
        $this->makeHeadquarter($other, ['code' => 'M', 'name' => 'ZTEST OTRA']);

        $response = $this->getJson("/api/headquarters/all?with_trashed=0&company_id={$company->id}")->assertOk();

        $this->assertSame(['ZTEST NACIONAL'], array_column($response->json('data.headquarters'), 'name'));
    }

    public function test_the_changes_of_a_company_are_audited(): void
    {
        $this->acting(array_merge(self::ALL_PERMISSIONS, ['companies.audit']));
        $company = $this->makeCompany();

        $this->putJson("/api/companies/update/{$company->id}", ['trade_name' => 'ZTEST AUDITADO'])->assertOk();

        $this->assertTrue($company->audits()->where('event', 'updated')->exists());
    }
}
