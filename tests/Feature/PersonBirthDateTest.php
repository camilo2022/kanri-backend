<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La fecha de nacimiento exige mayoría de edad y no más de 90 años, con el mensaje en el campo.
 */
class PersonBirthDateTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private function birthDateErrors(string $date): ?array
    {
        $this->actingAs($this->makeUser(['people.store']), 'sanctum');

        return $this->postJson('/api/people/store', ['birth_date' => $date])->assertStatus(422)->json('errors.birth_date');
    }

    public function test_a_minor_is_rejected_with_a_clear_message(): void
    {
        $this->assertSame(['La persona debe ser mayor de edad.'], $this->birthDateErrors(now()->subYears(17)->format('Y-m-d')));
    }

    public function test_a_date_older_than_ninety_years_is_rejected(): void
    {
        $this->assertSame(['La fecha de nacimiento no puede ser de hace más de 90 años.'], $this->birthDateErrors(now()->subYears(91)->format('Y-m-d')));
    }

    public function test_an_adult_date_passes_the_rule(): void
    {
        $this->assertNull($this->birthDateErrors(now()->subYears(30)->format('Y-m-d')));
    }
}
