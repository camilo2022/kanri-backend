<?php

namespace App\Http\Resources\User;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'user' => [
                'id' => $this->id,
                'employee_id' => $this->employee_id,
                'username' => $this->username,
                'created_at' => $this->formatDate($this->created_at),
                'updated_at' => $this->formatDate($this->updated_at),
                'deleted_at' => $this->formatDate($this->deleted_at),
                'employee' => $this->employee,
                'roles' => $this->roles,
                'permissions' => $this->permissions,
                'processes' => $this->processes,
                'subprocesses' => $this->subprocesses,
                'operations' => $this->operations,
                'headquarters' => $this->whenLoaded('headquarters'),
                'zones' => $this->whenLoaded('zones'),
                'subzones' => $this->whenLoaded('subzones'),
                'trademarks' => $this->whenLoaded('trademarks'),
            ],
        ];
    }

    protected function formatDate($date)
    {
        return $date ? Carbon::parse($date)->format('Y-m-d H:i:s') : null;
    }
}
