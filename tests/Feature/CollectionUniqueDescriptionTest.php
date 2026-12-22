<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La descripción de la colección es única, al editar se conserva la propia.
 */
class CollectionUniqueDescriptionTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function collection(string $name, string $description, string $code): object
    {
        return $this->make('Collection', ['name' => $name, 'description' => $description, 'settings' => ['code' => $code, 'start_date' => '2091-01-01', 'end_date' => '2091-12-31']]);
    }

    public function test_description_must_be_unique_on_store_and_update(): void
    {
        $this->collection('ZTESTCOLUNO', 'ZTEST COLECCION UNO', 'ZCU1');
        $other = $this->make('Collection', ['name' => 'ZTESTCOLDOS', 'description' => 'ZTEST COLECCION DOS', 'settings' => ['code' => 'ZCU2', 'start_date' => '2090-01-01', 'end_date' => '2090-12-31']]);

        $this->actingAs($this->makeUser(['collections.store']), 'sanctum');

        $this->postJson('/api/collections/store', [
            'name' => 'ZTESTCOLTRES', 'description' => 'ZTEST COLECCION UNO',
            'settings' => ['code' => 'ZCU3', 'start_date' => '2092-01-01', 'end_date' => '2092-12-31'],
        ])->assertStatus(422)->assertJsonValidationErrors(['description']);

        $this->actingAsUpdater('Collection');

        $this->putJson($this->updateUri('Collection', $other), ['description' => 'ZTEST COLECCION UNO'])
            ->assertStatus(422)->assertJsonValidationErrors(['description']);

        $this->putJson($this->updateUri('Collection', $other), [
            'description' => 'ZTEST COLECCION DOS',
            'settings' => ['code' => 'ZCU2', 'start_date' => '2090-01-01', 'end_date' => '2090-11-30'],
        ])->assertOk();
    }
}
