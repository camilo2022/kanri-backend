<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Support\AuditChanges;
use Tests\TestCase;

/**
 * El historial nombra el orden de subprocesos y operaciones como el formulario, no con su valor interno.
 */
class AuditFlowLabelsTest extends TestCase
{
    public function test_the_flow_values_are_shown_in_spanish(): void
    {
        $audit = new \stdClass;
        $audit->auditable_type = Process::class;
        $audit->event = 'updated';
        $audit->old_values = ['settings' => json_encode(['subprocess_flow' => 'sequence', 'operation_flow' => 'parallel'])];
        $audit->new_values = ['settings' => json_encode(['subprocess_flow' => 'parallel', 'operation_flow' => 'sequence'])];

        $changes = AuditChanges::of($audit, []);

        $this->assertSame('En secuencia', $changes['old']['Orden de los subprocesos']);
        $this->assertSame('En paralelo', $changes['new']['Orden de los subprocesos']);
        $this->assertSame('En paralelo', $changes['old']['Orden de las operaciones']);
        $this->assertSame('En secuencia', $changes['new']['Orden de las operaciones']);
    }
}
