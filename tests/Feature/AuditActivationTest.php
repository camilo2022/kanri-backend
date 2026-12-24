<?php

namespace Tests\Feature;

use App\Http\Resources\Audit\AuditCollection;
use App\Models\BootType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Desactivar y activar un registro con borrado lógico se muestra como «desactivó» y «activó», con el estado como único
 * campo.
 */
class AuditActivationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function timelineOf(string $type, int $id): array
    {
        $audits = Audit::where('auditable_type', $type)->where('auditable_id', $id)->orderBy('id')->get();
        $page = new LengthAwarePaginator($audits, $audits->count(), 20);

        return (new AuditCollection($page))->toArray(request())['audits']->all();
    }

    public function test_soft_deleted_record_shows_deactivated_and_activated_with_status_only(): void
    {
        $boot_type = BootType::create(['name' => 'ZAUDITBOTA', 'description' => 'PRUEBA', 'settings' => ['code' => '99999']]);
        $boot_type->delete();
        $boot_type->restore();

        $events = $this->timelineOf(BootType::class, $boot_type->id);

        $this->assertSame(['created', 'deactivated', 'activated'], array_column($events, 'event'));
        $this->assertEquals(['status' => 'Activo'], (array) $events[1]['old_values']);
        $this->assertEquals(['status' => 'Inactivo'], (array) $events[1]['new_values']);
        $this->assertEquals(['status' => 'Inactivo'], (array) $events[2]['old_values']);
        $this->assertEquals(['status' => 'Activo'], (array) $events[2]['new_values']);
    }
}
