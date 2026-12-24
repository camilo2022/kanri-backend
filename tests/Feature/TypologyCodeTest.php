<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El código de una tipología no se repite entre tipologías, contando las desactivadas; al editar se ignora la propia.
 */
class TypologyCodeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_code_cannot_repeat_even_in_deactivated_typologies_and_the_own_record_is_ignored(): void
    {
        $this->actingAs($this->makeUser(['typologies.store', 'typologies.update']), 'sanctum');
        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST']);
        $typology = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA', 'description' => 'ZTEST', 'settings' => ['code' => '9871']]);
        $other = $this->make('Typology', ['name' => 'ZTEST OTRA', 'description' => 'ZTEST OTRA', 'settings' => ['code' => '9872']]);

        $body = fn ($name, $code) => ['name' => $name, 'description' => $name, 'settings' => ['code' => $code], 'processes' => [$process->id]];

        $this->postJson('/api/typification/typologies/store', $body('ZTEST NUEVA', '9871'))->assertStatus(422)->assertJsonValidationErrors(['settings.code' => 'Ya está registrado.']);

        $typology->delete();
        $this->postJson('/api/typification/typologies/store', $body('ZTEST NUEVA', '9871'))->assertStatus(422)->assertJsonValidationErrors(['settings.code' => 'Ya está registrado.']);

        $this->postJson('/api/typification/typologies/store', $body('ZTEST NUEVA', '9873'))->assertSuccessful();

        $this->putJson('/api/typification/typologies/update/'.$other->id, ['settings' => ['code' => '9871']])->assertStatus(422)->assertJsonValidationErrors(['settings.code' => 'Ya está registrado.']);
        $this->putJson('/api/typification/typologies/update/'.$other->id, ['name' => 'ZTEST OTRA B', 'settings' => ['code' => '9872']])->assertSuccessful();
    }
}
