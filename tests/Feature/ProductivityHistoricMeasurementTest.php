<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Services\ProductivityDetailService;
use Tests\TestCase;

/**
 * Un registro de trabajo se mide como quedó congelado en `settings.standard.measurement`; solo si no lo tiene usa la medición
 * actual de su puesto. Cambiar la configuración del proceso no cambia los registros viejos.
 */
class ProductivityHistoricMeasurementTest extends TestCase
{
    private int $next_id = 987000;

    private function detail(?string $stored, string $current): ProductivityDetail
    {
        $process = new Process;
        $process->settings = ['productivity_measurement' => $current];
        $process->id = ++$this->next_id;

        $detail = new ProductivityDetail;
        $detail->settings = $stored ? ['standard' => ['measurement' => $stored]] : [];
        $detail->setRelation('model', $process);

        return $detail;
    }

    public function test_the_frozen_measurement_wins_over_the_current_configuration(): void
    {
        $service = app(ProductivityDetailService::class);

        $this->assertTrue($service->detailMeasuredByUnits($this->detail('units', 'lots')));
        $this->assertFalse($service->detailMeasuredByUnits($this->detail('lot', 'units')));
    }

    public function test_without_a_frozen_measurement_the_current_one_is_used(): void
    {
        $service = app(ProductivityDetailService::class);

        $this->assertTrue($service->detailMeasuredByUnits($this->detail(null, 'units')));
        $this->assertFalse($service->detailMeasuredByUnits($this->detail(null, 'lots')));
    }
}
