<?php

namespace Tests\Feature;

use App\Models\Enterprise;
use App\Models\Country;
use App\Models\Headquarter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Empresas y sedes del módulo comercial: crear, editar enviando solo lo que cambia, desactivar y restaurar.
 */
class EnterpriseHeadquarterTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const ALL_PERMISSIONS = [
        'enterprises.all', 'enterprises.find', 'enterprises.store', 'enterprises.update', 'enterprises.delete', 'enterprises.restore',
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

    private function enterprisePayload(array $override = []): array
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

    private function makeEnterprise(array $override = []): Enterprise
    {
        return $this->make('Enterprise', $this->enterprisePayload($override));
    }

    private function headquarterPayload(Enterprise $enterprise, array $override = []): array
    {
        return $override + [
            'enterprise_id' => $enterprise->id,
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

    private function makeHeadquarter(Enterprise $enterprise, array $override = []): Headquarter
    {
        $payload = $this->headquarterPayload($enterprise, $override);
        $payload['location_type'] = Country::class;

        return $this->make('Headquarter', $payload);
    }

    // ---------------- Empresas ----------------

    public function test_a_enterprise_is_created_with_its_country_and_legal_representative(): void
    {
        $this->acting();
        $payload = $this->enterprisePayload();

        $this->postJson('/api/enterprises/store', $payload)->assertCreated();

        $enterprise = Enterprise::where('document', '900123456')->firstOrFail();
        $this->assertSame($this->country->id, $enterprise->country_id);
        $this->assertSame($payload['legal_representative_id'], $enterprise->legal_representative_id);
        $this->assertSame('ZTEST ORGANIZACION S.A.S.', $enterprise->name);
        $this->assertSame('ZTEST COMERCIAL', $enterprise->trade_name);
    }

    public function test_a_enterprise_needs_a_legal_representative_that_exists(): void
    {
        $this->acting();

        $this->postJson('/api/enterprises/store', $this->enterprisePayload(['legal_representative_id' => 99999999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('legal_representative_id');

        $payload = $this->enterprisePayload();
        unset($payload['legal_representative_id']);

        $this->postJson('/api/enterprises/store', $payload)->assertStatus(422)->assertJsonValidationErrors('legal_representative_id');
    }

    public function test_the_document_of_a_enterprise_is_unique(): void
    {
        $this->acting();
        $this->makeEnterprise();

        $this->postJson('/api/enterprises/store', $this->enterprisePayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('document');
    }

    public function test_the_document_must_follow_the_rules_of_its_type(): void
    {
        $this->acting();

        $this->postJson('/api/enterprises/store', $this->enterprisePayload(['document' => 'ABC']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('document');
    }

    public function test_a_enterprise_cannot_change_its_country_while_a_headquarter_stays_outside_of_it(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $this->makeHeadquarter($enterprise);
        $other = $this->country();

        $this->putJson("/api/enterprises/update/{$enterprise->id}", ['country_id' => $other->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('country_id');
    }

    public function test_the_location_of_a_headquarter_must_be_the_last_level_available(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $this->department($this->country);

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise))
            ->assertStatus(422)
            ->assertJsonValidationErrors('location_id');
    }

    public function test_a_headquarter_must_be_inside_the_country_of_its_enterprise(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $other = $this->country();

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise, ['location_id' => $other->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('location_id');
    }

    public function test_a_headquarter_in_a_city_of_the_country_of_its_enterprise_is_accepted(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $city = $this->city($this->department($this->country));

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise, ['location_type' => 'city', 'location_id' => $city->id]))
            ->assertCreated();
    }

    public function test_a_single_field_changes_only_that_column(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $before = $enterprise->fresh()->getAttributes();
        unset($before['updated_at']);

        $this->putJson("/api/enterprises/update/{$enterprise->id}", ['trade_name' => 'ZTEST NUEVO NOMBRE'])->assertOk();

        $after = $enterprise->fresh()->getAttributes();
        unset($after['updated_at']);

        $this->assertSame(['trade_name'], array_keys(array_diff_assoc($after, $before)));
        $this->assertSame('ZTEST NUEVO NOMBRE', $after['trade_name']);
    }

    public function test_editing_without_changes_is_rejected(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();

        $this->putJson("/api/enterprises/update/{$enterprise->id}", ['name' => $enterprise->name])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');

        $this->putJson("/api/enterprises/update/{$enterprise->id}", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');
    }

    public function test_the_enterprise_can_change_its_legal_representative(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $new = $this->person();

        $this->putJson("/api/enterprises/update/{$enterprise->id}", ['legal_representative_id' => $new->id])->assertOk();

        $this->assertSame($new->id, $enterprise->fresh()->legal_representative_id);
    }

    public function test_a_enterprise_with_active_headquarters_cannot_be_deleted(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $headquarter = $this->makeHeadquarter($enterprise);

        $this->deleteJson("/api/enterprises/delete/{$enterprise->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');

        $this->deleteJson("/api/enterprises/headquarters/delete/{$headquarter->id}")->assertOk();
        $this->deleteJson("/api/enterprises/delete/{$enterprise->id}")->assertOk();

        $this->assertSoftDeleted('enterprises', ['id' => $enterprise->id]);
    }

    public function test_a_enterprise_is_restored(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $enterprise->delete();

        $this->patchJson("/api/enterprises/restore/{$enterprise->id}")->assertOk();

        $this->assertNotSoftDeleted('enterprises', ['id' => $enterprise->id]);
    }

    public function test_enterprises_are_listed_and_searched(): void
    {
        $this->acting();
        $this->makeEnterprise(['document' => '900111111', 'name' => 'ZTEST UNO']);
        $this->makeEnterprise(['document' => '900222222', 'name' => 'ZTEST DOS']);

        $response = $this->getJson('/api/enterprises/all?with_trashed=0&search=ZTEST UNO')->assertOk();

        $this->assertSame(['ZTEST UNO'], array_column($response->json('data.enterprises'), 'name'));
    }

    public function test_without_the_permission_a_enterprise_cannot_be_created(): void
    {
        $this->acting(['enterprises.all']);

        $this->postJson('/api/enterprises/store', $this->enterprisePayload())->assertForbidden();
    }

    // ---------------- Sedes ----------------

    public function test_a_headquarter_is_created_under_a_enterprise(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise))->assertCreated();

        $headquarter = Headquarter::where('enterprise_id', $enterprise->id)->firstOrFail();
        $this->assertSame('N', $headquarter->code);
        $this->assertSame('ZTEST NACIONAL', $headquarter->name);
    }

    public function test_the_code_and_name_are_unique_inside_the_enterprise_but_not_across_enterprises(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $other = $this->makeEnterprise(['document' => '900999999']);
        $this->makeHeadquarter($enterprise);

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name']);

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($other))->assertCreated();
    }

    public function test_the_neighborhood_is_required_and_the_phone_is_optional(): void
    {
        $this->acting();
        $without_phone = ['phone_country_id' => null, 'phone' => null];

        $this->postJson('/api/enterprises/store', $this->enterprisePayload(['neighborhood' => null]))->assertStatus(422)->assertJsonValidationErrors('neighborhood');
        $this->postJson('/api/enterprises/store', $this->enterprisePayload($without_phone + ['email' => null]))->assertCreated();

        $enterprise = Enterprise::where('document', '900123456')->firstOrFail();
        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise, ['neighborhood' => null]))->assertStatus(422)->assertJsonValidationErrors('neighborhood');
        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise))->assertCreated();

        $headquarter = Headquarter::where('enterprise_id', $enterprise->id)->firstOrFail();
        $this->putJson('/api/enterprises/headquarters/update/'.$headquarter->id, $without_phone)->assertOk();
        $this->assertNull($headquarter->fresh()->phone_country_id);

        // Un número sin indicativo no se acepta
        $this->putJson('/api/enterprises/headquarters/update/'.$headquarter->id, ['phone_country_id' => null, 'phone' => '3001112233'])->assertStatus(422)->assertJsonValidationErrors('phone_country_id');
    }

    public function test_the_code_must_be_uppercase(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise, ['code' => 'n']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_a_headquarter_cannot_be_created_in_a_deleted_enterprise(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $enterprise->delete();

        $this->postJson('/api/enterprises/headquarters/store', $this->headquarterPayload($enterprise))
            ->assertStatus(422)
            ->assertJsonValidationErrors('enterprise_id');
    }

    public function test_editing_a_headquarter_to_a_taken_code_is_rejected(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $this->makeHeadquarter($enterprise);
        $second = $this->makeHeadquarter($enterprise, ['code' => 'M', 'name' => 'ZTEST MEDELLIN']);

        $this->putJson("/api/enterprises/headquarters/update/{$second->id}", ['code' => 'N'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_a_headquarter_keeps_its_own_code_when_other_fields_change(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $headquarter = $this->makeHeadquarter($enterprise);

        $this->putJson("/api/enterprises/headquarters/update/{$headquarter->id}", ['name' => 'ZTEST OTRO NOMBRE', 'code' => 'N'])->assertOk();

        $fresh = $headquarter->fresh();
        $this->assertSame('ZTEST OTRO NOMBRE', $fresh->name);
        $this->assertSame('N', $fresh->code);
    }

    public function test_editing_a_headquarter_without_changes_is_rejected(): void
    {
        $this->acting();
        $headquarter = $this->makeHeadquarter($this->makeEnterprise());

        $this->putJson("/api/enterprises/headquarters/update/{$headquarter->id}", ['name' => $headquarter->name])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields');
    }

    public function test_a_headquarter_is_deleted_and_restored(): void
    {
        $this->acting();
        $headquarter = $this->makeHeadquarter($this->makeEnterprise());

        $this->deleteJson("/api/enterprises/headquarters/delete/{$headquarter->id}")->assertOk();
        $this->assertSoftDeleted('headquarters', ['id' => $headquarter->id]);

        $this->patchJson("/api/enterprises/headquarters/restore/{$headquarter->id}")->assertOk();
        $this->assertNotSoftDeleted('headquarters', ['id' => $headquarter->id]);
    }

    public function test_a_headquarter_cannot_be_restored_while_its_enterprise_is_deleted(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $headquarter = $this->makeHeadquarter($enterprise);
        $headquarter->delete();
        $enterprise->delete();

        $this->patchJson("/api/enterprises/headquarters/restore/{$headquarter->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('id');
    }

    public function test_headquarters_are_filtered_by_enterprise(): void
    {
        $this->acting();
        $enterprise = $this->makeEnterprise();
        $other = $this->makeEnterprise(['document' => '900999999']);
        $this->makeHeadquarter($enterprise);
        $this->makeHeadquarter($other, ['code' => 'M', 'name' => 'ZTEST OTRA']);

        $response = $this->getJson("/api/enterprises/headquarters/all?with_trashed=0&enterprise_id={$enterprise->id}")->assertOk();

        $this->assertSame(['ZTEST NACIONAL'], array_column($response->json('data.headquarters'), 'name'));
    }

    public function test_the_changes_of_a_enterprise_are_audited(): void
    {
        $this->acting(array_merge(self::ALL_PERMISSIONS, ['enterprises.audit']));
        $enterprise = $this->makeEnterprise();

        $this->putJson("/api/enterprises/update/{$enterprise->id}", ['trade_name' => 'ZTEST AUDITADO'])->assertOk();

        $this->assertTrue($enterprise->audits()->where('event', 'updated')->exists());
    }
}
