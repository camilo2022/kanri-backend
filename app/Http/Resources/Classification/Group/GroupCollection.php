<?php

namespace App\Http\Resources\Classification\Group;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class GroupCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Group::class, $this->collection->pluck('id')->all());
        return [
            'groups' => $this->collection->map(function ($group) use ($audited) {
                return [
                    'id' => $group->id,
                    'has_audits' => isset($audited[$group->id]),
                    'item_id' => $group->item_id,
                    'name' => $group->name,
                    'description' => $group->description,
                    'created_at' => $this->formatDate($group->created_at),
                    'updated_at' => $this->formatDate($group->updated_at),
                    'deleted_at' => $this->formatDate($group->deleted_at),
                    'item' => $group->item,
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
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
