<?php

namespace App\Http\Resources\User;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class UserCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\User::class, $this->collection->pluck('id')->all());
        return [
            'users' => $this->collection->map(function ($user) use ($audited) {
                return [
                    'id' => $user->id,
                    'has_audits' => isset($audited[$user->id]),
                    'employee_id' => $user->employee_id,
                    'username' => $user->username,
                    'created_at' => $this->formatDate($user->created_at),
                    'updated_at' => $this->formatDate($user->updated_at),
                    'deleted_at' => $this->formatDate($user->deleted_at),
                    'employee' => $user->employee,
                    'roles' => $user->roles,
                    'permissions' => $user->permissions,
                    'headquarters' => $user->headquarters,
                    'zones' => $user->zones,
                    'subzones' => $user->subzones,
                    'trademarks' => $user->trademarks,
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
