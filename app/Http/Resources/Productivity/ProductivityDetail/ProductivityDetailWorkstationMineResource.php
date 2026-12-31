<?php

namespace App\Http\Resources\Productivity\ProductivityDetail;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Puestos del empleado que inició sesión, con el código que abre la estación (el mismo del QR): `workstations`, a los que
 * entra según lo que tiene a esta hora (ProductivityDetailService::employeeWorkstations); `own`, su puesto fijo; y `running`,
 * los trabajos en curso en los que está, en su puesto o prestado en otro. Recibe las tres listas.
 */
class ProductivityDetailWorkstationMineResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'workstations' => $this->resource['workstations']->values(),
            'own' => $this->resource['own']->values(),
            'running' => $this->resource['running']->values(),
        ];
    }
}
