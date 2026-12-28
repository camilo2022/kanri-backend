<?php

namespace App\Http\Requests\Visit;

use App\Services\PermissionService;
use Illuminate\Foundation\Http\FormRequest;

class VisitOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        // Quien arma pedidos elige entre los mismos clientes
        return ['visits.store', 'visits.store.seller', 'orders.store'];
    }

    public function rules(): array
    {
        return [];
    }
}
