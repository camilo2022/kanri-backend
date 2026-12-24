<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Models\Rule;
use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * rules:clean-catalog: por defecto solo muestra; con --apply desactiva lo que tiene registros, elimina lo que no, separa California
 * por marca, y correrlo dos veces no duplica nada.
 */
class CleanRuleCatalogTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function ruleWithId(int $id, string $name, array $relations = []): Rule
    {
        $rule = new Rule;
        $rule->forceFill(['id' => $id, 'name' => $name, 'description' => $name, 'settings' => ['capacities' => [['people' => 1, 'time' => 10, 'time_unit' => 'seg']]]])->save();

        foreach ($relations as $key => $ids) {
            $rule->auditSync($key, $ids);
        }

        return $rule;
    }

    private function use(Rule $rule): void
    {
        Schema::disableForeignKeyConstraints();
        $detail = new ProductivityDetail;
        $detail->forceFill(['model_type' => Process::class, 'model_id' => 1, 'production_order_id' => 1, 'productivity_id' => 1, 'rule_id' => $rule->id, 'start' => now()])->save();
        Schema::enableForeignKeyConstraints();
    }

    public function test_it_only_shows_without_apply_and_applies_once_with_it(): void
    {
        config(['audit.console' => true]);

        $process = $this->make('Process', ['name' => 'ZTEST TERMINACION', 'description' => 'ZTEST']);
        $prenda = $this->make('GarmentType', ['name' => 'ZTEST PRENDA', 'description' => 'ZTEST']);

        $used = $this->ruleWithId(27576, 'ZTEST LAVANDERIA USADA', ['process' => [$process->id]]);
        $free = $this->ruleWithId(27577, 'ZTEST LAVANDERIA LIBRE', ['process' => [$process->id]]);
        $california = $this->ruleWithId(27650, 'TERMINACIÓN · GARRA · TP CLASICO · MA CALIFORNIA', ['process' => [$process->id], 'garment_type' => [$prenda->id]]);
        $alone = $this->ruleWithId(27556, 'PREPARACION · COLA · MA CALIFORNIA');
        $this->use($used);

        foreach (['CALIFORNIA DAMA', 'CALIFORNIA CABALLERO', 'CALIFORNIA KIDS', 'CALIFORNIA TEENS'] as $brand) {
            Trademark::where('name', $brand)->exists() || $this->make('Trademark', ['name' => $brand, 'description' => $brand]);
        }

        $this->artisan('rules:clean-catalog')->assertSuccessful();
        $this->assertNotNull(Rule::find(27577));
        $this->assertSame(0, Rule::where('name', 'like', '%CALIFORNIA DAMA')->count());

        $this->artisan('rules:clean-catalog', ['--apply' => true])->assertSuccessful();

        $this->assertNull(Rule::withTrashed()->find(27577));
        $this->assertTrue(Rule::withTrashed()->find(27576)->trashed());
        $this->assertNull(Rule::withTrashed()->find(27650));
        $this->assertSame('PREPARACION · COLA', Rule::find(27556)->name);

        $copies = Rule::where('name', 'like', 'TERMINACIÓN · GARRA · TP CLASICO · MA CALIFORNIA %')->get();
        $this->assertCount(4, $copies);
        $this->assertSame([$prenda->id], $copies->first()->garment_type()->pluck('subitems.id')->all());
        $this->assertSame(1, $copies->first()->trademark()->count());

        $this->artisan('rules:clean-catalog', ['--apply' => true])->assertSuccessful();
        $this->assertCount(4, Rule::where('name', 'like', 'TERMINACIÓN · GARRA · TP CLASICO · MA CALIFORNIA %')->get());

        foreach (glob(storage_path('app/rules-clean-catalog-*.json')) as $file) {
            unlink($file);
        }
    }
}
