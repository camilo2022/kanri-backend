<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Color;
use App\Models\FileSubtype;
use App\Models\Size;
use App\Models\Supply;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Insumos con lista asociada (tallas por color) y foto: las listas y las fotos solo se revisan y se procesan si llegan, y lo
 * obligatorio cuenta lo ya guardado menos lo que se pide borrar.
 */
class SupplyListsPhotosTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private Supply $supply;

    /** @var array<int, Color> */
    private array $colors = [];

    /** @var array<int, Size> */
    private array $sizes = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        Storage::fake('public');

        foreach ([1, 2, 3] as $n) {
            $this->colors[$n] = $this->make('Color', ['name' => 'ZTEST COLOR '.$n, 'description' => 'ZTEST', 'settings' => ['code' => 'ZT'.$n]]);
            $this->sizes[$n] = $this->make('Size', ['name' => 'ZTEST TALLA '.$n, 'description' => 'ZTEST', 'settings' => ['finished_product' => false]]);
        }

        // El subtipo de las fotos de insumo no existe en la base de pruebas: la fila 18 es de otro catálogo y se usa dentro de la transacción
        DB::table('subitems')->where('id', Supply::PHOTO_FILE_SUBTYPE_ID)->update(['item_id' => FileSubtype::ITEM_ID, 'name' => 'ZTEST FOTO INSUMO']);
        FileSubtype::find(Supply::PHOTO_FILE_SUBTYPE_ID)->file_type()->sync([2]);

        $type = $this->make('SupplyType', ['name' => 'ZTEST BOTON', 'description' => 'ZTEST', 'settings' => [
            'has_supplies' => true,
            'in_technical_sheet' => false,
            'in_production_order' => false,
            'form' => [
                ['id' => 1, 'field' => 'color_id', 'label' => 'COLORES', 'type' => 'selectdinamic', 'path' => 'name', 'model' => Color::class, 'cardinality' => 'multiple', 'rules' => ['exists:subitems,id,item_id,App\Models\Color::ITEM_ID']],
                ['id' => 2, 'field' => 'sizes', 'label' => 'TALLAS', 'type' => 'associated', 'path' => 'name', 'model' => Size::class, 'cardinality' => 'single', 'associated_to' => 'color_id', 'finished_product' => false, 'rules' => ['exists:subitems,id,item_id,App\Models\Size::ITEM_ID']],
                ['id' => 3, 'field' => 'photo', 'label' => 'FOTO', 'type' => 'photo', 'cardinality' => 'single', 'rules' => ['required']],
            ],
        ]]);

        $this->supply = $this->make('Supply', ['name' => 'ZTEST BOTON UNO', 'description' => 'ZTEST', 'settings' => ['values' => [
            'sizes' => [['origin_id' => $this->colors[1]->id, 'ids' => [$this->sizes[1]->id]], ['origin_id' => $this->colors[2]->id, 'ids' => [$this->sizes[2]->id]]],
            'roll' => 9,
        ]]]);
        $this->supply->supply_type()->sync([$type->id]);
        $this->supply->related(Color::class)->sync([$this->colors[1]->id, $this->colors[2]->id]);
    }

    private function send(array $data)
    {
        return $this->post($this->updateUri('Supply', $this->supply), $data + ['_method' => 'PUT'], ['Accept' => 'application/json']);
    }

    private function photos(): int
    {
        return $this->supply->files()->count();
    }

    private function sizes(): array
    {
        $rows = collect($this->supply->fresh()->settings->values->sizes)->mapWithKeys(fn ($row) => [$row->origin_id => $row->ids])->all();
        ksort($rows);

        return $rows;
    }

    private function image(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 100, 100);
    }

    public function test_the_required_photo_is_not_asked_when_no_photo_field_is_involved(): void
    {
        $this->actingAsUpdater('Supply');

        $this->send(['name' => 'ZTEST BOTON DOS'])->assertSuccessful();
        $this->assertSame('ZTEST BOTON DOS', $this->supply->fresh()->name);
        $this->assertSame(0, $this->photos());
    }

    public function test_photos_are_added_and_the_last_required_one_cannot_be_deleted(): void
    {
        $this->actingAsUpdater('Supply');

        $this->send(['photos' => ['photo' => $this->image()]])->assertSuccessful();
        $this->assertSame(1, $this->photos());
        $file_id = $this->supply->files()->first()->id;

        $this->send(['deleted_files' => [$file_id]])->assertStatus(422)->assertJsonValidationErrors(['photos.photo']);
        $this->assertSame(1, $this->photos());

        $this->send(['deleted_files' => [$file_id], 'photos' => ['photo' => $this->image('otra.png')]])->assertSuccessful();
        $this->assertSame(1, $this->photos());
        $this->assertNotSame($file_id, $this->supply->files()->first()->id);
    }

    public function test_a_photo_that_is_assigned_or_changed_is_audited_with_the_visible_name_of_its_field(): void
    {
        $user = $this->actingAsUpdater('Supply');
        $user->givePermissionTo('supply_types.supplies.audit');
        $audit = fn () => collect($this->getJson('/api/typification/supply_types/supplies/audit/'.$this->supply->id)->assertSuccessful()->json('data.audits'))
            ->filter(fn ($item) => array_key_exists('FOTO', $item['new_values']))
            ->values();

        $this->send(['photos' => ['photo' => $this->image()]])->assertSuccessful();
        $this->assertSame('Asignada', $audit()->first()['new_values']['FOTO']);
        $this->assertArrayNotHasKey('FOTO', $audit()->first()['old_values']);

        $this->send(['photos' => ['photo' => $this->image('otra.png')]])->assertSuccessful();
        $changed = $audit()->first();
        $this->assertSame('Asignada', $changed['old_values']['FOTO']);
        $this->assertSame('Cambiada', $changed['new_values']['FOTO']);
        $this->assertCount(2, $audit());
    }

    public function test_the_associated_list_is_replaced_only_when_sent_and_keeps_the_legacy_keys(): void
    {
        $this->actingAsUpdater('Supply');

        $this->send(['name' => 'ZTEST BOTON TRES'])->assertSuccessful();
        $this->assertSame([$this->colors[1]->id => [$this->sizes[1]->id], $this->colors[2]->id => [$this->sizes[2]->id]], $this->sizes());

        $this->send(['values' => ['sizes' => [
            ['origin_id' => $this->colors[1]->id, 'ids' => [$this->sizes[1]->id, $this->sizes[3]->id]],
            ['origin_id' => $this->colors[2]->id, 'ids' => [$this->sizes[2]->id]],
        ]]])->assertSuccessful();

        $this->assertSame([$this->colors[1]->id => [$this->sizes[1]->id, $this->sizes[3]->id], $this->colors[2]->id => [$this->sizes[2]->id]], $this->sizes());
        $this->assertSame(9, $this->supply->fresh()->settings->values->roll);
    }

    public function test_an_associated_row_needs_an_origin_that_stays_chosen(): void
    {
        $this->actingAsUpdater('Supply');

        $this->send(['values' => ['sizes' => [['origin_id' => $this->colors[3]->id, 'ids' => [$this->sizes[1]->id]]]]])->assertStatus(422);

        $this->send(['class' => ['color_id' => [$this->colors[1]->id]], 'values' => ['sizes' => [['origin_id' => $this->colors[1]->id, 'ids' => [$this->sizes[1]->id]]]]])->assertSuccessful();
        $this->assertSame([$this->colors[1]->id => [$this->sizes[1]->id]], $this->sizes());
    }

    public function test_empty_and_unchanged_bodies_are_rejected(): void
    {
        $this->actingAsUpdater('Supply');

        $this->send([])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->send(['name' => 'ZTEST BOTON UNO'])->assertStatus(422)->assertJsonValidationErrors(['fields']);
    }
}
