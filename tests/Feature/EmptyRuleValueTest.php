<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un campo de regla borrado en la pantalla llega como «regex:» sin valor: se trata como si no viniera.
 */
class EmptyRuleValueTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function setting(int $id, array $rules)
    {
        return $this->putJson('/api/typification/supply_types/setting/'.$id, [
            'settings' => ['form' => [['field' => 'nota', 'label' => 'NOTA', 'type' => 'text', 'rules' => $rules]]],
        ]);
    }

    public function test_an_empty_regex_rule_is_ignored_and_an_invalid_one_is_still_rejected(): void
    {
        $this->actingAs($this->makeUser(['supply_types.settings']), 'sanctum');
        $supply_type = $this->make('SupplyType', ['name' => 'ZTEST TIPO INSUMO', 'description' => 'ZTEST', 'settings' => ['form' => []]]);

        $this->setting($supply_type->id, ['required', 'regex:([a-'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['settings.form.0.rules.regex' => 'Debe ser una expresión regular válida.']);

        $this->setting($supply_type->id, ['required', 'regex:', 'min:', 'max:'])->assertSuccessful();

        $this->assertSame(['required'], $supply_type->fresh()->settings->form[0]->rules);
    }
}
