<?php

namespace Tests\Feature;

use App\Services\ContactValidationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El teléfono muestra un solo mensaje con la causa real: falta el indicativo, falta el número o faltan ambos.
 */
class PersonPhoneMessagesTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private function phoneErrors(array $data): array
    {
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');

        $errors = $this->postJson('/api/people/store', $data)->assertStatus(422)->json('errors');

        return [
            'phone' => $errors['phone'] ?? null,
            'phone_country_id' => $errors['phone_country_id'] ?? null,
        ];
    }

    public function test_missing_indicative_and_number_show_a_single_message(): void
    {
        $errors = $this->phoneErrors([]);

        $this->assertSame([ContactValidationService::PHONE_BOTH_REQUIRED], $errors['phone']);
        $this->assertNull($errors['phone_country_id']);
    }

    public function test_a_number_without_indicative_says_the_indicative_is_missing(): void
    {
        $errors = $this->phoneErrors(['phone' => '12']);

        $this->assertSame([ContactValidationService::PHONE_COUNTRY_REQUIRED], $errors['phone_country_id']);
        $this->assertNull($errors['phone']);
    }

    public function test_an_indicative_without_number_says_the_number_is_missing(): void
    {
        $errors = $this->phoneErrors(['phone_country_id' => $this->country()->id]);

        $this->assertSame([ContactValidationService::PHONE_REQUIRED], $errors['phone']);
        $this->assertNull($errors['phone_country_id']);
    }
}
