<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\Audit;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Drivers\Database;

class AuditDatabaseDriver extends Database
{
    public function audit(Auditable $model): ?Audit
    {
        return $model->withSavepointIfNeeded(
            fn () => $model->audits()->getModel()::create([...$this->withUser($model->toAudit()), 'origin' => AuditOrigin::current()])
        );
    }

    /**
     * Cuando el asistente o el MCP hacen una acción en nombre de una persona, la petición interna deja a esa persona en el guard
     * `sanctum` y el resolutor de auditoría (que solo mira web, api y mcp) no la ve: el usuario quedaba vacío. Se completa con
     * la persona que dio la orden; el origen ya dice que fue por el asistente o el MCP.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withUser(array $data): array
    {
        if (empty($data['user_id']) && ($user = Auth::guard('sanctum')->user())) {
            $data['user_type'] = $user->getMorphClass();
            $data['user_id'] = $user->getKey();
        }

        return $data;
    }
}
