<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Al editar, el código repetido se avisa junto con el nombre y la descripción repetidos, igual que al crear.
 */
class UpdateReportsAllDuplicatesTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_duplicate_name_description_and_code_are_reported_together(): void
    {
        $first = $this->make('GarmentType', ['name' => 'ZTESTPRENDAUNO', 'description' => 'ZTESTPRENDAUNO', 'settings' => ['code' => '97531']]);
        $second = $this->make('GarmentType', ['name' => 'ZTESTPRENDADOS', 'description' => 'ZTESTPRENDADOS', 'settings' => ['code' => '97532']]);
        $this->actingAsUpdater('GarmentType');

        $this->putJson($this->updateUri('GarmentType', $second), [
            'name' => $first->name,
            'description' => $first->description,
            'settings' => ['code' => '97531'],
        ])->assertStatus(422)->assertJsonValidationErrors(['name', 'description', 'settings.code']);
    }
}
