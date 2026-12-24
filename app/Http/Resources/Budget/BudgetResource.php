<?php

namespace App\Http\Resources\Budget;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class BudgetResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'budget' => [
                'id' => $this->id,
                'collection_id' => $this->collection_id,
                'branch_id' => $this->branch_id,
                'employee_id' => $this->employee_id,
                'trademark_id' => $this->trademark_id,
                'quantity' => $this->quantity,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'collection' => $this->collection,
                'branch' => $this->branch,
                'employee' => $this->employee,
                'trademark' => $this->trademark,
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }
}
