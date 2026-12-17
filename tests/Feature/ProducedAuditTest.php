<?php

namespace Tests\Feature;

use App\Models\MovementDetailQuantity;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use OwenIt\Auditing\Events\Auditing;
use OwenIt\Auditing\Models\Audit;
use RuntimeException;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Cada +1, −1 y total al finalizar deja una auditoría del trabajo con `settings.produced` (lo producido por traslado antes y
 * después) solo dentro de los valores de la auditoría: la columna `settings` del trabajo nunca lo lleva.
 */
class ProducedAuditTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private ProductivityDetailService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        $this->makeLot();
        $this->service = app(ProductivityDetailService::class);
    }

    private function audits(ProductivityDetail $work)
    {
        return Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $work->id)->where('event', 'updated')->orderBy('id')->get();
    }

    private function unitsOf(array $values): int
    {
        return AuditChanges::producedUnits($values);
    }

    public function test_each_click_audits_the_units_before_and_after_by_received_detail(): void
    {
        $work = $this->makeWork();

        $this->service->plus($work, $this->process);
        $this->service->plus($work, $this->process);
        $this->service->minus($work, $this->process);

        $audits = $this->audits($work);

        $this->assertCount(3, $audits);
        $this->assertSame([[0, 1], [1, 2], [2, 1]], $audits->map(fn ($audit) => [$this->unitsOf($audit->old_values), $this->unitsOf($audit->new_values)])->all());
        $this->assertEquals([(string) $this->received->id => 2], $audits[1]->new_values['settings']['produced']);
        $this->assertArrayNotHasKey('produced', (array) ($audits[0]->old_values['settings'] ?? []), 'Antes del primer toque no había producido');
        $this->assertArrayNotHasKey('units_at', $audits[1]->new_values['settings']);
    }

    public function test_the_total_at_finish_is_audited_with_the_units_before_and_after(): void
    {
        $work = $this->makeWork();
        $this->service->plus($work, $this->process);

        $method = new \ReflectionMethod($this->service, 'addProducedTotal');
        $method->invoke($this->service, $work, $this->process, 40);

        $last = $this->audits($work)->last();

        $this->assertSame(1, $this->unitsOf($last->old_values));
        $this->assertSame(41, $this->unitsOf($last->new_values));
    }

    public function test_produced_never_gets_into_the_settings_column_or_the_model_attributes(): void
    {
        $work = $this->makeWork();

        $this->service->plus($work, $this->process);

        $this->assertObjectNotHasProperty('produced', $work->fresh()->settings);
        $this->assertObjectNotHasProperty('produced', $work->settings);
        $this->assertNull($work->audit_produced);

        // Si algo guarda el modelo después, tampoco vuelve a la columna
        $work->start = '2037-06-16 08:30:00';
        $work->save();
        $this->assertObjectNotHasProperty('produced', $work->fresh()->settings);
    }

    public function test_produced_does_not_get_into_the_column_even_if_the_audit_fails_midway(): void
    {
        $work = $this->makeWork();
        Event::listen(Auditing::class, fn () => throw new RuntimeException('falla el guardado de la auditoría'));

        try {
            $this->service->plus($work, $this->process);
            $this->fail('Debió fallar la auditoría');
        } catch (RuntimeException) {
        }

        $this->assertObjectNotHasProperty('produced', $work->fresh()->settings);
        $this->assertObjectNotHasProperty('produced', $work->settings);
        $this->assertNull($work->audit_produced, 'El mapa de la auditoría no queda pegado al modelo');

        Event::forget(Auditing::class);
        $work->start = '2037-06-16 08:45:00';
        $work->save();
        $this->assertObjectNotHasProperty('produced', $work->fresh()->settings);
        $this->assertSame(1, MovementDetailQuantity::produced()->where('movement_detail_id', $this->received->id)->count());
    }

    public function test_the_timeline_shows_old_json_clicks_and_new_row_clicks_in_the_same_block(): void
    {
        $work = $this->makeWork();
        $user = $this->makeUser(['productivity.audit']);
        $user->processes()->sync([$this->process->id]);
        $url = 'http://kanri-backend.test/api/productivity/details/workstation/'.str_repeat('a', 8).'/plus';

        // Dos clics anteriores a la etapa 5: el total vivía en settings.produced del JSON
        foreach ([[8, 9], [9, 10]] as [$from, $to]) {
            Audit::create([
                'user_type' => $user::class,
                'user_id' => $user->id,
                'event' => 'updated',
                'auditable_type' => ProductivityDetail::class,
                'auditable_id' => $work->id,
                'old_values' => ['settings' => ['produced' => [(string) $this->received->id => $from], 'scanned_at' => '2037-06-16 08:01:00']],
                'new_values' => ['settings' => ['produced' => [(string) $this->received->id => $to], 'scanned_at' => '2037-06-16 08:01:00']],
                'url' => $url,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'prueba',
            ]);
        }

        $last_old = Audit::max('id');

        // Tres clics nuevos: el total vive en las filas (la fila arranca en 10 para continuar la cuenta)
        $this->makeProduced($work, $this->received, 10);
        foreach (range(1, 3) as $ignored) {
            $this->service->plus($work, $this->process);
        }
        Audit::where('auditable_type', ProductivityDetail::class)->where('auditable_id', $work->id)->where('id', '>', $last_old)->update(['url' => $url, 'user_id' => $user->id, 'user_type' => $user::class]);

        $this->actingAs($user, 'sanctum');
        $route = Route::getRoutes()->getByAction('App\\Http\\Controllers\\AuditController@all');
        $uri = collect(Route::getRoutes()->getRoutes())->first(fn ($item) => str_contains($item->uri(), 'productivity/audit/'))->uri();
        $response = $this->getJson('/'.preg_replace('/\{\w+\}/', (string) $this->shift->id, $uri))->assertSuccessful();

        $blocks = collect($response->json('data.audits'))->where('event', 'units')->values();

        $this->assertNotNull($route);
        $this->assertCount(1, $blocks, 'Los clics viejos y los nuevos forman un solo bloque');
        $this->assertSame(5, $blocks[0]['clicks']['plus']);
        $this->assertEquals(['Unidades' => 8], $blocks[0]['old_values']);
        $this->assertEquals(['Unidades' => 13], $blocks[0]['new_values']);
    }
}
