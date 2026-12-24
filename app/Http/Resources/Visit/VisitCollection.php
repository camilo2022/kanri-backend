<?php

namespace App\Http\Resources\Visit;

use App\Models\Branch;
use App\Models\Customer;
use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class VisitCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(\App\Models\Visit::class, $this->collection->pluck('id')->all());

        return [
            'visits' => $this->collection->map(function ($item) use ($audited) {
                return [
                    'id' => $item->id,
                    'has_audits' => isset($audited[$item->id]),
                    'employee_id' => $item->employee_id,
                    'visited_type' => match ($item->visited_type) {
                        Branch::class => 'branch',
                        Customer::class => 'customer',
                        default => 'company',
                    },
                    'visited_id' => $item->visited_id,
                    'branch_id' => $item->branch_id,
                    'scheduled_date' => $this->formatDate($item->scheduled_date, 'Y-m-d'),
                    'started_at' => $this->formatDate($item->started_at),
                    'ended_at' => $this->formatDate($item->ended_at),
                    'start_latitude' => $item->start_latitude,
                    'start_longitude' => $item->start_longitude,
                    'end_latitude' => $item->end_latitude,
                    'end_longitude' => $item->end_longitude,
                    'distance' => $item->distance,
                    'status' => $item->status,
                    'observations' => $item->observations ?? [],
                    'created_at' => $this->formatDate($item->created_at),
                    'updated_at' => $this->formatDate($item->updated_at),
                    'deleted_at' => $this->formatDate($item->deleted_at),
                    'employee' => $item->employee,
                    'visited' => $item->visited,
                    'branch' => $item->branch,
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
