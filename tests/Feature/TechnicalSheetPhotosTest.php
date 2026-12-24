<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\TechnicalSheet;
use App\Services\FileService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Las dos fotos de la ficha (delantera -D y trasera -T) comparten tipo y subtipo: guardar una no pisa la otra y cada una
 * reemplaza solo a la suya. Sin el final del nombre sigue habiendo un solo archivo por tipo y subtipo.
 */
class TechnicalSheetPhotosTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function sheet(): TechnicalSheet
    {
        Schema::disableForeignKeyConstraints();
        $sheet = new TechnicalSheet;
        $sheet->forceFill(['code' => 'ZTEST-F', 'consecutive' => 987654, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 987654]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        return $sheet;
    }

    private function photo(string $name): UploadedFile
    {
        return UploadedFile::fake()->image($name.'.png', 100, 100);
    }

    public function test_the_front_and_back_photos_do_not_replace_each_other(): void
    {
        Storage::fake('public');
        $service = app(FileService::class);
        $sheet = $this->sheet();

        $front = $service->save($sheet, $this->photo('ZT001-D'), 3, 11, 'public', 'technical_sheet', '-D');
        $back = $service->save($sheet, $this->photo('ZT001-T'), 3, 11, 'public', 'technical_sheet', '-T');

        $this->assertNotSame($front->id, $back->id);
        $this->assertSame('ZT001-D', $sheet->photo_d()->first()->name);
        $this->assertSame('ZT001-T', $sheet->photo_t()->first()->name);

        $new_front = $service->save($sheet, $this->photo('ZT001-D'), 3, 11, 'public', 'technical_sheet', '-D');

        $this->assertSame($front->id, $new_front->id, 'la delantera nueva reemplaza a la delantera');
        $this->assertSame($back->id, $sheet->photo_t()->first()->id, 'la trasera sigue ahí');
        $this->assertSame(2, File::where('model_type', TechnicalSheet::class)->where('model_id', $sheet->id)->count());
    }

    public function test_without_a_name_suffix_there_is_still_one_file_per_type_and_subtype(): void
    {
        Storage::fake('public');
        $service = app(FileService::class);
        $sheet = $this->sheet();

        $first = $service->save($sheet, $this->photo('UNA'), 2, 12, 'public', 'technical_sheet');
        $second = $service->save($sheet, $this->photo('OTRA'), 2, 12, 'public', 'technical_sheet');

        $this->assertSame($first->id, $second->id);
        $this->assertSame('OTRA', $second->fresh()->name);
        $this->assertSame(1, File::where('model_type', TechnicalSheet::class)->where('model_id', $sheet->id)->count());
    }

    public function test_a_transformation_only_copies_by_id_the_photos_of_the_origin_sheet(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser(['technical_sheets.transformations.store']), 'sanctum');
        $service = app(FileService::class);
        $sheet = $this->sheet();
        $front = $service->save($sheet, $this->photo('ZT001-D'), 3, 11, 'public', 'technical_sheet', '-D');
        $back = $service->save($sheet, $this->photo('ZT001-T'), 3, 11, 'public', 'technical_sheet', '-T');

        $send = fn ($photo_d, $photo_t) => $this->postJson('/api/technical_sheets/transformations/store', [
            'technical_sheet_id' => $sheet->id,
            'technical_sheet' => ['photo_d' => ['id' => $photo_d], 'photo_t' => ['id' => $photo_t]],
        ])->assertStatus(422);

        $send($back->id, $front->id)->assertJsonValidationErrors([
            'technical_sheet.photo_d.file' => 'La foto no es de la ficha de origen.',
            'technical_sheet.photo_t.file' => 'La foto no es de la ficha de origen.',
        ]);

        $send($front->id, $back->id)->assertJsonMissingValidationErrors(['technical_sheet.photo_d.file', 'technical_sheet.photo_t.file']);

        // Sin archivo y sin la foto de origen, la ficha nueva no nace
        $send(null, null)->assertJsonValidationErrors(['technical_sheet.photo_d.file', 'technical_sheet.photo_t.file']);

        $with_files = $this->post('/api/technical_sheets/transformations/store', [
            'technical_sheet_id' => $sheet->id,
            'technical_sheet' => ['photo_d' => ['file' => $this->photo('ZT001-D')], 'photo_t' => ['file' => $this->photo('ZT001-T')]],
        ], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(['El archivo debe llamarse -D.'], $with_files->json('errors')['technical_sheet.photo_d.file']);
        $this->assertSame(['El archivo debe llamarse -T.'], $with_files->json('errors')['technical_sheet.photo_t.file']);
    }

    public function test_a_code_or_a_photo_name_sent_as_a_list_is_a_validation_error(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save', 'technical_sheets.transformations.store']), 'sanctum');
        $sheet = $this->sheet();

        $this->postJson('/api/management/collections/save', ['id' => $sheet->id, 'product' => ['code' => ['ZT001']], 'photo_d' => ['name' => ['ZT001-D']], 'photo_t' => ['name' => 'ZT001-T']])
            ->assertStatus(422)->assertJsonValidationErrors(['product.code', 'photo_d.name'])->assertJsonMissingValidationErrors(['photo_t.name']);

        $this->post('/api/management/collections/save', ['product' => ['code' => ['ZT001']], 'photo_d' => ['file' => $this->photo('ZT001-D')], 'photo_t' => ['file' => $this->photo('ZT001-T')]], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['product.code']);

        $this->postJson('/api/management/collections/save', ['id' => $sheet->id, 'product' => ['code' => 'ZT001'], 'photo_d' => ['name' => ['ZT001-D']], 'photo_t' => ['name' => 'OTRO-T']])
            ->assertStatus(422)->assertJsonValidationErrors(['photo_d.name', 'photo_t' => 'El nombre del archivo debe ser ZT001-T.']);

        $this->post('/api/technical_sheets/transformations/store', [
            'technical_sheet_id' => $sheet->id,
            'product' => ['code' => ['ZT001']],
            'technical_sheet' => ['photo_d' => ['file' => $this->photo('ZT001-D')], 'photo_t' => ['file' => $this->photo('ZT001-T')]],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['product.code']);
    }

    public function test_collection_management_asks_for_both_photos_only_on_a_new_sheet(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save']), 'sanctum');
        $sheet = $this->sheet();

        $send = fn (array $body) => $this->post('/api/management/collections/save', $body, ['Accept' => 'application/json'])->assertStatus(422);

        $send(['photo_d' => ['name' => 'ZT001-D'], 'photo_t' => ['name' => 'ZT001-T']])->assertJsonValidationErrors(['photo_d.file', 'photo_t.file']);
        $send(['photo_d' => ['file' => $this->photo('ZT001-D')], 'photo_t' => ['file' => $this->photo('ZT001-T')]])->assertJsonMissingValidationErrors(['photo_d.file', 'photo_t.file']);
        $send(['id' => $sheet->id, 'photo_d' => ['name' => 'ZT001-D'], 'photo_t' => ['name' => 'ZT001-T']])->assertJsonMissingValidationErrors(['photo_d.file', 'photo_t.file']);
    }
}
