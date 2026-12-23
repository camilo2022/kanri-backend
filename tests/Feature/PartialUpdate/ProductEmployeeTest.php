<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Process;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

class ProductEmployeeTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function edit(string $entity, Model $record, array $data)
    {
        return $this->putJson($this->updateUri($entity, $record), $data);
    }

    private function attributes(Model $record): array
    {
        $attributes = $record->fresh()->getAttributes();
        unset($attributes['updated_at']);

        return $attributes;
    }

    private function changedKeys(array $before, Model $record): array
    {
        return array_keys(array_diff_assoc($this->attributes($record), $before));
    }

    private function trademark(string $name): int
    {
        return $this->make('Trademark', ['name' => $name, 'description' => $name, 'settings' => ['validations' => [
            ['id' => 1, 'regex' => '/^ZT/', 'message' => 'Debe iniciar con ZT', 'created_at' => now()->toDateString(), 'updated_at' => null, 'deleted_at' => null],
        ]]])->id;
    }

    private function product(array $attributes = []): Product
    {
        static $n = 0;
        $n++;

        return $this->make('Product', $attributes + [
            'code' => 'ZT'.$n.random_int(100, 999),
            'trademark_id' => $this->trademark('ZTEST MARCA '.$n.random_int(10, 99)),
            'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA '.$n.random_int(10, 99)),
        ]);
    }

    public function test_product_one_field_changes_only_that_field(): void
    {
        $product = $this->product();
        $this->actingAsUpdater('Product');
        $new = [
            'code' => 'ZTNUEVO1',
            'trademark_id' => $this->trademark('ZTEST MARCA DOS'),
            'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA DOS'),
        ];

        foreach ($new as $field => $value) {
            $before = $this->attributes($product);

            $this->edit('Product', $product, [$field => $value])->assertOk();

            $this->assertSame([$field], $this->changedKeys($before, $product), "Producto: al enviar solo {$field}");
            $this->assertEquals($value, $product->fresh()->{$field});
        }
    }

    public function test_product_full_body_empty_values_and_notices(): void
    {
        $product = $this->product(['code' => 'ZTUNO']);
        $other = $this->product(['code' => 'ZTOTRO']);
        $this->actingAsUpdater('Product');

        $this->edit('Product', $product, ['code' => 'ZTDOS', 'trademark_id' => $other->trademark_id, 'subcategory_id' => $other->subcategory_id])->assertOk();
        $this->assertSame('ZTDOS', $product->fresh()->code);

        $this->edit('Product', $product, ['code' => ''])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->edit('Product', $product, ['trademark_id' => null])->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->edit('Product', $product, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit('Product', $product, ['code' => ' ZTDOS '])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_product_code_is_unique_but_not_against_itself(): void
    {
        $product = $this->product(['code' => 'ZTUNO']);
        $this->product(['code' => 'ZTOTRO']);
        $this->actingAsUpdater('Product');

        $this->edit('Product', $product, ['code' => 'ZTOTRO'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->edit('Product', $product, ['code' => 'ZTUNO', 'subcategory_id' => $this->catalog('Subcategory', 'ZTEST SUBCATEGORIA TRES')])->assertOk();
    }

    public function test_product_audit_only_records_the_changed_field(): void
    {
        $product = $this->product();
        $this->actingAsUpdater('Product');

        $this->edit('Product', $product, ['code' => 'ZTAUDIT'])->assertOk();

        $audit = $product->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['code'], array_keys($audit->new_values));
    }

    public function test_the_person_of_an_employee_cannot_be_changed(): void
    {
        $employee = $this->employee();
        $other = $this->person();
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, ['person_id' => $other->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.person_id.0', 'La persona de un empleado no se puede cambiar.');
        $this->assertNotSame($other->id, $employee->fresh()->person_id);
    }

    public function test_employee_one_field_changes_only_that_field(): void
    {
        $employee = $this->employee();
        $this->actingAsUpdater('Employee');
        $new = [
            'position_id' => fn () => $this->catalog('Position', 'ZTEST CARGO NUEVO'),
            'risk_manager_id' => fn () => $this->catalog('RiskManager', 'ZTEST ARL NUEVA'),
            'health_entity_id' => fn () => $this->catalog('HealthEntity', 'ZTEST EPS NUEVA'),
            'pension_fund_id' => fn () => $this->catalog('PensionFund', 'ZTEST PENSION NUEVA'),
            'compensation_fund_id' => fn () => $this->catalog('CompensationFund', 'ZTEST CAJA NUEVA'),
            'start_date' => fn () => '2024-03-15',
        ];

        foreach ($new as $field => $make) {
            $before = $this->attributes($employee);
            $value = $make();

            $this->edit('Employee', $employee, [$field => $value])->assertOk();

            $changed = $this->changedKeys($before, $employee);
            $this->assertSame([$field], $changed, "Empleado: al enviar solo {$field}");
        }
    }

    public function test_employee_end_date_and_workstation_can_be_cleared_but_only_when_sent(): void
    {
        $process = Process::query()->whereDoesntHave('subprocesses')->first();
        $this->assertNotNull($process, 'La siembra no trae un proceso sin subprocesos');
        $employee = $this->employee(['end_date' => '2025-01-01', 'workstation_id' => $process->id]);
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, ['position_id' => $this->catalog('Position', 'ZTEST CARGO OTRO')])->assertOk();
        $this->assertSame('2025-01-01', $employee->fresh()->end_date->format('Y-m-d'));
        $this->assertSame($process->id, $employee->fresh()->workstation_id);

        $this->edit('Employee', $employee, ['end_date' => null])->assertOk();
        $this->assertNull($employee->fresh()->end_date);
        $this->assertSame($process->id, $employee->fresh()->workstation_id);

        $this->edit('Employee', $employee, ['workstation_id' => null])->assertOk();
        $this->assertNull($employee->fresh()->workstation_id);
    }

    public function test_employee_dates_are_compared_with_the_stored_one(): void
    {
        $employee = $this->employee(['start_date' => '2024-02-01', 'end_date' => '2025-06-30']);
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, ['end_date' => '2024-01-31'])->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $this->edit('Employee', $employee, ['end_date' => '2024-02-01'])->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $this->edit('Employee', $employee, ['start_date' => '2025-07-01'])->assertStatus(422)->assertJsonValidationErrors(['end_date']);
        $this->assertSame('2024-02-01', $employee->fresh()->start_date->format('Y-m-d'));

        $this->edit('Employee', $employee, ['end_date' => '2024-02-02'])->assertOk();
        $this->edit('Employee', $employee, ['start_date' => '2024-01-01'])->assertOk();
        $this->edit('Employee', $employee, ['start_date' => '2025-07-01', 'end_date' => '2025-12-31'])->assertOk();
    }

    public function test_an_end_date_before_the_start_date_shows_a_clear_message(): void
    {
        $employee = $this->employee();
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, ['start_date' => '2026-12-20', 'end_date' => '2026-12-01'])
            ->assertStatus(422)
            ->assertJsonPath('errors.end_date.0', 'La fecha fin debe ser posterior a la fecha de inicio.');
    }

    public function test_employee_person_is_unique_workstation_must_be_a_workstation_and_unchanged_is_reported(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, ['person_id' => $other->person_id])->assertStatus(422)->assertJsonValidationErrors(['person_id']);
        $this->edit('Employee', $employee, ['workstation_id' => $this->catalog('Gender', 'ZTEST NO ES PUESTO')])->assertStatus(422)->assertJsonValidationErrors(['workstation_id']);
        $this->edit('Employee', $employee, ['position_id' => ''])->assertStatus(422)->assertJsonValidationErrors(['position_id']);
        $this->edit('Employee', $employee, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit('Employee', $employee, ['person_id' => $employee->person_id, 'start_date' => '2024-02-01'])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_employee_full_body_still_works_and_the_audit_only_records_what_changed(): void
    {
        $employee = $this->employee();
        $this->actingAsUpdater('Employee');

        $this->edit('Employee', $employee, [
            'person_id' => $employee->person_id,
            'position_id' => $employee->position_id,
            'risk_manager_id' => $employee->risk_manager_id,
            'health_entity_id' => $employee->health_entity_id,
            'pension_fund_id' => $employee->pension_fund_id,
            'compensation_fund_id' => $employee->compensation_fund_id,
            'start_date' => '2024-02-01',
            'end_date' => '2025-03-01',
            'workstation_id' => null,
        ])->assertOk();

        $audit = $employee->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['end_date'], array_keys($audit->new_values));
    }
}
