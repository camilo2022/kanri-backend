<?php

namespace App\Http\Resources\Geolocation;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\ResourceCollection;

class GeolocationCollection extends ResourceCollection
{
    public function toArray($request)
    {
        return [
            'geolocations' => $this->collection->map(function ($item) {
                return [
                    'id' => $item->id,
                    'employee_id' => $item->employee_id,
                    'type' => $item->type,
                    'latitude' => $item->latitude,
                    'longitude' => $item->longitude,
                    'accuracy' => $item->accuracy,
                    'recorded_at' => $this->formatDate($item->recorded_at),
                    'created_at' => $this->formatDate($item->created_at),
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
