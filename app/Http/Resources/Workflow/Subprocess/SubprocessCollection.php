<?php

namespace App\Http\Resources\Workflow\Subprocess;

use Carbon\Carbon;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;

class SubprocessCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Subprocess::class, $this->collection->pluck('id')->all());
        return [
            'subprocesses' => $this->collection->map(function ($subprocess) use ($audited) {
                return [
                    'id' => $subprocess->id,
                    'has_audits' => isset($audited[$subprocess->id]),
                    'item_id' => $subprocess->item_id,
                    'name' => $subprocess->name,
                    'description' => $subprocess->description,
                    'created_at' => $this->formatDate($subprocess->created_at),
                    'updated_at' => $this->formatDate($subprocess->updated_at),
                    'deleted_at' => $this->formatDate($subprocess->deleted_at),
                    'settings' => $subprocess->settings,
                    'item' => $subprocess->item,
                    'process' => $subprocess->process,
                    'before_subprocesses' => $subprocess->before_subprocesses,
                    'after_subprocesses' => $subprocess->after_subprocesses,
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
