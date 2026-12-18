<?php

namespace App\Http\Resources\Branch;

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
                'neighborhood' => $this->neighborhood,
                'phone' => $this->phone,
                'email' => $this->email,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'location_type' => array_search($this->location_type, LocationService::LOCATION_TYPES, true) ?: null,
                'location' => $this->locationWithZone(),
                'company' => $this->company,
                'phone_country' => $this->phone_country,
            ],
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }
}
