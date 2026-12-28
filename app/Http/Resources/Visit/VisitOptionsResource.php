<?php

namespace App\Http\Resources\Visit;

use App\Models\Branch;
use App\Models\Customer;
use Illuminate\Http\Resources\Json\JsonResource;

class VisitOptionsResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'visited_types' => collect($this['visited_types'])->map(fn ($type) => match ($type) {
                Branch::class => 'branch',
                Customer::class => 'customer',
                default => 'company',
            })->all(),
            'customers' => $this['branches']->groupBy('company.customer_id')->map(fn ($customer) => [
                'id' => $customer->first()->company->customer->id,
                'name' => $customer->first()->company->customer->name,
                'companies' => $customer->groupBy('company_id')->map(fn ($company) => [
                    'id' => $company->first()->company->id,
                    'name' => $company->first()->company->name,
                    'branches' => $company->map(fn ($branch) => [
                        'id' => $branch->id,
                        'code' => $branch->code,
                        'name' => $branch->name,
                        'city' => $branch->location?->name,
                    ])->values(),
                ])->sortBy('name')->values(),
            ])->sortBy('name')->values(),
        ];
    }
}
