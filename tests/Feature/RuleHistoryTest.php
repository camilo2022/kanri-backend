<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Rule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use OwenIt\Auditing\Models\Audit;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las condiciones de una regla (proceso, marca, tipo de prenda…) y los pesos del ítem de reglas quedan en el historial.
 */
class RuleHistoryTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_the_conditions_of_a_rule_are_audited_when_they_change(): void
    {
        config(['audit.console' => true]);

        $rule = $this->make('Rule', ['name' => 'ZTEST REGLA', 'description' => 'ZTEST', 'settings' => ['capacities' => []]]);
        $first = $this->make('GarmentType', ['name' => 'ZTEST PRENDA UNO', 'description' => 'ZTEST']);
        $second = $this->make('GarmentType', ['name' => 'ZTEST PRENDA DOS', 'description' => 'ZTEST']);

        $rule->auditSync('garment_type', [$first->id]);
        $rule->auditSync('garment_type', [$second->id]);
        $rule->auditSync('garment_type', [$second->id]);

        $audits = Audit::where('auditable_type', Rule::class)->where('auditable_id', $rule->id)->where('event', 'sync')->get();

        $this->assertCount(2, $audits);
        $this->assertSame([$second->id], $rule->garment_type()->pluck('subitems.id')->all());
    }

    public function test_the_weights_are_audited_and_saving_the_same_ones_changes_nothing(): void
    {
        config(['audit.console' => true]);

        $this->actingAs($this->makeUser(['rules.setting']), 'sanctum');
        $weights = ['trademark' => 1, 'group' => 1, 'subcategory' => 2];

        $this->putJson('/api/rules/setting/'.Rule::ITEM_ID, ['settings' => ['weights' => $weights]])->assertSuccessful();
        $this->assertEquals($weights, (array) Item::find(Rule::ITEM_ID)->settings->weights);
        $this->assertSame(1, Audit::where('auditable_type', Item::class)->where('auditable_id', Rule::ITEM_ID)->count());

        $this->putJson('/api/rules/setting/'.Rule::ITEM_ID, ['settings' => ['weights' => $weights]])->assertSuccessful();
        $this->assertSame(1, Audit::where('auditable_type', Item::class)->where('auditable_id', Rule::ITEM_ID)->count());
        $this->assertNotNull(Item::find(Rule::ITEM_ID)->settings->scope);
    }
}
