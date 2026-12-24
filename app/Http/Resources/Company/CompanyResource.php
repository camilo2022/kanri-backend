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
                'settings' => $this->settings,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'customer' => $this->customer,
                'document_type' => $this->document_type,
                'phone_country' => $this->phone_country,
                'level' => $this->level->first(),
                'branches' => $this->branches,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
