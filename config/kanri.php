<?php

return [

    /*
    | Radio en metros alrededor de la sucursal dentro del cual una visita o un pedido cuenta como "estaba en la sucursal".
    */
    'visit_radius' => (int) env('KANRI_VISIT_RADIUS', 150),

];
