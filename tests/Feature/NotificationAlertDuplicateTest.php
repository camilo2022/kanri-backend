<?php

namespace Tests\Feature;

use App\Models\NotificationType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El duplicado disparador + opción solo se valida cuando la opción viene elegida.
 */
class NotificationAlertDuplicateTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function payload(array $conditions): array
    {
        return ['settings' => [
            'event' => 'technical_sheet',
            'trigger' => 'detail_status_change',
            'conditions' => $conditions,
            'icon' => 'FaBell',
            'color' => '#112233',
            'title' => 'Alerta de prueba duplicado',
            'message' => '<p>Mensaje de prueba duplicado</p>',
            'recipients' => [],
        ]];
    }

    public function test_an_empty_option_only_asks_for_the_option_and_a_chosen_one_is_not_a_duplicate(): void
    {
        $this->actingAs($this->makeUser(['notification_types.store']), 'sanctum');
        $existing = NotificationType::all()->first(fn ($item) => ($item->settings->trigger ?? null) === 'detail_status_change');
        $settings = $existing->settings;
        $settings->conditions = [];
        $existing->settings = $settings;
        $existing->save();

        $errors = $this->postJson('/api/notification_types/store', $this->payload([]))->assertStatus(422)->json('errors');

        $this->assertSame(['Seleccione una opción.'], $errors['settings.conditions']);
        $this->assertArrayNotHasKey('settings.trigger', $errors);

        $chosen = $this->postJson('/api/notification_types/store', $this->payload([['field' => 'status', 'operator' => '=', 'value' => 'Pendiente']]))->json('errors') ?? [];

        $this->assertArrayNotHasKey('settings.trigger', $chosen);
    }

    public function test_the_same_option_twice_is_still_a_duplicate(): void
    {
        $this->actingAs($this->makeUser(['notification_types.store']), 'sanctum');
        $existing = NotificationType::all()->first(fn ($item) => ($item->settings->trigger ?? null) === 'detail_status_change');
        $settings = $existing->settings;
        $settings->conditions = [(object) ['field' => 'status', 'operator' => '=', 'value' => 'Pendiente']];
        $existing->settings = $settings;
        $existing->save();

        $errors = $this->postJson('/api/notification_types/store', $this->payload([['field' => 'status', 'operator' => '=', 'value' => 'Pendiente']]))->assertStatus(422)->json('errors');

        $this->assertSame(['Ya existe una alerta con este disparador y esta opción.'], $errors['settings.trigger']);
    }
}
