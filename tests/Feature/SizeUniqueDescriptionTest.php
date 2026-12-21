<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La descripción de la talla es única, sin importar mayúsculas ni espacios repetidos; al editar se conserva la propia.
 */
class SizeUniqueDescriptionTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_description_must_be_unique_on_store_and_update(): void
    {
        $this->make('Size', ['name' => 'ZTESTUNO', 'description' => 'ZTEST LARGO 10CM', 'settings' => ['code' => 'ZTU1', 'finished_product' => false]]);
        $other = $this->make('Size', ['name' => 'ZTESTDOS', 'description' => 'ZTEST OTRO', 'settings' => ['code' => 'ZTU2', 'finished_product' => false]]);

        $this->actingAs($this->makeUser(['sizes.store']), 'sanctum');

        $this->postJson('/api/sizes/store', [
            'name' => 'ZTESTTRES', 'description' => 'ztest  largo 10cm',
            'settings' => ['code' => 'ZTU3', 'finished_product' => false],
        ])->assertStatus(422)->assertJsonValidationErrors(['description']);

        $this->actingAsUpdater('Size');

        $this->putJson($this->updateUri('Size', $other), ['description' => 'ZTEST LARGO 10CM'])
            ->assertStatus(422)->assertJsonValidationErrors(['description']);

        $this->putJson($this->updateUri('Size', $other), ['description' => 'ZTEST OTRO DISTINTO'])->assertOk();
    }

    public function test_description_ignores_accents_like_the_name_does(): void
    {
        $this->make('Size', ['name' => 'ZTESTACENTO', 'description' => 'ZTEST CLÁSICO', 'settings' => ['code' => 'ZTA1', 'finished_product' => false]]);
        $this->actingAs($this->makeUser(['sizes.store']), 'sanctum');

        $this->postJson('/api/sizes/store', [
            'name' => 'ZTESTACENTO2', 'description' => 'ZTEST CLASICO',
            'settings' => ['code' => 'ZTA2', 'finished_product' => false],
        ])->assertStatus(422)->assertJsonValidationErrors(['description']);
    }
}
