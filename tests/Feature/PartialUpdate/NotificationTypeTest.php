<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\NotificationType;
use App\Models\Permission;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

class NotificationTypeTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function type(string $event = 'technical_sheet', string $trigger = 'created'): NotificationType
    {
        $type = NotificationType::all()->first(fn ($item) => ($item->settings->event ?? null) === $event && ($item->settings->trigger ?? null) === $trigger);
        $this->assertNotNull($type, "La siembra no trae un tipo {$event}/{$trigger}");

        return $type;
    }

    private function edit(NotificationType $type, array $settings)
    {
        return $this->putJson($this->updateUri('NotificationType', $type), ['settings' => $settings]);
    }

    private function settings(NotificationType $type): array
    {
        return json_decode(json_encode($type->fresh()->settings), true);
    }

    private function related(NotificationType $type): array
    {
        return collect([Permission::class, Position::class, User::class])
            ->mapWithKeys(fn ($model) => [$model => $type->related($model)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()])
            ->all();
    }

    public function test_each_visible_field_changes_alone_and_the_event_and_the_trigger_stay(): void
    {
        $type = $this->type();
        $this->actingAsUpdater('NotificationType');
        $new = [
            'icon' => 'FaBell',
            'color' => '#112233',
            'title' => 'Titulo nuevo de prueba',
            'message' => '<p>Hola <span data-variable="technical_sheet_code" class="var-chip">Código</span> nueva</p>',
        ];

        foreach ($new as $field => $value) {
            $before = $this->settings($type);
            $related = $this->related($type);

            $this->edit($type, [$field => $value])->assertOk();

            $after = $this->settings($type);
            $changed = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH));
            $this->assertSame([$field], $changed, "Tipo de notificación: al enviar solo {$field}");
            $this->assertSame($before['event'], $after['event']);
            $this->assertSame($before['trigger'], $after['trigger']);
            $this->assertSame($before['conditions'], $after['conditions']);
            $this->assertSame($before['recipients'], $after['recipients']);
            $this->assertSame($related, $this->related($type));
        }
    }

    public function test_the_recipients_replace_the_settings_and_the_relations_together_and_only_when_sent(): void
    {
        $type = $this->type();
        $this->actingAsUpdater('NotificationType');
        $permissions = Permission::orderBy('id')->limit(2)->pluck('id')->all();
        $position = $this->catalog('Position', 'ZTEST CARGO NOTIFICACION');

        $related = $this->related($type);
        $this->edit($type, ['color' => '#445566'])->assertOk();
        $this->assertSame($related, $this->related($type));

        $this->edit($type, ['recipients' => [
            ['model_type' => Permission::class, 'model_ids' => $permissions, 'by_process' => true],
            ['model_type' => Position::class, 'model_ids' => [$position], 'by_process' => false],
        ]])->assertOk();

        $settings = $this->settings($type);
        $this->assertEquals([
            ['model_type' => Permission::class, 'by_process' => true],
            ['model_type' => Position::class, 'by_process' => false],
        ], $settings['recipients']);
        $this->assertSame([Permission::class => collect($permissions)->sort()->values()->all(), Position::class => [$position], User::class => []], $this->related($type));
        $this->assertSame('#445566', $settings['color']);
    }

    public function test_the_recipients_cannot_be_emptied_and_an_empty_list_does_not_change_anything(): void
    {
        $type = $this->type();
        $this->actingAsUpdater('NotificationType');
        $before = $this->settings($type);
        $related = $this->related($type);

        $response = $this->edit($type, ['recipients' => []])->assertStatus(422);
        $this->assertSame('Agregue al menos un destinatario.', $response->json('errors')['settings.recipients'][0]);
        $this->edit($type, ['recipients' => [['model_type' => Permission::class, 'model_ids' => [], 'by_process' => false]]])->assertStatus(422);

        $this->assertSame($before, $this->settings($type));
        $this->assertSame($related, $this->related($type));
    }

    public function test_the_parameters_are_validated_against_the_trigger_and_only_when_sent(): void
    {
        $type = $this->type('movement', 'without_movement');
        $this->actingAsUpdater('NotificationType');
        $before = $this->settings($type);

        $this->edit($type, ['color' => '#778899'])->assertOk();
        $this->assertSame($before['parameters'] ?? null, $this->settings($type)['parameters'] ?? null);

        $this->edit($type, ['parameters' => ['days' => 0]])->assertStatus(422)->assertJsonValidationErrors(['settings.parameters.days']);
        $this->edit($type, ['parameters' => []])->assertStatus(422)->assertJsonValidationErrors(['settings.parameters.days']);

        $this->edit($type, ['parameters' => ['days' => 9]])->assertOk();
        $this->assertSame(9, $this->settings($type)['parameters']['days']);
        $this->assertSame('#778899', $this->settings($type)['color']);
    }

    public function test_an_empty_parameters_list_is_accepted_when_the_trigger_declares_none(): void
    {
        $type = $this->type();
        $this->actingAsUpdater('NotificationType');

        $this->edit($type, ['icon' => 'FaStar', 'parameters' => []])->assertOk();
        $this->assertArrayNotHasKey('parameters', $this->settings($type));
        $this->assertSame('FaStar', $this->settings($type)['icon']);
    }

    public function test_message_title_and_color_are_validated_and_alerts_are_unique(): void
    {
        $type = $this->type();
        $other = NotificationType::where('id', '!=', $type->id)->first();
        $this->actingAsUpdater('NotificationType');

        $this->edit($type, ['message' => '<p><span data-variable="no_existe" class="var-chip">X</span></p>'])->assertStatus(422)->assertJsonValidationErrors(['settings.message']);
        $this->edit($type, ['message' => ''])->assertStatus(422)->assertJsonValidationErrors(['settings.message']);
        $this->edit($type, ['title' => 'TODO MAYUSCULAS'])->assertStatus(422)->assertJsonValidationErrors(['settings.title']);
        $this->edit($type, ['color' => 'rojo'])->assertStatus(422)->assertJsonValidationErrors(['settings.color']);
        $this->edit($type, ['title' => $other->settings->title])->assertStatus(422)->assertJsonValidationErrors(['settings.title']);
    }

    public function test_no_fields_and_unchanged_values_are_reported_and_the_audit_only_shows_settings(): void
    {
        $type = $this->type();
        $this->actingAsUpdater('NotificationType');
        $settings = $this->settings($type);
        $recipients = collect($settings['recipients'])->map(fn ($recipient) => [
            'model_type' => $recipient['model_type'],
            'by_process' => $recipient['by_process'],
            'model_ids' => $type->related($recipient['model_type'])->pluck('id')->all(),
        ])->all();

        $this->edit($type, ['otro' => 'x'])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($type, ['icon' => $settings['icon'], 'color' => $settings['color'], 'title' => ' '.$settings['title'].' '])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit($type, ['message' => $settings['message'], 'recipients' => $recipients])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->edit($type, ['icon' => 'FaMoon'])->assertOk();
        $audit = $type->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['settings'], array_keys($audit->new_values));
    }
}
