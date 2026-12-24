<?php

namespace App\Http\Resources\Employee;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'employee' => [
                'id' => $this->id,
                'person_id' => $this->person_id,
                'position_id' => $this->position_id,
                'risk_manager_id' => $this->risk_manager_id,
                'health_entity_id' => $this->health_entity_id,
                'pension_fund_id' => $this->pension_fund_id,
                'compensation_fund_id' => $this->compensation_fund_id,
                'workstation_id' => $this->workstation_id,
                'start_date' => $this->formatDate($this->start_date, 'Y-m-d'),
                'end_date' => $this->formatDate($this->end_date, 'Y-m-d'),
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'person' => $this->person,
                'position' => $this->position,
                'user' => $this->user,
                'risk_manager' => $this->risk_manager,
                'health_entity' => $this->health_entity,
                'pension_fund' => $this->pension_fund,
                'compensation_fund' => $this->compensation_fund,
                'workstation' => $this->workstation,
                'headquarters' => $this->headquarters,
                'zones' => $this->zones,
                'subzones' => $this->subzones,
                'trademarks' => $this->trademarks,
                'warehouses' => $this->warehouses,
                'companies' => $this->companies,
                'branches' => $this->branches,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
