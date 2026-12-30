<?php

/*
|--------------------------------------------------------------------------
| Tablas que el asistente puede consultar por SQL (query_data)
|--------------------------------------------------------------------------
|
| El permiso para leer una tabla es el de la ruta `all` que la lista (basta uno de los permisos de la lista).
| Las tablas hijas y de unión usan el permiso de la ruta que las trae. Lo que no está aquí no se puede consultar.
|
| - forbidden: nunca, con ningún permiso (tokens, OAuth, sesiones, cachés, jobs, migraciones y cuentas bancarias).
| - hidden_columns: columnas que nunca se leen.
| - catalog_table / catalog_items_table: los catálogos viven en `subitems`, separados por `item_id`; cada
|   catálogo tiene sus permisos. `items` (nombre de cada catálogo) se lee con cualquier permiso de catálogo.
| - tables: tabla => permisos que la abren.
|
|--------------------------------------------------------------------------
*/

return [

    'forbidden' => [
        0 => 'personal_access_tokens',
        1 => 'oauth_access_tokens',
        2 => 'oauth_auth_codes',
        3 => 'oauth_clients',
        4 => 'oauth_device_codes',
        5 => 'oauth_refresh_tokens',
        6 => 'sessions',
        7 => 'cache',
        8 => 'cache_locks',
        9 => 'jobs',
        10 => 'job_batches',
        11 => 'failed_jobs',
        12 => 'migrations',
        13 => 'bank_accounts',
    ],

    'hidden_columns' => [
        'users' => ['password', 'remember_token'],
    ],

    // Filas que la persona puede ver por SQL en productividad y movimientos: solo lo de los procesos que tiene asignados
    // (User::processes(); sin procesos no ve nada). SqlGate la agrega a la consulta que reemplaza a cada tabla. Marcadores:
    // {processes} = los ids de sus procesos (o 0), {process_type} y {movement_type} = los tipos como texto SQL y
    // {own_movements} = los movimientos de sus procesos. Los movimientos incluyen el otro extremo de un traslado que toca a
    // los suyos (el origen que envía y el destino que recibe), para que «De» y «A» sigan completos.
    'row_scope' => [
        'productivity' => '`model_type` = {process_type} AND `model_id` IN ({processes})',
        'productivity_details' => '`productivity_id` IN (SELECT `id` FROM `productivity` WHERE `model_type` = {process_type} AND `model_id` IN ({processes}))',
        'productivity_detail_models' => '`productivity_detail_id` IN (SELECT `id` FROM `productivity_details` WHERE `productivity_id` IN (SELECT `id` FROM `productivity` WHERE `model_type` = {process_type} AND `model_id` IN ({processes})))',
        'movements' => '(`model_type` = {process_type} AND `model_id` IN ({processes}))'
            .' OR `id` IN (SELECT `model_id` FROM `movement_details` WHERE `model_type` = {movement_type} AND `movement_id` IN {own_movements})'
            .' OR `id` IN (SELECT `movement_id` FROM `movement_details` WHERE `model_type` = {movement_type} AND `model_id` IN {own_movements})',
        'movement_details' => '`movement_id` IN {own_movements} OR (`model_type` = {movement_type} AND `model_id` IN {own_movements})',
        'movement_detail_quantities' => '`movement_detail_id` IN (SELECT `id` FROM `movement_details` WHERE `movement_id` IN {own_movements} OR (`model_type` = {movement_type} AND `model_id` IN {own_movements}))',
        'movement_detail_redistributions' => '`movement_detail_id` IN (SELECT `id` FROM `movement_details` WHERE `movement_id` IN {own_movements} OR (`model_type` = {movement_type} AND `model_id` IN {own_movements}))',
    ],

    'catalog_table' => 'subitems',

    'catalog_items_table' => 'items',

    'catalogs' => [
        1 => [
            'name' => 'Tipos de archivos',
            'permissions' => [0 => 'file_types.all'],
        ],
        2 => [
            'name' => 'Subtipos de archivos',
            'permissions' => [0 => 'file_types.file_subtypes.all'],
        ],
        3 => [
            'name' => 'Áreas',
            'permissions' => [
                0 => 'organizational_structure.areas.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        4 => [
            'name' => 'Cargos',
            'permissions' => [
                0 => 'organizational_structure.areas.positions.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        5 => [
            'name' => 'Géneros',
            'permissions' => [
                0 => 'genders.all',
                1 => 'people.store',
                2 => 'people.update',
            ],
        ],
        6 => [
            'name' => 'Tipos de sangre',
            'permissions' => [
                0 => 'blood_types.all',
                1 => 'people.store',
                2 => 'people.update',
            ],
        ],
        7 => [
            'name' => 'Administradora de Riesgos',
            'permissions' => [
                0 => 'risk_managers.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        8 => [
            'name' => 'Entidades de Salud',
            'permissions' => [
                0 => 'health_entities.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        9 => [
            'name' => 'Fondos de pensión',
            'permissions' => [
                0 => 'pension_funds.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        10 => [
            'name' => 'Cajas de compensación',
            'permissions' => [
                0 => 'compensation_funds.all',
                1 => 'employees.store',
                2 => 'employees.update',
            ],
        ],
        11 => [
            'name' => 'Categorías',
            'permissions' => [
                0 => 'categorization.categories.all',
                1 => 'trademarks.store',
                2 => 'trademarks.update',
                3 => 'workflow.processes.settings',
                4 => 'workflow.processes.subprocesses.settings',
                5 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        12 => [
            'name' => 'Subcategorías',
            'permissions' => [
                0 => 'categorization.categories.subcategories.all',
                1 => 'categorization.categories.all',
                2 => 'workflow.processes.settings',
                3 => 'workflow.processes.subprocesses.settings',
                4 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        13 => [
            'name' => 'Grupos',
            'permissions' => [
                0 => 'classification.groups.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        14 => [
            'name' => 'Subgrupos',
            'permissions' => [
                0 => 'classification.subgroups.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        15 => [
            'name' => 'Marcas',
            'permissions' => [
                0 => 'trademarks.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        16 => [
            'name' => 'Tallas',
            'permissions' => [
                0 => 'sizes.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
                4 => 'trademarks.find',
                5 => 'productivity.productivity_details.all',
            ],
        ],
        17 => [
            'name' => 'Tipos de Prenda',
            'permissions' => [
                0 => 'garment_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        18 => [
            'name' => 'Tipos de Bota',
            'permissions' => [
                0 => 'boot_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        19 => [
            'name' => 'Tipos de Cotilla',
            'permissions' => [
                0 => 'yoke_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        20 => [
            'name' => 'Tipos de Trasero',
            'permissions' => [
                0 => 'back_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        21 => [
            'name' => 'Tipos de Pretina',
            'permissions' => [
                0 => 'waistband_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        22 => [
            'name' => 'Colores',
            'permissions' => [
                0 => 'colors.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        23 => [
            'name' => 'Tonos de Lavado',
            'permissions' => [
                0 => 'wash_tones.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        24 => [
            'name' => 'Procesos',
            'permissions' => [
                0 => 'workflow.processes.all',
                1 => 'users.workflow.assign',
                2 => 'employees.store',
                3 => 'employees.update',
                // Quien trabaja productividad ve los nombres de los procesos (los mismos permisos que ProcessAllRequest)
                4 => 'productivity.all',
                5 => 'productivity.store',
                6 => 'productivity.update',
            ],
        ],
        25 => [
            'name' => 'Subprocesos',
            'permissions' => [
                0 => 'workflow.processes.subprocesses.all',
                // Los puestos de los turnos y de su avance
                1 => 'productivity.find',
                2 => 'productivity.store',
                3 => 'productivity.productivity_details.all',
                4 => 'productivity.productivity_details.store',
            ],
        ],
        26 => [
            'name' => 'Operaciones',
            'permissions' => [
                0 => 'workflow.processes.subprocesses.operations.all',
                // Un puesto de trabajo puede ser una operación
                1 => 'productivity.find',
                2 => 'productivity.store',
                3 => 'productivity.productivity_details.all',
                4 => 'productivity.productivity_details.store',
            ],
        ],
        27 => [
            'name' => 'Tipos de Proveedores',
            'permissions' => [0 => 'supplier_types.all'],
        ],
        28 => [
            'name' => 'Tipos de Insumo',
            'permissions' => [
                0 => 'supply_types.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        29 => [
            'name' => 'Insumos',
            'permissions' => [
                0 => 'supply_types.supplies.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        30 => [
            'name' => 'Colección',
            'permissions' => [
                0 => 'collections.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        31 => [
            'name' => 'Piezas',
            'permissions' => [
                0 => 'pieces.all',
                1 => 'workflow.processes.settings',
                2 => 'workflow.processes.subprocesses.settings',
                3 => 'workflow.processes.subprocesses.operations.settings',
            ],
        ],
        35 => [
            'name' => 'Tipos de Personas',
            'permissions' => [0 => 'person_types.all'],
        ],
        36 => [
            'name' => 'Tipos de Documentos',
            'permissions' => [0 => 'person_types.document_types.all'],
        ],
        37 => [
            'name' => 'Proveedores',
            'permissions' => [
                0 => 'supplier_types.suppliers.all',
                1 => 'supply_types.supplies.store',
                2 => 'supply_types.supplies.update',
                3 => 'technical_sheets.production_orders.store',
                4 => 'technical_sheets.production_orders.update',
                5 => 'management.production.save',
            ],
        ],
        38 => [
            'name' => 'Bancos',
            'permissions' => [0 => 'banks.all'],
        ],
        39 => [
            'name' => 'Tipos de Cuenta',
            'permissions' => [
                0 => 'account_types.all',
                1 => 'banks.settings',
            ],
        ],
        40 => [
            'name' => 'Reportes',
            'permissions' => [0 => 'reports.all'],
        ],
        41 => [
            'name' => 'Tipologias',
            'permissions' => [0 => 'typologies.all'],
        ],
        42 => [
            'name' => 'Tipos de Parada',
            'permissions' => [0 => 'stop_types.all'],
        ],
        43 => [
            'name' => 'Parada',
            'permissions' => [
                0 => 'stop_types.stops.all',
                1 => 'productivity.workstation',
            ],
        ],
        44 => [
            'name' => 'Reglas',
            'permissions' => [0 => 'rules.all'],
        ],
    ],

    'tables' => [
        'users' => [0 => 'users.all'],
        'employees' => [
            0 => 'employees.all',
            1 => 'users.store',
            2 => 'workflow.processes.settings',
            3 => 'workflow.processes.subprocesses.settings',
            4 => 'workflow.processes.subprocesses.operations.settings',
        ],
        'people' => [
            0 => 'people.all',
            1 => 'employees.store',
            2 => 'employees.update',
        ],
        'files' => [
            0 => 'people.all',
            1 => 'employees.store',
            2 => 'employees.update',
            3 => 'users.all',
        ],
        'roles' => [
            0 => 'authorization.roles.all',
            1 => 'navegation.modules.submodules.store',
            2 => 'navegation.modules.submodules.update',
            3 => 'users.authorization.assign',
            4 => 'users.authorization.remove',
            5 => 'authorization.permissions.store',
            6 => 'authorization.permissions.update',
            7 => 'organizational_structure.areas.positions.authorization.assign',
            8 => 'organizational_structure.areas.positions.authorization.remove',
        ],
        'permissions' => [0 => 'authorization.permissions.all'],
        'modules' => [0 => 'navegation.modules.all'],
        'submodules' => [0 => 'navegation.modules.submodules.all'],
        'countries' => [
            0 => 'locations.countries.all',
            1 => 'people.store',
            2 => 'people.update',
        ],
        'departments' => [
            0 => 'locations.countries.all',
            1 => 'people.store',
            2 => 'people.update',
        ],
        'cities' => [
            0 => 'locations.countries.all',
            1 => 'people.store',
            2 => 'people.update',
        ],
        'continents' => [
            0 => 'locations.countries.all',
            1 => 'people.store',
            2 => 'people.update',
        ],
        'regions' => [
            0 => 'locations.countries.all',
            1 => 'people.store',
            2 => 'people.update',
        ],
        'movements' => [0 => 'movements.all'],
        'movement_details' => [0 => 'movements.all'],
        'movement_detail_quantities' => [0 => 'movements.all'],
        'movement_detail_redistributions' => [0 => 'movements.all'],
        'production_order_details' => [
            0 => 'movements.production_order_details.all',
            1 => 'movements.find',
            2 => 'movements.save',
            3 => 'products.all',
        ],
        'production_order_detail_quantities' => [
            0 => 'movements.production_order_details.all',
            1 => 'movements.find',
            2 => 'movements.save',
            3 => 'products.all',
        ],
        'production_orders' => [
            0 => 'technical_sheets.production_orders.all',
            1 => 'products.all',
        ],
        // Quien trabaja productividad ve el código de la referencia de cada lote (como la pantalla de trabajos del turno)
        'products' => [0 => 'products.all', 1 => 'productivity.productivity_details.all'],
        'technical_sheets' => [0 => 'products.all', 1 => 'productivity.productivity_details.all'],
        'technical_sheet_details' => [0 => 'products.all', 1 => 'productivity.productivity_details.all'],
        'model_has_product' => [0 => 'products.all'],
        'model_has_production_order' => [0 => 'technical_sheets.production_orders.all'],
        'productivity' => [0 => 'productivity.all'],
        'productivity_details' => [0 => 'productivity.productivity_details.all'],
        'productivity_detail_models' => [0 => 'productivity.productivity_details.all'],
        'model_has_roles' => [
            0 => 'users.all',
            1 => 'authorization.roles.all',
            2 => 'navegation.modules.submodules.store',
            3 => 'navegation.modules.submodules.update',
            4 => 'users.authorization.assign',
            5 => 'users.authorization.remove',
            6 => 'authorization.permissions.store',
            7 => 'authorization.permissions.update',
            8 => 'organizational_structure.areas.positions.authorization.assign',
            9 => 'organizational_structure.areas.positions.authorization.remove',
        ],
        'model_has_permissions' => [
            0 => 'users.all',
            1 => 'authorization.permissions.all',
        ],
        'role_has_permissions' => [
            0 => 'authorization.roles.all',
            1 => 'navegation.modules.submodules.store',
            2 => 'navegation.modules.submodules.update',
            3 => 'users.authorization.assign',
            4 => 'users.authorization.remove',
            5 => 'authorization.permissions.store',
            6 => 'authorization.permissions.update',
            7 => 'organizational_structure.areas.positions.authorization.assign',
            8 => 'organizational_structure.areas.positions.authorization.remove',
        ],
        'model_has_subitems' => [
            0 => 'categorization.categories.all',
            1 => 'trademarks.store',
            2 => 'trademarks.update',
            3 => 'workflow.processes.settings',
            4 => 'workflow.processes.subprocesses.settings',
            5 => 'workflow.processes.subprocesses.operations.settings',
            6 => 'movements.all',
            7 => 'movements.production_order_details.all',
            8 => 'movements.find',
            9 => 'movements.save',
            10 => 'organizational_structure.areas.all',
            11 => 'employees.store',
            12 => 'employees.update',
            13 => 'products.all',
            14 => 'rules.all',
            15 => 'trademarks.all',
            16 => 'file_types.all',
            17 => 'file_types.file_subtypes.all',
            18 => 'person_types.all',
            19 => 'supply_types.all',
            20 => 'supply_types.supplies.all',
            21 => 'typologies.all',
            22 => 'workflow.processes.all',
            23 => 'users.workflow.assign',
            24 => 'workflow.processes.subprocesses.all',
        ],
        'audits' => [0 => 'audits.all'],
    ],

];
