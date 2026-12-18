<?php

namespace App\Http\Resources\Company;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'company' => [
                'id' => $this->id,
                'name' => $this->name,
                'document' => $this->document,
                'email' => $this->email,
                'phone' => $this->phone,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'customer' => $this->customer,
                'document_type' => $this->document_type,
                'phone_country' => $this->phone_country,
                'branches' => $this->whenLoaded('branches'),
            ],
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }
}
