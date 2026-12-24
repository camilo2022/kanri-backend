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

        foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'NO APLICA'] as $name) {
            $blood_type = new BloodType;
            $blood_type->name = $name;
            $blood_type->description = $name;
            $blood_type->save();
        }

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

        // Tipos de Persona
        $item = new Item;
        $item->id = PersonType::ITEM_ID;
        $item->name = 'Tipos de Persona';
        $item->description = 'Listado de tipos de personas.';
        $item->save();

        $person_type = new PersonType;
        $person_type->name = 'NO APLICA';
        $person_type->description = 'NO APLICA';
        $person_type->save();

        // Tipos de Documento
        $item = new Item;
        $item->id = DocumentType::ITEM_ID;
        $item->name = 'Tipos de Documento';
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
