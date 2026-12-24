<?php

namespace App\Listeners;

use Spatie\Permission\Events\PermissionAttached;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Collection;
use App\Listeners\Concerns\SkipsUnchangedLists;
use App\Support\AuditOrigin;
use OwenIt\Auditing\Models\Audit;

class AuditPermissionAssigned
{
    use SkipsUnchangedLists;

    public function handle(PermissionAttached $event): void
    {
        $userAuth = auth('api')->user();

        $permissions = $this->resolvePermissions($event->permissionsOld ?? $event->permissionsOrIds);

        $permissions_after = $event->model->permissions()->get(['name', 'title', 'description'])->makeHidden('pivot');

        if ($this->unchanged($permissions, $permissions_after)) {
            return;
        }

        Audit::create([
            'user_type' => $userAuth ? get_class($userAuth) : null,
            'user_id' => $userAuth?->id,
            'auditable_type' => get_class($event->model),
            'auditable_id' => $event->model->id,
            'event' => 'attach',
            'tags' => 'permission',
            'old_values' => [
                'permissions' =>  $permissions
            ],
            'new_values' => [
                'permissions' => $permissions_after,
            ],
            'ip_address' => request()->ip(),
            'url' => request()->fullUrl(),
            'user_agent' => request()->userAgent(),
            'origin' => AuditOrigin::current(),

        ]);
    }

    private function resolvePermissions($permissionsOrIds): Collection
    {
        if ($permissionsOrIds instanceof Collection) {
            return $permissionsOrIds;
        }

        if ($permissionsOrIds instanceof Permission) {
            return collect([$permissionsOrIds]);
        }

        return Permission::whereIn('id', (array) $permissionsOrIds)
            ->orWhereIn('name', (array) $permissionsOrIds)
            ->get();
    }
}
