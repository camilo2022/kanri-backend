<?php

namespace Tests\Feature;

use App\Models\Trademark;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Buscar en Marcas también encuentra las marcas por el nombre o la descripción de su grupo.
 */
class TrademarkSearchByGroupTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    public function test_searching_a_group_name_brings_its_trademarks(): void
    {
        $group = $this->make('Group', ['name' => 'ZTESTGRUPOCABALLERO', 'description' => 'ZTESTGRUPOCABALLERO']);
        $in = $this->make('Trademark', ['name' => 'ZTESTMARCAUNO', 'description' => 'ZTESTMARCAUNO', 'settings' => ['code' => 'ZU1']]);
        $in->group()->attach($group->id);
        $out = $this->make('Trademark', ['name' => 'ZTESTMARCADOS', 'description' => 'ZTESTMARCADOS', 'settings' => ['code' => 'ZU2']]);

        $names = Trademark::query()->search('ZTESTGRUPOCABALLERO')->pluck('name')->all();

        $this->assertSame(['ZTESTMARCAUNO'], $names);
        $this->assertSame(['ZTESTMARCADOS'], Trademark::query()->search('ZTESTMARCADOS')->pluck('name')->all());
        $this->assertNotNull($out);
    }
}
