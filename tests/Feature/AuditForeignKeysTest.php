<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Support\AuditChanges;
use App\Support\AuditResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El historial traduce las llaves foráneas a su nombre: también el país del teléfono y la ubicación (que apunta a país,
 * departamento o ciudad según `location_type`); si el registro ya no existe lo dice.
 */
class AuditForeignKeysTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private function changesOf(Audit $audit): array
    {
        $resolved = AuditResolver::forAudits(collect([$audit]));

        return AuditChanges::of($audit, $resolved[$audit->id] ?? []);
    }

    public function test_phone_country_and_location_show_their_names(): void
    {
        config(['audit.console' => true]);
        $person = $this->person();
        $audit = Audit::where('auditable_type', Person::class)->where('auditable_id', $person->id)->where('event', 'created')->firstOrFail();

        $new = $this->changesOf($audit)['new'];

        $this->assertStringContainsString('ZTEST PAIS', $new['País del teléfono']);
        $this->assertStringContainsString('ZTEST PAIS', $new['Ubicación']);
        $this->assertStringContainsString("#{$person->location_id}", $new['Ubicación']);
        $this->assertArrayNotHasKey('Dato sin nombre', $new);
    }

    public function test_a_missing_record_is_reported_instead_of_a_bare_number(): void
    {
        $audit = new Audit;
        $audit->event = 'updated';
        $audit->auditable_type = Person::class;
        $audit->old_values = ['blood_type_id' => 98];
        $audit->new_values = ['blood_type_id' => 987654321];

        $changes = $this->changesOf($audit);

        $this->assertSame('#98 (registro que ya no existe)', $changes['old']['Tipo de sangre']);
        $this->assertSame('#987654321 (registro que ya no existe)', $changes['new']['Tipo de sangre']);
    }
}
