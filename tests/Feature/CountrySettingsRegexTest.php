<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Validaciones del teléfono de un país: una expresión vacía da un solo mensaje, y una sin barras se rechaza.
 */
class CountrySettingsRegexTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    public function test_an_empty_regex_gives_one_message_and_one_without_slashes_is_rejected(): void
    {
        $this->actingAs($this->makeUser(['locations.countries.settings']), 'sanctum');
        $country = $this->country();

        $send = fn ($regex) => $this->putJson('/api/locations/countries/settings/'.$country->id, ['settings' => ['validations' => [
            ['id' => 1, 'regex' => $regex, 'message' => 'Debe empezar por 3.', 'created_at' => now()->toDateString()],
        ]]]);

        $empty = $send('')->assertStatus(422);
        $this->assertCount(1, $empty->json()['errors']['settings.validations.0.regex']);
        $send('^[a-zA-Z]+$')->assertStatus(422)->assertJsonValidationErrors(['settings.validations.0.regex']);
        $send('/^3\d{9}$/')->assertSuccessful();
    }
}
