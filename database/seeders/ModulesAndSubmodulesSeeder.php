<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Submodule;
use Illuminate\Database\Seeder;

class ModulesAndSubmodulesSeeder extends Seeder
{
    public function run(): void
    {

        $modules_and_submodules = [
            [
                'module' => ['name' => 'Configuración', 'icon' => 'FaCogs'],
                'submodules' => [
                    ['name' => 'Módulos', 'url' => '/modules', 'icon' => 'FaBuffer', 'permission' => 'navegation.modules.all'],
                    ['name' => 'Usuarios', 'url' => '/users', 'icon' => 'FaUserFriends', 'permission' => 'users.all'],
                    ['name' => 'Personas', 'url' => '/people', 'icon' => 'FaUsers', 'permission' => 'people.all'],
                    ['name' => 'Empleados', 'url' => '/employees', 'icon' => 'FaHospitalUser', 'permission' => 'employees.all'],
                    ['name' => 'Roles', 'url' => '/roles', 'icon' => 'FaShieldAlt', 'permission' => 'authorization.roles.all'],
                    ['name' => 'Permisos', 'url' => '/permissions', 'icon' => 'FaUserLock', 'permission' => 'authorization.permissions.all'],
                    ['name' => 'Eventos', 'url' => '/notification_types', 'icon' => 'FaBell', 'permission' => 'notification_types.all'],
                ],
            ],
            [
                'module' => ['name' => 'Administración', 'icon' => 'FaToolbox'],
                'submodules' => [
                    ['name' => 'Áreas', 'url' => '/areas', 'icon' => 'FaMapMarkedAlt', 'permission' => 'organizational_structure.areas.all'],
                    ['name' => 'Géneros', 'url' => '/genders', 'icon' => 'FaVenusMars', 'permission' => 'genders.all'],
                    ['name' => 'Tipos de Sangre', 'url' => '/blood_types', 'icon' => 'FaTint', 'permission' => 'blood_types.all'],
                    ['name' => 'Admin de Riesgos', 'url' => '/risk_managers', 'icon' => 'FaBuilding', 'permission' => 'risk_managers.all'],
                    ['name' => 'Entidades de Salud', 'url' => '/health_entities', 'icon' => 'FaHospital', 'permission' => 'health_entities.all'],
                    ['name' => 'C. de Compensación', 'url' => '/compensation_funds', 'icon' => 'FaHandsHelping', 'permission' => 'compensation_funds.all'],
                    ['name' => 'Fondos de Pensión', 'url' => '/pension_funds', 'icon' => 'FaPiggyBank', 'permission' => 'pension_funds.all'],
                ],
            ],
            [
                'module' => ['name' => 'Caracterizacion', 'icon' => 'FaTag'],
                'submodules' => [
                    ['name' => 'Marcas', 'url' => '/trademarks', 'icon' => 'FaTags', 'permission' => 'trademarks.all'],
                    ['name' => 'Tallas', 'url' => '/sizes', 'icon' => 'FaTape', 'permission' => 'sizes.all'],
                    ['name' => 'Subgrupos', 'url' => '/subgroups', 'icon' => 'FaObjectGroup', 'permission' => 'classification.subgroups.all'],
                    ['name' => 'Grupos', 'url' => '/groups', 'icon' => 'FaBoxes', 'permission' => 'classification.groups.all'],
                    ['name' => 'Piezas', 'url' => '/pieces', 'icon' => 'FaStream', 'permission' => 'sizes.restore'],
                    ['name' => 'Tipos de Prenda', 'url' => '/garment_types', 'icon' => 'FaThList', 'permission' => 'pieces.restore'],
                    ['name' => 'Tipos de Bota', 'url' => '/boot_types', 'icon' => 'FaShoePrints', 'permission' => 'garment_types.restore'],
                    ['name' => 'Tipos de Trasero', 'url' => '/back_types', 'icon' => 'FaBookmark', 'permission' => 'boot_types.restore'],
                    ['name' => 'Tipos de Pretina', 'url' => '/waistband_types', 'icon' => 'FaGripLines', 'permission' => 'back_types.restore'],
                    ['name' => 'Categorías', 'url' => '/categories', 'icon' => 'FaListUl', 'permission' => 'waistband_types.restore'],
                    ['name' => 'Procesos', 'url' => '/processes', 'icon' => 'FaAlignLeft', 'permission' => 'workflow.processes.all'],
                    ['name' => 'Tonos de Lavado', 'url' => '/wash_tones', 'icon' => 'FaFillDrip', 'permission' => 'workflow.processes.subprocesses.restore'],
                    ['name' => 'Colores', 'url' => '/colors', 'icon' => 'FaPalette', 'permission' => 'workflow.processes.subprocesses.operations.delete'],
                    ['name' => 'Colecciones', 'url' => '/collections', 'icon' => 'FaCubes', 'permission' => 'wash_tones.update'],
                    ['name' => 'Tipos de Cotilla', 'url' => '/yoke_types', 'icon' => 'FaDraftingCompass', 'permission' => 'colors.update'],
                    ['name' => 'T. de Proveedores', 'url' => '/supplier_types', 'icon' => 'FaCampground', 'permission' => 'supplier_types.all'],
                    ['name' => 'Tipos de Insumo', 'url' => '/supply_types', 'icon' => 'FaToolbox', 'permission' => 'yoke_types.find'],
                    ['name' => 'Tipos de Archivo', 'url' => '/file_types', 'icon' => 'FaFileAlt', 'permission' => 'file_types.all'],
                    ['name' => 'Tipos de Persona', 'url' => '/person_types', 'icon' => 'FaUsers', 'permission' => 'person_types.all'],
                    ['name' => 'Bancos', 'url' => '/banks', 'icon' => 'FaLandmark', 'permission' => 'banks.all'],
                    ['name' => 'Tipos de Cuenta', 'url' => '/account_types', 'icon' => 'FaCcMastercard', 'permission' => 'account_types.all'],
                    ['name' => 'Tipologías', 'url' => '/typologies', 'icon' => 'FaTypo3', 'permission' => 'typologies.all'],
                    ['name' => 'Tipos de Parada', 'url' => '/stop_types', 'icon' => 'FaStopCircle', 'permission' => 'stop_types.all'],
                    ['name' => 'Reglas', 'url' => '/rules', 'icon' => 'FaRuler', 'permission' => 'rules.all'],
                    ['name' => 'Transportadoras', 'url' => '/carriers', 'icon' => 'FaShippingFast', 'permission' => 'carriers.all'],
                    ['name' => 'Tipos de Empaque', 'url' => '/package_types', 'icon' => 'FaBoxOpen', 'permission' => 'package_types.all'],
                ],
            ],
            [
                'module' => ['name' => 'Gestión', 'icon' => 'FaTasks'],
                'submodules' => [
                    ['name' => 'Productos', 'url' => '/products', 'icon' => 'FaBoxes', 'permission' => 'products.all'],
                    ['name' => 'G. de Colecciones', 'url' => '/management/collections', 'icon' => 'FaFolder', 'permission' => 'navegation.modules.store'],
                    ['name' => 'G. de Producción', 'url' => '/management/production', 'icon' => 'FaCubes', 'permission' => 'technical_sheets.production_orders.all'],
                    ['name' => 'C. de Producción', 'url' => '/production_schedule', 'icon' => 'FaCalendarAlt', 'permission' => 'technical_sheets.production_orders.find'],
                ],
            ],
            [
                'module' => ['name' => 'Planta', 'icon' => 'FaCity'],
                'submodules' => [
                    ['name' => 'Movimientos', 'url' => '/movements', 'icon' => 'FaExchangeAlt', 'permission' => 'movements.all'],
                    ['name' => 'Productividad', 'url' => '/productivity', 'icon' => 'FaBusinessTime', 'permission' => 'productivity.all'],
                ],
            ],
            [
                'module' => ['name' => 'Organización', 'icon' => 'FaSitemap'],
                'submodules' => [
                    ['name' => 'Empresas', 'url' => '/enterprises', 'icon' => 'FaBuilding', 'permission' => 'enterprises.all'],
                    ['name' => 'Bodegas', 'url' => '/warehouses', 'icon' => 'FaWarehouse', 'permission' => 'warehouses.all'],
                    ['name' => 'Zonas', 'url' => '/zones', 'icon' => 'FaMap', 'permission' => 'zones.all'],
                    ['name' => 'Clientes', 'url' => '/customers', 'icon' => 'FaHandshake', 'permission' => 'customers.all'],
                    ['name' => 'Niveles', 'url' => '/levels', 'icon' => 'FaLayerGroup', 'permission' => 'levels.all'],
                    ['name' => 'Rangos', 'url' => '/ranges', 'icon' => 'FaChartBar', 'permission' => 'ranges.all'],
                ],
            ],
            [
                'module' => ['name' => 'Comercial', 'icon' => 'FaStore'],
                'submodules' => [
                    ['name' => 'Visitas', 'url' => '/visits', 'icon' => 'FaRoute', 'permission' => 'visits.all.seller'],
                    ['name' => 'Mapas', 'url' => '/maps', 'icon' => 'FaMapMarked', 'permission' => 'geolocations.all'],
                    ['name' => 'Presupuestos', 'url' => '/budgets', 'icon' => 'FaBullseye', 'permission' => 'budgets.all'],
                    ['name' => 'Inventario', 'url' => '/inventories', 'icon' => 'FaClipboardList', 'permission' => 'inventories.all'],
                    ['name' => 'Pedidos', 'url' => '/orders', 'icon' => 'FaShoppingCart', 'permission' => 'orders.seller'],
                    ['name' => 'Filtro', 'url' => '/filter', 'icon' => 'FaFilter', 'permission' => 'filter.references'],
                    ['name' => 'O. de Despacho', 'url' => '/dispatch_orders', 'icon' => 'FaTruck', 'permission' => 'dispatch_orders.all'],
                ],
            ],
            [
                'module' => ['name' => 'Reportes', 'icon' => 'FaFileInvoice', 'url' => '/reports', 'permission' => 'reports.view'],
                'submodules' => [],
            ],
        ];

        $permissions = Permission::pluck('id', 'name');

        foreach ($modules_and_submodules as $item) {

            $module = Module::create([
                'name' => $item['module']['name'],
                'icon' => $item['module']['icon'],
                'has_submodules' => ! isset($item['module']['url']),
                'url' => $item['module']['url'] ?? null,
                'permission_id' => isset($item['module']['permission']) ? $permissions[$item['module']['permission']] : null,
            ]);

            foreach ($item['submodules'] as $submodule) {

                Submodule::create([
                    'module_id' => $module->id,
                    'name' => $submodule['name'],
                    'url' => $submodule['url'],
                    'icon' => $submodule['icon'],
                    'permission_id' => $permissions[$submodule['permission']],
                ]);
            }
        }
    }
}
