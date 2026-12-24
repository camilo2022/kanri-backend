<?php

namespace Database\Seeders;

use App\Models\AccountType;
use App\Models\Area;
use App\Models\BackType;
use App\Models\Bank;
use App\Models\BloodType;
use App\Models\BootType;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Color;
use App\Models\CompensationFund;
use App\Models\DocumentType;
use App\Models\FileSubtype;
use App\Models\FileType;
use App\Models\GarmentType;
use App\Models\Gender;
use App\Models\Group;
use App\Models\HealthEntity;
use App\Models\Item;
use App\Models\NotificationEvent;
use App\Models\NotificationType;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Operation;
use App\Models\Permission;
use App\Models\PensionFund;
use App\Models\PersonType;
use App\Models\Piece;
use App\Models\Position;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Report;
use App\Models\RiskManager;
use App\Models\Rule;
use App\Models\Size;
use App\Models\Stop;
use App\Models\StopType;
use App\Models\Subcategory;
use App\Models\Subgroup;
use App\Models\Subprocess;
use App\Models\Supplier;
use App\Models\SupplierType;
use App\Models\Supply;
use App\Models\SupplyType;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Models\Typology;
use App\Models\Subzone;
use App\Models\Level;
use App\Models\Range;
use App\Models\Carrier;
use App\Models\PackageType;
use App\Models\Warehouse;
use App\Models\Zone;
use App\Models\WaistbandType;
use App\Models\WashTone;
use App\Models\YokeType;
use Illuminate\Database\Seeder;

