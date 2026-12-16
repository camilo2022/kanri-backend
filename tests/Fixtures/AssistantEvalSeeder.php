<?php

namespace Tests\Fixtures;

use App\Models\BootType;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Employee;
use App\Models\GarmentType;
use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\MovementDetailQuantity;
use App\Models\MovementDetailRedistribution;
use App\Models\Permission;
use App\Models\Person;
use App\Models\Position;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\ProductionOrderDetailQuantities;
use App\Models\Productivity;
use App\Models\ProductivityDetail;
use App\Models\ProductivityDetailModel;
use App\Models\Rule;
use App\Models\Size;
use App\Models\Subcategory;
use App\Models\Subprocess;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Models\Trademark;
use App\Models\User;
use App\Models\WashTone;
use App\Services\MovementDetailService;
use App\Support\TestDatabase;
use Carbon\Carbon;
use Database\Seeders\AssistantChatPermissionSeeder;
use Database\Seeders\AssistantChatWritePermissionSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

/**
 * Datos para el examen del asistente Blessi, solo en la base de pruebas (kanri_testing). Se corre después de `php artisan test:prepare`:
 *
 *   php artisan db:seed --class='Tests\Fixtures\AssistantEvalSeeder' --force
 *
 * Todas las fechas son relativas al día en que corre (hoy, ayer, mañana, lunes de esta semana); la única fija es 2026-12-20.
 * Se puede repetir: primero borra lo suyo (referencias, lotes, empleados y usuario de evaluación) y lo vuelve a crear con las
 * fechas de hoy. Lo que deja es permanente (las pruebas del proyecto no lo revierten): para limpiarlo, `php artisan test:prepare`.
 *
 * Una misma historia por lote: la fecha por proceso (production_order_details tipo Process), la programación y el trabajo por puesto
 * (productivity), y los traslados con talla (movements) cuentan lo mismo.
 */
class AssistantEvalSeeder extends Seeder
{
    public const USERNAME = 'eval_blessi';

    public const FIXED_DATE = '2026-12-20';

    public int $user_id = 0;

    /** Minutos que tarda una persona en una unidad (30 segundos), igual en todos los puestos de la regla de evaluación. */
    private const STANDARD_MINUTES = 0.5;

    private const SIZE_NAMES = ['6', '8', '10', '12', '14', '16'];

    private const CURVE = [1, 2, 3, 3, 2, 1];

    /** Proceso => puestos (los de la guía de programación). */
    private const STATIONS = [
        'CORTE' => ['EXTENDIDO', 'CORTADO', 'ETIQUETADO', 'REVISIÓN CORTE'],
        'ALISTAMIENTO' => ['EMBONAR', 'PINZAS', 'CERRADORA', 'PARCHADORA', 'COLLARÍN', 'CIERRES'],
        'CONFECCION' => ['MODULO 1', 'MODULO 2', 'MODULO 3', 'MODULO 4', 'MODULO 5', 'MODULO 6', 'MODULO 7'],
        'ENSAMBLE' => ['UNIR PRETINA', 'EMPRETINADO', 'ABRIR Y CORTAR PUNTAS', 'HACER PUNTAS', 'HACER BOTAS', 'PASANTERA'],
        'PRETINTORERIA' => ['PRESILLA', 'MOLL', 'VOLTEAR PANTALÓN', 'OJAL', 'DESPELUZADO'],
        'LAVANDERIA' => ['MANUALIDADES SIN QUÍMICOS', 'ARRUGAS', 'MANUALIDADES CON QUÍMICOS', 'LAVADO 1', 'EFECTO TRAPO', 'LAVADO 2', 'SEDA', 'CENTRIFUGADO 1', 'SECADO 1', 'LAVADO 3', 'CENTRIFUGADO 2', 'SECADO 2', 'REVISIÓN', 'PLANCHA'],
        'TERMINACIÓN' => ['TACHES', 'GARRA', 'TRANSFERS', 'MESÓN', 'CAUCHO', 'METER TIRA', 'CORDÓN + OJAL', 'CONTADOR', 'CORTAR PASADOR', 'REVISIÓN DE CALIDAD'],
    ];

    /** Cadena de procesos del lote (quién sigue a quién). SATELITE reemplaza a CONFECCION en los lotes de satélite. */
    private const CHAIN = [
        'CORTE' => ['ALISTAMIENTO'],
        'ALISTAMIENTO' => ['CONFECCION', 'SATELITE'],
        'CONFECCION' => ['ENSAMBLE'],
        'SATELITE' => ['ENSAMBLE'],
        'ENSAMBLE' => ['PRETINTORERIA'],
        'PRETINTORERIA' => ['LAVANDERIA'],
        'LAVANDERIA' => ['TERMINACIÓN'],
        'TERMINACIÓN' => ['BODEGA'],
    ];

    /** Procesos que van en la ficha técnica (SATELITE no: queda «sin estado»). */
    private const SHEET_PROCESSES = ['CORTE', 'ALISTAMIENTO', 'CONFECCION', 'ENSAMBLE', 'PRETINTORERIA', 'LAVANDERIA', 'TERMINACIÓN'];

    private const EMPLOYEES = [
        'E1' => ['Marta Lucía', 'Quintero Rojas', '9100000001'],
        'E2' => ['Jorge Iván', 'Salazar Henao', '9100000002'],
        'E3' => ['Paola Andrea', 'Mejía Londoño', '9100000003'],
        'E4' => ['Camilo', 'Restrepo Gil', '9100000004'],
        'E5' => ['Diana Carolina', 'Vélez Arias', '9100000005'],
        'E6' => ['Luis Fernando', 'Osorio Builes', '9100000006'],
        'E7' => ['Sandra Milena', 'Cardona Pérez', '9100000007'],
        'E8' => ['Andrés Felipe', 'Ruiz Montoya', '9100000008'],
    ];

