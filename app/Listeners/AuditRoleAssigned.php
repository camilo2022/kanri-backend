<?php

namespace App\Listeners;

use Spatie\Permission\Events\RoleAttached;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Collection;
use App\Listeners\Concerns\SkipsUnchangedLists;
use App\Support\AuditOrigin;
use OwenIt\Auditing\Models\Audit;

class AuditRoleAssigned
{
    use SkipsUnchangedLists;

    public function handle(RoleAttached $event): void
    {
        $userAuth = auth('api')->user();

        $roles = $this->resolveRoles($event->rolesOld ?? $event->rolesOrIds);

        $roles_after = $event->model->roles()->get(['name', 'title', 'description'])->makeHidden('pivot');

        if ($this->unchanged($roles, $roles_after)) {
            return;
        }

        Audit::create([
            'user_type' => $userAuth ? get_class($userAuth) : null,
            'user_id' => $userAuth?->id,
            'auditable_type' => get_class($event->model),
            'auditable_id' => $event->model->id,
            'event' => 'attach',
            'tags' => 'role',
            'old_values' => [
                'roles' =>  $roles
            ],
            'new_values' => [
                'roles' => $roles_after,
            ],
            'ip_address' => request()->ip(),
            'url' => request()->fullUrl(),
            'user_agent' => request()->userAgent(),
            'origin' => AuditOrigin::current(),

        ]);
    }

    private function resolveRoles($rolesOrIds): Collection
    {
        if ($rolesOrIds instanceof Collection) {
            return $rolesOrIds;
        }

        if ($rolesOrIds instanceof Role) {
            return collect([$rolesOrIds]);
        }

        return Role::whereIn('id', (array) $rolesOrIds)
            ->orWhereIn('name', (array) $rolesOrIds)
            ->get();
    }
}
