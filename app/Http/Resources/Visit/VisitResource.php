<?php

namespace App\Http\Resources\Visit;

use App\Models\Branch;
use App\Models\Customer;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'visit' => [
                'id' => $this->id,
                'employee_id' => $this->employee_id,
                'visited_type' => match ($this->visited_type) {
                    Branch::class => 'branch',
                    Customer::class => 'customer',
                    default => 'company',
                },
                'visited_id' => $this->visited_id,
                'branch_id' => $this->branch_id,
                'scheduled_date' => $this->formatDate($this->scheduled_date, 'Y-m-d'),
                'started_at' => $this->formatDate($this->started_at),
                'ended_at' => $this->formatDate($this->ended_at),
                'start_latitude' => $this->start_latitude,
                'start_longitude' => $this->start_longitude,
                'end_latitude' => $this->end_latitude,
                'end_longitude' => $this->end_longitude,
                'distance' => $this->distance,
                'status' => $this->status,
                'observations' => $this->observations ?? [],
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'employee' => $this->employee,
                'visited' => $this->visited,
                'branch' => $this->branch,
                'orders' => $this->orders,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