    private Carbon $today;

    private Carbon $yesterday;

    private Carbon $tomorrow;

    private Carbon $monday;

    /** @var array<string, Process> */
    private array $processes = [];

    /** @var array<string, Subprocess> */
    private array $stations = [];

    /** @var array<string, string> puesto => proceso */
    private array $station_process = [];

    /** @var array<string, Size> */
    private array $sizes = [];

    private Rule $rule;

    /** @var array<string, Employee> */
    private array $employees = [];

    /** @var array<string, Productivity> */
    private array $shifts = [];

    /** @var array<string, array{order: ProductionOrder, units: int, ingress: array<string, array<int, array{detail: MovementDetail, quantity: int}>>}> */
    private array $lots = [];

    public function run(): void
    {
        $default = config('database.default');
        $database = (string) config("database.connections.{$default}.database");

        if (! str_ends_with($database, '_testing')) {
            throw new RuntimeException("AssistantEvalSeeder solo corre en una base que termine en _testing; la conexión por defecto apunta a «{$database}».");
        }

        TestDatabase::assertSafe();

        $this->today = now()->startOfDay();
        $this->yesterday = $this->today->copy()->subDay();
        $this->tomorrow = $this->today->copy()->addDay();
        $this->monday = $this->today->copy()->startOfWeek(Carbon::MONDAY);

        $this->cleanup();
        $this->catalogs();
        $this->employees();
        $this->lots();
        $this->works();
        $this->evalUser();

        $this->command?->info('Datos de evaluación listos. Usuario '.self::USERNAME.' (id '.$this->user_id.'). Hoy = '.$this->today->toDateString().'.');
    }

    private function day(int $offset): Carbon
    {
        return $this->today->copy()->addDays($offset);
    }

