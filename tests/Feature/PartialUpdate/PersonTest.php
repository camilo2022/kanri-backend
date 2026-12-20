<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\City;
use App\Models\Country;
use App\Models\Person;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Editar una persona enviando solo lo que cambia: un campo que no llega nunca queda en 0 ni en null.
 */
class PersonTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function edit(Person $person, array $data)
    {
        return $this->putJson($this->updateUri('Person', $person), $data);
    }

    private function attributes(Person $person): array
    {
        $attributes = $person->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function changed(array $before, Person $person): array
    {
        return array_keys(array_diff_assoc($this->attributes($person), $before));
    }

    public static function singleFields(): array
    {
        $fields = ['document_type_id', 'document', 'names', 'last_names', 'gender_id', 'birth_date', 'blood_type_id', 'email', 'address', 'neighborhood', 'phone'];

        return array_combine($fields, array_map(fn ($field) => [$field], $fields));
    }

    #[DataProvider('singleFields')]
    public function test_a_single_field_changes_only_that_column_and_the_other_ones_stay_as_they_were(string $field): void
    {
        $person = $this->person();
        $this->actingAsUpdater('Person');
        $before = $this->attributes($person);

        $new = match ($field) {
            'document_type_id' => $this->documentType('ZTEST OTRO DOCUMENTO'),
            'document' => '98765432',
            'names' => 'Nuevo Nombre',
            'last_names' => 'Nuevo Apellido',
            'gender_id' => $this->catalog('Gender', 'ZTEST GENERO NUEVO'),
            'birth_date' => '1985-01-02',
            'blood_type_id' => $this->catalog('BloodType', 'ZTEST SANGRE NUEVA'),
            'email' => 'nuevo@prueba.test',
            'address' => 'Carrera 9 # 8-7',
            'neighborhood' => 'NORTE',
            'phone' => '3109998877',
        };

        $this->edit($person, [$field => $new])->assertOk();

        $this->assertSame([$field], $this->changed($before, $person), "Persona: al enviar solo {$field}");

        foreach ($this->attributes($person) as $column => $value) {
            if ($column !== $field && ! in_array($column, ['deleted_at'], true)) {
                $this->assertSame($before[$column] ?? null, $value, "Persona: {$column} cambió al enviar solo {$field}");
            }
        }
    }

    public function test_the_location_is_a_pair_and_the_phone_country_requires_the_phone(): void
    {
        $person = $this->person();
        $other = $this->country();
        $this->actingAsUpdater('Person');
        $before = $this->attributes($person);

        $this->edit($person, ['location_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors(['location_type']);
        $this->edit($person, ['location_type' => 'country'])->assertStatus(422)->assertJsonValidationErrors(['location_id']);
        $this->edit($person, ['location_type' => '', 'location_id' => ''])->assertStatus(422)->assertJsonValidationErrors(['location_type', 'location_id']);
        $this->assertSame($before, $this->attributes($person));

        $this->edit($person, ['location_type' => 'country', 'location_id' => $other->id])->assertOk();
        $this->assertSame([], array_diff(['location_id'], $this->changed($before, $person)));
        $this->assertSame($before['phone'], $this->attributes($person)['phone']);

        $this->edit($person, ['phone_country_id' => $other->id])->assertStatus(422)->assertJsonValidationErrors(['phone']);
        $this->edit($person, ['phone_country_id' => $other->id, 'phone' => '3105556677'])->assertOk();
        $this->assertSame($other->id, $person->fresh()->phone_country_id);
    }

    public function test_the_phone_is_checked_against_the_stored_country_and_the_document_against_the_stored_type(): void
    {
        $person = $this->person();
        $this->actingAsUpdater('Person');

        $this->edit($person, ['phone' => '12345'])->assertStatus(422)->assertJsonValidationErrors(['phone']);
        $this->edit($person, ['document' => 'ABC'])->assertStatus(422)->assertJsonValidationErrors(['document']);
        $strict = $this->documentType('ZTEST SOLO LETRAS', '/^[A-Z]+$/');
        $this->edit($person, ['document_type_id' => $strict])->assertStatus(422)->assertJsonValidationErrors(['document']);
        $this->edit($person, ['document_type_id' => $strict, 'document' => 'ABCDEF'])->assertOk();

        $without_rules = $this->country(null);
        $this->edit($person, ['phone_country_id' => $without_rules->id, 'phone' => '3001234567'])->assertStatus(422)->assertJsonValidationErrors(['phone']);
    }

    public function test_the_location_must_be_the_last_level(): void
    {
        $person = $this->person();
        $country = $this->country();
        $department = $this->department($country);
        $city = $this->city($department);
        $this->actingAsUpdater('Person');

        $this->edit($person, ['location_type' => 'country', 'location_id' => $country->id])->assertStatus(422)->assertJsonValidationErrors(['location_id']);
        $this->edit($person, ['location_type' => 'department', 'location_id' => $department->id])->assertStatus(422)->assertJsonValidationErrors(['location_id']);
        $this->edit($person, ['location_type' => 'city', 'location_id' => $city->id])->assertOk();
        $this->assertSame(City::class, $person->fresh()->location_type);
        $this->assertSame($city->id, $person->fresh()->location_id);
    }

    public function test_optional_fields_can_be_cleared_and_the_others_cannot(): void
    {
        $person = $this->person();
        $this->actingAsUpdater('Person');

        $this->edit($person, ['email' => null])->assertOk();
        $this->assertNull($person->fresh()->email);
        $this->edit($person, ['neighborhood' => ''])->assertOk();
        $this->assertNull($person->fresh()->neighborhood);

        foreach (['document_type_id', 'document', 'names', 'last_names', 'gender_id', 'birth_date', 'blood_type_id', 'address', 'phone_country_id', 'phone'] as $field) {
            $before = $this->attributes($person);

            $this->edit($person, [$field => ''])->assertStatus(422)->assertJsonValidationErrors([$field]);

            $this->assertSame($before, $this->attributes($person), "Persona: {$field} vacío cambió algo");
        }
    }

    public function test_document_and_email_are_unique_but_not_against_the_person_itself(): void
    {
        $person = $this->person();
        $other = $this->person(['document' => '55555555', 'email' => 'otra@prueba.test']);
        $this->actingAsUpdater('Person');

        $this->edit($person, ['document' => '55555555'])->assertStatus(422)->assertJsonValidationErrors(['document']);
        $this->edit($person, ['email' => 'otra@prueba.test'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->edit($person, ['document' => $person->document, 'names' => 'Otro Nombre'])->assertOk();
    }

    public function test_no_fields_and_unchanged_values_are_reported_and_the_audit_only_shows_what_changed(): void
    {
        $person = $this->person();
        $this->actingAsUpdater('Person');

        $this->edit($person, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($person, ['names' => ' Persona Prueba ', 'phone' => '3001234567', 'location_type' => 'country', 'location_id' => $person->location_id])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->edit($person, ['address' => 'Otra dirección 1'])->assertOk();

        $audit = $person->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['address'], array_keys($audit->new_values));
    }

    public function test_the_photo_alone_is_saved_and_nothing_else_changes(): void
    {
        Storage::fake('public');
        $person = $this->person();
        $this->actingAsUpdater('Person');
        $before = $this->attributes($person);

        $this->post($this->updateUri('Person', $person), [
            '_method' => 'PUT',
            'photo' => UploadedFile::fake()->image('foto.png', 100, 100),
            'photo_type_id' => 1,
            'photo_subtype_id' => 16,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame($before, $this->attributes($person));
        $this->assertNotNull($person->fresh()->photo);
    }

    public function test_a_new_photo_is_recorded_in_the_same_audit_as_the_other_changes(): void
    {
        Storage::fake('public');
        $person = $this->person();
        $this->actingAsUpdater('Person');

        $this->post($this->updateUri('Person', $person), [
            '_method' => 'PUT',
            'address' => 'CALLE NUEVA 1',
            'photo' => UploadedFile::fake()->image('foto.png', 100, 100),
            'photo_type_id' => 1,
            'photo_subtype_id' => 16,
        ], ['Accept' => 'application/json'])->assertOk();

        $audit = $person->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['address', 'photo'], array_keys($audit->new_values));
        $this->assertSame('Cambiada', $audit->new_values['photo']);
    }

    public function test_a_photo_alone_leaves_its_own_audit(): void
    {
        Storage::fake('public');
        $person = $this->person();
        $this->actingAsUpdater('Person');

        $this->post($this->updateUri('Person', $person), [
            '_method' => 'PUT',
            'photo' => UploadedFile::fake()->image('foto.png', 100, 100),
            'photo_type_id' => 1,
            'photo_subtype_id' => 16,
        ], ['Accept' => 'application/json'])->assertOk();

        $audit = $person->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['photo' => 'Cambiada'], $audit->new_values);
    }

    public function test_replacing_a_photo_shows_that_there_was_one_before_and_the_field_is_named(): void
    {
        Storage::fake('public');
        $person = $this->person();
        $this->actingAsUpdater('Person');
        $body = ['_method' => 'PUT', 'photo_type_id' => 1, 'photo_subtype_id' => 16];

        $this->post($this->updateUri('Person', $person), $body + ['photo' => UploadedFile::fake()->image('uno.png', 100, 100)], ['Accept' => 'application/json'])->assertOk();
        $this->post($this->updateUri('Person', $person), $body + ['photo' => UploadedFile::fake()->image('dos.png', 100, 100)], ['Accept' => 'application/json'])->assertOk();

        $audit = $person->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['photo' => 'Asignada'], $audit->old_values);
        $this->assertSame(['photo' => 'Cambiada'], $audit->new_values);
        $this->assertSame('Foto', AuditChanges::label('people', 'photo'));
    }

    public function test_the_full_body_the_screen_used_to_send_still_works(): void
    {
        $person = $this->person();
        $country = Country::find($person->location_id);
        $this->actingAsUpdater('Person');

        $this->edit($person, [
            'document_type_id' => $person->document_type_id,
            'document' => $person->document,
            'names' => 'NOMBRE COMPLETO',
            'last_names' => $person->last_names,
            'gender_id' => $person->gender_id,
            'birth_date' => '1990-05-20',
            'blood_type_id' => $person->blood_type_id,
            'email' => $person->email,
            'location_type' => 'country',
            'location_id' => $country->id,
            'address' => $person->address,
            'neighborhood' => $person->neighborhood,
            'phone_country_id' => $person->phone_country_id,
            'phone' => $person->phone,
        ])->assertOk();

        $this->assertSame('NOMBRE COMPLETO', $person->fresh()->names);
    }
}