class ItemsAndSubitemsSeeder extends Seeder
{
    public function run(): void
    {

        $item = new Item;
        $item->id = FileType::ITEM_ID;
        $item->name = 'Tipos de archivos';
        $item->description = 'Clasificación estandarizada de archivos según su naturaleza, uso y propósito dentro de procesos administrativos, legales o documentales.';
        $item->save();

        FileType::insert([
            ['item_id' => FileType::ITEM_ID, 'name' => 'Archivos personales', 'description' => 'Documentos relacionados con la información personal del empleado.'],
            ['item_id' => FileType::ITEM_ID, 'name' => 'Archivos multimedia', 'description' => 'Archivos en formato imagen, video, audio u otros formatos digitales.'],
            ['item_id' => FileType::ITEM_ID, 'name' => 'Archivos de productos', 'description' => 'Archivos en formato imagen o video relacionados con productos.'],
        ]);

        $item = new Item;
        $item->id = FileSubtype::ITEM_ID;
        $item->name = 'Subtipos de archivos';
        $item->description = 'Clasificación específica de archivos según su contenido y función.';
        $item->save();

        FileSubtype::insert([
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Documento de identidad', 'description' => 'Cédula, tarjeta de identidad o documento oficial.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Hoja de vida', 'description' => 'Currículum vitae del empleado.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Certificados laborales', 'description' => 'Soportes de experiencia laboral previa.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Certificados académicos', 'description' => 'Diplomas, actas o certificados de estudio.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'RUT', 'description' => 'Registro Único Tributario.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Foto', 'description' => 'Fotografía.'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Imagen', 'description' => 'Archivo de imagen (JPG, PNG, etc.).'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Video', 'description' => 'Archivo de video (MP4, AVI, etc.).'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Audio', 'description' => 'Archivo de audio (MP3, WAV, etc.).'],
            ['item_id' => FileSubtype::ITEM_ID, 'name' => 'Documento digital', 'description' => 'Archivo digital como PDF, Word o Excel.'],
        ]);

        // Áreas
        $item = new Item;
        $item->id = Area::ITEM_ID;
        $item->name = 'Áreas';
        $item->description = 'Listado de áreas disponibles en la organización.';
        $item->save();

        $area = new Area;
        $area->name = 'NO APLICA';
        $area->description = 'NO APLICA';
        $area->save();

        // Cargos
        $item = new Item;
        $item->id = Position::ITEM_ID;
        $item->name = 'Cargos';
        $item->description = 'Listado de cargos disponibles en la organización.';
        $item->save();

        $position = new Position;
        $position->name = 'NO APLICA';
        $position->description = 'NO APLICA';
        $position->save();

        // Asociado el cargo con el área
        $position->area()->sync([$area->id]);

        // Géneros
        $item = new Item;
        $item->id = Gender::ITEM_ID;
        $item->name = 'Géneros';
        $item->description = 'Listado de géneros disponibles.';
        $item->save();

        $gender = new Gender;
        $gender->name = 'NO APLICA';
        $gender->description = 'NO APLICA';
        $gender->save();

        // Tipos de Sangre
        $item = new Item;
        $item->id = BloodType::ITEM_ID;
        $item->name = 'Tipos de sangre';
        $item->description = 'Listado de tipos de sangre.';
        $item->save();

        $blood_type = new BloodType;
        $blood_type->name = 'NO APLICA';
        $blood_type->description = 'NO APLICA';
        $blood_type->save();

        // Administradoras de Riesgos
        $item = new Item;
        $item->id = RiskManager::ITEM_ID;
        $item->name = 'Administradora de Riesgos';
        $item->description = 'Listado de administradoras de riesgos laborales.';
        $item->save();

        $risk_manager = new RiskManager;
        $risk_manager->name = 'NO APLICA';
        $risk_manager->description = 'NO APLICA';
        $risk_manager->save();

        // Entidades de Salud
        $item = new Item;
        $item->id = HealthEntity::ITEM_ID;
        $item->name = 'Entidades de Salud';
        $item->description = 'Listado de entidades promotoras de salud.';
        $item->save();

        $health_entity = new HealthEntity;
        $health_entity->name = 'NO APLICA';
        $health_entity->description = 'NO APLICA';
        $health_entity->save();

        // Fondos de Pensión
        $item = new Item;
        $item->id = PensionFund::ITEM_ID;
        $item->name = 'Fondos de pensión';
        $item->description = 'Listado de fondos de pensión.';
        $item->save();

        $pension_fund = new PensionFund;
        $pension_fund->name = 'NO APLICA';
        $pension_fund->description = 'NO APLICA';
        $pension_fund->save();

        // Cajas de Compensación
        $item = new Item;
        $item->id = CompensationFund::ITEM_ID;
        $item->name = 'Cajas de compensación';
        $item->description = 'Listado de cajas de compensación.';
        $item->save();

        $compensation_fund = new CompensationFund;
        $compensation_fund->name = 'NO APLICA';
        $compensation_fund->description = 'NO APLICA';
        $compensation_fund->save();

        // Categorías
        $item = new Item;
        $item->id = Category::ITEM_ID;
        $item->name = 'Categorías';
        $item->description = 'Listado de categorías.';
        $item->save();

        $categories = [];

        $categories['NO APLICA'] = Category::create(['name' => 'NO APLICA', 'description' => 'NO APLICA']);
        $categories['CLASICO'] = Category::create(['name' => 'CLASICO', 'description' => 'CLASICO']);
        $categories['MOLDEADOR'] = Category::create(['name' => 'MOLDEADOR', 'description' => 'MOLDEADOR']);
        $categories['MINILOOK'] = Category::create(['name' => 'MINILOOK', 'description' => 'MINILOOK']);
        $categories['MODA'] = Category::create(['name' => 'MODA', 'description' => 'MODA']);
        $categories['MONOLOOK'] = Category::create(['name' => 'MONOLOOK', 'description' => 'MONOLOOK']);

        // Subcategorías
        $item = new Item;
        $item->id = Subcategory::ITEM_ID;
        $item->name = 'Subcategorías';
        $item->description = 'Listado de subcategorías.';
        $item->save();

        $subcategories = [
            ['name' => 'NO APLICA', 'category' => 'NO APLICA'],
            ['name' => 'JEAN SKINNY', 'category' => 'CLASICO'],
            ['name' => 'JEAN SKINNY CARGO', 'category' => 'CLASICO'],
            ['name' => 'CLASICO CABALLERO', 'category' => 'CLASICO'],
            ['name' => 'JEAN MOLDEADOR SIN BOLSILLO', 'category' => 'MOLDEADOR'],
            ['name' => 'JEAN MOLDEADOR CON BOLSILLO', 'category' => 'MOLDEADOR'],
            ['name' => 'FALDA LARGA', 'category' => 'MINILOOK'],
            ['name' => 'FALDA MIDI', 'category' => 'MINILOOK'],
            ['name' => 'FALDA CORTA', 'category' => 'MINILOOK'],
            ['name' => 'FALDA SHORT', 'category' => 'MINILOOK'],
            ['name' => 'SHORT LARGO', 'category' => 'MINILOOK'],
            ['name' => 'SHORT CORTO', 'category' => 'MINILOOK'],
            ['name' => 'SHORT MINI', 'category' => 'MINILOOK'],
            ['name' => 'BERMUDA CLASICA', 'category' => 'MINILOOK'],
            ['name' => 'BERMUDA BAGGY', 'category' => 'MINILOOK'],
            ['name' => 'BERMUDA SLIM', 'category' => 'MINILOOK'],
            ['name' => 'CHAQUETA LARGA', 'category' => 'MINILOOK'],
            ['name' => 'CHAQUETA MEDIA', 'category' => 'MINILOOK'],
            ['name' => 'CHAQUETA CORTA', 'category' => 'MINILOOK'],
            ['name' => 'TOP CORTO', 'category' => 'MINILOOK'],
            ['name' => 'TOP MEDIO', 'category' => 'MINILOOK'],
            ['name' => 'CROPPED', 'category' => 'MODA'],
            ['name' => 'PALAZZO', 'category' => 'MODA'],
            ['name' => 'STOVEPIPE', 'category' => 'MODA'],
            ['name' => 'WIDE LEG', 'category' => 'MODA'],
            ['name' => 'VESTIDO CORTO', 'category' => 'MONOLOOK'],
            ['name' => 'VESTIDO MEDIO', 'category' => 'MONOLOOK'],
            ['name' => 'VESTIDO LARGO', 'category' => 'MONOLOOK'],
            ['name' => 'BRAGA CORTA', 'category' => 'MONOLOOK'],
            ['name' => 'BRAGA MEDIA', 'category' => 'MONOLOOK'],
            ['name' => 'BRAGA LARGA', 'category' => 'MONOLOOK'],
            ['name' => 'JUMPER CORTA', 'category' => 'MONOLOOK'],
            ['name' => 'JUMPER MEDIA', 'category' => 'MONOLOOK'],
            ['name' => 'JUMPER LARGA', 'category' => 'MONOLOOK'],
        ];

        // Asociar las subcategorías con las categorías
        foreach ($subcategories as $data) {

            // Aca creo cada subcategoría y luego la asocio con la categoría correspondiente si existe en el array de categorías
            $subcategory = Subcategory::create([
                'name' => $data['name'],
                'description' => $data['name'],
            ]);

            if (isset($categories[$data['category']])) {
                $subcategory->category()->sync(
                    [$categories[$data['category']]->id]
                );
            }
        }

        // Grupos
        $item = new Item;
        $item->id = Group::ITEM_ID;
        $item->name = 'Grupos';
        $item->description = 'Listado de grupos.';
        $item->save();

        $groups = [];

        $groups['NO APLICA'] = Group::create(['name' => 'NO APLICA', 'description' => 'NO APLICA']);
        $groups['DAMA'] = Group::create(['name' => 'DAMA', 'description' => 'DAMA']);
        $groups['CABALLERO'] = Group::create(['name' => 'CABALLERO', 'description' => 'CABALLERO']);
        $groups['JUVENIL DAMA'] = Group::create(['name' => 'JUVENIL DAMA', 'description' => 'JUVENIL DAMA']);
        $groups['JUVENIL CABALLERO'] = Group::create(['name' => 'JUVENIL CABALLERO', 'description' => 'JUVENIL CABALLERO']);
        $groups['NIÑA'] = Group::create(['name' => 'NIÑA', 'description' => 'NIÑA']);
        $groups['NIÑO'] = Group::create(['name' => 'NIÑO', 'description' => 'NIÑO']);

        // Subgrupos
        $item = new Item;
        $item->id = Subgroup::ITEM_ID;
        $item->name = 'Subgrupos';
        $item->description = 'Listado de subgrupos.';
        $item->save();

        $subcategory = new Subgroup;
        $subcategory->name = 'NO APLICA';
        $subcategory->description = 'NO APLICA';
        $subcategory->save();

        // Marcas
        $item = new Item;
        $item->id = Trademark::ITEM_ID;
        $item->name = 'Marcas';
        $item->description = 'Listado de marcas.';
        $item->save();

        $trademarks = [
            [
                'name' => 'BLESS ORIGINAL',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^O5[0-9]{6}$/',
                        'message' => 'Debe iniciar con 05 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^BO[0-9]{6}$/',
                        'message' => 'Debe iniciar con BO y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'BLESS',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^5[0-9]{6}$/',
                        'message' => 'Debe iniciar con 5 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^BL[0-9]{6}$/',
                        'message' => 'Debe iniciar con BL y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'BLESS 23',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^8[0-9]{6}$/',
                        'message' => 'Debe iniciar con 8 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^BS[0-9]{6}$/',
                        'message' => 'Debe iniciar con BS y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'BLESS JUNIOR',
                'group' => 'JUVENIL DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^BJ[0-9]{6}$/',
                        'message' => 'Debe iniciar con BJ y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'ZARETH',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^7[0-9]{6}$/',
                        'message' => 'Debe iniciar con 7 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ZA[0-9]{6}$/',
                        'message' => 'Debe iniciar con ZA y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'ZARETH PREMIUM',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^P7[0-9]{6}$/',
                        'message' => 'Debe iniciar con P7 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ZP[0-9]{6}$/',
                        'message' => 'Debe iniciar con ZP y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'ZARETH CURVI',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^BJ[0-9]{6}$/',
                        'message' => 'Debe iniciar con BJ y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ZC[0-9]{6}$/',
                        'message' => 'Debe iniciar con ZC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'ZARETH TEENS',
                'group' => 'JUVENIL DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^4[0-9]{6}$/',
                        'message' => 'Debe iniciar con 4 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ZT[0-9]{6}$/',
                        'message' => 'Debe iniciar con ZT y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'ZARETH REBELS',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^R4[0-9]{6}$/',
                        'message' => 'Debe iniciar con R4 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ZR[0-9]{6}$/',
                        'message' => 'Debe iniciar con ZR y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'CALIFORNIA DAMA',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^CC[0-9]{6}$/',
                        'message' => 'Debe iniciar con CC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^CD[0-9]{6}$/',
                        'message' => 'Debe iniciar con CD y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'CALIFORNIA CABALLERO',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^CRC[0-9]{6}$/',
                        'message' => 'Debe iniciar con CRC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^CC[0-9]{6}$/',
                        'message' => 'Debe iniciar con CC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'CALIFORNIA KIDS',
                'group' => 'NIÑO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^CK[0-9]{6}$/',
                        'message' => 'Debe iniciar con CK y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'MICHELL VILLAMIZAR',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^MV[0-9]{6}$/',
                        'message' => 'Debe iniciar con MV y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'MICHELL PLUS',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^MPV[0-9]{6}$/',
                        'message' => 'Debe iniciar con MPV y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^MP[0-9]{6}$/',
                        'message' => 'Debe iniciar con MP y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'NEW YORK DAMA',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^YD[0-9]{6}$/',
                        'message' => 'Debe iniciar con YD y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'NEW YORK KIDS',
                'group' => 'NIÑO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^YK[0-9]{6}$/',
                        'message' => 'Debe iniciar con YK y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'NEW YORK CABALLERO',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^YC[0-9]{6}$/',
                        'message' => 'Debe iniciar con YC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'SHIREL CLASSIC',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^C9[0-9]{6}$/',
                        'message' => 'Debe iniciar con C9 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^SC[0-9]{6}$/',
                        'message' => 'Debe iniciar con SC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'SHIREL',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^9[0-9]{6}$/',
                        'message' => 'Debe iniciar con 9 y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^SH[0-9]{6}$/',
                        'message' => 'Debe iniciar con SH y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'SHIREL PLUS',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^SP[0-9]{6}$/',
                        'message' => 'Debe iniciar con SP y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'DHARA',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^DH[0-9]{6}$/',
                        'message' => 'Debe iniciar con DH y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'STARA DENIM',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^STDM[0-9]{6}$/',
                        'message' => 'Debe iniciar con STDM y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^SD[0-9]{6}$/',
                        'message' => 'Debe iniciar con SD y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'STARA MEN',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^SM[0-9]{6}$/',
                        'message' => 'Debe iniciar con SM y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'STARA',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^STA[0-9]{6}$/',
                        'message' => 'Debe iniciar con STA y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^ST[0-9]{6}$/',
                        'message' => 'Debe iniciar con ST y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'NEON',
                'group' => 'JUVENIL CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^N[0-9]{6}$/',
                        'message' => 'Debe iniciar con N y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                    [
                        'id' => 2,
                        'regex' => '/^NE[0-9]{6}$/',
                        'message' => 'Debe iniciar con NE y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'NEON KIDS',
                'group' => 'NIÑO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^NK[0-9]{6}$/',
                        'message' => 'Debe iniciar con NK y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'LOA CABALLERO',
                'group' => 'CABALLERO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^LC[0-9]{6}$/',
                        'message' => 'Debe iniciar con LC y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'LOA DAMA',
                'group' => 'DAMA',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^LD[0-9]{6}$/',
                        'message' => 'Debe iniciar con LD y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
            [
                'name' => 'LOA KIDS',
                'group' => 'NIÑO',
                'validations' => [
                    [
                        'id' => 1,
                        'regex' => '/^LK[0-9]{6}$/',
                        'message' => 'Debe iniciar con LK y tener 6 números',
                        'created_at' => now(),
                        'updated_at' => null,
                        'deleted_at' => null,
                    ],
                ],
            ],
        ];

        // Creo cada marca y luego la asocio con el grupo correspondiente si existe en el array de grupos
        foreach ($trademarks as $data) {

            $trademark = Trademark::create([
                'name' => $data['name'],
                'description' => $data['name'],
                'settings' => [
                    'validations' => $data['validations'] ?? [],
                ],
            ]);

            if (isset($groups[$data['group']])) {
                $trademark->auditSync(
                    'group',
                    [$groups[$data['group']]->id]
                );
            }
        }

        // Tallas
        $item = new Item;
        $item->id = Size::ITEM_ID;
        $item->name = 'Tallas';
        $item->description = 'Listado de tallas.';
        // Formato de nombre, descripción y código; se cambia en Tallas → Configurar
        $item->settings = (object) [
            'formats' => (object) [
                'name' => (object) [
                    'regex' => '/^T{talla}$/',
                    'message' => 'Debe ser "T" seguido de la talla (talla XXL → TXXL).',
                ],
                'description' => (object) [
                    'regex' => '/^TALLA {talla}$/',
                    'message' => 'Debe ser "Talla" seguido de la talla (talla XXL → Talla XXL).',
                ],
                'code' => (object) [
                    'regex' => '/^(?:\d[02468]|XXS|XS|S|M|L|XL|XXL|U)$/',
                    'message' => 'Debe ser la talla: un número par de 2 dígitos o XXS, XS, S, M, L, XL, XXL o U.',
                ],
            ],
        ];

        $item->save();

        $size = new Size;
        $size->name = 'NO APLICA';
        $size->description = 'NO APLICA';
        $size->save();

        // Tipos de Prenda
        $item = new Item;
        $item->id = GarmentType::ITEM_ID;
        $item->name = 'Tipos de Prenda';
        $item->description = 'Listado de tipos de prenda.';
        $item->save();

        $garment_types = [
            'NO APLICA',
            'CLASICO',
            'SEMICLASICO',
            'TIPO 1',
            'TIPO 2',
            'TIPO 3',
            'MODA',
            'SEMIMODA',
        ];

        foreach ($garment_types as $name) {
            GarmentType::create([
                'name' => $name,
                'description' => $name,
            ]);
        }

        // Tipos de Bota
        $item = new Item;
        $item->id = BootType::ITEM_ID;
        $item->name = 'Tipos de Bota';
        $item->description = 'Listado de tipos de bota.';
        $item->save();

        $boot_types = [
            'AJUSTADA',
            'ANCHA',
            'ANCHA NORMAL',
            'BOTA CORDON CAUCHO',
            'CAMPANA',
            'CAMPANA FLECO',
            'DOBLADA',
            'ENCAUCHADA',
            'FLECO',
            'GUARDA POLVO',
            'NO APLICA',
            'NORMAL',
            'NORMAL CIERRE',
            'RECTA',
            'RECTA DESFLECADA',
            'RECTA NORMAL',
            'SLIM',
            'SOLTAR',
        ];

        foreach ($boot_types as $name) {
            BootType::create([
                'name' => $name,
                'description' => $name,
            ]);
        }

        // Tipos de Cotilla
        $item = new Item;
        $item->id = YokeType::ITEM_ID;
        $item->name = 'Tipos de Cotilla';
        $item->description = 'Listado de tipos de cotilla.';
        $item->save();

        $yoke_types = [
            'NO APLICA',
            'CERRADORA',
            'DOBLE COTILLA',
            'SOBREPUESTA',
            'FILETE',
        ];

        foreach ($yoke_types as $name) {
            YokeType::create([
                'name' => $name,
                'description' => $name,
            ]);
        }

        // Tipos de Trasero
        $item = new Item;
        $item->id = BackType::ITEM_ID;
        $item->name = 'Tipos de Trasero';
        $item->description = 'Listado de tipos de trasero.';
        $item->save();

        $back_types = [
            'NO APLICA',
            'BOLSILLO',
            'COTILLA',
            'BOLSILLO RIBETE',
            'RIBETE COTILLA',
        ];

        foreach ($back_types as $name) {
            BackType::create([
                'name' => $name,
                'description' => $name,
            ]);
        }

        // Tipos de Pretina
        $item = new Item;
        $item->id = WaistbandType::ITEM_ID;
        $item->name = 'Tipos de Pretina';
        $item->description = 'Listado de tipos de pretina.';
        $item->save();

        $waistband_types = [
            'NO APLICA',
            '1 BOTÓN',
            '2 BOTÓN',
            '3 BOTÓN',
            '4 BOTÓN',
        ];

        foreach ($waistband_types as $name) {
            WaistbandType::create([
                'name' => $name,
                'description' => $name,
            ]);
        }

        // Colores
        $item = new Item;
        $item->id = Color::ITEM_ID;
        $item->name = 'Colores';
        $item->description = 'Listado de colores.';
        $item->save();

        $colors = [
            ['name' => 'SIN COLOR', 'code' => '1001'],
            ['name' => 'AZUL PANTONE', 'code' => '1002'],
            ['name' => 'SALMON', 'code' => '1003'],
            ['name' => 'ANIMAL PRINT', 'code' => '1004'],
            ['name' => 'UVA', 'code' => '1005'],
            ['name' => 'MANDARINA', 'code' => '1006'],
            ['name' => 'ESTAMPADO', 'code' => '1007'],
            ['name' => 'CAMEL', 'code' => '1008'],
            ['name' => 'MILITAR', 'code' => '1009'],
            ['name' => 'AZUL REY', 'code' => '1010'],
            ['name' => 'VERDE MILITAR', 'code' => '1011'],
            ['name' => 'VINOTINTO', 'code' => '1012'],
            ['name' => 'PALOROSA', 'code' => '1013'],
            ['name' => 'AZUL', 'code' => '1014'],
            ['name' => 'AZUL CIELO', 'code' => '1015'],
            ['name' => 'VERDE OLIVA', 'code' => '1016'],
            ['name' => 'CAFE LECHE', 'code' => '1017'],
            ['name' => 'BLANCO', 'code' => '1018'],
            ['name' => 'NEGRO', 'code' => '1019'],
            ['name' => 'GRIS', 'code' => '1020'],
            ['name' => 'AZUL PETROLEO', 'code' => '1021'],
            ['name' => 'CREMA', 'code' => '1022'],
            ['name' => 'CAQUI OSCURO', 'code' => '1023'],
            ['name' => 'MOSTAZA', 'code' => '1024'],
            ['name' => 'VERDE OSCURO', 'code' => '1025'],
            ['name' => 'HUESO', 'code' => '1026'],
            ['name' => 'BEIGE', 'code' => '1027'],
            ['name' => 'LILA', 'code' => '1028'],
            ['name' => 'VIOLETA', 'code' => '1029'],
            ['name' => 'FUCSIA', 'code' => '1030'],
            ['name' => 'CLARO', 'code' => '1031'],
            ['name' => 'MEDIO OSUCRO', 'code' => '1032'],
            ['name' => 'MEDIO', 'code' => '1033'],
            ['name' => 'MEDIO CLARO', 'code' => '1034'],
            ['name' => 'OSCURO', 'code' => '1035'],
            ['name' => 'OSCURO FIJACIÓN', 'code' => '1036'],
            ['name' => 'COLOR', 'code' => '1037'],
            ['name' => 'GRIS OSCURO', 'code' => '1038'],
            ['name' => 'GRIS CLARO', 'code' => '1039'],
            ['name' => 'CLARO DIRTY', 'code' => '1040'],
            ['name' => 'MEDIO DIRTY', 'code' => '1041'],
            ['name' => 'MEDIO OSCURO DIRTY', 'code' => '1042'],
            ['name' => 'OSCURO DIRTY', 'code' => '1043'],
            ['name' => 'OSCURO RESINA', 'code' => '1044'],
        ];

        foreach ($colors as $color) {
            Color::create([
                'name' => $color['name'],
                'description' => $color['name'],
                'settings' => [
                    'code' => $color['code'],
                ],
            ]);
        }

        // Tonos de Lavado
        $item = new Item;
        $item->id = WashTone::ITEM_ID;
        $item->name = 'Tonos de Lavado';
        $item->description = 'Listado de tonos de lavado.';
        $item->save();

        $wash_tones = [
            ['name' => 'HIELO', 'code' => '1001'],
            ['name' => 'BLANCO', 'code' => '1002'],
            ['name' => 'COLOR', 'code' => '1003'],
            ['name' => 'CLARO', 'code' => '1004'],
            ['name' => 'MEDIO', 'code' => '1005'],
            ['name' => 'GRIS', 'code' => '1006'],
            ['name' => 'OSCURO PD', 'code' => '1007'],
            ['name' => 'NEGRO', 'code' => '1008'],
            ['name' => 'MEDIO CLARO', 'code' => '1009'],
            ['name' => 'MEDIO OSCURO', 'code' => '1010'],
            ['name' => 'CLARO DIRTY', 'code' => '1011'],
            ['name' => 'MEDIO DIRTY', 'code' => '1012'],
            ['name' => 'OSCURO JEAN', 'code' => '1013'],
            ['name' => 'OSCURO DIRTY', 'code' => '1014'],
            ['name' => 'FIJACION', 'code' => '1015'],
            ['name' => 'GRIS OSCURO', 'code' => '1016'],
            ['name' => 'GRIS CLARO', 'code' => '1017'],
            ['name' => 'MEDIO OSCURO DIRTY', 'code' => '1018'],
            ['name' => 'OSCURO RESINA', 'code' => '1019'],
        ];

        foreach ($wash_tones as $wash_tone) {
            WashTone::create([
                'name' => $wash_tone['name'],
                'description' => $wash_tone['name'],
                'settings' => [
                    'code' => $wash_tone['code'],
                ],
            ]);
        }

        // Procesos
        $item = new Item;
        $item->id = Process::ITEM_ID;
        $item->name = 'Procesos';
        $item->description = 'Listado de procesos.';
        $item->save();

        $processes = [
            ['name' => 'DISEÑO', 'subprocesses' => false],
            ['name' => 'CORTE', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'PREPARACION', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'SATELITE', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'CONFECCION', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'ENSAMBLE', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'PRETINTORERIA', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'LAVANDERIA', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'TERMINACIÓN', 'subprocesses' => false, 'in_technical_sheet' => true],
            ['name' => 'BODEGA', 'subprocesses' => false],
        ];

        foreach ($processes as $data) {

            Process::create([
                'name' => $data['name'],
                'description' => $data['name'],
                'settings' => [
                    'subprocesses' => $data['subprocesses'] ?? [],
                    'in_technical_sheet' => $data['in_technical_sheet'] ?? false,
                ],
            ]);
        }

        // Subprocesos
        $item = new Item;
        $item->id = Subprocess::ITEM_ID;
        $item->name = 'Subprocesos';
        $item->description = 'Listado de subprocesos.';
        $item->save();

        $subprocess = new Subprocess;
        $subprocess->name = 'NO APLICA';
        $subprocess->description = 'NO APLICA';
        $subprocess->save();

        // Operaciones
        $item = new Item;
        $item->id = Operation::ITEM_ID;
        $item->name = 'Operaciones';
        $item->description = 'Listado de operaciones.';
        $item->save();

        $operation = new Operation;
        $operation->name = 'NO APLICA';
        $operation->description = 'NO APLICA';
        $operation->save();

        // Tipos de Proveedores
        $item = new Item;
        $item->id = SupplierType::ITEM_ID;
        $item->name = 'Tipos de Proveedores';
        $item->description = 'Listado de tipos de proveedores.';
        $item->save();

        $supplier_types = [];

        $supplier_types['NO APLICA'] = SupplierType::create(['name' => 'NO APLICA', 'description' => 'NO APLICA']);

        $supplier_types['SERVICIO'] = SupplierType::create(['name' => 'SERVICIO', 'description' => 'SERVICIO']);

        $supplier_types['MATERIA PRIMA'] = SupplierType::create(['name' => 'MATERIA PRIMA', 'description' => 'MATERIA PRIMA']);

        // Tipos de Insumo
        $item = new Item;
        $item->id = SupplyType::ITEM_ID;
        $item->name = 'Tipos de Insumo';
        $item->description = 'Listado de tipos de insumo.';
        $item->save();

        $supply_types = [];

        $supply_types['NO APLICA'] = SupplyType::create(['name' => 'NO APLICA', 'description' => 'NO APLICA', 'settings' => [
            'in_technical_sheet' => false,
        ]]);

        $supply_types['TELA'] = SupplyType::create(['name' => 'TELA', 'description' => 'TELA', 'settings' => [
            'in_technical_sheet' => true,
            'has_supplies' => true,
        ]]);

        $supply_types['HILO'] = SupplyType::create(['name' => 'HILO', 'description' => 'HILO', 'settings' => [
            'in_technical_sheet' => true,
            'has_supplies' => true,
        ]]);

        // Insumos
        $item = new Item;
        $item->id = Supply::ITEM_ID;
        $item->name = 'Insumos';
        $item->description = 'Listado de insumos.';
        $item->save();

        $supplies = [
            ['name' => 'NO APLICA', 'supply_type' => 'NO APLICA'],
            ['name' => 'ROSAL', 'supply_type' => 'TELA'],
            ['name' => 'DOBLE', 'supply_type' => 'TELA'],
            ['name' => 'PASAR', 'supply_type' => 'TELA'],
            ['name' => 'NEGRO', 'supply_type' => 'HILO'],
        ];

        foreach ($supplies as $data) {

            $supply = Supply::create([
                'name' => $data['name'],
                'description' => $data['name'],
            ]);

            if (isset($supply_types[$data['supply_type']])) {
                $supply->supply_type()->sync(
                    [$supply_types[$data['supply_type']]->id]
                );
            }
        }

        // Proveedores
        $item = new Item;
        $item->id = Supplier::ITEM_ID;
        $item->name = 'Proveedores';
        $item->description = 'Listado de proveedores.';
        $item->save();

        $suppliers = [
            ['name' => 'TEXTILES Y CONFECCIONES DEL NORTE S.A.S.', 'description' => 'PROVEEDOR DE INSUMOS Y SERVICIOS TEXTILES', 'supplier_type' => 'SERVICIO'],
            ['name' => 'POLYTEXTILES S.A.S.', 'description' => 'PROVEEDOR DE MATERIA PRIMA', 'supplier_type' => 'MATERIA PRIMA'],
            ['name' => 'TEXTILES ANDINOS S.A.S.', 'description' => 'PROVEEDOR DE MATERIAS PRIMAS TEXTILES', 'supplier_type' => 'MATERIA PRIMA'],
        ];

        foreach ($suppliers as $data) {

            $supplier = Supplier::create([
                'name' => $data['name'],
                'description' => $data['description'],
            ]);

            if (isset($supply_types[$data['supplier_type']])) {
                $supplier->supplier_type()->sync(
                    [$supply_types[$data['supplier_type']]->id]
                );
            }
        }

        // Colecciones
        $item = new Item;
        $item->id = Collection::ITEM_ID;
        $item->name = 'Colección';
        $item->description = 'Listado de colecciones.';
        // Formato de nombre, descripción y código; se cambia en Colecciones → Configurar
        $item->settings = (object) [
            'formats' => (object) [
                'name' => (object) [
                    'regex' => '/^C(?<numero>\d)(?<anio>(?:19|20)\d{2})$/',
                    'message' => 'Debe ser "C", un número de una cifra y el año (C52026).',
                ],
                'description' => (object) [
                    'regex' => '/^.+ {anio}$/',
                    'message' => 'Debe terminar en el año del nombre (COLOMBIA MODA 2026).',
                ],
                'code' => (object) [
                    'regex' => '/^0{numero}{anio}$/',
                    'message' => 'Debe ser 0, el número y el año del nombre: 6 cifras (C52026 → 052026).',
                ],
            ],
        ];
        $item->save();

        $collections = [
            [
                'name' => 'NO APLICA',
                'description' => 'NO APLICA',
                'settings' => [
                    'code' => 'NP',
                    'start_date' => '2026-01-01',
                    'end_date' => '2026-12-31',
                ],
            ],
            [
                'name' => 'COLOMBIA MODA',
                'description' => 'COLOMBIA MODA',
                'settings' => [
                    'code' => 'C52026',
                    'start_date' => '2026-07-01',
                    'end_date' => '2026-07-31',
                ],
            ],
            [
                'name' => 'VERANO URBANO',
                'description' => 'COLECCIÓN VERANO URBANO',
                'settings' => [
                    'code' => 'VU2026',
                    'start_date' => '2026-03-01',
                    'end_date' => '2026-05-31',
                ],
            ],
            [
                'name' => 'DENIM ESSENCE',
                'description' => 'COLECCIÓN DENIM ESSENCE',
                'settings' => [
                    'code' => 'DE2026',
                    'start_date' => '2026-06-01',
                    'end_date' => '2026-08-31',
                ],
            ],
            [
                'name' => 'OTOÑO ELEGANTE',
                'description' => 'COLECCIÓN OTOÑO ELEGANTE',
                'settings' => [
                    'code' => 'OE2026',
                    'start_date' => '2026-09-01',
                    'end_date' => '2026-11-30',
                ],
            ],
        ];

        foreach ($collections as $data) {
            Collection::create([
                'name' => $data['name'],
                'description' => $data['description'],
                'settings' => $data['settings'],
            ]);
        }

        // Piezas
        $item = new Item;
        $item->id = Piece::ITEM_ID;
        $item->name = 'Piezas';
        $item->description = 'Listado de piezas.';
        $item->save();

        $piece = new Piece;
        $piece->name = 'NO APLICA';
        $piece->description = 'NO APLICA';
        $piece->save();

        // Tipos de Personas
        $item = new Item;
        $item->id = PersonType::ITEM_ID;
        $item->name = 'Tipos de Personas';
        $item->description = 'Listado de tipos de personas.';
        $item->save();

        $person_type = new PersonType;
        $person_type->name = 'NO APLICA';
        $person_type->description = 'NO APLICA';
        $person_type->save();

        // Tipos de Documentos
        $item = new Item;
        $item->id = DocumentType::ITEM_ID;
        $item->name = 'Tipos de Documentos';
        $item->description = 'Listado de tipos de documentos.';
        $item->save();

        $document_type = new DocumentType;
        $document_type->name = 'NO APLICA';
        $document_type->description = 'NO APLICA';
        $document_type->save();

        // Bancos
        $item = new Item;
        $item->id = Bank::ITEM_ID;
        $item->name = 'Bancos';
        $item->description = 'Listado de bancos.';
        $item->save();

        $bank = new Bank;
        $bank->name = 'NO APLICA';
        $bank->description = 'NO APLICA';
        $bank->save();

        // Tipos de Cuenta
        $item = new Item;
        $item->id = AccountType::ITEM_ID;
        $item->name = 'Tipos de Cuenta';
        $item->description = 'Listado de tipos de cuenta.';
        $item->save();

        $account_type = new AccountType;
        $account_type->name = 'NO APLICA';
        $account_type->description = 'NO APLICA';
        $account_type->save();

        // Reportes
        $item = new Item;
        $item->id = Report::ITEM_ID;
        $item->name = 'Reportes';
        $item->description = 'Listado de reportes.';
        $item->save();

        $report = new Report;
        $report->name = 'NO APLICA';
        $report->description = 'NO APLICA';
        $report->save();

        foreach ($this->reportDefinitions() as $definition) {
            $report = new Report;
            $report->name = $definition['name'];
            $report->description = $definition['description'];
            $report->settings = $definition['settings'];
            $report->save();
            $report->givePermissionTo($definition['permission']);
        }

        // Tipologías
        $item = new Item;
        $item->id = Typology::ITEM_ID;
        $item->name = 'Tipologías';
        $item->description = 'Listado de tipologías.';
        $item->save();

        $typology = new Typology;
        $typology->name = 'NO APLICA';
        $typology->description = 'NO APLICA';
        $typology->save();

        // Tipos de parada, paradas y reglas: catálogos que se llenan desde la aplicación
        $item = new Item;
        $item->id = StopType::ITEM_ID;
        $item->name = 'Tipos de Parada';
        $item->description = 'Listado de tipos de parada';
        $item->save();

        $item = new Item;
        $item->id = Stop::ITEM_ID;
        $item->name = 'Parada';
        $item->description = 'Listado paradas';
        $item->save();

        $item = new Item;
        $item->id = Rule::ITEM_ID;
        $item->name = 'Reglas';
        $item->description = 'Estándares de tiempo por proceso, subproceso u operación';
        $item->settings = [
            'scope' => [
                ['key' => 'process', 'required' => true],
                ['key' => 'subprocess', 'required' => false],
                ['key' => 'operation', 'required' => false],
            ],
            'weights' => ['group' => 2, 'category' => 3, 'trademark' => 1, 'subcategory' => 4],
        ];
        $item->save();

        // Alertas de notificación (NotificationType): las crea el usuario sobre un evento y un disparador. Los destinatarios
        // se guardan como relaciones en model_has_subitems; settings.recipients solo lleva el modelo y by_process
        $item = new Item;
        $item->id = NotificationType::ITEM_ID;
        $item->name = 'Alertas de Notificación';
        $item->description = 'Alertas de un evento: disparador, condiciones, icono, color, destinatarios por modelo, título y mensaje con variables y formatos';
        $item->save();

        // Eventos de notificación: la entidad que genera alertas (ficha técnica). Su settings declara las variables que
        // comparten todas sus alertas y los disparadores (creación, cambio de estado…) con los campos que sirven de condición
        $item = new Item;
        $item->id = NotificationEvent::ITEM_ID;
        $item->name = 'Eventos de Notificación';
        $item->description = 'Entidades que generan alertas (ficha técnica, orden de producción, movimientos): sus disparadores, los campos que sirven de condición y las variables de los mensajes';
        $item->save();

        // Bodegas: se asocian a las sedes en model_has_headquarters
        $item = new Item;
        $item->id = Warehouse::ITEM_ID;
        $item->name = 'Bodegas';
        $item->description = 'Listado de bodegas.';
        $item->save();

        // Zonas y subzonas: una zona con settings.subzones admite subzonas, que se relacionan con ella en model_has_subitems
        $item = new Item;
        $item->id = Zone::ITEM_ID;
        $item->name = 'Zonas';
        $item->description = 'Listado de zonas.';
        $item->save();

        $item = new Item;
        $item->id = Subzone::ITEM_ID;
        $item->name = 'Subzonas';
        $item->description = 'Listado de subzonas.';
        $item->save();

        // Niveles de las razones sociales (Diamante, Oro…) y rangos de las sucursales (S+, S, A…): se relacionan entre sí
        // (muchos a muchos) en model_has_subitems; el resultado se guarda en la razón social y en la sucursal
        $item = new Item;
        $item->id = Level::ITEM_ID;
        $item->name = 'Niveles';
        $item->description = 'Listado de niveles de las razones sociales.';
        $item->settings = ['period_months' => 12, 'states' => ['APROBADO', 'COMPROMETIDO', 'DESPACHADO']];
        $item->save();

        foreach ([
            ['name' => 'DIAMANTE', 'code' => 'DIA', 'units' => 15000],
            ['name' => 'PLATINO', 'code' => 'PLA', 'units' => 5000],
            ['name' => 'ORO', 'code' => 'ORO', 'units' => 2500],
            ['name' => 'PLATA', 'code' => 'PTA', 'units' => 1000],
            ['name' => 'BRONCE', 'code' => 'BRO', 'units' => 300],
            ['name' => 'COMÚN', 'code' => 'COM', 'units' => 0],
        ] as $definition) {
            $level = new Level;
            $level->name = $definition['name'];
            $level->description = 'NIVEL '.$definition['name'];
            $level->settings = ['code' => $definition['code'], 'units' => $definition['units']];
            $level->save();
        }

        $item = new Item;
        $item->id = Range::ITEM_ID;
        $item->name = 'Rangos';
        $item->description = 'Listado de rangos de las sucursales.';
        $item->save();

        // Pareto: porcentaje acumulado de las unidades hasta el que llega cada rango
        foreach ([
            ['name' => 'S+', 'code' => 'SP', 'max_percent' => 20],
            ['name' => 'S', 'code' => 'S', 'max_percent' => 50],
            ['name' => 'A', 'code' => 'A', 'max_percent' => 80],
            ['name' => 'B', 'code' => 'B', 'max_percent' => 95],
            ['name' => 'C', 'code' => 'C', 'max_percent' => 100],
        ] as $definition) {
            $range = new Range;
            $range->name = $definition['name'];
            $range->description = 'RANGO '.$definition['name'];
            $range->settings = ['code' => $definition['code'], 'max_percent' => $definition['max_percent']];
            $range->save();
        }

        // Tipos de empaque de los paquetes de las órdenes de empaque
        $item = new Item;
        $item->id = PackageType::ITEM_ID;
        $item->name = 'Tipos de Empaque';
        $item->description = 'Listado de tipos de empaque de los paquetes.';
        $item->save();

        foreach ([
            ['name' => 'CAJA', 'description' => 'CAJA DE CARTÓN'],
            ['name' => 'BOLSA', 'description' => 'BOLSA PLÁSTICA'],
            ['name' => 'SACO', 'description' => 'SACO DE FIBRA'],
        ] as $definition) {
            $package_type = new PackageType;
            $package_type->name = $definition['name'];
            $package_type->description = $definition['description'];
            $package_type->save();
        }

        // Transportadoras que llevan las órdenes de despacho (sin registros: se crean desde el módulo)
        $item = new Item;
        $item->id = Carrier::ITEM_ID;
        $item->name = 'Transportadoras';
        $item->description = 'Listado de transportadoras de las órdenes de despacho.';
        $item->save();

        foreach ([
            ['name' => 'PRODUCTO TERMINADO', 'description' => 'BODEGA DE PRODUCTO TERMINADO', 'code' => 'PT', 'siesa' => 'PT001', 'tns' => 'PT001'],
            ['name' => 'PROYECCIÓN', 'description' => 'BODEGA DE PROYECCIÓN', 'code' => 'PRY', 'siesa' => null, 'tns' => null],
            ['name' => 'PREVENTA', 'description' => 'BODEGA DE PREVENTA', 'code' => 'PVT', 'siesa' => null, 'tns' => null],
            ['name' => 'PREVENTA MEDELLÍN', 'description' => 'BODEGA DE PREVENTA MEDELLÍN', 'code' => 'PBM', 'siesa' => null, 'tns' => null],
            ['name' => 'BMEC', 'description' => 'BODEGA MEGACENTRO', 'code' => 'BMEC', 'siesa' => null, 'tns' => 'BMEC'],
            ['name' => 'BCAR', 'description' => 'BODEGA CAMIÓN', 'code' => 'BCAR', 'siesa' => null, 'tns' => 'BCAR'],
        ] as $definition) {
            $warehouse = new Warehouse;
            $warehouse->name = $definition['name'];
            $warehouse->description = $definition['description'];
            $syncs = [];
            foreach (['siesa', 'tns'] as $system) {
                if ($definition[$system] !== null) {
                    $syncs[] = ['system' => $system, 'code' => $definition[$system]];
                }
            }
            // La proyección se carga de forma masiva
            $warehouse->settings = ['code' => $definition['code'], 'bulk_upload' => $definition['code'] === 'PRY', 'syncs' => $syncs];
            $warehouse->save();
        }

        foreach ($this->notificationEventDefinitions() as $definition) {
            $notification_event = new NotificationEvent;
            $notification_event->name = $definition['name'];
            $notification_event->description = $definition['description'];
            $notification_event->settings = $definition['settings'];
            $notification_event->save();
        }

        foreach ($this->notificationAlertDefinitions() as $definition) {
            $notification_type = new NotificationType;
            $notification_type->name = $definition['name'];
            $notification_type->description = $definition['description'];
            $notification_type->settings = $definition['settings'];
            $notification_type->save();

            foreach ($definition['relations'] as $model => $ids) {
                $notification_type->related($model)->sync($ids);
            }
        }
    }

    /**
     * Reportes. Cada uno trae el permiso que lo abre y sus `settings`: el modelo de la fila (`model`), las columnas que se pueden elegir (`fields`),
     * los filtros (`filters`) y, si las filas se calculan, qué las calcula (`source`).
     */
    public function reportDefinitions(): array
    {
        return [
            [
                'name' => 'REPORTE FICHAS TECNICAS GENERAL',
                'description' => 'REPORTE FICHAS TECNICAS GENERAL',
                'permission' => 'reports.view.technical_sheets',
                'settings' => [
                    'model' => 'App\\Models\\TechnicalSheet',
                    'fields' => [
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'product.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'product.code'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'product.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'product.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'product.subcategory.name'],
                            ],
                        ],
                        'processes' => [
                            'url' => '/workflow/processes/all',
                            'label' => 'Procesos',
                            'model' => 'App\\Models\\Process',
                            'params' => ['in_technical_sheet' => true],
                            'display' => [
                                'type' => 'status',
                                'styles' => [
                                    'default' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                    'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                    'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                    'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                ],
                            ],
                            'dynamic' => true,
                            'relations' => [
                                'style' => ['property' => 'status', 'relation' => 'technical_sheet_details_processes', 'property_relation' => 'model_id'],
                                'value' => ['property' => 'status', 'relation' => 'technical_sheet_details_processes', 'property_relation' => 'model_id'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'code'],
                                'date' => [
                                    'label' => 'Fecha',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'color',
                                ],
                                'status' => [
                                    'label' => 'Estado',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => null, 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha de Creación',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha de Actualización',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'measure_of_waistband'],
                            ],
                        ],
                    ],
                    'filters' => [
                        'status' => ['data' => 'statusses', 'type' => 'select', 'label' => 'Estado', 'data_key' => 'status', 'show_by_default' => true],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha de creación', 'data_key' => 'created_at', 'show_by_default' => false],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'params' => ['is_finished_product' => true], 'data_key' => 'color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Process' => [
                            'data' => 'processes',
                            'type' => 'select',
                            'label' => 'Procesos',
                            'params' => ['in_technical_sheet' => true],
                            'data_key' => 'technical_sheet_details.status',
                            'show_by_default' => true,
                        ],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => ['data' => 'categories', 'type' => 'select', 'label' => 'Categoría', 'data_key' => 'product.subcategory.category.id', 'show_by_default' => false],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'collection_id', 'required_export' => true, 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => ['data' => 'subcategories', 'type' => 'select', 'label' => 'Subcategoría', 'data_key' => 'product.subcategory_id', 'show_by_default' => false],
                        'App\\Models\\WaistbandType' => ['data' => 'waistband_types', 'type' => 'select', 'label' => 'Tipo de Pretina', 'data_key' => 'waistband_type_id', 'show_by_default' => false],
                    ],
                ],
            ],
            [
                'name' => 'REPORTE ORDEN DE PRODUCCION GENERAL',
                'description' => 'REPORTE ORDENES DE PRODUCCIÓN GENERAL',
                'permission' => 'reports.view.production_orders',
                'settings' => [
                    'model' => 'App\\Models\\ProductionOrderDetail',
                    'fields' => [
                        'sizes' => [
                            'url' => '/sizes/all',
                            'label' => 'Tallas',
                            'model' => 'App\\Models\\Sizes',
                            'params' => ['is_finished_product' => true],
                            'dynamic' => true,
                            'relations' => ['style' => null, 'value' => ['property' => 'quantity', 'relation' => 'production_order_detail_quantities', 'property_relation' => 'size_id']],
                        ],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'production_order.technical_sheet.product.code'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'production_order.technical_sheet.product.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'production_order.technical_sheet.product.subcategory.name'],
                            ],
                        ],
                        'processes' => [
                            'url' => '/workflow/processes/all',
                            'label' => 'Procesos',
                            'model' => 'App\\Models\\Process',
                            'params' => ['in_production_order' => true],
                            'display' => [
                                'type' => 'date',
                                'styles' => [
                                    'default' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                    'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                    'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                    'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                ],
                                'default' => 'd-m-Y',
                                'options' => [
                                    ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                    ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                    ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                    ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                    ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                    ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                ],
                            ],
                            'dynamic' => true,
                            'relations' => [
                                'style' => ['property' => 'status', 'relation' => 'production_order.technical_sheet.technical_sheet_details', 'property_relation' => 'model_id'],
                                'value' => ['property' => 'settings.date', 'relation' => 'production_order.production_order_details_processes', 'property_relation' => 'model_id'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'production_order.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'production_order.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'production_order.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'production_order.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'production_order.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'production_order.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'production_order.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'production_order.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                        'production_order' => [
                            'label' => 'Orden de Producción',
                            'fields' => [
                                'cut' => ['label' => 'Lote', 'data_key' => 'production_order.cut'],
                                'total' => [
                                    'label' => 'Total Destino',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'quantity', 'relation' => 'production_order_detail_quantities', 'operation' => 'SUM']],
                                    'data_key' => 'total',
                                ],
                                'Destino' => ['label' => 'Destino', 'data_key' => 'destination'],
                                'efficiency' => ['label' => 'Eficiencia', 'data_key' => 'production_order.effienciency'],
                                'consecutive' => ['label' => 'Consecutivo', 'data_key' => 'production_order.consecutive'],
                                'production_place' => [
                                    'label' => 'Lugar de Producción',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.supplier',
                                ],
                                'created_at_production_order' => [
                                    'label' => 'Fecha Creación Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.created_at',
                                ],
                                'updated_at_production_order' => [
                                    'label' => 'Fecha Actualización Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.updated_at',
                                ],
                            ],
                        ],
                    ],
                    'filters' => [
                        'status' => ['data' => 'statusses', 'type' => 'select', 'label' => 'Estado', 'data_key' => 'production_order.technical_sheet.status', 'show_by_default' => false],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha de creación', 'data_key' => 'created_at', 'show_by_default' => false],
                        'destinations' => ['data' => 'destinations', 'type' => 'select', 'label' => 'Destino', 'data_key' => 'destination', 'show_by_default' => true],
                        'App\\Models\\Color' => [
                            'data' => 'colors',
                            'type' => 'select',
                            'label' => 'Color',
                            'params' => ['is_finished_product' => true],
                            'data_key' => 'production_order.technical_sheet.color_id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Process' => [
                            'data' => 'processes',
                            'type' => 'select',
                            'label' => 'Procesos',
                            'params' => ['in_production_order' => true],
                            'data_key' => 'production_order.technical_sheet.technical_sheet_details.status',
                            'show_by_default' => true,
                        ],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'production_order.technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'production_order.technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => [
                            'data' => 'categories',
                            'type' => 'select',
                            'label' => 'Categoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory.category.id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'production_order.technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'production_order.technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => [
                            'data' => 'collections',
                            'type' => 'select',
                            'label' => 'Colección',
                            'data_key' => 'production_order.technical_sheet.collection_id',
                            'required_export' => true,
                            'show_by_default' => true,
                        ],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'production_order.technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => [
                            'data' => 'subcategories',
                            'type' => 'select',
                            'label' => 'Subcategoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory_id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\WaistbandType' => [
                            'data' => 'waistband_types',
                            'type' => 'select',
                            'label' => 'Tipo de Pretina',
                            'data_key' => 'production_order.technical_sheet.waistband_type_id',
                            'show_by_default' => false,
                        ],
                    ],
                    'base_filters' => ['model_type' => ['value' => 'App\\Models\\Product', 'operator' => '=']],
                ],
            ],
            [
                'name' => 'REPORTE PROCESOS TABLA DINAMICA',
                'description' => 'REPORTE PROCESOS TABLA DINAMICA',
                'permission' => 'reports.view.process_table_dynamic',
                'settings' => [
                    'model' => 'App\\Models\\TechnicalSheetDetail',
                    'fields' => [
                        'context' => ['label' => null, 'source' => ['fields' => 'settings.schema.dinamic.body', 'values' => null]],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'technical_sheet_details.technical_sheet.product.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'technical_sheet_details.technical_sheet.product.code'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'technical_sheet_details.technical_sheet.product.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'technical_sheet_details.technical_sheet.product.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'technical_sheet_details.technical_sheet.product.subcategory.name'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'technical_sheet_details.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'technical_sheet_details.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'technical_sheet_details.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'technical_sheet_details.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'technical_sheet_details.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'technical_sheet_details.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'technical_sheet_details.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'technical_sheet_details.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                    ],
                    'context' => [
                        'url' => '/workflow/processes/all',
                        'label' => 'Proceso',
                        'model' => 'App\\Models\\Process',
                        'params' => ['in_technical_sheet' => true],
                        'source' => ['fields' => 'settings.schema.dinamic.body', 'values' => 'settings.dinamic.values', 'multiple' => true],
                        'hierarchy' => [['key' => 'process', 'data' => 'processes', 'label' => 'Proceso'], ['key' => 'subprocess', 'data' => 'subprocesses', 'label' => 'Subproceso']],
                    ],
                    'filters' => [
                        'status' => ['data' => 'statusses', 'type' => 'select', 'label' => 'Estado', 'data_key' => 'technical_sheet.status', 'show_by_default' => true],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha de creación', 'data_key' => 'created_at', 'show_by_default' => false],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'data_key' => 'technical_sheet.color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => ['data' => 'categories', 'type' => 'select', 'label' => 'Categoría', 'data_key' => 'technical_sheet.product.subcategory.category.id', 'show_by_default' => true],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'technical_sheet.product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'technical_sheet.collection_id', 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => ['data' => 'subcategories', 'type' => 'select', 'label' => 'Subcategoría', 'data_key' => 'technical_sheet.product.subcategory_id', 'show_by_default' => false],
                        'App\\Models\\WaistbandType' => ['data' => 'waistband_types', 'type' => 'select', 'label' => 'Tipo de Pretina', 'data_key' => 'technical_sheet.waistband_type_id', 'show_by_default' => false],
                    ],
                    'dynamic_filters' => ['model_id' => ['dynamic' => true, 'operator' => '='], 'model_type' => ['dynamic' => true, 'operator' => '=']],
                ],
            ],
            [
                'name' => 'REPORTE PROCESOS TABLA ESTATICA',
                'description' => 'REPORTE PROCESOS TABLA ESTATICA',
                'permission' => 'reports.view.process_table_static',
                'settings' => [
                    'model' => 'App\\Models\\TechnicalSheetDetail',
                    'fields' => [
                        'context' => ['label' => null, 'source' => ['fields' => 'settings.schema.static.body', 'values' => null]],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'technical_sheet_details.technical_sheet.product.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'technical_sheet_details.technical_sheet.product.code'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'technical_sheet_details.technical_sheet.product.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'technical_sheet_details.technical_sheet.product.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'technical_sheet_details.technical_sheet.product.subcategory.name'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'technical_sheet_details.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'technical_sheet_details.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'technical_sheet_details.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'technical_sheet_details.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'technical_sheet_details.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'technical_sheet_details.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'technical_sheet_details.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'technical_sheet_details.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'technical_sheet_details.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                    ],
                    'context' => [
                        'url' => '/workflow/processes/all',
                        'label' => 'Proceso',
                        'model' => 'App\\Models\\Process',
                        'params' => ['in_technical_sheet' => true],
                        'source' => ['fields' => 'settings.schema.static.body', 'values' => 'settings.static.values', 'multiple' => false],
                        'hierarchy' => [
                            ['key' => 'process', 'data' => 'processes', 'label' => 'Proceso'],
                            ['key' => 'subprocess', 'data' => 'subprocesses', 'label' => 'Subproceso'],
                            ['key' => 'operation', 'data' => 'operations', 'label' => 'Operación'],
                        ],
                    ],
                    'filters' => [
                        'status' => ['data' => 'statusses', 'type' => 'select', 'label' => 'Estado', 'data_key' => 'technical_sheet.status', 'show_by_default' => true],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha de creación', 'data_key' => 'created_at', 'show_by_default' => false],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'data_key' => 'technical_sheet.color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => ['data' => 'categories', 'type' => 'select', 'label' => 'Categoría', 'data_key' => 'technical_sheet.product.subcategory.category.id', 'show_by_default' => true],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'technical_sheet.product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'technical_sheet.collection_id', 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => ['data' => 'subcategories', 'type' => 'select', 'label' => 'Subcategoría', 'data_key' => 'technical_sheet.product.subcategory_id', 'show_by_default' => false],
                        'App\\Models\\WaistbandType' => ['data' => 'waistband_types', 'type' => 'select', 'label' => 'Tipo de Pretina', 'data_key' => 'technical_sheet.waistband_type_id', 'show_by_default' => false],
                    ],
                    'dynamic_filters' => ['model_id' => ['dynamic' => true, 'operator' => '='], 'model_type' => ['dynamic' => true, 'operator' => '=']],
                ],
            ],
            [
                'name' => 'REPORTE DE TRAZABILIDAD',
                'description' => 'DÓNDE ESTÁ CADA REFERENCIA Y CUÁNTO HAY EN CADA PROCESO',
                'permission' => 'reports.view.traceability',
                'settings' => [
                    'model' => 'App\\Models\\ProductionOrderDetail',
                    'fields' => [
                        'sizes' => [
                            'url' => '/sizes/all',
                            'label' => 'Tallas',
                            'model' => 'App\\Models\\Sizes',
                            'params' => ['is_finished_product' => true],
                            'dynamic' => true,
                            'relations' => ['style' => null, 'value' => ['property' => 'quantity', 'relation' => 'production_order_detail_quantities', 'property_relation' => 'size_id']],
                        ],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'model.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'reference'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'model.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'model.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'model.subcategory.name'],
                            ],
                        ],
                        'movements' => [
                            'label' => 'Movimientos',
                            'fields' => [
                                'date' => ['label' => 'Fecha', 'data_key' => 'date'],
                                'curve' => ['label' => 'Total', 'data_key' => 'curve'],
                                'result' => ['label' => 'Inventario', 'data_key' => 'result'],
                                'status' => ['label' => 'Estado', 'data_key' => 'status'],
                                'process' => ['label' => 'Proceso', 'data_key' => 'process'],
                                'received' => ['label' => 'Ingreso', 'data_key' => 'received'],
                                'dispatched' => ['label' => 'Salida', 'data_key' => 'dispatched'],
                                'destination' => ['label' => 'Destino', 'data_key' => 'destination'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'production_order.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha Ficha Técnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado Ficha Técnica',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'production_order.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'production_order.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'production_order.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'production_order.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'production_order.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'production_order.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'production_order.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                        'production_order' => [
                            'label' => 'Orden de Producción',
                            'fields' => [
                                'cut' => ['label' => 'Lote', 'data_key' => 'production_order.cut'],
                                'efficiency' => ['label' => 'Eficiencia', 'data_key' => 'production_order.effienciency'],
                                'consecutive' => ['label' => 'Consecutivo', 'data_key' => 'production_order.consecutive'],
                                'production_place' => [
                                    'label' => 'Lugar de Producción',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.supplier',
                                ],
                                'created_at_production_order' => [
                                    'label' => 'Fecha Creación Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.created_at',
                                ],
                                'updated_at_production_order' => [
                                    'label' => 'Fecha Actualización Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.updated_at',
                                ],
                            ],
                        ],
                    ],
                    'source' => 'traceability',
                    'filters' => [
                        'date' => ['data' => 'date', 'type' => 'date_range', 'label' => 'Fecha de ingreso', 'data_key' => 'date', 'calculated' => true, 'show_by_default' => true],
                        'destinations' => ['data' => 'destinations', 'type' => 'select', 'label' => 'Destino', 'data_key' => 'destination', 'show_by_default' => true],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'data_key' => 'production_order.technical_sheet.color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Process' => ['data' => 'route_processes', 'type' => 'select', 'label' => 'Proceso', 'data_key' => 'process_id', 'calculated' => true, 'show_by_default' => true],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'production_order.technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'production_order.technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => [
                            'data' => 'categories',
                            'type' => 'select',
                            'label' => 'Categoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory.category.id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'production_order.technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'production_order.technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark_id', 'show_by_default' => false],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'production_order.technical_sheet.collection_id', 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'production_order.technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => [
                            'data' => 'subcategories',
                            'type' => 'select',
                            'label' => 'Subcategoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory_id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\WaistbandType' => [
                            'data' => 'waistband_types',
                            'type' => 'select',
                            'label' => 'Tipo de Pretina',
                            'data_key' => 'production_order.technical_sheet.waistband_type_id',
                            'show_by_default' => false,
                        ],
                    ],
                    'paginate' => true,
                ],
            ],
            [
                'name' => 'REPORTE DE PRODUCTIVIDAD',
                'description' => 'TIEMPOS, UNIDADES Y EFICIENCIA DE CADA REGISTRO DE TRABAJO POR REFERENCIA Y PROCESO',
                'permission' => 'reports.view.productivity',
                'settings' => [
                    'model' => 'App\\Models\\ProductivityDetail',
                    'fields' => [
                        'work' => [
                            'label' => 'Trabajo',
                            'fields' => [
                                'end' => ['label' => 'Fin', 'data_key' => 'end'],
                                'date' => ['label' => 'Fecha', 'data_key' => 'date'],
                                'start' => ['label' => 'Inicio', 'data_key' => 'start'],
                                'people' => ['label' => 'Personas', 'data_key' => 'people'],
                                'process' => ['label' => 'Proceso', 'data_key' => 'process'],
                                'operation' => ['label' => 'Operación', 'data_key' => 'operation'],
                                'subprocess' => ['label' => 'Subproceso', 'data_key' => 'subprocess'],
                            ],
                        ],
                        'times' => [
                            'label' => 'Tiempos',
                            'fields' => [
                                'stop_minutes' => ['label' => 'Paradas (min)', 'data_key' => 'stop_minutes'],
                                'total_minutes' => ['label' => 'Tiempo total (min)', 'data_key' => 'total_minutes'],
                                'worked_minutes' => ['label' => 'Tiempo trabajado (min)', 'data_key' => 'worked_minutes'],
                            ],
                        ],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'reference'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'production_order.technical_sheet.product.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'production_order.technical_sheet.product.subcategory.name'],
                            ],
                        ],
                        'production' => [
                            'label' => 'Producción',
                            'fields' => [
                                'goal' => ['label' => 'Meta', 'data_key' => 'goal'],
                                'units' => ['label' => 'Producido', 'data_key' => 'units'],
                                'efficiency' => ['label' => 'Eficiencia', 'data_key' => 'efficiency'],
                                'standard_unit' => ['label' => 'Minutos estándar por unidad', 'data_key' => 'standard_unit'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'production_order.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha Ficha Técnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado Ficha Técnica',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'production_order.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'production_order.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'production_order.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'production_order.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'production_order.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'production_order.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'production_order.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                        'production_order' => [
                            'label' => 'Orden de Producción',
                            'fields' => [
                                'cut' => ['label' => 'Lote', 'data_key' => 'production_order.cut'],
                                'efficiency' => ['label' => 'Eficiencia Orden Producción', 'data_key' => 'production_order.effienciency'],
                                'consecutive' => ['label' => 'Consecutivo', 'data_key' => 'production_order.consecutive'],
                                'production_place' => [
                                    'label' => 'Lugar de Producción',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.supplier',
                                ],
                                'created_at_production_order' => [
                                    'label' => 'Fecha Creación Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.created_at',
                                ],
                                'updated_at_production_order' => [
                                    'label' => 'Fecha Actualización Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.updated_at',
                                ],
                            ],
                        ],
                    ],
                    'source' => 'productivity',
                    'filters' => [
                        'date' => ['data' => 'date', 'type' => 'date_range', 'label' => 'Fecha del turno', 'data_key' => 'date', 'calculated' => true, 'show_by_default' => true],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'data_key' => 'production_order.technical_sheet.color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Process' => ['data' => 'route_processes', 'type' => 'select', 'label' => 'Proceso', 'data_key' => 'productivity.model_id', 'show_by_default' => true],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'production_order.technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'production_order.technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => [
                            'data' => 'categories',
                            'type' => 'select',
                            'label' => 'Categoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory.category.id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'production_order.technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'production_order.technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'production_order.technical_sheet.collection_id', 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'production_order.technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => [
                            'data' => 'subcategories',
                            'type' => 'select',
                            'label' => 'Subcategoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory_id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\WaistbandType' => [
                            'data' => 'waistband_types',
                            'type' => 'select',
                            'label' => 'Tipo de Pretina',
                            'data_key' => 'production_order.technical_sheet.waistband_type_id',
                            'show_by_default' => false,
                        ],
                    ],
                ],
            ],
            [
                'name' => 'REPORTE DE INVENTARIO',
                'description' => 'REFERENCIAS Y LOTES CON UNIDADES EN CADA PROCESO (INCLUIDOS EXTRAVIADO Y DISEÑO)',
                'permission' => 'reports.view.inventory',
                'settings' => [
                    'model' => 'App\\Models\\ProductionOrderDetail',
                    'fields' => [
                        'sizes' => [
                            'url' => '/sizes/all',
                            'label' => 'Tallas',
                            'model' => 'App\\Models\\Sizes',
                            'params' => ['is_finished_product' => true],
                            'dynamic' => true,
                            'relations' => ['style' => null, 'value' => ['property' => 'quantity', 'relation' => 'production_order_detail_quantities', 'property_relation' => 'size_id']],
                        ],
                        'product' => [
                            'label' => 'Producto',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'model.trademark.group.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'reference'],
                                'category_id' => ['label' => 'Categoría', 'data_key' => 'model.subcategory.category.0.name'],
                                'trademark_id' => ['label' => 'Marca', 'data_key' => 'model.trademark.name'],
                                'subcategory_id' => ['label' => 'Subcategoría', 'data_key' => 'model.subcategory.name'],
                            ],
                        ],
                        'movements' => [
                            'label' => 'Inventario por proceso',
                            'fields' => [
                                'date' => ['label' => 'Fecha', 'data_key' => 'date'],
                                'curve' => ['label' => 'Total', 'data_key' => 'curve'],
                                'result' => ['label' => 'Inventario', 'data_key' => 'result'],
                                'status' => ['label' => 'Estado', 'data_key' => 'status'],
                                'process' => ['label' => 'Proceso', 'data_key' => 'process'],
                                'received' => ['label' => 'Ingreso', 'data_key' => 'received'],
                                'dispatched' => ['label' => 'Salida', 'data_key' => 'dispatched'],
                                'destination' => ['label' => 'Destino', 'data_key' => 'destination'],
                            ],
                        ],
                        'technical_sheet' => [
                            'label' => 'Ficha Técnica',
                            'fields' => [
                                'code' => ['label' => 'Código', 'data_key' => 'production_order.technical_sheet.code'],
                                'date' => [
                                    'label' => 'Fecha Ficha Técnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'],
                                            ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'],
                                            ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y'],
                                            ['label' => 'yyyy/mm/dd', 'value' => 'Y/m/d'],
                                            ['label' => 'dd-mm-yy', 'value' => 'd-m-y'],
                                            ['label' => 'dd/mm/yy', 'value' => 'd/m/y'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.date',
                                ],
                                'color' => [
                                    'label' => 'Color',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.color',
                                ],
                                'status' => [
                                    'label' => 'Estado Ficha Técnica',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'En revision' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'production_order.technical_sheet.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'production_order.technical_sheet', 'property_relation' => null]],
                                ],
                                'subgroup' => ['label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup.name'],
                                'back_type' => [
                                    'label' => 'Tipo de Trasero',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.back_type',
                                ],
                                'boot_type' => [
                                    'label' => 'Tipo de Bota',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.boot_type',
                                ],
                                'wash_tone' => [
                                    'label' => 'Tono de Lavado',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.wash_tone',
                                ],
                                'yoke_type' => [
                                    'label' => 'Tipo de Cotilla',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.yoke_type',
                                ],
                                'collection' => [
                                    'label' => 'Colección',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.collection',
                                ],
                                'created_at' => [
                                    'label' => 'Fecha Creación Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Fecha Actualización Ficha Tecnica',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.updated_at',
                                ],
                                'description' => ['label' => 'Descripción', 'data_key' => 'production_order.technical_sheet.description'],
                                'observation' => ['label' => 'Observación', 'data_key' => 'production_order.technical_sheet.observation'],
                                'garment_type' => [
                                    'label' => 'Tipo de Prenda',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.garment_type',
                                ],
                                'waistband_type' => [
                                    'label' => 'Tipo de Pretina',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.technical_sheet.waistband_type',
                                ],
                                'physical_sample' => [
                                    'label' => 'Muestra Física',
                                    'display' => ['type' => 'boolean', 'default' => 'yes_no', 'options' => [['label' => 'Sí / No', 'value' => 'yes_no'], ['label' => 'True / False', 'value' => 'true_false']]],
                                    'data_key' => 'production_order.technical_sheet.physical_sample',
                                ],
                                'number_of_buttons' => ['label' => 'Número de Botones', 'display' => ['type' => 'number', 'default' => 'integer'], 'data_key' => 'production_order.technical_sheet.number_of_buttons'],
                                'measure_of_waistband' => ['label' => 'Medida de Pretina', 'display' => ['type' => 'number', 'default' => 'decimal'], 'data_key' => 'production_order.technical_sheet.measure_of_waistband'],
                            ],
                        ],
                        'production_order' => [
                            'label' => 'Orden de Producción',
                            'fields' => [
                                'cut' => ['label' => 'Lote', 'data_key' => 'production_order.cut'],
                                'efficiency' => ['label' => 'Eficiencia', 'data_key' => 'production_order.effienciency'],
                                'consecutive' => ['label' => 'Consecutivo', 'data_key' => 'production_order.consecutive'],
                                'production_place' => [
                                    'label' => 'Lugar de Producción',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'name',
                                        'options' => [['label' => 'Nombre', 'value' => 'name'], ['label' => 'Código - Nombre', 'paths' => ['settings.code', 'name'], 'value' => 'code_name', 'separator' => ' - ']],
                                    ],
                                    'data_key' => 'production_order.supplier',
                                ],
                                'created_at_production_order' => [
                                    'label' => 'Fecha Creación Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.created_at',
                                ],
                                'updated_at_production_order' => [
                                    'label' => 'Fecha Actualización Orden Producción',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'production_order.updated_at',
                                ],
                            ],
                        ],
                    ],
                    'source' => 'inventory',
                    'filters' => [
                        'date' => ['data' => 'date', 'type' => 'date_range', 'label' => 'Fecha del movimiento', 'data_key' => 'date', 'calculated' => true, 'show_by_default' => true],
                        'destinations' => ['data' => 'destinations', 'type' => 'select', 'label' => 'Destino', 'data_key' => 'destination', 'show_by_default' => true],
                        'App\\Models\\Color' => ['data' => 'colors', 'type' => 'select', 'label' => 'Color', 'data_key' => 'production_order.technical_sheet.color_id', 'show_by_default' => false],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'production_order.technical_sheet.product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Process' => ['data' => 'route_processes', 'type' => 'select', 'label' => 'Proceso', 'data_key' => 'process_id', 'calculated' => true, 'show_by_default' => true],
                        'App\\Models\\BackType' => ['data' => 'back_types', 'type' => 'select', 'label' => 'Tipo de Trasero', 'data_key' => 'production_order.technical_sheet.back_type_id', 'show_by_default' => false],
                        'App\\Models\\BootType' => ['data' => 'boot_types', 'type' => 'select', 'label' => 'Tipo de Bota', 'data_key' => 'production_order.technical_sheet.boot_type_id', 'show_by_default' => false],
                        'App\\Models\\Category' => [
                            'data' => 'categories',
                            'type' => 'select',
                            'label' => 'Categoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory.category.id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subgroup' => ['data' => 'subgroups', 'type' => 'select', 'label' => 'Subgrupo', 'data_key' => 'production_order.technical_sheet.subgroup_id', 'show_by_default' => false],
                        'App\\Models\\WashTone' => ['data' => 'wash_tones', 'type' => 'select', 'label' => 'Tono de Lavado', 'data_key' => 'production_order.technical_sheet.wash_tone_id', 'show_by_default' => false],
                        'App\\Models\\YokeType' => ['data' => 'yoke_types', 'type' => 'select', 'label' => 'Tipo de Cotilla', 'data_key' => 'production_order.technical_sheet.yoke_type_id', 'show_by_default' => false],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'production_order.technical_sheet.product.trademark_id', 'show_by_default' => false],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Colección', 'data_key' => 'production_order.technical_sheet.collection_id', 'show_by_default' => true],
                        'App\\Models\\GarmentType' => ['data' => 'garment_types', 'type' => 'select', 'label' => 'Tipo de Prenda', 'data_key' => 'production_order.technical_sheet.garment_type_id', 'show_by_default' => false],
                        'App\\Models\\Subcategory' => [
                            'data' => 'subcategories',
                            'type' => 'select',
                            'label' => 'Subcategoría',
                            'data_key' => 'production_order.technical_sheet.product.subcategory_id',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\WaistbandType' => [
                            'data' => 'waistband_types',
                            'type' => 'select',
                            'label' => 'Tipo de Pretina',
                            'data_key' => 'production_order.technical_sheet.waistband_type_id',
                            'show_by_default' => false,
                        ],
                    ],
                    'paginate' => true,
                ],
            ],
            [
                'name' => 'REPORTE DE VENTAS',
                'description' => 'REFERENCIAS PEDIDAS POR CORRERÍA, CON LAS TALLAS EN COLUMNAS Y LOS DATOS DEL CLIENTE, LA SUCURSAL Y EL VENDEDOR',
                'permission' => 'reports.view.sales',
                'settings' => [
                    'model' => 'App\\Models\\OrderDetail',
                    'fields' => [
                        'order' => [
                            'label' => 'Pedido',
                            'fields' => [
                                'collection' => ['label' => 'Correría', 'data_key' => 'order.collection.name'],
                                'created_at' => [
                                    'label' => 'Fecha del pedido',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y h:i A',
                                        'options' => [
                                            ['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A'],
                                            ['label' => 'yyyy-mm-dd hh:mm AM/PM', 'value' => 'Y-m-d h:i A'],
                                            ['label' => 'dd/mm/yyyy hh:mm AM/PM', 'value' => 'd/m/Y h:i A'],
                                            ['label' => 'yyyy/mm/dd hh:mm AM/PM', 'value' => 'Y/m/d h:i A'],
                                        ],
                                    ],
                                    'data_key' => 'order.created_at',
                                ],
                                'consecutive' => ['label' => 'Pedido', 'data_key' => 'order.consecutive'],
                                'headquarter' => ['label' => 'Sede', 'data_key' => 'order.headquarter.name'],
                                'dispatch_date' => [
                                    'label' => 'Fecha de despacho',
                                    'display' => [
                                        'type' => 'date',
                                        'default' => 'd-m-Y',
                                        'options' => [['label' => 'dd-mm-yyyy', 'value' => 'd-m-Y'], ['label' => 'yyyy-mm-dd', 'value' => 'Y-m-d'], ['label' => 'dd/mm/yyyy', 'value' => 'd/m/Y']],
                                    ],
                                    'data_key' => 'order.dispatch_date',
                                ],
                                'dispatch_type' => ['label' => 'Tipo de despacho', 'data_key' => 'order.dispatch_type'],
                                'status_seller' => [
                                    'label' => 'Estado vendedor',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'order.status_seller',
                                    'relations' => ['style' => ['property' => 'status_seller', 'relation' => 'order', 'property_relation' => null]],
                                ],
                                'status_managed' => [
                                    'label' => 'Estado cartera',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'Rechazado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Autorizado' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'order.status_managed',
                                    'relations' => ['style' => ['property' => 'status_managed', 'relation' => 'order', 'property_relation' => null]],
                                ],
                                'observation_seller' => ['label' => 'Observación comercial', 'data_key' => 'order.observation_seller'],
                                'observation_managed' => ['label' => 'Observación cartera', 'data_key' => 'order.observation_managed'],
                            ],
                        ],
                        'sizes' => [
                            'url' => '/sizes/all',
                            'label' => 'Tallas',
                            'model' => 'App\\Models\\Sizes',
                            'params' => ['is_finished_product' => true],
                            'dynamic' => true,
                            'relations' => ['style' => null, 'value' => ['property' => 'quantity', 'relation' => 'quantities', 'property_relation' => 'size_id']],
                        ],
                        'seller' => [
                            'label' => 'Vendedor',
                            'fields' => [
                                'seller' => [
                                    'label' => 'Vendedor',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'order.created_by.employee.person',
                                ],
                                'seller_area' => ['label' => 'Área', 'data_key' => 'order.created_by.employee.position.area.0.name'],
                                'seller_names' => ['label' => 'Nombres', 'data_key' => 'order.created_by.employee.person.names'],
                                'seller_document' => ['label' => 'Documento', 'data_key' => 'order.created_by.employee.person.document'],
                                'seller_position' => ['label' => 'Cargo', 'data_key' => 'order.created_by.employee.position.name'],
                                'seller_username' => ['label' => 'Usuario', 'data_key' => 'order.created_by.username'],
                                'seller_last_names' => ['label' => 'Apellidos', 'data_key' => 'order.created_by.employee.person.last_names'],
                            ],
                        ],
                        'totals' => [
                            'label' => 'Totales',
                            'fields' => [
                                'total' => [
                                    'label' => 'Total pedido',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'quantity', 'relation' => 'quantities', 'operation' => 'SUM']],
                                    'data_key' => 'total',
                                ],
                                'dispatched' => [
                                    'label' => 'Total despachado',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'quantity', 'relation' => 'dispatched_quantities', 'operation' => 'SUM']],
                                    'data_key' => 'dispatched',
                                ],
                            ],
                        ],
                        'product' => [
                            'label' => 'Referencia',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'product.trademark.group.0.name'],
                                'status' => [
                                    'label' => 'Estado referencia',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Agotado' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                            'Aprobado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Pendiente' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'Rechazado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Despachado' => ['color' => '#14532D', 'background' => '#BBF7D0', 'borderLeft' => '4px solid #16A34A'],
                                            'Suspendido' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                            'Comprometido' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'status',
                                    'relations' => ['style' => ['property' => 'status']],
                                ],
                                'category' => ['label' => 'Categoría', 'data_key' => 'product.subcategory.category.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'product.code'],
                                'trademark' => ['label' => 'Marca', 'data_key' => 'product.trademark.name'],
                                'warehouse' => ['label' => 'Bodega', 'data_key' => 'warehouse.name'],
                                'subcategory' => ['label' => 'Subcategoría', 'data_key' => 'product.subcategory.name'],
                                'detail_created_at' => [
                                    'label' => 'Fecha de la referencia',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'created_at',
                                ],
                            ],
                        ],
                        'customer' => [
                            'label' => 'Cliente',
                            'fields' => [
                                'city' => ['label' => 'Ciudad', 'morph' => ['paths' => ['App\\Models\\City' => 'name'], 'relation' => 'order.branch.location'], 'data_key' => 'order.branch.location.city'],
                                'zone' => ['label' => 'Zona', 'data_key' => 'order.branch.location.zone.0.name'],
                                'level' => ['label' => 'Nivel', 'data_key' => 'order.branch.company.level.0.name'],
                                'range' => ['label' => 'Rango', 'data_key' => 'order.branch.range.0.name'],
                                'branch' => ['label' => 'Sucursal', 'data_key' => 'order.branch.name'],
                                'address' => ['label' => 'Dirección', 'data_key' => 'order.branch.address'],
                                'company' => ['label' => 'Razón social', 'data_key' => 'order.branch.company.name'],
                                'country' => [
                                    'label' => 'País',
                                    'morph' => [
                                        'paths' => ['App\\Models\\City' => 'department.country.name', 'App\\Models\\Country' => 'name', 'App\\Models\\Department' => 'country.name'],
                                        'relation' => 'order.branch.location',
                                    ],
                                    'data_key' => 'order.branch.location.country',
                                ],
                                'subzone' => ['label' => 'Subzona', 'data_key' => 'order.branch.location.subzone.0.name'],
                                'customer' => ['label' => 'Cliente', 'data_key' => 'order.branch.company.customer.name'],
                                'document' => ['label' => 'NIT', 'data_key' => 'order.branch.company.document'],
                                'department' => [
                                    'label' => 'Departamento',
                                    'morph' => ['paths' => ['App\\Models\\City' => 'department.name', 'App\\Models\\Department' => 'name'], 'relation' => 'order.branch.location'],
                                    'data_key' => 'order.branch.location.department',
                                ],
                                'branch_code' => ['label' => 'Código sucursal', 'data_key' => 'order.branch.code'],
                            ],
                        ],
                    ],
                    'filters' => [
                        'status' => [
                            'data' => 'order_detail_statuses',
                            'type' => 'select',
                            'label' => 'Estado referencia',
                            'options' => [
                                ['label' => 'Pendiente', 'value' => 'Pendiente'],
                                ['label' => 'Aprobado', 'value' => 'Aprobado'],
                                ['label' => 'Suspendido', 'value' => 'Suspendido'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                                ['label' => 'Rechazado', 'value' => 'Rechazado'],
                                ['label' => 'Agotado', 'value' => 'Agotado'],
                                ['label' => 'Comprometido', 'value' => 'Comprometido'],
                                ['label' => 'Despachado', 'value' => 'Despachado'],
                            ],
                            'data_key' => 'status',
                            'show_by_default' => false,
                        ],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha del pedido', 'data_key' => 'order.created_at', 'show_by_default' => true],
                        'dispatch_type' => [
                            'data' => 'dispatch_types',
                            'type' => 'select',
                            'label' => 'Tipo de despacho',
                            'options' => [['label' => 'Inmediato', 'value' => 'Inmediato'], ['label' => 'Antes', 'value' => 'Antes'], ['label' => 'Después', 'value' => 'Después']],
                            'data_key' => 'order.dispatch_type',
                            'show_by_default' => false,
                        ],
                        'status_seller' => [
                            'data' => 'order_seller_statuses',
                            'type' => 'select',
                            'label' => 'Estado vendedor',
                            'options' => [['label' => 'Pendiente', 'value' => 'Pendiente'], ['label' => 'Aprobado', 'value' => 'Aprobado'], ['label' => 'Cancelado', 'value' => 'Cancelado']],
                            'data_key' => 'order.status_seller',
                            'show_by_default' => true,
                        ],
                        'status_managed' => [
                            'data' => 'order_managed_statuses',
                            'type' => 'select',
                            'label' => 'Estado cartera',
                            'options' => [
                                ['label' => 'Pendiente', 'value' => 'Pendiente'],
                                ['label' => 'Aprobado', 'value' => 'Aprobado'],
                                ['label' => 'Autorizado', 'value' => 'Autorizado'],
                                ['label' => 'Rechazado', 'value' => 'Rechazado'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                            ],
                            'data_key' => 'order.status_managed',
                            'show_by_default' => true,
                        ],
                        'App\\Models\\City' => ['data' => 'cities', 'type' => 'morph', 'label' => 'Ciudad', 'morph' => ['App\\Models\\City' => 'id'], 'data_key' => 'order.branch.location', 'show_by_default' => false],
                        'App\\Models\\User' => ['data' => 'users', 'type' => 'select', 'label' => 'Vendedor', 'data_key' => 'order.created_by.id', 'show_by_default' => true],
                        'App\\Models\\Zone' => [
                            'data' => 'zones',
                            'type' => 'morph',
                            'label' => 'Zona',
                            'morph' => ['App\\Models\\City' => 'zone.id'],
                            'data_key' => 'order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'product.trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Level' => ['data' => 'levels', 'type' => 'select', 'label' => 'Nivel', 'data_key' => 'order.branch.company.level.id', 'show_by_default' => false],
                        'App\\Models\\Range' => ['data' => 'ranges', 'type' => 'select', 'label' => 'Rango', 'data_key' => 'order.branch.range.id', 'show_by_default' => false],
                        'App\\Models\\Branch' => ['data' => 'branches', 'type' => 'select', 'label' => 'Sucursal', 'data_key' => 'order.branch_id', 'show_by_default' => false],
                        'App\\Models\\Company' => ['data' => 'companies', 'type' => 'select', 'label' => 'Razón social', 'data_key' => 'order.branch.company_id', 'show_by_default' => false],
                        'App\\Models\\Country' => [
                            'data' => 'countries',
                            'type' => 'morph',
                            'label' => 'País',
                            'morph' => ['App\\Models\\City' => 'department.country_id', 'App\\Models\\Country' => 'id', 'App\\Models\\Department' => 'country_id'],
                            'data_key' => 'order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subzone' => [
                            'data' => 'subzones',
                            'type' => 'morph',
                            'label' => 'Subzona',
                            'morph' => ['App\\Models\\City' => 'subzone.id'],
                            'data_key' => 'order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Category' => ['data' => 'categories', 'type' => 'select', 'label' => 'Categoría', 'data_key' => 'product.subcategory.category.id', 'show_by_default' => false],
                        'App\\Models\\Customer' => ['data' => 'customers', 'type' => 'select', 'label' => 'Cliente', 'data_key' => 'order.branch.company.customer_id', 'show_by_default' => true],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'product.trademark_id', 'show_by_default' => true],
                        'App\\Models\\Warehouse' => ['data' => 'warehouses', 'type' => 'select', 'label' => 'Bodega', 'data_key' => 'warehouse_id', 'show_by_default' => false],
                        'App\\Models\\Collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Correría', 'data_key' => 'order.collection_id', 'required_export' => true, 'show_by_default' => true],
                        'App\\Models\\Department' => [
                            'data' => 'departments',
                            'type' => 'morph',
                            'label' => 'Departamento',
                            'morph' => ['App\\Models\\City' => 'department_id', 'App\\Models\\Department' => 'id'],
                            'data_key' => 'order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Headquarter' => [
                            'data' => 'headquarters',
                            'type' => 'select',
                            'label' => 'Sede',
                            'data_key' => 'order.headquarter_id',
                            'required' => true,
                            'required_export' => true,
                            'show_by_default' => true,
                            'own_headquarters' => true,
                        ],
                        'App\\Models\\Subcategory' => ['data' => 'subcategories', 'type' => 'select', 'label' => 'Subcategoría', 'data_key' => 'product.subcategory_id', 'show_by_default' => false],
                    ],
                    'paginate' => true,
                ],
            ],
            [
                'name' => 'REPORTE DE DESPACHOS',
                'description' => 'ÓRDENES DE DESPACHO CON SUS REFERENCIAS Y TALLAS, EL PEDIDO Y EL VENDEDOR, LA GUÍA, LA TRANSPORTADORA Y QUIÉN HIZO CADA PASO',
                'permission' => 'reports.view.dispatch_orders',
                'settings' => [
                    'model' => 'App\\Models\\DispatchOrderDetail',
                    'fields' => [
                        'who' => [
                            'label' => 'Quién hizo cada paso',
                            'fields' => [
                                'created_by' => [
                                    'label' => 'Creó la orden',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.created_by.employee.person',
                                ],
                                'packing_by' => [
                                    'label' => 'Inició el empaque',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.packing_audit.user.employee.person',
                                ],
                                'picking_by' => [
                                    'label' => 'Inició el alistamiento',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.picking_audit.user.employee.person',
                                ],
                                'filtered_by' => [
                                    'label' => 'Filtró la referencia',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'filtered_audit.user.employee.person',
                                ],
                                'invoiced_by' => [
                                    'label' => 'Registró las facturas',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.invoiced_audit.user.employee.person',
                                ],
                                'cancelled_by' => [
                                    'label' => 'Canceló la orden',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.cancelled_audit.user.employee.person',
                                ],
                                'invoicing_by' => [
                                    'label' => 'Pasó a facturar',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.invoicing_audit.user.employee.person',
                                ],
                                'dispatched_by' => [
                                    'label' => 'Despachó',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.dispatched_audit.user.employee.person',
                                ],
                                'created_by_area' => ['label' => 'Creó la orden (área)', 'data_key' => 'dispatch_order.created_by.employee.position.area.0.name'],
                                'packing_by_area' => ['label' => 'Inició el empaque (área)', 'data_key' => 'dispatch_order.packing_audit.user.employee.position.area.0.name'],
                                'picking_by_area' => ['label' => 'Inició el alistamiento (área)', 'data_key' => 'dispatch_order.picking_audit.user.employee.position.area.0.name'],
                                'created_by_names' => ['label' => 'Creó la orden (nombres)', 'data_key' => 'dispatch_order.created_by.employee.person.names'],
                                'filtered_by_area' => ['label' => 'Filtró la referencia (área)', 'data_key' => 'filtered_audit.user.employee.position.area.0.name'],
                                'invoiced_by_area' => ['label' => 'Registró las facturas (área)', 'data_key' => 'dispatch_order.invoiced_audit.user.employee.position.area.0.name'],
                                'packing_by_names' => ['label' => 'Inició el empaque (nombres)', 'data_key' => 'dispatch_order.packing_audit.user.employee.person.names'],
                                'picking_by_names' => ['label' => 'Inició el alistamiento (nombres)', 'data_key' => 'dispatch_order.picking_audit.user.employee.person.names'],
                                'cancelled_by_area' => ['label' => 'Canceló la orden (área)', 'data_key' => 'dispatch_order.cancelled_audit.user.employee.position.area.0.name'],
                                'filtered_by_names' => ['label' => 'Filtró la referencia (nombres)', 'data_key' => 'filtered_audit.user.employee.person.names'],
                                'invoiced_by_names' => ['label' => 'Registró las facturas (nombres)', 'data_key' => 'dispatch_order.invoiced_audit.user.employee.person.names'],
                                'invoicing_by_area' => ['label' => 'Pasó a facturar (área)', 'data_key' => 'dispatch_order.invoicing_audit.user.employee.position.area.0.name'],
                                'cancelled_by_names' => ['label' => 'Canceló la orden (nombres)', 'data_key' => 'dispatch_order.cancelled_audit.user.employee.person.names'],
                                'dispatched_by_area' => ['label' => 'Despachó (área)', 'data_key' => 'dispatch_order.dispatched_audit.user.employee.position.area.0.name'],
                                'invoicing_by_names' => ['label' => 'Pasó a facturar (nombres)', 'data_key' => 'dispatch_order.invoicing_audit.user.employee.person.names'],
                                'packing_created_by' => [
                                    'label' => 'Empacó',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.packing_order.created_by.employee.person',
                                ],
                                'picking_created_by' => [
                                    'label' => 'Alistó',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.picking_order.created_by.employee.person',
                                ],
                                'created_by_position' => ['label' => 'Creó la orden (cargo)', 'data_key' => 'dispatch_order.created_by.employee.position.name'],
                                'dispatched_by_names' => ['label' => 'Despachó (nombres)', 'data_key' => 'dispatch_order.dispatched_audit.user.employee.person.names'],
                                'packing_approved_by' => [
                                    'label' => 'Aprobó el empaque',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.packing_order.approved_audit.user.employee.person',
                                ],
                                'packing_by_position' => ['label' => 'Inició el empaque (cargo)', 'data_key' => 'dispatch_order.packing_audit.user.employee.position.name'],
                                'picking_approved_by' => [
                                    'label' => 'Aprobó el alistamiento',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.picking_order.approved_audit.user.employee.person',
                                ],
                                'picking_by_position' => ['label' => 'Inició el alistamiento (cargo)', 'data_key' => 'dispatch_order.picking_audit.user.employee.position.name'],
                                'filtered_by_position' => ['label' => 'Filtró la referencia (cargo)', 'data_key' => 'filtered_audit.user.employee.position.name'],
                                'invoiced_by_position' => ['label' => 'Registró las facturas (cargo)', 'data_key' => 'dispatch_order.invoiced_audit.user.employee.position.name'],
                                'packing_cancelled_by' => [
                                    'label' => 'Canceló el empaque',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.packing_order.cancelled_audit.user.employee.person',
                                ],
                                'picking_cancelled_by' => [
                                    'label' => 'Canceló el alistamiento',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'dispatch_order.picking_order.cancelled_audit.user.employee.person',
                                ],
                                'cancelled_by_position' => ['label' => 'Canceló la orden (cargo)', 'data_key' => 'dispatch_order.cancelled_audit.user.employee.position.name'],
                                'created_by_last_names' => ['label' => 'Creó la orden (apellidos)', 'data_key' => 'dispatch_order.created_by.employee.person.last_names'],
                                'invoicing_by_position' => ['label' => 'Pasó a facturar (cargo)', 'data_key' => 'dispatch_order.invoicing_audit.user.employee.position.name'],
                                'packing_by_last_names' => ['label' => 'Inició el empaque (apellidos)', 'data_key' => 'dispatch_order.packing_audit.user.employee.person.last_names'],
                                'picking_by_last_names' => ['label' => 'Inició el alistamiento (apellidos)', 'data_key' => 'dispatch_order.picking_audit.user.employee.person.last_names'],
                                'dispatched_by_position' => ['label' => 'Despachó (cargo)', 'data_key' => 'dispatch_order.dispatched_audit.user.employee.position.name'],
                                'filtered_by_last_names' => ['label' => 'Filtró la referencia (apellidos)', 'data_key' => 'filtered_audit.user.employee.person.last_names'],
                                'invoiced_by_last_names' => ['label' => 'Registró las facturas (apellidos)', 'data_key' => 'dispatch_order.invoiced_audit.user.employee.person.last_names'],
                                'cancelled_by_last_names' => ['label' => 'Canceló la orden (apellidos)', 'data_key' => 'dispatch_order.cancelled_audit.user.employee.person.last_names'],
                                'invoicing_by_last_names' => ['label' => 'Pasó a facturar (apellidos)', 'data_key' => 'dispatch_order.invoicing_audit.user.employee.person.last_names'],
                                'packing_created_by_area' => ['label' => 'Empacó (área)', 'data_key' => 'dispatch_order.packing_order.created_by.employee.position.area.0.name'],
                                'picking_created_by_area' => ['label' => 'Alistó (área)', 'data_key' => 'dispatch_order.picking_order.created_by.employee.position.area.0.name'],
                                'dispatched_by_last_names' => ['label' => 'Despachó (apellidos)', 'data_key' => 'dispatch_order.dispatched_audit.user.employee.person.last_names'],
                                'packing_approved_by_area' => ['label' => 'Aprobó el empaque (área)', 'data_key' => 'dispatch_order.packing_order.approved_audit.user.employee.position.area.0.name'],
                                'packing_created_by_names' => ['label' => 'Empacó (nombres)', 'data_key' => 'dispatch_order.packing_order.created_by.employee.person.names'],
                                'picking_approved_by_area' => ['label' => 'Aprobó el alistamiento (área)', 'data_key' => 'dispatch_order.picking_order.approved_audit.user.employee.position.area.0.name'],
                                'picking_created_by_names' => ['label' => 'Alistó (nombres)', 'data_key' => 'dispatch_order.picking_order.created_by.employee.person.names'],
                                'packing_approved_by_names' => ['label' => 'Aprobó el empaque (nombres)', 'data_key' => 'dispatch_order.packing_order.approved_audit.user.employee.person.names'],
                                'packing_cancelled_by_area' => ['label' => 'Canceló el empaque (área)', 'data_key' => 'dispatch_order.packing_order.cancelled_audit.user.employee.position.area.0.name'],
                                'picking_approved_by_names' => ['label' => 'Aprobó el alistamiento (nombres)', 'data_key' => 'dispatch_order.picking_order.approved_audit.user.employee.person.names'],
                                'picking_cancelled_by_area' => ['label' => 'Canceló el alistamiento (área)', 'data_key' => 'dispatch_order.picking_order.cancelled_audit.user.employee.position.area.0.name'],
                                'packing_cancelled_by_names' => ['label' => 'Canceló el empaque (nombres)', 'data_key' => 'dispatch_order.packing_order.cancelled_audit.user.employee.person.names'],
                                'picking_cancelled_by_names' => ['label' => 'Canceló el alistamiento (nombres)', 'data_key' => 'dispatch_order.picking_order.cancelled_audit.user.employee.person.names'],
                                'packing_created_by_position' => ['label' => 'Empacó (cargo)', 'data_key' => 'dispatch_order.packing_order.created_by.employee.position.name'],
                                'picking_created_by_position' => ['label' => 'Alistó (cargo)', 'data_key' => 'dispatch_order.picking_order.created_by.employee.position.name'],
                                'packing_approved_by_position' => ['label' => 'Aprobó el empaque (cargo)', 'data_key' => 'dispatch_order.packing_order.approved_audit.user.employee.position.name'],
                                'picking_approved_by_position' => ['label' => 'Aprobó el alistamiento (cargo)', 'data_key' => 'dispatch_order.picking_order.approved_audit.user.employee.position.name'],
                                'packing_cancelled_by_position' => ['label' => 'Canceló el empaque (cargo)', 'data_key' => 'dispatch_order.packing_order.cancelled_audit.user.employee.position.name'],
                                'packing_created_by_last_names' => ['label' => 'Empacó (apellidos)', 'data_key' => 'dispatch_order.packing_order.created_by.employee.person.last_names'],
                                'picking_cancelled_by_position' => ['label' => 'Canceló el alistamiento (cargo)', 'data_key' => 'dispatch_order.picking_order.cancelled_audit.user.employee.position.name'],
                                'picking_created_by_last_names' => ['label' => 'Alistó (apellidos)', 'data_key' => 'dispatch_order.picking_order.created_by.employee.person.last_names'],
                                'packing_approved_by_last_names' => ['label' => 'Aprobó el empaque (apellidos)', 'data_key' => 'dispatch_order.packing_order.approved_audit.user.employee.person.last_names'],
                                'picking_approved_by_last_names' => ['label' => 'Aprobó el alistamiento (apellidos)', 'data_key' => 'dispatch_order.picking_order.approved_audit.user.employee.person.last_names'],
                                'packing_cancelled_by_last_names' => ['label' => 'Canceló el empaque (apellidos)', 'data_key' => 'dispatch_order.packing_order.cancelled_audit.user.employee.person.last_names'],
                                'picking_cancelled_by_last_names' => ['label' => 'Canceló el alistamiento (apellidos)', 'data_key' => 'dispatch_order.picking_order.cancelled_audit.user.employee.person.last_names'],
                            ],
                        ],
                        'line' => [
                            'label' => 'Línea',
                            'fields' => [
                                'filtered_at' => [
                                    'label' => 'Fecha en que se filtró',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'created_at',
                                ],
                                'detail_status' => [
                                    'label' => 'Estado línea',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Alistado' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'Empacado' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Facturado' => ['color' => '#6B21A8', 'background' => '#F3E8FF', 'borderLeft' => '4px solid #A855F7'],
                                            'Pendiente' => ['color' => '#9A3412', 'background' => '#FFEDD5', 'borderLeft' => '4px solid #F97316'],
                                            'Preparado' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                            'Despachado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'status',
                                    'relations' => ['style' => ['property' => 'status']],
                                ],
                            ],
                        ],
                        'order' => [
                            'label' => 'Pedido',
                            'fields' => [
                                'order_collection' => ['label' => 'Correría del pedido', 'data_key' => 'order_detail.order.collection.name'],
                                'order_created_at' => [
                                    'label' => 'Fecha del pedido',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'order_detail.order.created_at',
                                ],
                                'order_consecutive' => ['label' => 'Pedido', 'data_key' => 'order_detail.order.consecutive'],
                                'order_detail_status' => ['label' => 'Estado referencia (pedido)', 'data_key' => 'order_detail.status'],
                                'order_status_seller' => ['label' => 'Estado vendedor', 'data_key' => 'order_detail.order.status_seller'],
                                'order_status_managed' => ['label' => 'Estado cartera', 'data_key' => 'order_detail.order.status_managed'],
                            ],
                        ],
                        'sizes' => [
                            'url' => '/sizes/all',
                            'label' => 'Tallas',
                            'model' => 'App\\Models\\Sizes',
                            'params' => ['is_finished_product' => true],
                            'dynamic' => true,
                            'relations' => ['style' => null, 'value' => ['property' => 'quantity', 'relation' => 'quantities', 'property_relation' => 'size_id']],
                        ],
                        'seller' => [
                            'label' => 'Vendedor',
                            'fields' => [
                                'seller' => [
                                    'label' => 'Vendedor',
                                    'display' => [
                                        'type' => 'relation',
                                        'default' => 'code_name',
                                        'options' => [['label' => 'Nombres y apellidos', 'paths' => ['names', 'last_names'], 'value' => 'code_name', 'separator' => ' ']],
                                    ],
                                    'data_key' => 'order_detail.order.created_by.employee.person',
                                ],
                                'seller_area' => ['label' => 'Área', 'data_key' => 'order_detail.order.created_by.employee.position.area.0.name'],
                                'seller_names' => ['label' => 'Nombres', 'data_key' => 'order_detail.order.created_by.employee.person.names'],
                                'seller_position' => ['label' => 'Cargo', 'data_key' => 'order_detail.order.created_by.employee.position.name'],
                                'seller_last_names' => ['label' => 'Apellidos', 'data_key' => 'order_detail.order.created_by.employee.person.last_names'],
                            ],
                        ],
                        'totals' => [
                            'label' => 'Totales',
                            'fields' => [
                                'total' => [
                                    'label' => 'Total despachado',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'quantity', 'relation' => 'quantities', 'operation' => 'SUM']],
                                    'data_key' => 'total',
                                ],
                                'ordered' => [
                                    'label' => 'Total pedido',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'quantity', 'relation' => 'order_detail.quantities', 'operation' => 'SUM']],
                                    'data_key' => 'ordered',
                                ],
                            ],
                        ],
                        'packing' => [
                            'label' => 'Empaque',
                            'fields' => [
                                'packages_count' => [
                                    'label' => 'N.º paquetes',
                                    'display' => ['type' => 'operation', 'value' => ['relation' => 'dispatch_order.packing_order.packages', 'operation' => 'COUNT']],
                                    'data_key' => 'packages_count',
                                ],
                                'packing_status' => ['label' => 'Estado empaque', 'data_key' => 'dispatch_order.packing_order.status'],
                                'packages_weight' => [
                                    'label' => 'Peso total (kg)',
                                    'display' => ['type' => 'operation', 'value' => ['property' => 'weight', 'relation' => 'dispatch_order.packing_order.packages', 'operation' => 'SUM']],
                                    'data_key' => 'packages_weight',
                                ],
                                'packing_created_at' => [
                                    'label' => 'Inicio empaque',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.packing_order.created_at',
                                ],
                                'packing_approved_at' => [
                                    'label' => 'Aprobación empaque',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.packing_order.approved_audit.created_at',
                                ],
                            ],
                        ],
                        'picking' => [
                            'label' => 'Alistamiento',
                            'fields' => [
                                'picking_status' => ['label' => 'Estado alistamiento', 'data_key' => 'dispatch_order.picking_order.status'],
                                'picking_created_at' => [
                                    'label' => 'Inicio alistamiento',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.picking_order.created_at',
                                ],
                                'picking_approved_at' => [
                                    'label' => 'Aprobación alistamiento',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.picking_order.approved_audit.created_at',
                                ],
                                'picking_cancelled_at' => [
                                    'label' => 'Cancelación alistamiento',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.picking_order.cancelled_audit.created_at',
                                ],
                            ],
                        ],
                        'product' => [
                            'label' => 'Referencia',
                            'fields' => [
                                'group' => ['label' => 'Grupo', 'data_key' => 'order_detail.product.trademark.group.0.name'],
                                'category' => ['label' => 'Categoría', 'data_key' => 'order_detail.product.subcategory.category.0.name'],
                                'reference' => ['label' => 'Referencia', 'data_key' => 'order_detail.product.code'],
                                'trademark' => ['label' => 'Marca', 'data_key' => 'order_detail.product.trademark.name'],
                                'warehouse' => ['label' => 'Bodega', 'data_key' => 'order_detail.warehouse.name'],
                                'subcategory' => ['label' => 'Subcategoría', 'data_key' => 'order_detail.product.subcategory.name'],
                            ],
                        ],
                        'customer' => [
                            'label' => 'Cliente',
                            'fields' => [
                                'city' => [
                                    'label' => 'Ciudad',
                                    'morph' => ['paths' => ['App\\Models\\City' => 'name'], 'relation' => 'dispatch_order.branch.location'],
                                    'data_key' => 'dispatch_order.branch.location.city',
                                ],
                                'zone' => ['label' => 'Zona', 'data_key' => 'dispatch_order.branch.location.zone.0.name'],
                                'level' => ['label' => 'Nivel', 'data_key' => 'dispatch_order.branch.company.level.0.name'],
                                'range' => ['label' => 'Rango', 'data_key' => 'dispatch_order.branch.range.0.name'],
                                'branch' => ['label' => 'Sucursal', 'data_key' => 'dispatch_order.branch.name'],
                                'address' => ['label' => 'Dirección', 'data_key' => 'dispatch_order.branch.address'],
                                'company' => ['label' => 'Razón social', 'data_key' => 'dispatch_order.branch.company.name'],
                                'country' => [
                                    'label' => 'País',
                                    'morph' => [
                                        'paths' => ['App\\Models\\City' => 'department.country.name', 'App\\Models\\Country' => 'name', 'App\\Models\\Department' => 'country.name'],
                                        'relation' => 'dispatch_order.branch.location',
                                    ],
                                    'data_key' => 'dispatch_order.branch.location.country',
                                ],
                                'subzone' => ['label' => 'Subzona', 'data_key' => 'dispatch_order.branch.location.subzone.0.name'],
                                'customer' => ['label' => 'Cliente', 'data_key' => 'dispatch_order.branch.company.customer.name'],
                                'document' => ['label' => 'NIT', 'data_key' => 'dispatch_order.branch.company.document'],
                                'department' => [
                                    'label' => 'Departamento',
                                    'morph' => ['paths' => ['App\\Models\\City' => 'department.name', 'App\\Models\\Department' => 'name'], 'relation' => 'dispatch_order.branch.location'],
                                    'data_key' => 'dispatch_order.branch.location.department',
                                ],
                                'branch_code' => ['label' => 'Código sucursal', 'data_key' => 'dispatch_order.branch.code'],
                            ],
                        ],
                        'traceability' => [
                            'label' => 'Trazabilidad',
                            'fields' => [
                                'packing_at' => [
                                    'label' => 'Fecha empacar',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.packing_audit.created_at',
                                ],
                                'picking_at' => [
                                    'label' => 'Fecha alistar',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.picking_audit.created_at',
                                ],
                                'invoiced_at' => [
                                    'label' => 'Fecha de facturas',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.invoiced_audit.created_at',
                                ],
                                'cancelled_at' => [
                                    'label' => 'Fecha de cancelación',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.cancelled_audit.created_at',
                                ],
                                'invoicing_at' => [
                                    'label' => 'Fecha facturar',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.invoicing_audit.created_at',
                                ],
                                'dispatched_at' => [
                                    'label' => 'Fecha de despacho',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.dispatched_audit.created_at',
                                ],
                            ],
                        ],
                        'dispatch_order' => [
                            'label' => 'Orden de despacho',
                            'fields' => [
                                'guide' => ['label' => 'Guía', 'data_key' => 'dispatch_order.guide'],
                                'status' => [
                                    'label' => 'Estado orden',
                                    'display' => [
                                        'type' => 'status',
                                        'styles' => [
                                            'Alistando' => ['color' => '#92400E', 'background' => '#FEF3C7', 'borderLeft' => '4px solid #F59E0B'],
                                            'Cancelado' => ['color' => '#991B1B', 'background' => '#FEE2E2', 'borderLeft' => '4px solid #EF4444'],
                                            'Empacando' => ['color' => '#1D4ED8', 'background' => '#DBEAFE', 'borderLeft' => '4px solid #3B82F6'],
                                            'Despachado' => ['color' => '#166534', 'background' => '#DCFCE7', 'borderLeft' => '4px solid #22C55E'],
                                            'Facturando' => ['color' => '#6B21A8', 'background' => '#F3E8FF', 'borderLeft' => '4px solid #A855F7'],
                                            'Preparando' => ['color' => '#64748B', 'background' => '#F1F5F9', 'borderLeft' => '4px solid #CBD5E1'],
                                        ],
                                        'default' => 'badge',
                                    ],
                                    'data_key' => 'dispatch_order.status',
                                    'relations' => ['style' => ['property' => 'status', 'relation' => 'dispatch_order', 'property_relation' => null]],
                                ],
                                'carrier' => ['label' => 'Transportadora', 'data_key' => 'dispatch_order.carrier.name'],
                                'collection' => ['label' => 'Correría de la orden', 'data_key' => 'dispatch_order.collection.name'],
                                'created_at' => [
                                    'label' => 'Creada (Preparando)',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.created_at',
                                ],
                                'updated_at' => [
                                    'label' => 'Actualizada',
                                    'display' => ['type' => 'date', 'default' => 'd-m-Y h:i A', 'options' => [['label' => 'dd-mm-yyyy hh:mm AM/PM', 'value' => 'd-m-Y h:i A']]],
                                    'data_key' => 'dispatch_order.updated_at',
                                ],
                                'consecutive' => ['label' => 'Orden', 'data_key' => 'dispatch_order.consecutive'],
                                'headquarter' => ['label' => 'Sede', 'data_key' => 'dispatch_order.headquarter.name'],
                            ],
                        ],
                    ],
                    'filters' => [
                        'guide' => ['data' => 'guide', 'type' => 'text', 'label' => 'Guía (contiene)', 'data_key' => 'dispatch_order.guide', 'show_by_default' => true],
                        'status' => [
                            'data' => 'dispatch_order_statuses',
                            'type' => 'select',
                            'label' => 'Estado de la orden',
                            'options' => [
                                ['label' => 'Preparando', 'value' => 'Preparando'],
                                ['label' => 'Alistando', 'value' => 'Alistando'],
                                ['label' => 'Empacando', 'value' => 'Empacando'],
                                ['label' => 'Facturando', 'value' => 'Facturando'],
                                ['label' => 'Despachado', 'value' => 'Despachado'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                            ],
                            'data_key' => 'dispatch_order.status',
                            'show_by_default' => true,
                        ],
                        'created_at' => ['data' => 'created_at', 'type' => 'date_range', 'label' => 'Fecha de creación', 'data_key' => 'dispatch_order.created_at', 'show_by_default' => true],
                        'consecutive' => ['data' => 'consecutive', 'type' => 'text', 'label' => 'Orden de despacho (contiene)', 'data_key' => 'dispatch_order.consecutive', 'show_by_default' => false],
                        'detail_status' => [
                            'data' => 'dispatch_detail_statuses',
                            'type' => 'select',
                            'label' => 'Estado de la línea',
                            'options' => [
                                ['label' => 'Preparado', 'value' => 'Preparado'],
                                ['label' => 'Alistado', 'value' => 'Alistado'],
                                ['label' => 'Empacado', 'value' => 'Empacado'],
                                ['label' => 'Facturado', 'value' => 'Facturado'],
                                ['label' => 'Despachado', 'value' => 'Despachado'],
                                ['label' => 'Pendiente', 'value' => 'Pendiente'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                            ],
                            'data_key' => 'status',
                            'show_by_default' => false,
                        ],
                        'packing_status' => [
                            'data' => 'packing_statuses',
                            'type' => 'select',
                            'label' => 'Estado empaque',
                            'options' => [['label' => 'Pendiente', 'value' => 'Pendiente'], ['label' => 'Aprobado', 'value' => 'Aprobado'], ['label' => 'Cancelado', 'value' => 'Cancelado']],
                            'data_key' => 'dispatch_order.packing_order.status',
                            'show_by_default' => false,
                        ],
                        'picking_status' => [
                            'data' => 'picking_statuses',
                            'type' => 'select',
                            'label' => 'Estado alistamiento',
                            'options' => [
                                ['label' => 'Pendiente', 'value' => 'Pendiente'],
                                ['label' => 'En revisión', 'value' => 'En revisión'],
                                ['label' => 'Aprobado', 'value' => 'Aprobado'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                            ],
                            'data_key' => 'dispatch_order.picking_order.status',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\City' => [
                            'data' => 'cities',
                            'type' => 'morph',
                            'label' => 'Ciudad',
                            'morph' => ['App\\Models\\City' => 'id'],
                            'data_key' => 'dispatch_order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\User' => ['data' => 'users', 'type' => 'select', 'label' => 'Vendedor del pedido', 'data_key' => 'order_detail.order.created_by.id', 'show_by_default' => true],
                        'App\\Models\\Zone' => [
                            'data' => 'zones',
                            'type' => 'morph',
                            'label' => 'Zona',
                            'morph' => ['App\\Models\\City' => 'zone.id'],
                            'data_key' => 'dispatch_order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Level' => ['data' => 'levels', 'type' => 'select', 'label' => 'Nivel', 'data_key' => 'dispatch_order.branch.company.level.id', 'show_by_default' => false],
                        'App\\Models\\Range' => ['data' => 'ranges', 'type' => 'select', 'label' => 'Rango', 'data_key' => 'dispatch_order.branch.range.id', 'show_by_default' => false],
                        'order_collection' => ['data' => 'collections', 'type' => 'select', 'label' => 'Correría del pedido', 'data_key' => 'order_detail.order.collection_id', 'show_by_default' => false],
                        'App\\Models\\Branch' => ['data' => 'branches', 'type' => 'select', 'label' => 'Sucursal', 'data_key' => 'dispatch_order.branch_id', 'show_by_default' => false],
                        'order_consecutive' => ['data' => 'order_consecutive', 'type' => 'text', 'label' => 'Pedido (contiene)', 'data_key' => 'order_detail.order.consecutive', 'show_by_default' => false],
                        'App\\Models\\Carrier' => ['data' => 'carriers', 'type' => 'select', 'label' => 'Transportadora', 'data_key' => 'dispatch_order.carrier_id', 'show_by_default' => true],
                        'App\\Models\\Company' => ['data' => 'companies', 'type' => 'select', 'label' => 'Razón social', 'data_key' => 'dispatch_order.branch.company_id', 'show_by_default' => false],
                        'App\\Models\\Country' => [
                            'data' => 'countries',
                            'type' => 'morph',
                            'label' => 'País',
                            'morph' => ['App\\Models\\City' => 'department.country_id', 'App\\Models\\Country' => 'id', 'App\\Models\\Department' => 'country_id'],
                            'data_key' => 'dispatch_order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subzone' => [
                            'data' => 'subzones',
                            'type' => 'morph',
                            'label' => 'Subzona',
                            'morph' => ['App\\Models\\City' => 'subzone.id'],
                            'data_key' => 'dispatch_order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Category' => ['data' => 'categories', 'type' => 'select', 'label' => 'Categoría', 'data_key' => 'order_detail.product.subcategory.category.id', 'show_by_default' => false],
                        'App\\Models\\Customer' => ['data' => 'customers', 'type' => 'select', 'label' => 'Cliente', 'data_key' => 'dispatch_order.branch.company.customer_id', 'show_by_default' => true],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'order_detail.product.trademark_id', 'show_by_default' => false],
                        'App\\Models\\Collection' => [
                            'data' => 'collections',
                            'type' => 'select',
                            'label' => 'Correría de la orden',
                            'data_key' => 'dispatch_order.collection_id',
                            'required_export' => true,
                            'show_by_default' => true,
                        ],
                        'App\\Models\\Department' => [
                            'data' => 'departments',
                            'type' => 'morph',
                            'label' => 'Departamento',
                            'morph' => ['App\\Models\\City' => 'department_id', 'App\\Models\\Department' => 'id'],
                            'data_key' => 'dispatch_order.branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Headquarter' => [
                            'data' => 'headquarters',
                            'type' => 'select',
                            'label' => 'Sede',
                            'data_key' => 'dispatch_order.headquarter_id',
                            'required' => true,
                            'required_export' => true,
                            'show_by_default' => true,
                            'own_headquarters' => true,
                        ],
                        'App\\Models\\Subcategory' => ['data' => 'subcategories', 'type' => 'select', 'label' => 'Subcategoría', 'data_key' => 'order_detail.product.subcategory_id', 'show_by_default' => false],
                    ],
                    'paginate' => true,
                ],
            ],
            [
                'name' => 'REPORTE DE PRESUPUESTO',
                'description' => 'UNIDADES PRESUPUESTADAS POR CORRERÍA, VENDEDOR, MARCA Y SUCURSAL, CON LAS UNIDADES PEDIDAS EN CADA ESTADO Y EL TOTAL DEL VENDEDOR EN CADA MARCA',
                'permission' => 'reports.view.budgets',
                'settings' => [
                    'model' => 'App\\Models\\Budget',
                    'fields' => [
                        'units' => [
                            'label' => 'Unidades por estado',
                            'fields' => [
                                'pending' => ['label' => 'Pendiente', 'data_key' => 'pending'],
                                'approved' => ['label' => 'Aprobado', 'data_key' => 'approved'],
                                'rejected' => ['label' => 'Rechazado', 'data_key' => 'rejected'],
                                'sold_out' => ['label' => 'Agotado', 'data_key' => 'sold_out'],
                                'cancelled' => ['label' => 'Cancelado', 'data_key' => 'cancelled'],
                                'committed' => ['label' => 'Comprometido', 'data_key' => 'committed'],
                                'suspended' => ['label' => 'Suspendido', 'data_key' => 'suspended'],
                                'dispatched' => ['label' => 'Despachado', 'data_key' => 'dispatched'],
                            ],
                        ],
                        'budget' => [
                            'label' => 'Presupuesto',
                            'fields' => ['quantity' => ['label' => 'Presupuesto', 'data_key' => 'quantity'], 'collection' => ['label' => 'Correría', 'data_key' => 'collection']],
                        ],
                        'seller' => [
                            'label' => 'Vendedor',
                            'fields' => [
                                'seller' => ['label' => 'Vendedor', 'data_key' => 'seller'],
                                'headquarter' => ['label' => 'Sede', 'data_key' => 'headquarter'],
                                'seller_area' => ['label' => 'Área', 'data_key' => 'employee.position.area.0.name'],
                                'seller_zone' => ['label' => 'Zona del vendedor', 'data_key' => 'seller_zone'],
                                'seller_names' => ['label' => 'Nombres', 'data_key' => 'employee.person.names'],
                                'seller_subzone' => ['label' => 'Subzona del vendedor', 'data_key' => 'seller_subzone'],
                                'seller_document' => ['label' => 'Documento', 'data_key' => 'employee.person.document'],
                                'seller_position' => ['label' => 'Cargo', 'data_key' => 'employee.position.name'],
                                'seller_username' => ['label' => 'Usuario', 'data_key' => 'employee.user.username'],
                                'seller_last_names' => ['label' => 'Apellidos', 'data_key' => 'employee.person.last_names'],
                            ],
                        ],
                        'totals' => [
                            'label' => 'Totales',
                            'fields' => ['total' => ['label' => 'Total pedido', 'data_key' => 'total'], 'delivered' => ['label' => 'Total despachado', 'data_key' => 'delivered']],
                        ],
                        'customer' => [
                            'label' => 'Cliente',
                            'fields' => [
                                'city' => ['label' => 'Ciudad', 'data_key' => 'city'],
                                'zone' => ['label' => 'Zona', 'data_key' => 'zone'],
                                'level' => ['label' => 'Nivel', 'data_key' => 'branch.company.level.0.name'],
                                'range' => ['label' => 'Rango', 'data_key' => 'branch.range.0.name'],
                                'branch' => ['label' => 'Sucursal', 'data_key' => 'branch'],
                                'address' => ['label' => 'Dirección', 'data_key' => 'branch.address'],
                                'company' => ['label' => 'Razón social', 'data_key' => 'company'],
                                'country' => ['label' => 'País', 'data_key' => 'country'],
                                'subzone' => ['label' => 'Subzona', 'data_key' => 'subzone'],
                                'customer' => ['label' => 'Cliente', 'data_key' => 'customer'],
                                'document' => ['label' => 'NIT', 'data_key' => 'branch.company.document'],
                                'department' => ['label' => 'Departamento', 'data_key' => 'department'],
                                'branch_code' => ['label' => 'Código sucursal', 'data_key' => 'branch.code'],
                            ],
                        ],
                        'trademark' => [
                            'label' => 'Marca',
                            'fields' => ['group' => ['label' => 'Grupo', 'data_key' => 'trademark.group.0.name'], 'trademark' => ['label' => 'Marca', 'data_key' => 'trademark']],
                        ],
                    ],
                    'source' => 'budget',
                    'filters' => [
                        'status' => [
                            'data' => 'order_detail_statuses',
                            'type' => 'select',
                            'label' => 'Estado referencia',
                            'options' => [
                                ['label' => 'Pendiente', 'value' => 'Pendiente'],
                                ['label' => 'Aprobado', 'value' => 'Aprobado'],
                                ['label' => 'Suspendido', 'value' => 'Suspendido'],
                                ['label' => 'Cancelado', 'value' => 'Cancelado'],
                                ['label' => 'Rechazado', 'value' => 'Rechazado'],
                                ['label' => 'Agotado', 'value' => 'Agotado'],
                                ['label' => 'Comprometido', 'value' => 'Comprometido'],
                                ['label' => 'Despachado', 'value' => 'Despachado'],
                            ],
                            'data_key' => 'status',
                            'calculated' => true,
                            'show_by_default' => true,
                        ],
                        'App\\Models\\City' => ['data' => 'cities', 'type' => 'morph', 'label' => 'Ciudad', 'morph' => ['App\\Models\\City' => 'id'], 'data_key' => 'branch.location', 'show_by_default' => false],
                        'App\\Models\\Zone' => ['data' => 'zones', 'type' => 'morph', 'label' => 'Zona', 'morph' => ['App\\Models\\City' => 'zone.id'], 'data_key' => 'branch.location', 'show_by_default' => true],
                        'App\\Models\\Group' => ['data' => 'groups', 'type' => 'select', 'label' => 'Grupo', 'data_key' => 'trademark.group.id', 'show_by_default' => false],
                        'App\\Models\\Level' => ['data' => 'levels', 'type' => 'select', 'label' => 'Nivel', 'data_key' => 'branch.company.level.id', 'show_by_default' => false],
                        'App\\Models\\Range' => ['data' => 'ranges', 'type' => 'select', 'label' => 'Rango', 'data_key' => 'branch.range.id', 'show_by_default' => false],
                        'App\\Models\\Branch' => ['data' => 'branches', 'type' => 'select', 'label' => 'Sucursal', 'data_key' => 'branch_id', 'show_by_default' => true],
                        'App\\Models\\Company' => ['data' => 'companies', 'type' => 'select', 'label' => 'Razón social', 'data_key' => 'branch.company_id', 'show_by_default' => false],
                        'App\\Models\\Country' => [
                            'data' => 'countries',
                            'type' => 'morph',
                            'label' => 'País',
                            'morph' => ['App\\Models\\City' => 'department.country_id', 'App\\Models\\Country' => 'id', 'App\\Models\\Department' => 'country_id'],
                            'data_key' => 'branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Subzone' => [
                            'data' => 'subzones',
                            'type' => 'morph',
                            'label' => 'Subzona',
                            'morph' => ['App\\Models\\City' => 'subzone.id'],
                            'data_key' => 'branch.location',
                            'show_by_default' => true,
                        ],
                        'App\\Models\\Customer' => ['data' => 'customers', 'type' => 'select', 'label' => 'Cliente', 'data_key' => 'branch.company.customer_id', 'show_by_default' => true],
                        'App\\Models\\Employee' => ['data' => 'employees', 'type' => 'select', 'label' => 'Vendedor', 'data_key' => 'employee_id', 'show_by_default' => true],
                        'App\\Models\\Trademark' => ['data' => 'trademarks', 'type' => 'select', 'label' => 'Marca', 'data_key' => 'trademark_id', 'show_by_default' => true],
                        'App\\Models\\Collection' => [
                            'data' => 'collections',
                            'type' => 'select',
                            'label' => 'Correría',
                            'data_key' => 'collection_id',
                            'required' => true,
                            'required_export' => true,
                            'show_by_default' => true,
                        ],
                        'App\\Models\\Department' => [
                            'data' => 'departments',
                            'type' => 'morph',
                            'label' => 'Departamento',
                            'morph' => ['App\\Models\\City' => 'department_id', 'App\\Models\\Department' => 'id'],
                            'data_key' => 'branch.location',
                            'show_by_default' => false,
                        ],
                        'App\\Models\\Headquarter' => [
                            'data' => 'headquarters',
                            'type' => 'select',
                            'label' => 'Sede',
                            'data_key' => 'employee.headquarters.id',
                            'required' => true,
                            'required_export' => true,
                            'show_by_default' => true,
                            'own_headquarters' => true,
                        ],
                    ],
                    'paginate' => true,
                ],
            ],
        ];
    }

    /**
     * Eventos de notificación. Cada uno trae `variables` (pestañas → grupos → campos, como en los tipos) comunes a todas sus
     * alertas, y `triggers`: qué modelo y método del observer lo dispara (`observer`), qué campos deben haber cambiado
     * (`watch`), cómo se llega a la raíz del evento (`to_root`), los `fields` que una alerta puede usar como condición
     * (con sus opciones: `value` es lo que se guarda en la base y `label` lo que se muestra) y las `variables` propias del disparador.
     */
    public function notificationEventDefinitions(): array
    {
        $catalog = $this->notificationVariableCatalog();

        $option = fn (string $value, string $label) => ['value' => $value, 'label' => $label];

        $sheet_statuses = [
            $option(TechnicalSheet::PENDING, 'Pendiente'),
            $option(TechnicalSheet::REVIEW, 'En revisión'),
            $option(TechnicalSheet::APPROVED, 'Aprobada'),
            $option(TechnicalSheet::CANCELLED, 'Cancelada'),
        ];

        $detail_statuses = [
            $option(TechnicalSheetDetail::PENDING, 'Pendiente'),
            $option(TechnicalSheetDetail::REVIEW, 'En revisión'),
            $option(TechnicalSheetDetail::APPROVED, 'Aprobado'),
        ];

        $order_statuses = [
            $option(ProductionOrder::PENDING, 'Pendiente'),
            $option(ProductionOrder::APPROVED, 'Aprobada'),
            $option(ProductionOrder::CANCELLED, 'Cancelada'),
        ];

        $movement_statuses = [
            $option(MovementDetail::APPROVED, 'Aprobado'),
            $option(MovementDetail::DECLINED, 'Rechazado'),
            $option(MovementDetail::CANCELLED, 'Cancelado'),
        ];

        $process = $catalog['process'];
        $process['groups'][0]['fields'] = [$process['groups'][0]['fields'][0]];

        $change = [
            'label' => 'Cambio',
            'path' => 'change',
            'groups' => [['title' => 'Estado', 'path' => '', 'fields' => [
                ['label' => 'Estado anterior', 'field' => 'old', 'key' => 'change_old'],
                ['label' => 'Estado nuevo', 'field' => 'new', 'key' => 'change_new'],
            ]]],
        ];

        return [[
            'name' => 'FICHA TÉCNICA',
            'description' => 'ALERTAS DE LA FICHA TÉCNICA: CREACIÓN, CAMBIO DE ESTADO Y CAMBIO DE ESTADO DE SUS PROCESOS',
            'settings' => [
                'key' => NotificationEvent::TECHNICAL_SHEET,
                'label' => 'FICHA TÉCNICA',
                'model' => TechnicalSheet::class,
                'variables' => [$catalog['technical_sheet'], $catalog['product'], $catalog['person']],
                'triggers' => [
                    [
                        'key' => 'created',
                        'label' => 'Creación de la ficha técnica',
                        'model' => TechnicalSheet::class,
                        'observer' => 'created',
                        'to_root' => '',
                        'fields' => [
                            ['key' => 'origin', 'label' => 'Origen', 'type' => 'enum', 'options' => [
                                $option('product', 'Producto'),
                                $option('transformation', 'Transformación'),
                            ]],
                        ],
                        'variables' => [[
                            'label' => 'Ficha de origen',
                            'path' => 'origin',
                            'groups' => [['title' => 'Transformación', 'path' => '', 'fields' => [
                                ['label' => 'Código de la ficha de origen', 'field' => 'code', 'key' => 'origin_code'],
                            ]]],
                        ]],
                    ],
                    [
                        'key' => 'status_change',
                        'label' => 'Cambio de estado de la ficha técnica',
                        'model' => TechnicalSheet::class,
                        'observer' => 'updated',
                        'watch' => ['status'],
                        'to_root' => '',
                        'fields' => [
                            ['key' => 'status', 'label' => 'Estado nuevo', 'type' => 'enum', 'options' => $sheet_statuses],
                        ],
                        'variables' => [$change],
                    ],
                    [
                        'key' => 'detail_status_change',
                        'label' => 'Cambio de estado de un proceso de la ficha',
                        'model' => TechnicalSheetDetail::class,
                        'observer' => 'updated',
                        'watch' => ['status'],
                        'to_root' => 'technical_sheet',
                        'fields' => [
                            ['key' => 'status', 'label' => 'Estado nuevo', 'type' => 'enum', 'options' => $detail_statuses],
                        ],
                        'variables' => [$process, $change],
                        'process_context' => ['process' => 'process.id'],
                    ],
                ],
            ],
        ], [
            'name' => 'ORDEN DE PRODUCCIÓN',
            'description' => 'ALERTAS DE LA ORDEN DE PRODUCCIÓN: CREACIÓN, CAMBIO DE ESTADO Y PROGRAMACIÓN EN UN PROCESO',
            'settings' => [
                'key' => NotificationEvent::PRODUCTION_ORDER,
                'label' => 'ORDEN DE PRODUCCIÓN',
                'model' => ProductionOrder::class,
                'variables' => [$catalog['production_order'], $catalog['technical_sheet'], $catalog['product'], $catalog['person']],
                'triggers' => [
                    [
                        'key' => 'created',
                        'label' => 'Creación de la orden de producción',
                        'model' => ProductionOrder::class,
                        'observer' => 'created',
                        'to_root' => '',
                        'fields' => [],
                        'variables' => [],
                    ],
                    [
                        'key' => 'status_change',
                        'label' => 'Cambio de estado de la orden de producción',
                        'model' => ProductionOrder::class,
                        'observer' => 'updated',
                        'watch' => ['status'],
                        'to_root' => '',
                        'fields' => [
                            ['key' => 'status', 'label' => 'Estado nuevo', 'type' => 'enum', 'options' => $order_statuses],
                        ],
                        'variables' => [$change],
                    ],
                    [
                        'key' => 'scheduled',
                        'label' => 'Programación de la orden de producción en un proceso',
                        'model' => ProductionOrderDetail::class,
                        'observer' => ['created', 'updated'],
                        'watch' => ['settings.date'],
                        'to_root' => 'production_order',
                        'fields' => [],
                        'variables' => [$process, [
                            'label' => 'Programación',
                            'path' => 'scheduled',
                            'groups' => [['title' => 'Fecha', 'path' => '', 'fields' => [
                                ['label' => 'Fecha programada', 'field' => 'date', 'key' => 'scheduled_date', 'type' => 'date'],
                            ]]],
                        ]],
                        'process_context' => ['process' => 'process.id'],
                    ],
                ],
            ],
        ], [
            'name' => 'MOVIMIENTO',
            'description' => 'ALERTAS DE LOS MOVIMIENTOS: TRASLADO DE UNIDADES ENTRE PROCESOS Y CAMBIO DE ESTADO DE UN ENVÍO',
            'settings' => [
                'key' => NotificationEvent::MOVEMENT,
                'label' => 'MOVIMIENTO',
                'model' => MovementDetail::class,
                'variables' => [$catalog['production_order'], $catalog['technical_sheet'], $catalog['product'], $catalog['person']],
                'triggers' => [
                    [
                        'key' => 'units_sent',
                        'label' => 'Traslado de unidades: aviso para los procesos de origen y destino',
                        'model' => MovementDetail::class,
                        'observer' => 'created',
                        'to_root' => 'movement',
                        'fields' => [],
                        'variables' => [$catalog['movement']],
                        'process_context' => ['processes' => 'processes.*.id'],
                    ],
                    [
                        'key' => 'status_change',
                        'label' => 'Cambio de estado de un envío',
                        'model' => MovementDetail::class,
                        'observer' => 'updated',
                        'watch' => ['status'],
                        'to_root' => 'movement',
                        'fields' => [
                            ['key' => 'status', 'label' => 'Estado nuevo', 'type' => 'enum', 'options' => $movement_statuses],
                        ],
                        'variables' => [$catalog['movement']],
                        'process_context' => ['processes' => 'processes.*.id'],
                    ],
                    [
                        'key' => 'without_movement',
                        'label' => 'Referencia sin movimiento en un proceso',
                        'model' => Movement::class,
                        'observer' => 'schedule',
                        'to_root' => '',
                        'fields' => [],
                        'parameters' => [
                            ['key' => 'days', 'label' => 'Días sin movimiento', 'min' => 1, 'default' => 7],
                        ],
                        'once_per_day' => true,
                        'variables' => [$process, [
                            'label' => 'Quietud',
                            'path' => 'idle',
                            'groups' => [['title' => 'Tiempo sin moverse', 'path' => '', 'fields' => [
                                ['label' => 'Días sin movimiento', 'field' => 'days', 'key' => 'idle_days', 'type' => 'number'],
                            ]]],
                        ]],
                        'process_context' => ['process' => 'process.id'],
                    ],
                ],
            ],
        ]];
    }

    /**
     * Alertas de la ficha técnica: cada una es un `NotificationType` con su evento, disparador, condiciones (todas deben
     * cumplirse; vacías = siempre), icono, color, mensaje y destinatarios. Las variables salen del evento y del disparador.
     */
    public function notificationAlertDefinitions(): array
    {
        $labels = [];
        foreach ($this->notificationEventDefinitions() as $definition) {
            $event = $definition['settings'];

            foreach ([$event['variables'], ...array_column($event['triggers'], 'variables')] as $tabs) {
                foreach ($tabs as $tab) {
                    foreach ($tab['groups'] as $group) {
                        foreach ($group['fields'] as $field) {
                            $labels[$field['key']] = $field['label'];
                        }
                    }
                }
            }
        }

        $alert_for = fn (string $event_key) => fn (string $name, string $description, string $trigger, array $conditions, string $icon, string $color, string $title, string $message, array $permissions, bool $by_process = false, array $parameters = []) => [
            'name' => $name,
            'description' => $description,
            'settings' => [
                'event' => $event_key,
                'trigger' => $trigger,
                'conditions' => $conditions,
                'icon' => $icon,
                'color' => $color,
                'title' => $title,
                'message' => $this->notificationHtml($message, $labels),
                'recipients' => [['model_type' => Permission::class, 'by_process' => $by_process]],
                'exclude_actor' => false,
                'active' => true,
                ...($parameters ? ['parameters' => $parameters] : []),
            ],
            'relations' => [
                Permission::class => Permission::whereIn('name', $permissions)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ],
        ];

        $alert = $alert_for(NotificationEvent::TECHNICAL_SHEET);
        $order_alert = $alert_for(NotificationEvent::PRODUCTION_ORDER);
        $movement_alert = $alert_for(NotificationEvent::MOVEMENT);

        $equals = fn (string $field, string $value) => [['field' => $field, 'operator' => '=', 'value' => $value]];

        return [
            $alert('FICHA TÉCNICA CREADA', 'SE CREA UNA FICHA TÉCNICA A PARTIR DE UN PRODUCTO', 'created', $equals('origin', 'product'), 'FaFileMedical', '#0D9488', 'Ficha técnica creada', 'Nueva ficha técnica {technical_sheet_code}, creada por {user}.', ['technical_sheets.find', 'products.all']),
            $alert('FICHA TÉCNICA CREADA POR TRANSFORMACIÓN', 'SE CREA UNA FICHA TÉCNICA A PARTIR DE LA TRANSFORMACIÓN DE OTRA', 'created', $equals('origin', 'transformation'), 'FaRandom', '#0D9488', 'Ficha técnica creada por transformación', 'Nueva ficha técnica {technical_sheet_code}, creada por {user} al transformar la ficha {origin_code}.', ['technical_sheets.find', 'products.all']),
            $alert('FICHA TÉCNICA CANCELADA', 'UNA FICHA TÉCNICA PASA A CANCELADO', 'status_change', $equals('status', TechnicalSheet::CANCELLED), 'FaBan', '#F97316', 'Ficha técnica cancelada', 'La ficha técnica {technical_sheet_code} fue cancelada. Cambio de {user}.', ['technical_sheets.find']),
            $alert('FICHA TÉCNICA EN REVISIÓN', 'UNA FICHA TÉCNICA PASA A EN REVISIÓN', 'status_change', $equals('status', TechnicalSheet::REVIEW), 'FaSearch', '#3B82F6', 'Ficha técnica en revisión', 'La ficha técnica {technical_sheet_code} pasó a En revisión. Cambio de {user}.', ['technical_sheets.find']),
            $alert('PROCESO DE FICHA TÉCNICA CAMBIÓ DE ESTADO', 'UN PROCESO DE LA FICHA TÉCNICA CAMBIA DE ESTADO', 'detail_status_change', [], 'FaProjectDiagram', '#3B82F6', 'Proceso de ficha técnica actualizado', 'En la ficha técnica {technical_sheet_code}, el proceso {process_name} pasó de {change_old} a {change_new}. Cambio de {user}.', ['technical_sheets.find']),
            $order_alert('ORDEN DE PRODUCCIÓN CREADA', 'SE CREA UNA NUEVA ORDEN DE PRODUCCIÓN', 'created', [], 'FaPlusSquare', '#0D9488', 'Orden de producción creada', 'Nueva orden de producción {production_order_consecutive}, referencia {reference}, creada por {user}.', ['technical_sheets.production_orders.all', 'technical_sheets.find']),
            $order_alert('ORDEN DE PRODUCCIÓN PROGRAMADA', 'SE PONE O SE CAMBIA LA FECHA DE UN PROCESO DE UNA ORDEN DE PRODUCCIÓN', 'scheduled', [], 'FaCalendarAlt', '#7C5CD6', 'Orden de producción programada', 'La orden {reference} se programó en {process_name} para el {scheduled_date}.', ['productivity.all'], true),
            $order_alert('ORDEN DE PRODUCCIÓN APROBADA', 'SE APRUEBA UNA ORDEN DE PRODUCCIÓN Y YA SE PUEDE PROGRAMAR', 'status_change', $equals('status', ProductionOrder::APPROVED), 'FaCheckCircle', '#16A34A', 'Orden de producción aprobada', 'La orden {reference} fue aprobada. Ya se puede programar.', ['technical_sheets.production_orders.all']),
            $movement_alert('TRASLADO DE UNIDADES', 'ALGUIEN TRASLADA UNIDADES DE UN PROCESO A OTRO; UN SOLO AVISO PARA EL PROCESO DE ORIGEN Y EL DESTINO', 'units_sent', [], 'FaPaperPlane', '#3B82F6', 'Traslado de unidades', '{user} trasladó {movement_units} unidades de {reference} de {movement_origin_process} a {movement_destination_process}. Falta aprobarlas.', ['movements.all'], true),
            $movement_alert('ENVÍO APROBADO', 'EL PROCESO DESTINO APRUEBA LAS UNIDADES RECIBIDAS', 'status_change', $equals('status', MovementDetail::APPROVED), 'FaThumbsUp', '#16A34A', 'Envío aprobado', '{movement_destination_process} aprobó {movement_units} unidades de {reference}. Aprobó {user}.', ['movements.all'], true),
            $movement_alert('ENVÍO RECHAZADO', 'EL PROCESO DESTINO RECHAZA LAS UNIDADES RECIBIDAS', 'status_change', $equals('status', MovementDetail::DECLINED), 'FaThumbsDown', '#DC2626', 'Envío rechazado', '{movement_destination_process} rechazó {movement_units} unidades de {reference}. Rechazó {user}.', ['movements.all'], true),
            $movement_alert('ENVÍO CANCELADO', 'QUIEN HIZO UN ENVÍO LO CANCELA', 'status_change', $equals('status', MovementDetail::CANCELLED), 'FaTimesCircle', '#F97316', 'Envío cancelado', '{user} canceló el envío de {movement_units} unidades de {reference} de {movement_origin_process} a {movement_destination_process}.', ['movements.all'], true),
            $movement_alert('REFERENCIA SIN MOVIMIENTO', 'UNA REFERENCIA LLEVA LOS DÍAS INDICADOS SIN MOVERSE EN UN PROCESO; SE REPITE CADA DÍA', 'without_movement', [], 'FaClock', '#F97316', 'Referencia sin movimiento', '{reference} lleva {idle_days} días sin moverse en {process_name}.', ['movements.all'], true, ['days' => 7]),
        ];
    }

    private function notificationHtml(string $template, array $labels): string
    {
        $template = str_replace('{user}', '{user_names} {user_last_names}', $template);

        $html = preg_replace_callback('/\{([a-z_]+)\}/', function ($match) use ($labels) {
            return '<span data-variable="'.$match[1].'" class="var-chip">'.$labels[$match[1]].'</span>';
        }, $template);

        return '<p>'.$html.'</p>';
    }

    private function notificationVariableCatalog(): array
    {
        $field = fn (string $label, string $path, string $key, string $type = 'text') => array_filter(
            ['label' => $label, 'field' => $path, 'key' => $key, 'type' => $type === 'text' ? null : $type],
            fn ($value) => $value !== null,
        );

        $element = fn (string $label, string $path, string $key, bool $has_code = true) => $field($label, $path, $key, 'entity') + ($has_code ? [] : ['formats' => ['name', 'description', 'name_description']]);

        return [
            'technical_sheet' => [
                'label' => 'Ficha técnica',
                'path' => 'technical_sheet',
                'groups' => [
                    ['title' => 'Identificación', 'path' => '', 'fields' => [
                        $field('Código', 'code', 'technical_sheet_code'),
                        $field('Consecutivo', 'consecutive', 'technical_sheet_consecutive'),
                        $field('Fecha', 'date', 'technical_sheet_date', 'date'),
                        $field('Estado', 'status', 'technical_sheet_status'),
                        $field('Fecha de creación', 'created_at', 'technical_sheet_created_at', 'datetime'),
                    ]],
                    ['title' => 'Características', 'path' => '', 'fields' => [
                        $field('Descripción', 'description', 'technical_sheet_description'),
                        $field('Observación', 'observation', 'technical_sheet_observation'),
                        $field('N.º de botones', 'number_of_buttons', 'technical_sheet_number_of_buttons', 'number'),
                        $field('Medida de pretina', 'measure_of_waistband', 'technical_sheet_measure_of_waistband', 'number'),
                    ]],
                    ['title' => 'Clasificación', 'path' => '', 'fields' => [
                        $element('Colección', 'collection', 'technical_sheet_collection'),
                        $element('Subgrupo', 'subgroup', 'technical_sheet_subgroup', false),
                        $element('Tipo de prenda', 'garment_type', 'technical_sheet_garment_type'),
                        $element('Tono de lavado', 'wash_tone', 'technical_sheet_wash_tone'),
                        $element('Color', 'color', 'technical_sheet_color'),
                    ]],
                    ['title' => 'Diseño', 'path' => '', 'fields' => [
                        $element('Tipo de pretina', 'waistband_type', 'technical_sheet_waistband_type'),
                        $element('Tipo de bota', 'boot_type', 'technical_sheet_boot_type'),
                        $element('Tipo de cotilla', 'yoke_type', 'technical_sheet_yoke_type'),
                        $element('Tipo de trasero', 'back_type', 'technical_sheet_back_type'),
                    ]],
                ],
            ],
            'product' => [
                'label' => 'Producto',
                'path' => 'technical_sheet.product',
                'groups' => [
                    ['title' => 'Identificación', 'path' => '', 'fields' => [
                        $field('Código', 'code', 'product_code'),
                        $field('Fecha de creación', 'created_at', 'product_created_at', 'datetime'),
                    ]],
                    ['title' => 'Clasificación', 'path' => '', 'fields' => [
                        $element('Marca', 'trademark', 'product_trademark'),
                        $element('Grupo', 'trademark.group.0', 'product_group', false),
                        $element('Subcategoría', 'subcategory', 'product_subcategory', false),
                        $element('Categoría', 'subcategory.category.0', 'product_category', false),
                    ]],
                ],
            ],
            'production_order' => [
                'label' => 'Orden de producción',
                'path' => '',
                'groups' => [
                    ['title' => 'Referencia', 'path' => '', 'fields' => [
                        $field('Referencia', 'reference', 'reference'),
                    ]],
                    ['title' => 'Identificación', 'path' => 'production_order', 'fields' => [
                        $field('Consecutivo', 'consecutive', 'production_order_consecutive'),
                        $field('Lote', 'cut', 'production_order_cut'),
                        $field('Estado', 'status', 'production_order_status'),
                        $field('Fecha de creación', 'created_at', 'production_order_created_at', 'datetime'),
                    ]],
                    ['title' => 'Producción', 'path' => 'production_order', 'fields' => [
                        $field('Lugar de producción', 'production_place', 'production_order_place'),
                        $field('Eficiencia', 'efficiency', 'production_order_efficiency', 'number'),
                        $field('Ancho', 'width', 'production_order_width', 'number'),
                        $field('Observación', 'observation', 'production_order_observation'),
                    ]],
                    ['title' => 'Proveedor', 'path' => 'production_order', 'fields' => [
                        $element('Proveedor', 'supplier', 'production_order_supplier'),
                    ]],
                ],
            ],
            'process' => [
                'label' => 'Proceso',
                'path' => '',
                'groups' => [
                    ['title' => 'Flujo', 'path' => '', 'fields' => [
                        $field('Proceso', 'process.name', 'process_name'),
                        $field('Subproceso', 'subprocess.name', 'subprocess_name'),
                        $field('Operación', 'operation.name', 'operation_name'),
                    ]],
                ],
            ],
            'person' => [
                'label' => 'Persona',
                'path' => 'user',
                'groups' => [
                    ['title' => 'Datos del usuario', 'path' => '', 'fields' => [
                        $field('Usuario', 'username', 'user_username'),
                    ]],
                    ['title' => 'Datos del empleado', 'path' => 'employee', 'fields' => [
                        $element('Cargo', 'position', 'user_position', false),
                        $element('Área', 'position.area.0', 'user_area', false),
                        $element('Puesto de trabajo', 'workstation', 'user_workstation', false),
                    ]],
                    ['title' => 'Datos personales', 'path' => 'employee.person', 'fields' => [
                        $field('Nombres', 'names', 'user_names'),
                        $field('Apellidos', 'last_names', 'user_last_names'),
                        $field('Correo', 'email', 'user_email'),
                    ]],
                ],
            ],
            'movement' => [
                'label' => 'Movimiento',
                'path' => 'movement',
                'groups' => [
                    ['title' => 'Envío', 'path' => '', 'fields' => [
                        $field('Unidades', 'units', 'movement_units', 'number'),
                        $field('Proceso de origen', 'origin_process', 'movement_origin_process'),
                        $field('Proceso destino', 'destination_process', 'movement_destination_process'),
                        $field('Estado', 'status', 'movement_status'),
                        $field('Observación', 'observation', 'movement_observation'),
                    ]],
                ],
            ],
            'notice' => [
                'label' => 'Notificación',
                'path' => 'notice',
                'groups' => [
                    ['title' => 'Datos de la notificación', 'path' => '', 'fields' => [
                        'notice_origin' => $field('Ficha de origen', 'origin', 'notice_origin'),
                        'notice_processes' => $field('Procesos actualizados', 'processes', 'notice_processes'),
                        'notice_date' => $field('Fecha programada', 'date', 'notice_date', 'date'),
                        'notice_next' => $field('Siguiente referencia', 'next', 'notice_next'),
                        'notice_days' => $field('Días sin moverse', 'days', 'notice_days', 'number'),
                    ]],
                ],
            ],
        ];
    }
}
