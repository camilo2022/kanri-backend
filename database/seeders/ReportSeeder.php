<?php

namespace Database\Seeders;

use App\Models\Report;
use Illuminate\Database\Seeder;

/**
 * Reportes con su configuración (settings) y el permiso que los deja generar. Cada reporte está en un archivo de
 * database/seeders/reports con su nombre, descripción, permiso y settings, tal como están en la base. Se puede correr más
 * de una vez: un reporte que ya existe (por su nombre) se actualiza. Necesita el ítem Reportes (ItemsAndSubitemsSeeder) y
 * los permisos reports.view.* (RolesAndPermissionsSeeder).
 */
class ReportSeeder extends Seeder
{
    private const REPORTS = [
        'technical_sheets',
        'production_orders',
        'process_table_dynamic',
        'process_table_static',
        'traceability',
        'productivity',
        'inventory',
        'sales',
        'dispatches',
        'budgets',
        'visits',
    ];

    public function run(): void
    {
        foreach (self::REPORTS as $file) {
            // Como objeto, para que un {} vacío de los settings no se guarde como lista
            $data = json_decode(file_get_contents(__DIR__.'/reports/'.$file.'.json'), false, 512, JSON_THROW_ON_ERROR);

            $report = Report::withTrashed()->firstOrNew(['name' => $data->name]);
            $report->description = $data->description;
            $report->settings = $data->settings;
            $report->save();

            $report->syncPermissions([$data->permission]);
        }
    }
}
