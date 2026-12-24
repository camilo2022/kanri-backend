<?php

namespace Tests\Feature;

use App\Models\Trademark;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

/**
 * Desactivar una validación de la marca queda en el historial con su nombre y su estado.
 */
class ValidationStateAuditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_deactivating_a_validation_says_which_one_and_the_state(): void
    {
        $active = ['id' => 1, 'regex' => '/^PC[0-9]{6}$/', 'message' => 'Debe iniciar con PC y tener 6 números', 'created_at' => '2026-12-01T10:00:00.000Z', 'updated_at' => null, 'deleted_at' => null];
        $inactive = [...$active, 'deleted_at' => '2026-12-02T10:00:00.000Z'];
        $audit = new Audit([
            'auditable_type' => Trademark::class,
            'event' => 'updated',
            'old_values' => ['settings' => json_encode(['code' => 'PC', 'validations' => [$active]])],
            'new_values' => ['settings' => json_encode(['code' => 'PC', 'validations' => [$inactive]])],
        ]);

        $changes = AuditChanges::of($audit, []);

        $name = 'Validaciones › Validación #1 (Debe iniciar con PC y tener 6 números) › Estado';
        $this->assertSame('Activa', $changes['old'][$name]);
        $this->assertSame('Inactiva', $changes['new'][$name]);
        $this->assertCount(1, $changes['new']);
    }
}
