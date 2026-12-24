<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El código de la talla tiene un largo máximo al crear y al editar.
 */
class SizeCodeMaxLengthTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_code_longer_than_ten_characters_is_rejected_on_store_and_update(): void
    {
        $store = $this->makeUser(['sizes.store']);
        $this->actingAs($store, 'sanctum');

        $long = str_repeat('Z', 11);

        $this->postJson('/api/sizes/store', [
            'name' => 'ZTESTLARGO', 'description' => 'ZTESTLARGO',
            'settings' => ['code' => $long, 'finished_product' => false],
        ])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);

        $size = $this->make('Size', ['name' => 'ZTESTCORTO', 'description' => 'ZTESTCORTO', 'settings' => ['code' => 'ZT10', 'finished_product' => false]]);
        $this->actingAsUpdater('Size');

        $this->putJson($this->updateUri('Size', $size), [
            'settings' => ['code' => $long, 'finished_product' => false],
        ])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);

        $this->putJson($this->updateUri('Size', $size), [
            'settings' => ['code' => str_repeat('Z', 10), 'finished_product' => false],
        ])->assertOk();
    }
}
