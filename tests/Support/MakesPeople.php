<?php

namespace Tests\Support;

use App\Models\City;
use App\Models\Country;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Person;

/**
 * Crea personas y empleados con los catálogos mínimos que exigen sus llaves foráneas (nombres ZTEST, dentro de la transacción de la prueba).
 */
trait MakesPeople
{
    private int $people_sequence = 0;

    protected function catalog(string $entity, string $name): int
    {
        return $this->make($entity, ['name' => $name, 'description' => $name])->id;
    }

    /**
     * País con reglas de teléfono (o sin ellas si $validations es null).
     */
    protected function country(?array $validations = [['regex' => '/^3\d{9}$/', 'message' => 'El teléfono debe tener 10 dígitos y empezar por 3.']]): Country
    {
        $this->people_sequence++;

        $country = new Country;
        $country->source_id = 900000 + $this->people_sequence;
        $country->name = 'ZTEST PAIS '.$this->people_sequence;
        $country->iso2 = 'Z'.chr(65 + $this->people_sequence % 26);
        $country->iso3 = 'ZT'.chr(65 + $this->people_sequence % 26);
        $country->phone_code = '9'.$this->people_sequence;
        $country->settings = $validations === null ? (object) [] : ['validations' => $validations];
        $country->save();

        return $country;
    }

    protected function department(Country $country): Department
    {
        $this->people_sequence++;

        $department = new Department;
        $department->country_id = $country->id;
        $department->source_id = 900000 + $this->people_sequence;
        $department->name = 'ZTEST DEPARTAMENTO '.$this->people_sequence;
        $department->save();

        return $department;
    }

    protected function city(Department $department): City
    {
        $this->people_sequence++;

        $city = new City;
        $city->department_id = $department->id;
        $city->source_id = 900000 + $this->people_sequence;
        $city->name = 'ZTEST CIUDAD '.$this->people_sequence;
        $city->save();

        return $city;
    }

    protected function documentType(string $name, string $regex = '/^\d{6,10}$/'): int
    {
        return $this->make('DocumentType', [
            'name' => $name,
            'description' => $name,
            'settings' => ['validations' => [['regex' => $regex, 'message' => 'Documento inválido.']]],
        ])->id;
    }

    protected function person(array $attributes = []): Person
    {
        $this->people_sequence++;

        $person = new Person;

        foreach ($attributes + [
            'document_type_id' => $this->documentType('ZTEST DOCUMENTO '.$this->people_sequence),
            'document' => (string) random_int(1000000, 99999999),
            'names' => 'Persona Prueba',
            'last_names' => 'Apellido Prueba',
            'gender_id' => $this->catalog('Gender', 'ZTEST GENERO '.$this->people_sequence),
            'birth_date' => '1990-05-20',
            'blood_type_id' => $this->catalog('BloodType', 'ZTEST SANGRE '.$this->people_sequence),
            'email' => 'zt'.$this->people_sequence.random_int(100, 999).'@prueba.test',
            'address' => 'Calle 1 # 2-3',
            'neighborhood' => 'CENTRO',
            'phone' => '3001234567',
            'phone_country_id' => ($country = $this->country())->id,
            'location_type' => Country::class,
            'location_id' => $country->id,
        ] as $key => $value) {
            $person->{$key} = $value;
        }

        $person->save();

        return $person;
    }

    protected function employee(array $attributes = []): Employee
    {
        $this->people_sequence++;
        $n = $this->people_sequence;

        $employee = new Employee;

        foreach ($attributes + [
            'person_id' => $this->person()->id,
            'position_id' => $this->catalog('Position', 'ZTEST CARGO '.$n),
            'risk_manager_id' => $this->catalog('RiskManager', 'ZTEST ARL '.$n),
            'health_entity_id' => $this->catalog('HealthEntity', 'ZTEST EPS '.$n),
            'pension_fund_id' => $this->catalog('PensionFund', 'ZTEST PENSION '.$n),
            'compensation_fund_id' => $this->catalog('CompensationFund', 'ZTEST CAJA '.$n),
            'start_date' => '2024-02-01',
        ] as $key => $value) {
            $employee->{$key} = $value;
        }

        $employee->save();

        return $employee;
    }
}
