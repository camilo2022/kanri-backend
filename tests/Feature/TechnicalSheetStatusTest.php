<?php

namespace Tests\Feature;

use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Estados de la ficha: Pendiente → En revisión → Aprobado (con todos sus procesos Aprobado), se puede reabrir de Aprobado a
 * En revisión, cancelar si no tiene lotes y una cancelada solo vuelve a Pendiente.
 */
class TechnicalSheetStatusTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private TechnicalSheet $sheet;

    private TechnicalSheetDetail $detail;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
        $this->actingAs($this->makeUser(['technical_sheets.update']), 'sanctum');

        $process = $this->make('Process', ['name' => 'ZTEST PROCESO', 'description' => 'ZTEST']);

        Schema::disableForeignKeyConstraints();
        $this->sheet = new TechnicalSheet;
        $this->sheet->forceFill(['code' => 'ZTEST-E', 'consecutive' => 987655, 'date' => now()->toDateString(), 'status' => TechnicalSheet::PENDING, 'physical_sample' => false, 'number_of_buttons' => 0, 'measure_of_waistband' => 1, 'product_id' => 987655]
            + array_fill_keys(['collection_id', 'garment_type_id', 'subgroup_id', 'wash_tone_id', 'color_id', 'waistband_type_id', 'boot_type_id', 'yoke_type_id', 'back_type_id', 'pattern_maker_id'], 1))->save();
        Schema::enableForeignKeyConstraints();

        $this->detail = $this->make('TechnicalSheetDetail', ['technical_sheet_id' => $this->sheet->id, 'model_type' => Process::class, 'model_id' => $process->id, 'status' => TechnicalSheetDetail::PENDING]);
    }

    private function change(string $status)
    {
        return $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['status' => $status]);
    }

    private function rejected(string $status): string
    {
        $response = $this->change($status)->assertStatus(422)->assertJsonValidationErrors(['status']);

        return $response->json('errors.status.0');
    }

    private function accepted(string $status): void
    {
        $this->change($status)->assertSuccessful();
        $this->assertSame($status, $this->sheet->fresh()->status);
    }

    public function test_the_sheet_follows_the_allowed_steps(): void
    {
        $this->assertSame('Una ficha Pendiente no puede pasar a Aprobado: solo a En revisión o Cancelado.', $this->rejected(TechnicalSheet::APPROVED));
        $this->accepted(TechnicalSheet::REVIEW);

        $this->assertSame('La ficha solo puede quedar Aprobado si todos sus procesos están Aprobado.', $this->rejected(TechnicalSheet::APPROVED));
        $this->rejected(TechnicalSheet::PENDING);

        $this->detail->status = TechnicalSheetDetail::APPROVED;
        $this->detail->save();
        $this->accepted(TechnicalSheet::APPROVED);

        $this->rejected(TechnicalSheet::PENDING);
        $this->accepted(TechnicalSheet::REVIEW);
    }

    public function test_a_sheet_with_lots_is_not_cancelled_and_a_cancelled_one_only_goes_back_to_pending(): void
    {
        $this->accepted(TechnicalSheet::REVIEW);

        Schema::disableForeignKeyConstraints();
        $order = new ProductionOrder;
        $order->forceFill(['consecutive' => 'ZT'.random_int(100000, 999999), 'cut' => 'A', 'technical_sheet_id' => $this->sheet->id, 'uuid' => (string) Str::uuid(), 'status' => ProductionOrder::APPROVED])->save();
        Schema::enableForeignKeyConstraints();

        $this->assertSame('No se puede cancelar la ficha: tiene lotes. Cancela primero sus lotes.', $this->rejected(TechnicalSheet::CANCELLED));

        $order->status = ProductionOrder::CANCELLED;
        $order->save();
        $this->accepted(TechnicalSheet::CANCELLED);

        $this->rejected(TechnicalSheet::REVIEW);
        $this->rejected(TechnicalSheet::APPROVED);
        $this->accepted(TechnicalSheet::PENDING);
    }

    public function test_the_processes_of_a_pending_sheet_do_not_change_state(): void
    {
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::REVIEW];

        $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['technical_sheet_details' => [$detail]])
            ->assertStatus(422)->assertJsonValidationErrors(['technical_sheet_details.'.$this->detail->model_id]);
    }

    public function test_saving_without_changes_is_reported_and_a_real_change_is_saved(): void
    {
        $url = '/api/technical_sheets/update/'.$this->sheet->id;
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING];

        $this->putJson($url, ['technical_sheet_details' => [$detail]])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->putJson($url, ['status' => TechnicalSheet::PENDING])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->putJson($url, ['technical_sheet_details' => [$detail], 'observation' => 'ZTEST CAMBIO'])->assertSuccessful();
        $this->assertSame('ZTEST CAMBIO', $this->sheet->fresh()->observation);
    }

    public function test_an_approved_or_cancelled_sheet_only_changes_state(): void
    {
        $url = '/api/technical_sheets/update/'.$this->sheet->id;
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::APPROVED];
        $key = 'technical_sheet_details.'.$this->detail->model_id;

        $this->detail->status = TechnicalSheetDetail::APPROVED;
        $this->detail->save();
        $this->sheet->forceFill(['status' => TechnicalSheet::APPROVED])->save();

        $this->putJson($url, ['observation' => 'ZTEST CANDADO', 'number_of_buttons' => 3])
            ->assertStatus(422)
            ->assertJsonPath('errors.observation.0', 'La ficha está Aprobado: no admite cambios. Pásala primero a En revisión.')
            ->assertJsonValidationErrors(['number_of_buttons']);
        $this->putJson($url, ['technical_sheet_details' => [$detail + ['reopened' => true]]])
            ->assertStatus(422)->assertJsonValidationErrors([$key]);
        $this->putJson($url, ['status' => TechnicalSheet::CANCELLED, 'observation' => 'ZTEST CANDADO'])
            ->assertStatus(422)->assertJsonValidationErrors(['observation'])->assertJsonMissingValidationErrors(['status']);
        $this->assertNull($this->sheet->fresh()->observation);

        // Devolverla y corregirla en el mismo guardado sí se permite
        $this->putJson($url, ['status' => TechnicalSheet::REVIEW, 'observation' => 'ZTEST CANDADO', 'technical_sheet_details' => [$detail]])->assertSuccessful();
        $this->assertSame('ZTEST CANDADO', $this->sheet->fresh()->observation);

        // Solo el cambio de estado pasa, aunque lleguen todos sus procesos tal como están
        $this->accepted(TechnicalSheet::APPROVED);
        $this->putJson($url, ['status' => TechnicalSheet::CANCELLED, 'technical_sheet_details' => [$detail]])->assertSuccessful();

        $this->putJson($url, ['observation' => 'ZTEST OTRA'])
            ->assertStatus(422)
            ->assertJsonPath('errors.observation.0', 'La ficha está Cancelado: no admite cambios. Pásala primero a Pendiente.');
        $this->putJson($url, ['status' => TechnicalSheet::PENDING, 'observation' => 'ZTEST OTRA'])->assertSuccessful();
    }

    public function test_collection_management_does_not_change_a_locked_sheet(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save']), 'sanctum');
        $this->sheet->forceFill(['status' => TechnicalSheet::CANCELLED])->save();

        $body = fn (array $changes = []) => $changes + [
            'id' => $this->sheet->id,
            'code' => 'ZTEST-E',
            'collection_id' => 1,
            'garment_type_id' => 1,
            'wash_tone_id' => 1,
            'boot_type_id' => 1,
            'observation' => null,
            'status' => TechnicalSheet::CANCELLED,
            'product' => ['id' => 987655],
            'technical_sheet_details' => [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING]],
            'supplies' => [],
            'photo_d' => [],
            'photo_t' => [],
        ];
        $message = 'La ficha está Cancelado: no admite cambios. Pásala primero a Pendiente.';

        // Campos con el aviso del candado (la ficha de prueba no tiene catálogos reales: los demás errores no cuentan)
        $locked = fn (array $changes) => collect($this->postJson('/api/management/collections/save', $body($changes))->assertStatus(422)->json('errors'))
            ->filter(fn ($errors) => in_array($message, $errors, true))->keys()->sort()->values()->all();

        $this->assertSame(['observation', 'wash_tone_id'], $locked(['observation' => 'ZTEST CANDADO', 'wash_tone_id' => 2]));
        $this->assertSame([], $locked([]));

        $changed = $body()['technical_sheet_details'];
        $changed[0]['settings'] = ['static' => ['values' => ['ztest' => 'ZTEST']]];
        $this->assertSame(['technical_sheet_details.0'], $locked(['technical_sheet_details' => $changed]));

        $changed = $body()['technical_sheet_details'];
        $changed[0]['status'] = TechnicalSheetDetail::REVIEW;
        $this->assertSame(['technical_sheet_details.0'], $locked(['technical_sheet_details' => $changed]));

        // Al devolverla a Pendiente el candado ya no aplica
        $this->assertSame([], $locked(['observation' => 'ZTEST CANDADO', 'status' => TechnicalSheet::PENDING]));
        $this->assertNull($this->sheet->fresh()->observation);
    }

    public function test_collection_management_only_keeps_a_deactivated_catalog_the_sheet_already_had(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save']), 'sanctum');

        $active = $this->make('BootType', ['name' => 'ZTEST BOTA ACTIVA', 'description' => 'ZTEST']);
        $kept = $this->make('BootType', ['name' => 'ZTEST BOTA GUARDADA', 'description' => 'ZTEST']);
        $other = $this->make('BootType', ['name' => 'ZTEST BOTA OTRA', 'description' => 'ZTEST']);
        $typology = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA', 'description' => 'ZTEST']);
        $kept->delete();
        $other->delete();
        $typology->delete();

        $errors = fn (array $body) => array_keys($this->postJson('/api/management/collections/save', $body + [
            'status' => TechnicalSheet::PENDING,
            'technical_sheet_details' => [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING]],
            'supplies' => [],
        ])->assertStatus(422)->json('errors'));

        // Una ficha nueva no usa ninguno desactivado
        $this->assertContains('boot_type_id', $errors(['boot_type_id' => $kept->id]));
        $this->assertNotContains('boot_type_id', $errors(['boot_type_id' => $active->id]));

        // Una existente conserva el que ya tenía, pero no cambia a otro desactivado
        $this->sheet->forceFill(['boot_type_id' => $kept->id])->save();

        $this->assertNotContains('boot_type_id', $errors(['id' => $this->sheet->id, 'boot_type_id' => $kept->id]));
        $this->assertContains('boot_type_id', $errors(['id' => $this->sheet->id, 'boot_type_id' => $other->id]));

        $with_typology = [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING, 'typology' => $typology->id]];
        $this->assertContains('technical_sheet_details.0.typology', $errors(['id' => $this->sheet->id, 'technical_sheet_details' => $with_typology]));
    }

    public function test_the_typology_belongs_to_the_process_of_the_detail(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save', 'technical_sheets.update']), 'sanctum');

        $process = Process::find($this->detail->model_id);
        $own = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA PROPIA', 'description' => 'ZTEST PROPIA']);
        $foreign = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA AJENA', 'description' => 'ZTEST AJENA']);
        $deactivated = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA BAJA', 'description' => 'ZTEST BAJA']);
        $subprocess = $this->make('Subprocess', ['name' => 'ZTEST SUBPROCESO', 'description' => 'ZTEST']);
        $process->typologies()->attach([$own->id, $deactivated->id]);
        $deactivated->delete();

        $detail = fn ($typology, $model = null) => [[
            'model_type' => $model ? $model::class : $this->detail->model_type,
            'model_id' => $model ? $model->id : $this->detail->model_id,
            'status' => TechnicalSheetDetail::PENDING,
            'typology' => $typology->id,
        ]];
        $saved = fn (array $details) => array_keys($this->postJson('/api/management/collections/save', ['id' => $this->sheet->id, 'status' => TechnicalSheet::PENDING, 'technical_sheet_details' => $details, 'supplies' => []])->assertStatus(422)->json('errors'));
        $updated = fn (array $details) => array_keys($this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['technical_sheet_details' => $details])->json('errors') ?? []);

        // Gestión de colecciones
        $this->assertContains('technical_sheet_details.0.typology', $saved($detail($foreign)));
        $this->assertContains('technical_sheet_details.0.typology', $saved($detail($deactivated)));
        $this->assertContains('technical_sheet_details.0.typology', $saved($detail($own, $subprocess)));
        $this->assertNotContains('technical_sheet_details.0.typology', $saved($detail($own)));

        // Editar ficha
        $this->assertContains('technical_sheet_details.0.typology', $updated($detail($foreign)));
        $this->assertContains('technical_sheet_details.0.typology', $updated($detail($deactivated)));
        $this->assertNotContains('technical_sheet_details.0.typology', $updated($detail($own)));

        // La que el proceso ya tenía en la ficha se conserva aunque ya no sea de ese proceso
        $this->detail->typology()->sync([$foreign->id]);

        $this->assertNotContains('technical_sheet_details.0.typology', $saved($detail($foreign)));
        $this->assertNotContains('technical_sheet_details.0.typology', $updated($detail($foreign)));
    }

    public function test_an_empty_typology_removes_it_and_a_missing_one_keeps_it(): void
    {
        $typology = $this->make('Typology', ['name' => 'ZTEST TIPOLOGIA QUITAR', 'description' => 'ZTEST QUITAR']);
        Process::find($this->detail->model_id)->typologies()->attach($typology->id);
        $this->detail->typology()->sync([$typology->id]);

        $url = '/api/technical_sheets/update/'.$this->sheet->id;
        $detail = ['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING];

        // Sin el campo no hay cambio y la tipología sigue
        $this->putJson($url, ['technical_sheet_details' => [$detail]])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->assertSame($typology->id, $this->detail->typology()->first()?->id);

        // Vacía, se quita
        $this->putJson($url, ['technical_sheet_details' => [$detail + ['typology' => null]]])->assertSuccessful();
        $this->assertNull($this->detail->typology()->first());

        // En una ficha con candado quitarla es un cambio
        $this->detail->typology()->sync([$typology->id]);
        $this->detail->forceFill(['status' => TechnicalSheetDetail::REVIEW])->save();
        $this->sheet->forceFill(['status' => TechnicalSheet::CANCELLED])->save();

        $this->putJson($url, ['technical_sheet_details' => [['status' => TechnicalSheetDetail::REVIEW, 'typology' => null] + $detail]])->assertStatus(422);
        $this->assertSame($typology->id, $this->detail->typology()->first()?->id);
    }

    public function test_an_id_sent_as_a_list_is_a_validation_error_and_another_id_does_not_free_a_code(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save', 'technical_sheets.update', 'technical_sheets.transformations.store']), 'sanctum');

        $this->postJson('/api/management/collections/save', ['id' => [$this->sheet->id], 'code' => 'ZTEST-E', 'product' => ['id' => [1], 'code' => 'ZTEST']])
            ->assertStatus(422)->assertJsonValidationErrors(['id', 'product.id']);

        Schema::disableForeignKeyConstraints();
        $other = $this->sheet->replicate()->forceFill(['code' => 'ZTEST-O', 'consecutive' => 987656, 'product_id' => 987656]);
        $other->save();
        Schema::enableForeignKeyConstraints();

        // El id del cuerpo no hace que se ignore otra ficha
        $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['id' => $other->id, 'code' => 'ZTEST-O'])
            ->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, ['id' => [$other->id], 'code' => 'ZTEST-N'])->assertSuccessful();

        $this->postJson('/api/technical_sheets/transformations/store', ['id' => $other->id, 'technical_sheet' => ['code' => 'ZTEST-O']])
            ->assertStatus(422)->assertJsonValidationErrors(['technical_sheet.code']);
        $this->postJson('/api/technical_sheets/transformations/store', ['id' => [$other->id], 'technical_sheet' => ['code' => 'ZTEST-O']])
            ->assertStatus(422)->assertJsonValidationErrors(['technical_sheet.code']);
    }

    public function test_collection_management_keeps_what_does_not_arrive(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save']), 'sanctum');

        $catalog = fn (string $model, string $name) => $this->make($model, ['name' => 'ZTEST '.$name, 'description' => 'ZTEST '.$name])->id;
        $trademark = $this->make('Trademark', ['name' => 'ZTEST MARCA', 'description' => 'ZTEST MARCA']);
        $product = $this->make('Product', ['code' => 'ZT-987655', 'trademark_id' => $trademark->id, 'subcategory_id' => $catalog('Subcategory', 'SUBCATEGORIA')]);
        $settings = ['static' => ['values' => ['note' => 'ZTEST']]];

        $this->sheet->forceFill(['product_id' => $product->id, 'observation' => 'ZTEST OBSERVACION', 'collection_id' => $catalog('Collection', 'COLECCION'),
            'garment_type_id' => $catalog('GarmentType', 'PRENDA'), 'wash_tone_id' => $catalog('WashTone', 'TONO'), 'boot_type_id' => $catalog('BootType', 'BOTA')])->save();
        $this->detail->forceFill(['settings' => $settings])->save();

        $body = [
            'id' => $this->sheet->id,
            'status' => TechnicalSheet::PENDING,
            'collection_id' => $this->sheet->collection_id,
            'garment_type_id' => $this->sheet->garment_type_id,
            'wash_tone_id' => $this->sheet->wash_tone_id,
            'boot_type_id' => $this->sheet->boot_type_id,
            'product' => ['id' => $product->id, 'code' => $product->code, 'trademark_id' => $product->trademark_id, 'subcategory_id' => $product->subcategory_id],
            'technical_sheet_details' => [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING]],
            'supplies' => SupplyType::with(['supplies'])->where('settings->in_technical_sheet', true)->get()->map(fn ($type) => $type->supplies->first()?->id)->filter()->values()->all(),
            'photo_d' => ['name' => 'ZT-987655-D'],
            'photo_t' => ['name' => 'ZT-987655-T'],
        ];

        $response = $this->postJson('/api/management/collections/save', $body);
        $this->assertSame([], $response->json('errors') ?? []);
        $response->assertSuccessful();

        $this->assertSame('ZTEST-E', $this->sheet->fresh()->code);
        $this->assertSame('ZTEST OBSERVACION', $this->sheet->fresh()->observation);
        $this->assertEquals($settings, json_decode(json_encode($this->detail->fresh()->settings), true));

        // Lo que llega vacío sí se borra
        $this->postJson('/api/management/collections/save', $body + ['observation' => null])->assertSuccessful();
        $this->assertNull($this->sheet->fresh()->observation);

        // Con candado, lo que no llega no es un cambio y sigue guardado (el código es obligatorio fuera de Pendiente)
        $this->sheet->fresh()->forceFill(['status' => TechnicalSheet::CANCELLED, 'observation' => 'ZTEST OBSERVACION'])->save();
        $locked = $this->postJson('/api/management/collections/save', ['status' => TechnicalSheet::CANCELLED, 'code' => 'ZTEST-E'] + $body);
        $this->assertSame([], $locked->json('errors') ?? []);
        $this->assertSame('ZTEST OBSERVACION', $this->sheet->fresh()->observation);
        $this->assertEquals($settings, json_decode(json_encode($this->detail->fresh()->settings), true));
    }

    public function test_a_catalog_sent_as_a_list_is_a_validation_error(): void
    {
        $this->actingAs($this->makeUser(['management.collections.save', 'technical_sheets.store', 'technical_sheets.update', 'technical_sheets.transformations.store']), 'sanctum');

        $catalogs = array_fill_keys(['collection_id', 'garment_type_id', 'wash_tone_id', 'boot_type_id'], [1]);
        $product = ['product' => ['code' => 'ZTEST', 'trademark_id' => [1], 'subcategory_id' => [1]]];
        $details = ['technical_sheet_details' => [['model_type' => $this->detail->model_type, 'model_id' => $this->detail->model_id, 'status' => TechnicalSheetDetail::PENDING, 'typology' => [1]]]];
        $catalog_keys = array_keys($catalogs);

        $this->postJson('/api/management/collections/save', ['id' => $this->sheet->id, 'status' => TechnicalSheet::PENDING, 'supplies' => []] + $catalogs + $product + $details)
            ->assertStatus(422)->assertJsonValidationErrors([...$catalog_keys, 'product.trademark_id', 'product.subcategory_id', 'technical_sheet_details.0.typology']);
        $this->assertSame(1, (int) $this->sheet->fresh()->boot_type_id);

        $this->putJson('/api/technical_sheets/update/'.$this->sheet->id, $catalogs + $details)
            ->assertStatus(422)->assertJsonValidationErrors([...$catalog_keys, 'technical_sheet_details.0.typology']);

        $this->postJson('/api/technical_sheets/store', ['product_id' => [1]] + $catalogs + $details)
            ->assertStatus(422)->assertJsonValidationErrors(['product_id', ...$catalog_keys, 'technical_sheet_details.0.typology']);

        $this->postJson('/api/technical_sheets/transformations/store', ['technical_sheet_id' => [$this->sheet->id], 'technical_sheet' => $catalogs + $details] + $product)
            ->assertStatus(422)->assertJsonValidationErrors(['technical_sheet_id', 'product.trademark_id', 'product.subcategory_id', 'technical_sheet.boot_type_id', 'technical_sheet.technical_sheet_details.0.typology']);
    }

    public function test_the_code_must_be_uppercase(): void
    {
        $url = '/api/technical_sheets/update/'.$this->sheet->id;

        $this->putJson($url, ['code' => 'ztest-min'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->putJson($url, ['code' => 'ZTEST-MAY'])->assertSuccessful();
    }
}
