<?php

namespace App\Traits;

use Illuminate\Contracts\Validation\Validator;

/**
 * La productividad y la secuencia de un proceso, subproceso u operación solo se configuran si pertenece a la orden de
 * producción (`settings.in_production_order`): sin esa marca no entra a productividad y esos datos no se aceptan.
 */
trait ValidatesProductionOrderScope
{
    /**
     * @param  array<string, mixed>  $values  Campo del formulario => valor que quedaría; vacío, apagado o sin elegir no cuenta
     * @param  string  $subject  «El proceso», «El subproceso» o «La operación»
     */
    protected function validateProductionOrderScope(Validator $validator, bool $in_production_order, array $values, string $subject): void
    {
        if ($in_production_order) {
            return;
        }

        foreach ($values as $field => $value) {
            if ($value) {
                $validator->errors()->add($field, "{$subject} no pertenece a la orden de producción: este dato solo se configura cuando pertenece.");
            }
        }
    }
}
