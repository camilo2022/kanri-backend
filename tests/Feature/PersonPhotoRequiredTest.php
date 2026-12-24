<?php

namespace Tests\Feature;

use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La foto de una persona es obligatoria al crearla y la entrada de creación del historial la menciona.
 */
class PersonPhotoRequiredTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    public function test_creating_a_person_without_photo_is_rejected(): void
    {
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');

        $this->postJson('/api/people/store', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);
    }

    public function test_the_creation_audit_mentions_the_photo(): void
    {
        config(['audit.console' => true]);
        Storage::fake('public');
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');
        $country = $this->country();

        $response = $this->post('/api/people/store', [
            'document_type_id' => $this->documentType('ZTEST CC FOTO'),
            'document' => (string) random_int(1000000, 99999999),
            'names' => 'Persona Foto',
            'last_names' => 'Prueba',
            'gender_id' => $this->catalog('Gender', 'ZTEST GENERO FOTO'),
            'birth_date' => '1990-05-20',
            'blood_type_id' => $this->catalog('BloodType', 'ZTEST SANGRE FOTO'),
            'address' => 'Calle 1 # 2-3',
            'phone_country_id' => $country->id,
            'phone' => '3001234567',
            'location_type' => 'country',
            'location_id' => $country->id,
            'photo' => UploadedFile::fake()->image('foto.png', 100, 100),
            'photo_type_id' => 1,
            'photo_subtype_id' => 16,
        ], ['Accept' => 'application/json'])->assertCreated();

        $person_id = $response->json('data.person.id');
        $audit = Audit::where('auditable_type', Person::class)->where('auditable_id', $person_id)->where('event', 'created')->firstOrFail();

        $this->assertSame('Asignada', $audit->new_values['photo']);
    }
}
