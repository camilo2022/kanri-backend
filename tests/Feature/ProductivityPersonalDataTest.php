<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\MakesPeople;
use Tests\Support\MakesProductionLot;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Productividad solo necesita saber quién es cada empleado: las respuestas del turno, de sus registros y del puesto llevan el
 * identificador y el nombre, nunca el documento, el correo, la fecha de nacimiento, la dirección, el teléfono ni los datos laborales.
 */
class ProductivityPersonalDataTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesProductionLot, MakesUsers;

    private Employee $worker;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->makeLot();
        $this->order->technical_sheet->collection->update(['settings' => ['code' => 'ZT']]);

        $this->token = (string) Str::uuid();
        $this->station->settings = array_merge((array) $this->station->settings, ['uuid' => $this->token]);
        $this->station->save();

        $this->worker = $this->employee(['workstation_id' => $this->station->id]);
        $this->makeWork()->models()->create(['model_type' => Employee::class, 'model_id' => $this->worker->id, 'settings' => []]);

        $user = $this->makeUser(['productivity.find', 'productivity.productivity_details.all', 'productivity.workstation']);
        $user->processes()->sync([$this->process->id]);
        $this->actingAs($user, 'sanctum');
    }

    /** Todos los empleados que aparecen en cualquier nivel de la respuesta. */
    private function employees(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $found = [];

        foreach ($data as $key => $value) {
            if ($key === 'employees' && is_array($value)) {
                $found = array_merge($found, array_values(array_filter($value, 'is_array')));
            }

            $found = array_merge($found, $this->employees($value));
        }

        return $found;
    }

    private function assertOnlyIdentity(array $employees, string $where): void
    {
        $this->assertNotEmpty($employees, "{$where}: la respuesta trae empleados");

        $flat = json_encode($employees);

        foreach (['document', 'email', 'birth_date', 'address', 'neighborhood', 'phone', 'gender_id', 'blood_type_id', 'position_id', 'health_entity_id', 'pension_fund_id', 'start_date'] as $field) {
            $this->assertStringNotContainsString('"'.$field.'"', $flat, "{$where}: no debe traer {$field}");
        }

        $this->assertStringContainsString($this->worker->person->names, $flat, "{$where}: el nombre sí llega");
    }

    public function test_the_shift_only_carries_the_identity_of_its_employees(): void
    {
        $response = $this->getJson("/api/productivity/find/{$this->shift->id}")->assertOk();
        $employees = $this->employees($response->json('data'));

        $this->assertOnlyIdentity($employees, 'turno');
        $this->assertGreaterThanOrEqual(2, count($employees), 'los del puesto y los del registro de trabajo');
        $this->assertContains($this->worker->id, array_column($employees, 'id'));
    }

    public function test_the_work_records_only_carry_the_identity_of_their_employees(): void
    {
        $response = $this->getJson("/api/productivity/details/all/{$this->shift->id}")->assertOk();

        $this->assertOnlyIdentity($this->employees($response->json('data')), 'registros');
    }

    public function test_the_workstation_screen_only_carries_the_identity_of_its_employees(): void
    {
        $response = $this->getJson("/api/productivity/details/workstation/{$this->token}?references=0")->assertOk();

        $this->assertOnlyIdentity($this->employees($response->json('data')), 'puesto');
    }
}
