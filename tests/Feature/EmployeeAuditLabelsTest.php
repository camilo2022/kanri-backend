<?php

namespace Tests\Feature;

use App\Support\AuditChanges;
use Tests\TestCase;

/**
 * El historial del empleado nombra las fechas del contrato igual que su formulario.
 */
class EmployeeAuditLabelsTest extends TestCase
{
    public function test_the_contract_dates_use_the_form_names(): void
    {
        $this->assertSame('Fecha Inicio de Contrato', AuditChanges::label('employees', 'start_date'));
        $this->assertSame('Fecha Fin de Contrato', AuditChanges::label('employees', 'end_date'));
    }
}