    private function at(Carbon $day, string $time): Carbon
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $day->copy()->setTime($hour, $minute);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Definición de los lotes
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Cada lote: referencia, corte, marca, subcategoría, colección, curva por destino (múltiplo de la curva base 1-2-3-3-2-1),
     * estado de la orden, fecha por proceso, estado de la ficha por proceso y recorrido (llegadas aprobadas, parciales o pendientes).
     *
     * @return array<int, array<string, mixed>>
     */
    private function definitions(): array
    {
        $fixed = Carbon::parse(self::FIXED_DATE)->startOfDay();
        $t = $this->today;
        $y = $this->yesterday;
        $m = $this->tomorrow;
        $mon = $this->monday;

        return [
            [
                'code' => 'ZA262014', 'cut' => 'A', 'trademark' => 'ZARETH', 'subcategory' => 'JEAN MOLDEADOR CON BOLSILLO', 'collection' => 'C6',
                'curves' => ['NACIONAL' => 40, 'MEDELLIN' => 10], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $this->day(-14), 'ALISTAMIENTO' => $this->day(-12), 'CONFECCION' => $this->day(-9), 'ENSAMBLE' => $this->day(-7), 'PRETINTORERIA' => $y, 'LAVANDERIA' => $t, 'TERMINACIÓN' => $m],
                'sheet' => [],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-14), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-12), '06:30')],
                    ['process' => 'CONFECCION', 'at' => $this->at($this->day(-9), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($this->day(-7), '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($y, '06:30')],
                    ['process' => 'LAVANDERIA', 'at' => $this->at($t, '06:30')],
                ],
            ],
            [
                'code' => 'ZA262014', 'cut' => 'B', 'trademark' => 'ZARETH', 'subcategory' => 'JEAN MOLDEADOR CON BOLSILLO', 'collection' => 'C6',
                'curves' => ['NACIONAL' => 38], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $this->day(-10), 'ALISTAMIENTO' => $this->day(-8), 'CONFECCION' => $this->day(-6), 'ENSAMBLE' => $y, 'PRETINTORERIA' => $t, 'LAVANDERIA' => $m, 'TERMINACIÓN' => $this->day(3)],
                'sheet' => [],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-10), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-8), '06:30')],
                    ['process' => 'CONFECCION', 'at' => $this->at($this->day(-6), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($y, '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($t, '06:30'), 'fraction' => 0.6, 'pending_at' => $this->at($t, '07:00')],
                ],
            ],
            [
                'code' => 'ZA462046', 'cut' => 'A', 'trademark' => 'ZARETH', 'subcategory' => 'MOLDEADOR COTILLA', 'collection' => 'C6',
                'curves' => ['NACIONAL' => 40, 'STARA' => 5], 'status' => 'Aprobado', 'place' => 'SATELITE',
                'dates' => ['CORTE' => $this->day(-25), 'ALISTAMIENTO' => $this->day(-23), 'SATELITE' => $this->day(-20), 'ENSAMBLE' => $this->day(-15), 'PRETINTORERIA' => $mon, 'LAVANDERIA' => $mon, 'TERMINACIÓN' => $t],
                'sheet' => ['LAVANDERIA' => 'En revision', 'TERMINACIÓN' => 'En revision'],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-25), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-23), '06:30')],
                    ['process' => 'SATELITE', 'at' => $this->at($this->day(-20), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($this->day(-15), '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($mon, '05:30')],
                    ['process' => 'LAVANDERIA', 'at' => $this->at($mon, '12:30')],
                    ['process' => 'TERMINACIÓN', 'at' => $this->at($t, '13:30')],
                ],
            ],
            [
                'code' => 'SD262004', 'cut' => 'A', 'trademark' => 'STARA DENIM', 'subcategory' => 'JEAN SKINNY', 'collection' => 'C7',
                'curves' => ['NACIONAL' => 45], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $this->day(-18), 'ALISTAMIENTO' => $this->day(-16), 'CONFECCION' => $this->day(-13), 'ENSAMBLE' => $this->day(-11), 'PRETINTORERIA' => $this->day(-5), 'LAVANDERIA' => $mon, 'TERMINACIÓN' => $t],
                'sheet' => ['CONFECCION' => 'En revision'],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-18), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-16), '06:30')],
                    ['process' => 'CONFECCION', 'at' => $this->at($this->day(-13), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($this->day(-11), '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($this->day(-5), '06:30')],
                    ['process' => 'LAVANDERIA', 'at' => $this->at($mon, '06:30')],
                    ['process' => 'TERMINACIÓN', 'at' => $this->at($t, '10:00'), 'pending' => true],
                ],
            ],
            [
                'code' => 'SD262004', 'cut' => 'B', 'trademark' => 'STARA DENIM', 'subcategory' => 'JEAN SKINNY', 'collection' => 'C7',
                'curves' => ['NACIONAL' => 50], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $t, 'ALISTAMIENTO' => $m, 'CONFECCION' => $this->day(2), 'ENSAMBLE' => $this->day(4), 'PRETINTORERIA' => $this->day(6), 'LAVANDERIA' => $this->day(8), 'TERMINACIÓN' => $this->day(10)],
                'sheet' => ['CONFECCION' => 'En revision'],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($y, '16:00')],
                ],
            ],
            [
                'code' => 'BL172051', 'cut' => 'A', 'trademark' => 'BLESS', 'subcategory' => 'JEAN SKINNY CARGO', 'collection' => 'C6',
                'curves' => ['NACIONAL' => 40], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $y, 'ALISTAMIENTO' => $t, 'CONFECCION' => $this->day(1), 'ENSAMBLE' => $m, 'PRETINTORERIA' => $m, 'LAVANDERIA' => $this->day(4), 'TERMINACIÓN' => $this->day(6)],
                'sheet' => ['PRETINTORERIA' => 'En revision'],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($y, '05:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($t, '06:30')],
                ],
            ],
            [
                'code' => 'BO262210', 'cut' => 'A', 'trademark' => 'BLESS ORIGINAL', 'subcategory' => 'WIDE LEG', 'collection' => 'C7',
                'curves' => ['NACIONAL' => 30], 'status' => 'Pendiente', 'place' => 'BLESS',
                'dates' => ['CORTE' => $m, 'ALISTAMIENTO' => $this->day(2), 'CONFECCION' => $this->day(4), 'ENSAMBLE' => $t, 'PRETINTORERIA' => $this->day(8), 'LAVANDERIA' => $this->day(10)],
                'sheet' => ['TERMINACIÓN' => 'Pendiente'],
                'legs' => [],
            ],
            [
                'code' => 'ZA262101', 'cut' => 'A', 'trademark' => 'ZARETH', 'subcategory' => 'PALAZZO', 'collection' => 'C7',
                'curves' => ['NACIONAL' => 35], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $this->day(-30), 'ALISTAMIENTO' => $this->day(-28), 'CONFECCION' => $this->day(-25), 'ENSAMBLE' => $this->day(-22), 'PRETINTORERIA' => $this->day(-19), 'LAVANDERIA' => $this->day(-15), 'TERMINACIÓN' => $this->day(-9)],
                'sheet' => [],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-30), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-28), '06:30')],
                    ['process' => 'CONFECCION', 'at' => $this->at($this->day(-25), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($this->day(-22), '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($this->day(-19), '06:30')],
                    ['process' => 'LAVANDERIA', 'at' => $this->at($this->day(-15), '06:30')],
                    ['process' => 'TERMINACIÓN', 'at' => $this->at($this->day(-9), '06:30')],
                    ['process' => 'BODEGA', 'at' => $this->at($this->day(-6), '06:30')],
                ],
            ],
            [
                'code' => 'CC262305', 'cut' => 'A', 'trademark' => 'CALIFORNIA DAMA', 'subcategory' => 'JEAN MOLDEADOR SIN BOLSILLO', 'collection' => 'C6',
                'curves' => ['NACIONAL' => 30], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $this->day(-24), 'ALISTAMIENTO' => $this->day(-22), 'CONFECCION' => $this->day(-19), 'ENSAMBLE' => $this->day(-16), 'PRETINTORERIA' => $this->day(-12), 'LAVANDERIA' => $this->day(-5), 'TERMINACIÓN' => $mon],
                'sheet' => [],
                'legs' => [
                    ['process' => 'CORTE', 'at' => $this->at($this->day(-24), '06:30')],
                    ['process' => 'ALISTAMIENTO', 'at' => $this->at($this->day(-22), '06:30')],
                    ['process' => 'CONFECCION', 'at' => $this->at($this->day(-19), '06:30')],
                    ['process' => 'ENSAMBLE', 'at' => $this->at($this->day(-16), '06:30')],
                    ['process' => 'PRETINTORERIA', 'at' => $this->at($this->day(-12), '06:30')],
                    ['process' => 'LAVANDERIA', 'at' => $this->at($this->day(-5), '06:30')],
                    ['process' => 'TERMINACIÓN', 'at' => $this->at($mon, '05:30')],
                    ['process' => 'BODEGA', 'at' => $this->at($mon, '15:30')],
                ],
            ],
            [
                'code' => 'ZA262102', 'cut' => 'A', 'trademark' => 'ZARETH', 'subcategory' => 'WIDE LEG', 'collection' => 'C7',
                'curves' => ['NACIONAL' => 60], 'status' => 'Aprobado', 'place' => 'BLESS',
                'dates' => ['CORTE' => $fixed, 'ALISTAMIENTO' => $fixed->copy()->addDays(2), 'CONFECCION' => $fixed->copy()->addDays(4), 'ENSAMBLE' => $fixed->copy()->addDays(7), 'PRETINTORERIA' => $fixed->copy()->addDays(10), 'TERMINACIÓN' => Carbon::parse('2027-01-08')],
                'sheet' => ['LAVANDERIA' => 'Pendiente'],
                'legs' => [],
            ],
        ];
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Limpieza (idempotencia)
    // ---------------------------------------------------------------------------------------------------------------

    private function cleanup(): void
    {
        $codes = array_values(array_unique(array_column($this->definitions(), 'code')));
        $products = Product::withTrashed()->whereIn('code', $codes)->pluck('id');
        $sheets = TechnicalSheet::withTrashed()->whereIn('product_id', $products)->pluck('id');
        $orders = ProductionOrder::withTrashed()->whereIn('technical_sheet_id', $sheets)->pluck('id');
        $order_details = ProductionOrderDetail::whereIn('production_order_id', $orders)->pluck('id');
        $movements = Movement::whereIn('production_order_detail_id', $order_details)->pluck('id');
        $movement_details = MovementDetail::whereIn('movement_id', $movements)
            ->orWhere(fn ($query) => $query->where('model_type', Movement::class)->whereIn('model_id', $movements))
            ->pluck('id');
        $works = ProductivityDetail::whereIn('production_order_id', $orders)->pluck('id');

        ProductivityDetailModel::whereIn('productivity_detail_id', $works)->delete();
        ProductivityDetail::whereIn('id', $works)->delete();
        MovementDetailQuantity::withoutGlobalScopes()->whereIn('movement_detail_id', $movement_details)->delete();
        MovementDetailRedistribution::whereIn('movement_detail_id', $movement_details)->delete();
        MovementDetail::whereIn('id', $movement_details)->delete();
        Movement::whereIn('id', $movements)->delete();

        $shifts = Productivity::withTrashed()->where('settings->eval', true)->pluck('id');
        $busy = ProductivityDetail::whereIn('productivity_id', $shifts)->pluck('productivity_id')->unique();
        Productivity::withTrashed()->whereIn('id', $shifts->diff($busy))->forceDelete();

        ProductionOrderDetailQuantities::whereIn('production_order_detail_id', $order_details)->delete();
        ProductionOrderDetail::whereIn('id', $order_details)->delete();
        ProductionOrder::withTrashed()->whereIn('id', $orders)->forceDelete();
        TechnicalSheetDetail::whereIn('technical_sheet_id', $sheets)->delete();
        TechnicalSheet::withTrashed()->whereIn('id', $sheets)->forceDelete();
        Product::withTrashed()->whereIn('id', $products)->forceDelete();

        $user = User::withTrashed()->where('username', self::USERNAME)->first();
        $person_ids = Person::withTrashed()->whereIn('document', array_merge(array_column(self::EMPLOYEES, 2), ['9100000099']))->pluck('id');
        $employee_ids = Employee::withTrashed()->whereIn('person_id', $person_ids)->pluck('id');

        if ($user) {
            $user->syncPermissions([]);
            $user->forceDelete();
        }

        Employee::withTrashed()->whereIn('id', $employee_ids)->forceDelete();
        Person::withTrashed()->whereIn('id', $person_ids)->forceDelete();
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Catálogos que necesitan los lotes
    // ---------------------------------------------------------------------------------------------------------------

    private function catalogs(): void
    {
        $settings = ['subprocesses' => true, 'in_technical_sheet' => true];

        foreach (['CORTE', 'ALISTAMIENTO', 'SATELITE', 'CONFECCION', 'ENSAMBLE', 'PRETINTORERIA', 'LAVANDERIA', 'TERMINACIÓN', 'BODEGA'] as $name) {
            $process = Process::where('name', $name)->first();

            if (! $process) {
                $process = new Process;
                $process->name = $name;
                $process->description = $name;
                $process->settings = $settings;
                $process->save();
            }

            $this->processes[$name] = $process;
        }

        foreach (self::STATIONS as $process_name => $names) {
            $process = $this->processes[$process_name];
            $process_settings = (array) $process->settings;

            if (empty($process_settings['subprocesses'])) {
                $process->settings = array_merge($process_settings, ['subprocesses' => true]);
                $process->save();
            }

            foreach ($names as $name) {
                $station = Subprocess::where('name', $name)->first();

                if (! $station) {
                    $station = new Subprocess;
                    $station->name = $name;
                    $station->description = $name;
                    $station->settings = ['operations' => false, 'in_technical_sheet' => false, 'in_production_order' => false, 'color' => null, 'productivity_measurement' => 'units', 'time_multiplier' => null];
                    $station->save();
                }

                $station->process()->syncWithoutDetaching([$process->id]);
                $this->stations[$name] = $station;
                $this->station_process[$name] = $process_name;
            }
        }

        foreach (self::CHAIN as $from => $next) {
            $this->processes[$from]->after_processes()->syncWithoutDetaching(array_map(fn ($name) => $this->processes[$name]->id, $next));
        }

        foreach (self::SIZE_NAMES as $name) {
            $size = Size::where('name', $name)->first();

            if (! $size) {
                $size = new Size;
                $size->name = $name;
                $size->description = $name;
                $size->settings = ['code' => str_pad($name, 2, '0', STR_PAD_LEFT), 'finished_product' => true];
                $size->save();
            }

            $this->sizes[$name] = $size;
        }

        $this->rule = Rule::where('name', 'REGLA EVALUACION BLESSI')->first() ?? new Rule;
        $this->rule->name = 'REGLA EVALUACION BLESSI';
        $this->rule->description = 'REGLA DE LOS DATOS DE EVALUACION DE BLESSI';
        $this->rule->settings = ['capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']]];
        $this->rule->save();
        $this->rule->related(Process::class)->syncWithoutDetaching(array_map(fn (Process $process) => $process->id, $this->processes));

        foreach (['C6' => ['C62026', '2026-08-01', '2026-10-31'], 'C7' => ['C72026', '2026-11-01', '2027-01-31']] as $name => [$code, $start, $end]) {
            if (! Collection::where('name', $name)->exists()) {
                $collection = new Collection;
                $collection->name = $name;
                $collection->description = "COLECCION {$name} 2026";
                $collection->settings = ['code' => $code, 'start_date' => $start, 'end_date' => $end];
                $collection->save();
            }
        }

        if (! Subcategory::where('name', 'MOLDEADOR COTILLA')->exists()) {
            $subcategory = new Subcategory;
            $subcategory->name = 'MOLDEADOR COTILLA';
            $subcategory->description = 'MOLDEADOR COTILLA';
            $subcategory->settings = [];
            $subcategory->save();
            $subcategory->category()->syncWithoutDetaching([Category::where('name', 'MOLDEADOR')->firstOrFail()->id]);
        }
    }

    private function employees(): void
    {
        $position = Position::where('name', 'OPERARIO DE PRODUCCION')->first();

        if (! $position) {
            $position = new Position;
            $position->name = 'OPERARIO DE PRODUCCION';
            $position->description = 'OPERARIO DE PRODUCCION';
            $position->save();
        }

        foreach (self::EMPLOYEES as $key => [$names, $last_names, $document]) {
            $this->employees[$key] = $this->makeEmployee($names, $last_names, $document, 'eval.'.strtolower($key).'@evaluacion.test', $position->id);
        }
    }

    private function makeEmployee(string $names, string $last_names, string $document, string $email, int $position_id): Employee
    {
        $first = fn (string $model) => ('App\\Models\\'.$model)::orderBy('id')->firstOrFail()->id;

        $person = new Person;
        $person->document_type_id = $first('DocumentType');
        $person->document = $document;
        $person->names = $names;
        $person->last_names = $last_names;
        $person->gender_id = $first('Gender');
        $person->blood_type_id = $first('BloodType');
        $person->email = $email;
        $person->save();

        $employee = new Employee;
        $employee->person_id = $person->id;
        $employee->position_id = $position_id;
        $employee->risk_manager_id = $first('RiskManager');
        $employee->health_entity_id = $first('HealthEntity');
        $employee->pension_fund_id = $first('PensionFund');
        $employee->compensation_fund_id = $first('CompensationFund');
        $employee->start_date = '2024-02-01';
        $employee->save();

        return $employee;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Lotes: producto, ficha, orden, curva, fecha por proceso y traslados
    // ---------------------------------------------------------------------------------------------------------------

    private function lots(): void
    {
        $sequence = 0;
        $products = [];
        $sheets = [];
        $wash_tone = WashTone::orderBy('id')->firstOrFail();
        $boot_type = BootType::where('name', 'NORMAL')->firstOrFail();
        $garment_type = GarmentType::where('name', 'CLASICO')->firstOrFail();
        $linked_sizes = [];

        foreach ($this->definitions() as $definition) {
            $sequence++;
            $code = $definition['code'];

            if (! isset($products[$code])) {
                $trademark = Trademark::where('name', $definition['trademark'])->firstOrFail();

                if (! isset($linked_sizes[$trademark->id])) {
                    $trademark->sizes()->syncWithoutDetaching(array_map(fn (Size $size) => $size->id, $this->sizes));
                    $linked_sizes[$trademark->id] = true;
                }

                $product = new Product;
                $product->code = $code;
                $product->trademark_id = $trademark->id;
                $product->subcategory_id = Subcategory::where('name', $definition['subcategory'])->firstOrFail()->id;
                $product->save();
                $products[$code] = $product;

                $sheet = new TechnicalSheet;
                $sheet->product_id = $product->id;
                $sheet->code = $code;
                $sheet->consecutive = 'FTEVAL'.str_pad((string) (count($products)), 4, '0', STR_PAD_LEFT);
                $sheet->date = $this->day(-40)->toDateString();
                $sheet->collection_id = Collection::where('name', $definition['collection'])->firstOrFail()->id;
                $sheet->garment_type_id = $garment_type->id;
                $sheet->wash_tone_id = $wash_tone->id;
                $sheet->boot_type_id = $boot_type->id;
                $sheet->status = TechnicalSheet::APPROVED;
                $sheet->save();
                $sheets[$code] = $sheet;

                foreach (self::SHEET_PROCESSES as $process_name) {
                    $detail = new TechnicalSheetDetail;
                    $detail->technical_sheet_id = $sheet->id;
                    $detail->model_type = Process::class;
                    $detail->model_id = $this->processes[$process_name]->id;
                    $detail->status = $definition['sheet'][$process_name] ?? TechnicalSheetDetail::APPROVED;
                    $detail->save();
                }
            }

            $order = new ProductionOrder;
            $order->uuid = (string) Str::uuid();
            $order->technical_sheet_id = $sheets[$code]->id;
            $order->consecutive = 'POEVAL'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
            $order->production_place = $definition['place'];
            $order->efficiency = 85;
            $order->cut = $definition['cut'];
            $order->width = 1.6;
            $order->pocket_fabric = false;
            $order->observation = 'Datos de evaluación de Blessi';
            $order->settings = [['large' => '4.66', 'quantity' => '8']];
            $order->status = $definition['status'];
            $order->save();

            foreach ($definition['dates'] as $process_name => $date) {
                $detail = new ProductionOrderDetail;
                $detail->production_order_id = $order->id;
                $detail->model_type = Process::class;
                $detail->model_id = $this->processes[$process_name]->id;
                $detail->settings = ['date' => $date->toDateString()];
                $detail->save();
            }

            $curves = [];
            $units = 0;

            foreach ($definition['curves'] as $destination => $factor) {
                $curve = new ProductionOrderDetail;
                $curve->production_order_id = $order->id;
                $curve->model_type = Product::class;
                $curve->model_id = $products[$code]->id;
                $curve->destination = $destination;
                $curve->save();

                $quantities = [];

                foreach (self::SIZE_NAMES as $index => $size_name) {
                    $quantity = self::CURVE[$index] * $factor;
                    $row = new ProductionOrderDetailQuantities;
                    $row->production_order_detail_id = $curve->id;
                    $row->size_id = $this->sizes[$size_name]->id;
                    $row->quantity = $quantity;
                    $row->save();
                    $quantities[$size_name] = $quantity;
                    $units += $quantity;
                }

                $curves[$destination] = ['detail' => $curve, 'quantities' => $quantities];
            }

            $this->lots[$code.'-'.$definition['cut']] = ['order' => $order, 'units' => $units, 'ingress' => $this->trace($definition['legs'], $curves)];
        }
    }

    /**
     * Recorrido del lote por destino: en cada proceso un movimiento (ingreso) con su traslado de llegada. El primero no tiene origen.
     * `fraction` = parte aprobada de la llegada (el resto queda pendiente, creado en `pending_at`); `pending` = toda la llegada
     * está pendiente, sin aprobar.
     *
     * @param  array<int, array<string, mixed>>  $legs
     * @param  array<string, array{detail: ProductionOrderDetail, quantities: array<string, int>}>  $curves
     * @return array<string, array<int, array{detail: MovementDetail, quantity: int}>>
     */
    private function trace(array $legs, array $curves): array
    {
        $ingress = [];
        $service = app(MovementDetailService::class);

        foreach ($curves as $curve) {
            $previous = null;

            foreach ($legs as $leg) {
                $process = $this->processes[$leg['process']];
                $at = $leg['at'];

                $movement = new Movement;
                $movement->model_type = Process::class;
                $movement->model_id = $process->id;
                $movement->production_order_detail_id = $curve['detail']->id;
                $movement->status = 'Ingreso';
                $movement->created_at = $at;
                $movement->save();

                $pending_whole = ! empty($leg['pending']);
                $fraction = $pending_whole ? 0.0 : (float) ($leg['fraction'] ?? 1.0);
                $approved = array_map(fn (int $quantity) => (int) floor($quantity * $fraction), $curve['quantities']);
                $rest = array_map(fn (int $quantity, int $done) => $quantity - $done, $curve['quantities'], $approved);
                $rest = array_combine(array_keys($curve['quantities']), $rest);

                if (! $pending_whole) {
                    $detail = $this->transfer($movement, $previous, MovementDetail::APPROVED, $previous ? $at->copy()->subHours(2) : $at, $at, $approved);
                    $ingress[$leg['process']][] = ['detail' => $detail, 'quantity' => array_sum($approved)];

                    if ($previous) {
                        $service->refreshOriginStatus($detail);
                    }
                }

                if (($pending_whole || isset($leg['pending_at'])) && array_sum($rest) > 0 && $previous) {
                    $created = $leg['pending_at'] ?? $at;
                    $pending = $this->transfer($movement, $previous, MovementDetail::PENDING, $created, null, $rest);
                    $service->refreshOriginStatus($pending);
                }

                $previous = $movement;
            }
        }

        return $ingress;
    }

    /**
     * @param  array<string, int>  $quantities  talla => unidades
     */
    private function transfer(Movement $movement, ?Movement $origin, string $status, Carbon $created_at, ?Carbon $approved_at, array $quantities): MovementDetail
    {
        $detail = new MovementDetail;
        $detail->movement_id = $movement->id;
        $detail->model_type = $origin ? Movement::class : null;
        $detail->model_id = $origin?->id;
        $detail->status = $status;
        $detail->timestamps = false;
        $detail->created_at = $created_at;
        $detail->updated_at = $approved_at;
        $detail->save();

        foreach ($quantities as $size_name => $quantity) {
            if ($quantity <= 0) {
                continue;
            }

            $row = new MovementDetailQuantity;
            $row->movement_detail_id = $detail->id;
            $row->size_id = $this->sizes[$size_name]->id;
            $row->quantity = $quantity;
            $row->save();
        }

        return $detail;
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Programación y trabajo por puesto
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Puestos: hechos (`done`, con producido y fin), en curso (`running`, con producido parcial y sin fin) o programados
     * (`scheduled`, sin iniciar). `people` = empleados; `eff` = eficiencia con la que se hizo (1.0 = justo el estándar).
     *
     * @return array<int, array<string, mixed>>
     */
    private function workDefinitions(): array
    {
        $t = $this->today;
        $y = $this->yesterday;
        $m = $this->tomorrow;
        $mon = $this->monday;
        $fixed = Carbon::parse(self::FIXED_DATE)->startOfDay();

        return [
            // CORTE ayer: BL172051-A, tres puestos con eficiencias distintas
            ['lot' => 'BL172051-A', 'station' => 'EXTENDIDO', 'day' => $y, 'start' => '07:00', 'mode' => 'done', 'units' => 480, 'people' => ['E1', 'E2'], 'eff' => 0.90],
            ['lot' => 'BL172051-A', 'station' => 'CORTADO', 'day' => $y, 'start' => '09:30', 'mode' => 'done', 'units' => 480, 'people' => ['E3', 'E4', 'E5'], 'eff' => 0.85],
            ['lot' => 'BL172051-A', 'station' => 'REVISIÓN CORTE', 'day' => $y, 'start' => '13:30', 'mode' => 'done', 'units' => 480, 'people' => ['E1', 'E6'], 'eff' => 1.00],
            // CORTE hoy: SD262004-B
            ['lot' => 'SD262004-B', 'station' => 'EXTENDIDO', 'day' => $t, 'start' => '07:30', 'mode' => 'running', 'units' => 150, 'people' => ['E1', 'E2'], 'eff' => 0.90],
            ['lot' => 'SD262004-B', 'station' => 'CORTADO', 'day' => $t, 'start' => '10:30', 'mode' => 'scheduled', 'people' => ['E3', 'E4']],
            ['lot' => 'SD262004-B', 'station' => 'REVISIÓN CORTE', 'day' => $t, 'start' => '14:00', 'mode' => 'scheduled', 'people' => ['E6']],
            // CORTE mañana y el 2026-12-20
            ['lot' => 'BO262210-A', 'station' => 'EXTENDIDO', 'day' => $m, 'start' => '07:30', 'mode' => 'scheduled', 'people' => ['E1', 'E2']],
            ['lot' => 'BO262210-A', 'station' => 'CORTADO', 'day' => $m, 'start' => '10:00', 'mode' => 'scheduled', 'people' => ['E3', 'E4']],
            ['lot' => 'ZA262102-A', 'station' => 'EXTENDIDO', 'day' => $fixed, 'start' => '07:30', 'mode' => 'scheduled', 'people' => ['E1', 'E2']],
            ['lot' => 'ZA262102-A', 'station' => 'REVISIÓN CORTE', 'day' => $fixed, 'start' => '13:00', 'mode' => 'scheduled', 'people' => ['E6']],
            // ALISTAMIENTO
            ['lot' => 'BL172051-A', 'station' => 'EMBONAR', 'day' => $t, 'start' => '08:00', 'mode' => 'scheduled', 'people' => ['E7', 'E8']],
            ['lot' => 'SD262004-B', 'station' => 'PINZAS', 'day' => $m, 'start' => '08:00', 'mode' => 'scheduled', 'people' => ['E7']],
            // PRETINTORERIA: puesto OJAL ayer, el lunes, hoy y mañana (programado)
            ['lot' => 'ZA262014-A', 'station' => 'OJAL', 'day' => $y, 'start' => '08:00', 'mode' => 'done', 'units' => 600, 'people' => ['E4', 'E5'], 'eff' => 0.95],
            ['lot' => 'ZA462046-A', 'station' => 'OJAL', 'day' => $mon, 'start' => '07:30', 'mode' => 'done', 'units' => 540, 'people' => ['E4', 'E6', 'E7'], 'eff' => 0.90],
            ['lot' => 'ZA262014-B', 'station' => 'OJAL', 'day' => $t, 'start' => '07:30', 'mode' => 'done', 'units' => 270, 'people' => ['E5', 'E6'], 'eff' => 0.88],
            ['lot' => 'ZA262014-B', 'station' => 'PRESILLA', 'day' => $t, 'start' => '11:00', 'mode' => 'running', 'units' => 100, 'people' => ['E7'], 'eff' => 0.90],
            ['lot' => 'ZA262014-B', 'station' => 'OJAL', 'day' => $m, 'start' => '08:00', 'mode' => 'scheduled', 'people' => ['E4', 'E5']],
            // LAVANDERIA
            ['lot' => 'ZA262014-A', 'station' => 'LAVADO 1', 'day' => $t, 'start' => '10:00', 'mode' => 'scheduled', 'people' => ['E8']],
            ['lot' => 'ZA262014-A', 'station' => 'SECADO 1', 'day' => $t, 'start' => '14:00', 'mode' => 'scheduled', 'people' => ['E8']],
            ['lot' => 'ZA262014-A', 'station' => 'REVISIÓN', 'day' => $m, 'start' => '08:00', 'mode' => 'scheduled', 'people' => ['E3']],
            ['lot' => 'ZA462046-A', 'station' => 'PLANCHA', 'day' => $mon, 'start' => '13:30', 'mode' => 'done', 'units' => 540, 'people' => ['E8', 'E2'], 'eff' => 0.92],
            ['lot' => 'SD262004-A', 'station' => 'REVISIÓN', 'day' => $mon, 'start' => '07:00', 'mode' => 'done', 'units' => 540, 'people' => ['E8', 'E3'], 'eff' => 0.95],
            // TERMINACIÓN
            ['lot' => 'ZA462046-A', 'station' => 'REVISIÓN DE CALIDAD', 'day' => $t, 'start' => '15:00', 'mode' => 'scheduled', 'people' => ['E7', 'E8']],
            ['lot' => 'SD262004-A', 'station' => 'REVISIÓN DE CALIDAD', 'day' => $m, 'start' => '08:00', 'mode' => 'scheduled', 'people' => ['E7', 'E8']],
            ['lot' => 'CC262305-A', 'station' => 'REVISIÓN DE CALIDAD', 'day' => $mon, 'start' => '08:30', 'mode' => 'done', 'units' => 360, 'people' => ['E7', 'E8'], 'eff' => 0.90],
        ];
    }

    private function works(): void
    {
        foreach ($this->workDefinitions() as $work) {
            $this->work($work);
        }
    }

    private function shift(string $process_name, Carbon $day): Productivity
    {
        $key = $process_name.'|'.$day->toDateString();

        if (! isset($this->shifts[$key])) {
            $shift = new Productivity;
            $shift->model_type = Process::class;
            $shift->model_id = $this->processes[$process_name]->id;
            $shift->date = $day->toDateString();
            $shift->start_time = '06:00';
            $shift->end_time = '16:00';
            $shift->settings = ['goal_hour' => 300, 'break' => ['start' => '12:00', 'end' => '13:00'], 'eval' => true];
            $shift->save();
            $this->shifts[$key] = $shift;
        }

        return $this->shifts[$key];
    }

    /**
     * @param  array<string, mixed>  $work
     */
    private function work(array $work): void
    {
        $lot = $this->lots[$work['lot']] ?? throw new RuntimeException("Lote {$work['lot']} sin definir.");
        $process_name = $this->station_process[$work['station']];
        $people = max(1, count($work['people']));
        $start = $this->at($work['day'], $work['start']);
        $standard = ['measurement' => 'units', 'capacities' => [['people' => 1, 'time' => 30, 'time_unit' => 'seg']], 'factor' => ['mode' => 'none', 'value' => 1]];

        $ingress = $lot['ingress'][$process_name] ?? [];
        $received = array_sum(array_column($ingress, 'quantity'));
        $produced = $work['mode'] === 'scheduled' ? 0 : min((int) $work['units'], $received ?: (int) $work['units']);

        $planned_units = $work['mode'] === 'scheduled' ? $lot['units'] : ($received ?: $lot['units']);
        $planned_minutes = round($planned_units * self::STANDARD_MINUTES / $people, 2);
        $settings = [
            'scheduled' => [
                'start' => $start->format('Y-m-d H:i:s'),
                'units' => $planned_units,
                'minutes' => $planned_minutes,
                'end' => $start->copy()->addSeconds((int) ceil($planned_minutes * 60))->format('Y-m-d H:i:s'),
            ],
            'standard' => $standard,
        ];

        $end = null;

        if ($work['mode'] !== 'scheduled') {
            $settings['scanned_at'] = $start->copy()->addMinute()->format('Y-m-d H:i:s');

            if ($work['mode'] === 'done') {
                $minutes = $produced * self::STANDARD_MINUTES / ($people * $work['eff']);
                $end = $start->copy()->addSeconds((int) round($minutes * 60));
            }
        }

        $detail = new ProductivityDetail;
        $detail->productivity_id = $this->shift($process_name, $work['day'])->id;
        $detail->model_type = Subprocess::class;
        $detail->model_id = $this->stations[$work['station']]->id;
        $detail->production_order_id = $lot['order']->id;
        $detail->rule_id = $this->rule->id;
        $detail->start = $start;
        $detail->end = $end;
        $detail->settings = $settings;
        $detail->save();

        foreach ($work['people'] as $key) {
            $link = new ProductivityDetailModel;
            $link->productivity_detail_id = $detail->id;
            $link->model_type = Employee::class;
            $link->model_id = $this->employees[$key]->id;
            $link->settings = new stdClass;
            $link->save();
        }

        if ($produced > 0) {
            $this->produce($detail, $ingress, $produced);
        }
    }

    /**
     * Lo producido: una fila sin talla por cada ingreso recibido sobre el que produjo, repartida en proporción a lo recibido.
     *
     * @param  array<int, array{detail: MovementDetail, quantity: int}>  $ingress
     */
    private function produce(ProductivityDetail $detail, array $ingress, int $units): void
    {
        $received = max(1, array_sum(array_column($ingress, 'quantity')));
        $left = $units;

        foreach ($ingress as $index => $entry) {
            $share = $index === array_key_last($ingress) ? $left : (int) floor($units * $entry['quantity'] / $received);
            $left -= $share;

            if ($share <= 0) {
                continue;
            }

            $row = new MovementDetailQuantity;
            $row->movement_detail_id = $entry['detail']->id;
            $row->size_id = null;
            $row->quantity = $share;
            $row->save();

            $link = new ProductivityDetailModel;
            $link->productivity_detail_id = $detail->id;
            $link->model_type = MovementDetailQuantity::class;
            $link->model_id = $row->id;
            $link->settings = new stdClass;
            $link->save();
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Usuario de evaluación
    // ---------------------------------------------------------------------------------------------------------------

    private function evalUser(): void
    {
        $this->call([AssistantChatPermissionSeeder::class, AssistantChatWritePermissionSeeder::class]);

        $position = Position::where('name', 'OPERARIO DE PRODUCCION')->firstOrFail();
        $employee = $this->makeEmployee('Usuario', 'Evaluación Blessi', '9100000099', 'eval_blessi@evaluacion.test', $position->id);

        $user = new User;
        $user->employee_id = $employee->id;
        $user->username = self::USERNAME;
        $user->password = Str::random(48);
        $user->save();

        // El sistema solo acepta permisos directos (no por rol)
        $user->givePermissionTo(Permission::all());

        $this->user_id = $user->id;
    }
}
