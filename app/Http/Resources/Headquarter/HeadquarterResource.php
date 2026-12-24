<?php

namespace App\Http\Resources\Headquarter;

use App\Services\LocationService;
use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class HeadquarterResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'headquarter' => [
                'id' => $this->id,
                'code' => $this->code,
                'name' => $this->name,
                'location_type' => array_search($this->location_type, LocationService::LOCATION_TYPES, true) ?: null,
                'location' => $this->location,
                'address' => $this->address,
                'neighborhood' => $this->neighborhood,
                'phone_country' => $this->phone_country,
                'phone' => $this->phone,
                'settings' => $this->settings,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'enterprise' => $this->enterprise,
                'warehouses' => $this->warehouses,
                'zones' => $this->zones,
                'subzones' => $this->subzones,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
