<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Tipos de parada: la duración es un entero de 1 a 480, el tipo con la parada del sistema no se desactiva y el rango de tiempo
 * de un tipo con paradas no se cambia.
 */
class StopTypeRulesTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_duration_is_an_integer_between_1_and_480(): void
    {
        $this->actingAs($this->makeUser(['stop_types.stops.store', 'stop_types.stops.update']), 'sanctum');
        $type = $this->make('StopType', ['name' => 'ZTEST TIPO', 'description' => 'ZTEST', 'settings' => ['has_defined_time_range' => true]]);

        $store = fn ($range) => $this->postJson('/api/typification/stop_types/stops/store', ['stop_type_id' => $type->id, 'name' => 'ZTEST PARADA', 'description' => 'ZTEST PARADA', 'settings' => ['range_time' => $range]]);

        foreach ([0, null, 1.5, 99999] as $invalid) {
            $store($invalid)->assertStatus(422)->assertJsonValidationErrors(['settings.range_time']);
        }

        $store(480)->assertSuccessful();
    }

    public function test_a_type_with_the_system_stop_is_not_deactivated(): void
    {
        $this->actingAs($this->makeUser(['stop_types.delete']), 'sanctum');
        $type = $this->make('StopType', ['name' => 'ZTEST TIPO ESPERA', 'description' => 'ZTEST', 'settings' => ['has_defined_time_range' => false]]);
        $stop = $this->make('Stop', ['name' => 'ZTEST ESPERA', 'description' => 'ZTEST', 'settings' => ['waiting_units' => true]]);
        $stop->stop_type()->attach($type->id);

        $this->deleteJson('/api/typification/stop_types/delete/'.$type->id)->assertStatus(422)->assertJsonValidationErrors(['id']);
        $this->assertNull($type->fresh()->deleted_at);

        $plain = $this->make('StopType', ['name' => 'ZTEST TIPO LIBRE', 'description' => 'ZTEST', 'settings' => ['has_defined_time_range' => false]]);
        $this->deleteJson('/api/typification/stop_types/delete/'.$plain->id)->assertSuccessful();
    }

    public function test_the_time_range_of_a_type_with_stops_cannot_change_but_the_name_can(): void
    {
        $this->actingAs($this->makeUser(['stop_types.update']), 'sanctum');
        $empty = $this->make('StopType', ['name' => 'ZTEST VACIO', 'description' => 'ZTEST', 'settings' => ['has_defined_time_range' => false]]);
        $type = $this->make('StopType', ['name' => 'ZTEST CON PARADAS', 'description' => 'ZTEST', 'settings' => ['has_defined_time_range' => false]]);
        $stop = $this->make('Stop', ['name' => 'ZTEST PARADA B', 'description' => 'ZTEST']);
        $stop->stop_type()->attach($type->id);
        $stop->delete();

        $url = '/api/typification/stop_types/update/';

        $this->putJson($url.$type->id, ['settings' => ['has_defined_time_range' => true]])->assertStatus(422)->assertJsonValidationErrors(['settings.has_defined_time_range']);
        $this->putJson($url.$type->id, ['name' => 'ZTEST CON PARADAS B', 'settings' => ['has_defined_time_range' => false]])->assertSuccessful();
        $this->putJson($url.$empty->id, ['settings' => ['has_defined_time_range' => true]])->assertSuccessful();
    }
}
