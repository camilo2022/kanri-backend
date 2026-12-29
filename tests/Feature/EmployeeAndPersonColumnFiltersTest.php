<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Los listados de empleados y de personas se filtran por los valores de sus columnas (`filters[clave][]`).
 */
class EmployeeAndPersonColumnFiltersTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->makeUser(['employees.all', 'people.all']), 'sanctum');
    }

    private function listed(string $list, array $filters): array
    {
        $ids = $this->getJson('/api/'.$list.'/all?'.http_build_query(['with_trashed' => 'false', 'per_page' => 10000, 'filters' => $filters]))
            ->assertStatus(200)
            ->json('data.'.$list.'.*.id');

        sort($ids);

        return $ids;
    }

    public function test_employees_are_filtered_by_each_column(): void
    {
        $first = $this->employee();
        $second = $this->employee();
        $workstation_id = $this->catalog('Subprocess', 'ZTEST PUESTO FILTRO');
        $area_id = $this->catalog('Area', 'ZTEST AREA FILTRO');

        $first->workstation_id = $workstation_id;
        $first->save();
        Position::query()->find($first->position_id)->area()->sync([$area_id]);

        $values = [
            'area' => $area_id,
            'position' => $first->position_id,
            'workstation' => $workstation_id,
            'risk_manager' => $first->risk_manager_id,
            'health_entity' => $first->health_entity_id,
            'pension_fund' => $first->pension_fund_id,
            'compensation_fund' => $first->compensation_fund_id,
        ];

        $this->assertSame(array_keys(Employee::filterable_columns()), array_keys($values));

        foreach ($values as $key => $value) {
            $this->assertSame([$first->id], $this->listed('employees', [$key => [$value]]), $key);
        }

        $this->assertSame([$first->id, $second->id], $this->listed('employees', ['position' => [$first->position_id, $second->position_id]]));
        $this->assertSame([], $this->listed('employees', ['position' => [$first->position_id], 'risk_manager' => [$second->risk_manager_id]]));
    }

    public function test_people_are_filtered_by_gender_and_blood_type(): void
    {
        $first = $this->person();
        $second = $this->person();

        $this->assertSame([$first->id], $this->listed('people', ['gender' => [$first->gender_id]]));
        $this->assertSame([$second->id], $this->listed('people', ['blood_type' => [$second->blood_type_id]]));
        $this->assertSame([$first->id, $second->id], $this->listed('people', ['gender' => [$first->gender_id, $second->gender_id]]));
        $this->assertSame([], $this->listed('people', ['gender' => [$first->gender_id], 'blood_type' => [$second->blood_type_id]]));
    }

    public function test_an_unknown_filter_or_a_wrong_value_is_rejected(): void
    {
        $this->getJson('/api/employees/all?with_trashed=false&filters[name][]=1')->assertStatus(422)->assertJsonValidationErrors(['filters']);
        $this->getJson('/api/employees/all?with_trashed=false&filters[position][]=abc')->assertStatus(422)->assertJsonValidationErrors(['filters.position.0']);
        $this->getJson('/api/people/all?with_trashed=false&filters[names][]=1')->assertStatus(422)->assertJsonValidationErrors(['filters']);
        $this->getJson('/api/people/all?with_trashed=false&filters[gender][]=abc')->assertStatus(422)->assertJsonValidationErrors(['filters.gender.0']);
    }
}
