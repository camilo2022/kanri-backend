<?php

namespace Tests\Feature;

use App\Models\Gender;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La descripción de un género es única, sin importar mayúsculas ni espacios (los selectores muestran la descripción).
 */
class GenderDescriptionUniqueTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private const MESSAGE = 'Ya existe un registro con esta descripción.';

    public function test_creating_a_gender_with_a_description_already_used_is_rejected(): void
    {
        $this->actingAs($this->makeUser(['genders.store']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST DESCRIPCION UNICA']);

        foreach (['ZTEST DESCRIPCION UNICA', 'ZTEST  DESCRIPCION   UNICA'] as $description) {
            $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => $description])
                ->assertStatus(422)
                ->assertJsonPath('errors.description.0', self::MESSAGE);
        }

        $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => 'ZTEST OTRA DESCRIPCION'])->assertSuccessful();
    }

    public function test_a_deactivated_gender_still_holds_its_description(): void
    {
        $this->actingAs($this->makeUser(['genders.store']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST DESACTIVADA'])->delete();

        $this->postJson('/api/genders/store', ['name' => 'ZTESTB', 'description' => 'ZTEST DESACTIVADA'])
            ->assertStatus(422)
            ->assertJsonPath('errors.description.0', self::MESSAGE);
    }

    public function test_editing_a_gender_cannot_take_the_description_of_another_but_keeps_its_own(): void
    {
        $this->actingAs($this->makeUser(['genders.update']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST PRIMERA']);
        $second = $this->make('Gender', ['name' => 'ZTESTB', 'description' => 'ZTEST SEGUNDA']);

        $this->putJson("/api/genders/update/{$second->id}", ['description' => 'ZTEST PRIMERA'])
            ->assertStatus(422)
            ->assertJsonPath('errors.description.0', self::MESSAGE);

        $this->putJson("/api/genders/update/{$second->id}", ['name' => 'ZTESTC', 'description' => 'ZTEST SEGUNDA'])->assertSuccessful();
        $this->assertSame('ZTESTC', Gender::find($second->id)->name);
    }

    public function test_a_gender_that_already_shares_its_description_can_keep_it_while_other_data_changes(): void
    {
        $this->actingAs($this->makeUser(['genders.update']), 'sanctum');
        $this->make('Gender', ['name' => 'ZTESTA', 'description' => 'ZTEST REPETIDA']);
        $second = $this->make('Gender', ['name' => 'ZTESTB', 'description' => 'ZTEST REPETIDA']);

        $this->putJson("/api/genders/update/{$second->id}", ['name' => 'ZTESTC', 'description' => 'ZTEST REPETIDA'])->assertSuccessful();
    }
}
