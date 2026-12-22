<?php

namespace Tests\Feature;

use App\Models\DocumentType;
use App\Models\File;
use App\Models\FileSubtype;
use App\Models\FileType;
use App\Models\PersonType;
use App\Models\Stop;
use App\Models\StopType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Tipos con hijos (archivo, persona y parada): desactivarlos desactiva sus hijos activos con el mismo deleted_at y activarlos
 * solo reactiva esos. Los tipos y subtipos con los que Kanri guarda archivos, o que ya tienen archivos, no se desactivan.
 */
class TypeWithChildrenCascadeTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private const USED = 'No se puede desactivar porque Kanri lo usa para guardar archivos.';

    private function follow(string $uri, string $type_model, string $child_model, string $relation, callable $make_child): void
    {
        $type = $this->make(class_basename($type_model), ['name' => 'ZTEST TIPO PADRE', 'description' => 'ZTEST TIPO PADRE']);
        $active = $make_child($type, 'ZTEST HIJO ACTIVO');
        $before = $make_child($type, 'ZTEST HIJO DESDE ANTES');
        $before->delete();
        $child_model::withTrashed()->whereKey($before->id)->toBase()->update(['deleted_at' => now()->subDay()]);
        $before_deleted_at = $child_model::withTrashed()->find($before->id)->deleted_at;

        $this->deleteJson("/api/typification/$uri/delete/{$type->id}")->assertSuccessful();

        $this->assertEquals($type_model::withTrashed()->find($type->id)->deleted_at, $child_model::withTrashed()->find($active->id)->deleted_at);

        $this->patchJson("/api/typification/$uri/restore/{$type->id}")->assertSuccessful();

        $this->assertNotNull($child_model::find($active->id));
        $this->assertNull($child_model::find($before->id));
        $this->assertEquals($before_deleted_at, $child_model::withTrashed()->find($before->id)->deleted_at);
    }

    public function test_a_file_type_follows_its_subtypes(): void
    {
        $this->actingAs($this->makeUser(['file_types.delete', 'file_types.restore']), 'sanctum');

        $this->follow('file_types', FileType::class, FileSubtype::class, 'file_subtypes', function ($type, $name) {
            $child = $this->make('FileSubtype', ['name' => $name, 'description' => $name]);
            $child->file_type()->attach($type->id);

            return $child;
        });
    }

    public function test_a_person_type_follows_its_document_types(): void
    {
        $this->actingAs($this->makeUser(['person_types.delete', 'person_types.restore']), 'sanctum');

        $this->follow('person_types', PersonType::class, DocumentType::class, 'document_types', function ($type, $name) {
            $child = $this->make('DocumentType', ['name' => $name, 'description' => $name]);
            $child->person_type()->attach($type->id);

            return $child;
        });
    }

    public function test_a_stop_type_follows_its_stops(): void
    {
        $this->actingAs($this->makeUser(['stop_types.delete', 'stop_types.restore']), 'sanctum');

        $this->follow('stop_types', StopType::class, Stop::class, 'stops', function ($type, $name) {
            $child = $this->make('Stop', ['name' => $name, 'description' => $name]);
            $child->stop_type()->attach($type->id);

            return $child;
        });
    }

    public function test_the_types_and_subtypes_kanri_uses_to_store_files_cannot_be_deactivated(): void
    {
        $this->actingAs($this->makeUser(['file_types.delete', 'file_types.file_subtypes.delete']), 'sanctum');

        $this->deleteJson('/api/typification/file_types/file_subtypes/delete/'.FileSubtype::SYSTEM_IDS[0])->assertStatus(422)->assertJsonPath('errors.id.0', self::USED);
        $this->deleteJson('/api/typification/file_types/delete/'.FileType::SYSTEM_IDS[0])->assertStatus(422)->assertJsonPath('errors.id.0', self::USED);
    }

    public function test_a_subtype_or_type_with_files_cannot_be_deactivated_and_one_without_can(): void
    {
        $this->actingAs($this->makeUser(['file_types.delete', 'file_types.file_subtypes.delete']), 'sanctum');

        $type = $this->make('FileType', ['name' => 'ZTEST TIPO ARCHIVO', 'description' => 'ZTEST']);
        $used = $this->make('FileSubtype', ['name' => 'ZTEST SUBTIPO USADO', 'description' => 'ZTEST']);
        $free = $this->make('FileSubtype', ['name' => 'ZTEST SUBTIPO LIBRE', 'description' => 'ZTEST']);
        $used->file_type()->attach($type->id);
        $free->file_type()->attach($type->id);

        $file = new File;
        $file->forceFill(['model_type' => 'ZTEST', 'model_id' => 1, 'name' => 'ZTEST', 'file_type_id' => $type->id, 'file_subtype_id' => $used->id, 'path' => 'ztest', 'mime' => 'text/plain', 'extension' => 'txt', 'size' => 1])->save();

        $this->deleteJson('/api/typification/file_types/file_subtypes/delete/'.$used->id)->assertStatus(422)->assertJsonPath('errors.id.0', self::USED);
        $this->deleteJson('/api/typification/file_types/delete/'.$type->id)->assertStatus(422)->assertJsonPath('errors.id.0', self::USED);
        $this->deleteJson('/api/typification/file_types/file_subtypes/delete/'.$free->id)->assertSuccessful();
    }
}
