<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Item;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Si el nombre no cumple su formato, la descripción y el código también salen con error, cada uno con su mensaje.
 */
class CollectionInvalidNameFormatTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function formats(): void
    {
        $item = Item::find(Collection::ITEM_ID);
        $settings = json_decode(json_encode($item->settings), true);
        $settings['formats'] = [
            'name' => ['regex' => '/^C(?<numero>\d)(?<anio>(?:19|20)\d{2})$/', 'message' => 'Nombre inválido.'],
            'description' => ['regex' => '/^.+ {anio}$/', 'message' => 'Descripción inválida.'],
            'code' => ['regex' => '/^0{numero}{anio}$/', 'message' => 'Código inválido.'],
        ];
        $item->settings = $settings;
        $item->save();
    }

    public function test_store_with_an_invalid_name_also_reports_description_and_code(): void
    {
        $this->formats();
        $this->actingAs($this->makeUser(['collections.store']), 'sanctum');

        $this->postJson('/api/collections/store', [
            'name' => 'MAL', 'description' => 'ZTEST SIN AÑO',
            'settings' => ['code' => 'ZIN1', 'start_date' => '2093-01-01', 'end_date' => '2093-12-31'],
        ])->assertStatus(422)->assertJsonValidationErrors([
            'name' => 'Nombre inválido.',
            'description' => 'Descripción inválida.',
            'settings.code' => 'Código inválido.',
        ]);
    }

    public function test_update_with_only_an_invalid_name_also_reports_description_and_code(): void
    {
        $this->formats();
        $collection = $this->make('Collection', ['name' => 'C12090', 'description' => 'ZTEST DESCRIPCION 2090', 'settings' => ['code' => '012090', 'start_date' => '2094-01-01', 'end_date' => '2094-12-31']]);
        $this->actingAsUpdater('Collection');

        $this->putJson($this->updateUri('Collection', $collection), ['name' => 'MAL'])
            ->assertStatus(422)->assertJsonValidationErrors([
                'name' => 'Nombre inválido.',
                'description' => 'Descripción inválida.',
                'settings.code' => 'Código inválido.',
            ]);
    }

    public function test_an_old_record_with_an_invalid_name_stays_editable_when_the_name_does_not_change(): void
    {
        $this->formats();
        $collection = $this->make('Collection', ['name' => 'NO APLICA ZTEST', 'description' => 'ZTEST ANTIGUA', 'settings' => ['code' => 'ZOLD', 'start_date' => '2095-01-01', 'end_date' => '2095-12-31']]);
        $this->actingAsUpdater('Collection');

        $this->putJson($this->updateUri('Collection', $collection), ['settings' => ['code' => 'ZOLD', 'start_date' => '2095-01-01', 'end_date' => '2095-11-30']])->assertOk();
    }
}
