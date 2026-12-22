<?php

namespace Tests\Feature;

use App\Models\Gender;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La descripción de un género es única con la regla `unique` (los selectores muestran la descripción).
 */
class GenderDescriptionUniqueTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_creating_a_gender_with_a_description_already_used_is_rejected(): void
    {
        $this->actingAs($this->makeUser(['genders.store']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST DESCRIPCION UNICA']);

        $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => 'ZTEST DESCRIPCION UNICA'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description']);

        $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => 'ZTEST OTRA DESCRIPCION'])->assertSuccessful();
    }

    public function test_a_deactivated_gender_still_holds_its_description(): void
    {
        $this->actingAs($this->makeUser(['genders.store']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST DESACTIVADA'])->delete();

        $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => 'ZTEST DESACTIVADA'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description']);
    }

    public function test_editing_a_gender_cannot_take_the_description_of_another_but_keeps_its_own(): void
    {
        $this->actingAs($this->makeUser(['genders.update']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST PRIMERA']);
        $second = $this->make('Gender', ['name' => 'ZTESTB', 'description' => 'ZTEST SEGUNDA']);

        $this->putJson("/api/genders/update/{$second->id}", ['description' => 'ZTEST PRIMERA'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['description']);

        $this->putJson("/api/genders/update/{$second->id}", ['name' => 'ZTESTC', 'description' => 'ZTEST SEGUNDA'])->assertSuccessful();
        $this->assertSame('ZTESTC', Gender::find($second->id)->name);
    }
}
