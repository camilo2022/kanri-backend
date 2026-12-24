<?php

namespace Tests\Feature;

use App\Models\Gender;
use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Desactivar un catálogo no es restrictivo: lo que ya lo tiene lo sigue mostrando y puede conservarlo al editar; otro
 * desactivado se rechaza y un registro nuevo solo usa los activos.
 */
class DeactivatedCatalogTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    public function test_a_person_keeps_showing_and_keeping_a_deactivated_catalog_but_cannot_take_another_deactivated_one(): void
    {
        $person = $this->person();
        $this->actingAsUpdater('Person');

        Gender::find($person->gender_id)->delete();
        $other = $this->catalog('Gender', 'ZTEST OTRO GENERO');
        Gender::find($other)->delete();

        $this->assertNotNull(Person::find($person->id)->gender);

        $this->putJson($this->updateUri('Person', $person), ['gender_id' => $person->gender_id, 'names' => 'Otro Nombre'])->assertOk();
        $this->putJson($this->updateUri('Person', $person), ['gender_id' => $other])->assertStatus(422)->assertJsonValidationErrors(['gender_id']);

        $active = $this->catalog('Gender', 'ZTEST GENERO ACTIVO');
        $this->putJson($this->updateUri('Person', $person), ['gender_id' => $active])->assertOk();
        $this->assertSame($active, Person::find($person->id)->gender_id);
    }
}
