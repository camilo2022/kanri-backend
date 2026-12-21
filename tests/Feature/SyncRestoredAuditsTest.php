<?php

namespace Tests\Feature;

use App\Models\Gender;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Un registro desactivado desde la aplicación y reactivado por SQL queda con su reactivación anotada en el historial.
 */
class SyncRestoredAuditsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_command_notes_a_reactivation_done_outside_the_application_only_once(): void
    {
        config(['audit.console' => true]);
        $gender = $this->make('Gender', ['name' => 'ZTESTR', 'description' => 'ZTEST REACTIVADO']);
        $gender->delete();
        Gender::withTrashed()->whereKey($gender->id)->update(['deleted_at' => null]);
        $restored = fn () => Audit::where('auditable_type', Gender::class)->where('auditable_id', $gender->id)->where('event', 'restored')->get();

        $this->artisan('audits:sync-restored')->assertSuccessful();
        $this->assertCount(0, $restored());

        $this->artisan('audits:sync-restored', ['--apply' => true])->assertSuccessful();
        $this->assertCount(1, $restored());
        $this->assertSame('system', $restored()->first()->origin);
        $this->assertSame('ZTEST REACTIVADO', $restored()->first()->new_values['description']);

        $this->artisan('audits:sync-restored', ['--apply' => true])->assertSuccessful();
        $this->assertCount(1, $restored());
    }
}
