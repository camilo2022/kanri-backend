<?php

namespace App\Http\Resources\Enterprise;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class EnterpriseResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'enterprise' => [
                'id' => $this->id,
                'document' => $this->document,
                'name' => $this->name,
                'trade_name' => $this->trade_name,
                'email' => $this->email,
                'address' => $this->address,
                'neighborhood' => $this->neighborhood,
                'phone_country' => $this->phone_country,
                'phone' => $this->phone,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'document_type' => $this->document_type,
                'country' => $this->country,
                'legal_representative' => $this->legal_representative,
                'logo' => $this->logo,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
