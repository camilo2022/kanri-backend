<?php

namespace Tests\Feature;

use App\Models\Report;
use Database\Seeders\ReportSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * El seeder de reportes deja cada reporte con los settings de su archivo y su permiso, y se puede correr más de una vez.
 */
class ReportSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_seeder_creates_every_report_with_its_settings_and_permission_and_can_run_again(): void
    {
        $files = glob(database_path('seeders/reports/*.json'));
        $this->assertCount(10, $files);

        $this->seed(ReportSeeder::class);
        $total = Report::count();
        $this->seed(ReportSeeder::class);
        $this->assertSame($total, Report::count());

        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file));
            $report = Report::where('name', $data->name)->first();

            $this->assertNotNull($report, $data->name);
            $this->assertSame($data->description, $report->description);
            $this->assertEquals($data->settings, $report->settings);
            $this->assertSame([$data->permission], $report->permissions->pluck('name')->all());

            // Un reporte calculado apunta a un servicio que existe y cumple el contrato; los demás llevan null
            $this->assertTrue(property_exists($report->settings, 'service'), $data->name);

            if ($report->settings->service) {
                $this->assertTrue(method_exists($report->settings->service, 'rows'));
                $this->assertTrue(defined($report->settings->service.'::COLUMNS'));
            }
        }
    }
}
