<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditChanges;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * En la entrada de creación del usuario el campo se llama «Nombre de usuario (generado automáticamente)» y la contraseña
 * figura como «Asignada»; al cambiarla después figura como «Cambiada».
 */
class UserAuditLabelsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_creation_entry_uses_friendly_texts(): void
    {
        config(['audit.console' => true]);
        $user = $this->makeUser([]);

        $audit = Audit::where('auditable_type', User::class)->where('auditable_id', $user->id)->where('event', 'created')->firstOrFail();
        $changes = AuditChanges::of($audit, []);

        $this->assertArrayHasKey('Nombre de usuario (generado automáticamente)', $changes['new']);
        $this->assertSame('Asignada', $changes['new']['Contraseña']);

        $user->password = 'otra-clave-de-prueba';
        $user->save();

        $updated = Audit::where('auditable_type', User::class)->where('auditable_id', $user->id)->where('event', 'updated')->latest('id')->firstOrFail();

        $this->assertSame('Cambiada', AuditChanges::of($updated, [])['new']['Contraseña']);
    }
}
