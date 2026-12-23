<?php

namespace Tests\Feature;

use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderStoreRequest;
use App\Http\Requests\TechnicalSheet\ProductionOrder\ProductionOrderUpdateRequest;
use App\Http\Requests\TechnicalSheet\TechnicalSheetStoreRequest;
use App\Http\Requests\TechnicalSheet\TechnicalSheetUpdateRequest;
use App\Http\Requests\TechnicalSheet\Transformation\TransformationStoreRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Máximos de los números de la ficha y del lote: medida de pretina 200 (cabe en la columna), botones 50, largo del trazo
 * entre más de 0 y 100, cantidad del trazo 100.000 y eficiencia 100.
 */
class NumericLimitsTest extends TestCase
{
    private function fails(string $request, string $field, mixed $value): bool
    {
        $rules = Arr::only((new $request)->rules(), [$field]);
        $this->assertNotEmpty($rules, "$request no tiene regla para $field");

        return Validator::make(Arr::undot([str_replace('*', '0', $field) => $value]), $rules)->fails();
    }

    public function test_the_sheet_numbers_have_a_maximum(): void
    {
        $fields = [
            TechnicalSheetStoreRequest::class => '',
            TechnicalSheetUpdateRequest::class => '',
            TransformationStoreRequest::class => 'technical_sheet.',
        ];

        foreach ($fields as $request => $prefix) {
            $this->assertTrue($this->fails($request, $prefix.'measure_of_waistband', 99999999999), $request);
            $this->assertTrue($this->fails($request, $prefix.'measure_of_waistband', 200.01), $request);
            $this->assertTrue($this->fails($request, $prefix.'measure_of_waistband', 10.123), $request);
            $this->assertFalse($this->fails($request, $prefix.'measure_of_waistband', 50.5), $request);
            $this->assertTrue($this->fails($request, $prefix.'number_of_buttons', 51), $request);
            $this->assertFalse($this->fails($request, $prefix.'number_of_buttons', 11), $request);
        }
    }

    public function test_the_lot_numbers_have_a_maximum(): void
    {
        foreach ([ProductionOrderStoreRequest::class, ProductionOrderUpdateRequest::class] as $request) {
            $this->assertTrue($this->fails($request, 'settings.*.large', 999999999), $request);
            $this->assertTrue($this->fails($request, 'settings.*.large', 0), $request);
            $this->assertTrue($this->fails($request, 'settings.*.large', -1), $request);
            $this->assertFalse($this->fails($request, 'settings.*.large', 9.23), $request);
            $this->assertTrue($this->fails($request, 'settings.*.quantity', 100001), $request);
            $this->assertFalse($this->fails($request, 'settings.*.quantity', 400), $request);
            $this->assertTrue($this->fails($request, 'efficiency', 9210), $request);
            $this->assertFalse($this->fails($request, 'efficiency', 85), $request);
        }
    }
}
