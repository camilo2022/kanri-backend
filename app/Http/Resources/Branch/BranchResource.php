<?php

namespace App\Http\Resources\Branch;

use App\Models\City;
use App\Services\LocationService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'branch' => [
                'id' => $this->id,
                'code' => $this->code,
                'name' => $this->name,
                'address' => $this->address,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'has_impulse' => $this->has_impulse,
                'has_display' => $this->has_display,
                'employee' => $this->employee->first(),
                'neighborhood' => $this->neighborhood,
                'phone' => $this->phone,
                'email' => $this->email,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'location_type' => array_search($this->location_type, LocationService::LOCATION_TYPES, true) ?: null,
                'location' => $this->location instanceof City
                    ? $this->location->setRelation('zone', $this->location->zone?->first())->setRelation('subzone', $this->location->subzone?->first())
                    : $this->location,
                'company' => $this->company,
                'phone_country' => $this->phone_country,
                'range' => $this->range->first(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
