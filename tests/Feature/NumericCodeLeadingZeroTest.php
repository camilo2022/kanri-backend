<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un código numérico no empieza por cero: «01006» no se acepta si «1006» es un código válido y distinto.
 */
class NumericCodeLeadingZeroTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_code_with_leading_zero_is_rejected_on_store(): void
    {
        $this->actingAs($this->makeUser(['garment_types.store']), 'sanctum');

        $this->postJson('/api/typification/garment_types/store', [
            'name' => 'ZTESTPRENDA', 'description' => 'ZTESTPRENDA', 'settings' => ['code' => '01006'],
        ])->assertStatus(422)->assertJsonValidationErrors(['settings.code' => 'No puede empezar con cero.']);

        $this->postJson('/api/typification/garment_types/store', [
            'name' => 'ZTESTPRENDA', 'description' => 'ZTESTPRENDA', 'settings' => ['code' => '97531'],
        ])->assertSuccessful();
    }
}
