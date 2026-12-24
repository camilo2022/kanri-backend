<?php

namespace App\Http\Resources\Trademark;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class TrademarkResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'trademark' => [
                'id' => $this->id,
                'item_id' => $this->item_id,
                'name' => $this->name,
                'description' => $this->description,
                'logo' => $this->logo,
                'cover' => $this->cover,
                'settings' => $this->settings,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'item' => $this->item,
                'group' => $this->group,
                'sizes' => $this->sizes,
            ]
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
