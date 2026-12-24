<?php

namespace Tests\Feature;

use App\Models\NotificationType;
use App\Models\User;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El historial de una alerta dice «Ficha técnica», «Cambio de estado de un proceso de la ficha» y «Estado nuevo = Pendiente»,
 * y nombra a las personas que reciben el aviso.
 */
class NotificationAuditNamesTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    public function test_event_trigger_and_conditions_use_their_names(): void
    {
        $settings = [
            'event' => 'technical_sheet',
            'trigger' => 'detail_status_change',
            'conditions' => [['field' => 'status', 'operator' => '=', 'value' => 'Pendiente']],
            'recipients' => [['model_type' => User::class, 'by_process' => false]],
            'icon' => 'FaBell',
        ];
        $audit = new Audit(['auditable_type' => NotificationType::class, 'event' => 'created', 'old_values' => [], 'new_values' => ['settings' => json_encode($settings)]]);

        $new = AuditChanges::of($audit, [])['new'];

        $this->assertSame('Ficha técnica', $new['Evento']);
        $this->assertSame('Cambio de estado de un proceso de la ficha', $new['Disparador']);
        $this->assertSame('Estado nuevo = Pendiente', $new['Condiciones']);
        $this->assertSame('Usuario', $new['Destinatarios']);
    }

    public function test_the_recipient_users_are_named_in_the_history(): void
    {
        $type = NotificationType::all()->first(fn ($item) => ($item->settings->event ?? null) === 'technical_sheet' && ($item->settings->trigger ?? null) === 'created');
        $this->actingAsUpdater('NotificationType');
        $person = $this->person(['names' => 'ZTESTMARIA', 'last_names' => 'ZTESTCORTEZ']);
        $user = $this->makeUser([]);
        $user->employee_id = $this->employee(['person_id' => $person->id])->id;
        $user->save();

        $this->putJson($this->updateUri('NotificationType', $type), ['settings' => ['recipients' => [['model_type' => User::class, 'model_ids' => [$user->id], 'by_process' => false]]]])->assertOk();

        $audit = Audit::where('auditable_type', NotificationType::class)->where('auditable_id', $type->id)->latest('id')->get()
            ->first(fn ($item) => array_key_exists('recipient_users', (array) $item->new_values));
        $this->assertNotNull($audit);

        $this->assertSame(['ZTESTMARIA ZTESTCORTEZ'], AuditChanges::of($audit, [])['new']['Destinatarios: usuarios']);
    }
}
