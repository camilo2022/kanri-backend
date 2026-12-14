<?php

namespace Tests\Support;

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

    protected function person(array $attributes = []): Person
    {
        $this->people_sequence++;

        $person = new Person;

        foreach ($attributes + [
            'document_type_id' => $this->catalog('DocumentType', 'ZTEST DOCUMENTO '.$this->people_sequence),
            'document' => 'ZT'.str_pad((string) $this->people_sequence, 8, '0', STR_PAD_LEFT).random_int(100, 999),
            'names' => 'Persona Prueba',
            'last_names' => 'Apellido Prueba',
            'gender_id' => $this->catalog('Gender', 'ZTEST GENERO '.$this->people_sequence),
            'birth_date' => '1990-05-20',
            'blood_type_id' => $this->catalog('BloodType', 'ZTEST SANGRE '.$this->people_sequence),
            'email' => 'zt'.$this->people_sequence.random_int(100, 999).'@prueba.test',
            'address' => 'Calle 1 # 2-3',
            'neighborhood' => 'CENTRO',
            'phone' => '3001234567',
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
