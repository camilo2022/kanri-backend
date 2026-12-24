<?php

namespace Tests\Feature;

use App\Models\WashTone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un tono de lavado que está en las condiciones de un subproceso activo no se puede desactivar.
 */
class WashToneDeleteInUseTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function tone(string $name): WashTone
    {
        return $this->make('WashTone', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['code' => '97531']]);
    }

    public function test_a_tone_in_the_conditions_of_a_subprocess_cannot_be_deactivated(): void
    {
        $this->actingAs($this->makeUser(['wash_tones.delete']), 'sanctum');
        $tone = $this->tone('ZTEST TONO EN USO');
        $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO CON TONO', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => true, 'in_production_order' => false,
            'next_conditions' => ['1301' => ['wash_tone_ids' => [(string) $tone->id], 'except' => false, 'returns' => false]],
        ]]);

        $this->deleteJson('/api/wash_tones/delete/'.$tone->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id' => 'No se puede desactivar: este tono está en las condiciones de ZTEST SUBPROCESO CON TONO. Quítalo primero de ahí.']);

        $this->assertNull(WashTone::find($tone->id)->deleted_at);
    }

    public function test_a_tone_without_use_is_deactivated(): void
    {
        $this->actingAs($this->makeUser(['wash_tones.delete']), 'sanctum');
        $tone = $this->tone('ZTEST TONO LIBRE');
        $other = $this->tone('ZTEST OTRO TONO');
        $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO OTRO TONO', 'description' => 'ZTEST', 'settings' => [
            'operations' => false, 'in_technical_sheet' => true, 'in_production_order' => false,
            'next_conditions' => ['1301' => ['wash_tone_ids' => [$other->id], 'except' => false, 'returns' => false]],
        ]]);

        $this->deleteJson('/api/wash_tones/delete/'.$tone->id)->assertSuccessful();

        $this->assertNotNull(WashTone::withTrashed()->find($tone->id)->deleted_at);
    }
}
