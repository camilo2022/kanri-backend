<?php

namespace App\Http\Resources\Geolocation;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class GeolocationResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'geolocation' => [
                'id' => $this->id,
                'employee_id' => $this->employee_id,
                'type' => $this->type,
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'accuracy' => $this->accuracy,
                'recorded_at' => $this->formatDate($this->recorded_at),
                'created_at' => $this->formatDate($this->created_at),
                'employee' => $this->employee,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
