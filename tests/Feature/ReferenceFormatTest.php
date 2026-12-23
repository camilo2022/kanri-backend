<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\ReferenceFormatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * La referencia cumple alguna validación activa de su marca; una marca sin validaciones no recibe referencias. Al editar el
 * formato se exige solo si cambia la referencia o la marca.
 */
class ReferenceFormatTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function trademark(string $name, array $validations): object
    {
        return $this->make('Trademark', ['name' => $name, 'description' => 'ZTEST', 'settings' => ['validations' => $validations]]);
    }

    private function rule(string $regex, string $message = 'Debe iniciar con ZT y tener 4 números'): array
    {
        return ['id' => 1, 'regex' => $regex, 'message' => $message, 'created_at' => now()->toDateString(), 'updated_at' => null, 'deleted_at' => null];
    }

    public function test_the_message_lists_the_rules_and_has_no_colon_when_there_are_none(): void
    {
        $with_rule = $this->trademark('ZTEST CON REGLA', [$this->rule('/^ZT[0-9]{4}$/')]);
        $without_rule = $this->trademark('ZTEST SIN REGLA', []);
        $service = app(ReferenceFormatService::class);

        $this->assertNull($service->error($with_rule->id, 'ZT1234'));
        $this->assertSame("No cumple con ninguna de las validaciones:\n• Debe iniciar con ZT y tener 4 números", $service->error($with_rule->id, 'XX'));
        $this->assertSame('No cumple con ninguna de las validaciones.', $service->error($without_rule->id, 'ZT1234'));
    }

    public function test_editing_checks_the_format_only_when_the_reference_or_the_trademark_change(): void
    {
        $this->actingAs($this->makeUser(['products.update']), 'sanctum');
        $trademark = $this->trademark('ZTEST CON REGLA', [$this->rule('/^ZT[0-9]{4}$/')]);
        $empty = $this->trademark('ZTEST SIN REGLA', []);
        $subcategory = $this->make('Subcategory', ['name' => 'ZTEST SUBCATEGORIA', 'description' => 'ZTEST']);

        $product = new Product;
        $product->forceFill(['code' => 'ANTIGUO', 'subcategory_id' => $subcategory->id, 'trademark_id' => $trademark->id])->save();
        $url = '/api/products/update/'.$product->id;

        $this->putJson($url, ['code' => 'XX'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->putJson($url, ['trademark_id' => $empty->id])->assertStatus(422)->assertJsonValidationErrors(['trademark_id']);
        $this->putJson($url, ['code' => 'ANTIGUO'])->assertJsonMissingValidationErrors(['code']);
        $this->putJson($url, ['code' => 'ZT1234'])->assertSuccessful();
        $this->assertSame('ZT1234', $product->fresh()->code);
    }
}
