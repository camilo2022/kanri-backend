<?php

namespace Tests\Support;

use App\Models\Area;
use App\Models\Bank;
use App\Models\BloodType;
use App\Models\Category;
use App\Models\FileType;
use App\Models\PersonType;
use App\Models\Process;
use App\Models\StopType;

/**
 * Entidades con edición parcial. Cada una dice cómo crearse, qué valor nuevo lleva cada campo editable y qué
 * relaciones se comparan antes y después. Los valores son datos de prueba (ZTEST…), nunca los de la base real.
 *
 * - attributes: lo que se guarda al crear (las llaves son atributos del modelo).
 * - changes: cada campo editable con un valor nuevo y válido. Es lo que se manda en la petición.
 * - other: atributos de un segundo registro, para las pruebas de único.
 * - parents: relaciones del registro que se crean aparte (nombre de la relación => callable que devuelve el id).
 * - lists: campos de la petición que son listas de ids de una relación (nombre del campo => relación).
 * - lenient: campos que aceptan un valor vacío por diseño (SupplyType arma sus indicadores en falso si settings llega vacío).
 * - unique_code: la llave de settings que no se puede repetir.
 */
class PartialUpdateCatalog
{
    public static function names(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $name): array
    {
        return self::all()[$name];
    }

    public static function all(): array
    {
        $simple = fn (array $extra = []) => array_replace_recursive([
            'attributes' => ['name' => 'ZTEST UNO', 'description' => 'ZTEST DESCRIPCION UNO'],
            'changes' => ['name' => 'ZTEST DOS', 'description' => 'ZTEST DESCRIPCION DOS'],
            'other' => ['name' => 'ZTEST OTRO', 'description' => 'ZTEST DESCRIPCION OTRO'],
        ], $extra);

        $coded = fn (array $extra = []) => array_replace_recursive($simple([
            'attributes' => ['settings' => ['code' => '97531']],
            'changes' => ['settings' => ['code' => '97532']],
            'other' => ['settings' => ['code' => '97539']],
            'unique_code' => 'code',
        ]), $extra);

        $category = fn () => Category::create(['name' => 'ZTEST PADRE', 'description' => 'ZTEST PADRE'])->id;
        $file_type = fn () => FileType::create(['name' => 'ZTEST PADRE', 'description' => 'ZTEST PADRE'])->id;
        $person_type = fn () => PersonType::create(['name' => 'ZTEST PADRE', 'description' => 'ZTEST PADRE'])->id;
        $area = fn () => Area::create(['name' => 'ZTEST AREA UNO', 'description' => 'ZTEST AREA'])->id;
        $stop_type = fn () => StopType::create(['name' => 'ZTEST PADRE', 'description' => 'ZTEST PADRE', 'settings' => ['has_defined_time_range' => false]])->id;
        $processes = fn (int $from, int $count) => fn () => Process::orderBy('id')->skip($from)->take($count)->pluck('id')->all();

        return [
            'Bank' => $simple(),
            'Gender' => $simple(),
            'Category' => $simple(),
            'Subcategory' => $simple(['parents' => ['category' => $category]]),
            'Group' => $simple(),
            'Subgroup' => $simple(),
            'CompensationFund' => $simple(),
            'HealthEntity' => $simple(),
            'PensionFund' => $simple(),
            'Piece' => $simple(),
            'RiskManager' => $simple(),
            'Area' => $simple(),
            'AccountType' => $simple(),
            'BloodType' => [
                'attributes' => ['name' => 'A+', 'description' => 'ZTEST DESCRIPCION UNO'],
                'changes' => ['name' => 'B+', 'description' => 'ZTEST DESCRIPCION DOS'],
                'other' => ['name' => 'O-', 'description' => 'ZTEST DESCRIPCION OTRO'],
                'before' => fn () => BloodType::withTrashed()->forceDelete(),
            ],
            'FileType' => $simple(),
            'FileSubtype' => $simple(['parents' => ['file_type' => $file_type]]),
            'DocumentType' => $simple(['parents' => ['person_type' => $person_type]]),
            'PersonType' => $simple(),
            'Module' => [
                'attributes' => ['name' => 'Ztest uno', 'icon' => 'FaZtestOne'],
                'changes' => ['name' => 'Ztest dos', 'icon' => 'FaZtestTwo'],
                'other' => ['name' => 'Ztest otro', 'icon' => 'FaZtestOther'],
            ],
            'Position' => $simple([
                'parents' => ['area' => $area],
                'request_parents' => ['area_id' => fn () => Area::create(['name' => 'ZTEST AREA DOS', 'description' => 'ZTEST AREA'])->id],
            ]),
            'BackType' => $coded(),
            'BootType' => $coded(),
            'GarmentType' => $coded(),
            'WaistbandType' => $coded(),
            'YokeType' => $coded(),
            'WashTone' => $coded(),
            'Color' => $coded([
                'attributes' => ['settings' => ['finished_product' => false]],
                'changes' => ['settings' => ['finished_product' => true]],
                'other' => ['settings' => ['finished_product' => false]],
            ]),
            'Size' => $simple([
                'attributes' => ['settings' => ['code' => 'ZT1', 'finished_product' => false]],
                'changes' => ['settings' => ['code' => 'ZT2', 'finished_product' => false]],
                'other' => ['settings' => ['code' => 'ZT9', 'finished_product' => false]],
                'unique_code' => 'code',
            ]),
            'SupplierType' => $simple([
                'attributes' => ['settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => false, 'paragraph' => null]],
                'changes' => ['settings' => ['has_person' => true, 'has_account_bank' => false, 'in_production_order' => false, 'paragraph' => null]],
                'other' => ['settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => false, 'paragraph' => null]],
            ]),
            'SupplyType' => $simple([
                'lenient' => ['settings'],
                'attributes' => ['settings' => ['has_supplies' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'paragraph' => null]],
                'changes' => ['settings' => ['has_supplies' => true, 'in_technical_sheet' => false, 'in_production_order' => false, 'paragraph' => null]],
                'other' => ['settings' => ['has_supplies' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'paragraph' => null]],
            ]),
            'StopType' => $simple([
                'attributes' => ['settings' => ['has_defined_time_range' => false]],
                'changes' => ['settings' => ['has_defined_time_range' => true]],
                'other' => ['settings' => ['has_defined_time_range' => false]],
            ]),
            'Stop' => $simple([
                'attributes' => ['settings' => ['range_time' => 5]],
                'changes' => ['settings' => ['range_time' => 10]],
                'other' => ['settings' => ['range_time' => 7]],
                'parents' => ['stop_type' => $stop_type],
            ]),
            'Typology' => $coded([
                'changes' => ['processes' => $processes(2, 2)],
                'parents' => ['processes' => $processes(0, 2)],
                'lists' => ['processes' => 'processes'],
            ]),
        ];
    }
}
