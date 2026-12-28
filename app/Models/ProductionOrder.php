<?php

namespace App\Models;

use App\Services\ProductivityDetailService;
use App\Support\Like;
use App\Traits\HasAuditAuthors;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class ProductionOrder extends Model implements Auditable
{
    use Auditing, HasAuditAuthors, SoftDeletes;
    use SortableByRelation;

    protected $table = 'production_orders';

    public const PENDING = 'Pendiente';

    public const APPROVED = 'Aprobado';

    public const CANCELLED = 'Cancelado';

    public const NACIONAL = 'NACIONAL';

    public const MEDELLIN = 'MEDELLIN';

    public const STARA = 'STARA';

    public const BLESS = 'BLESS';

    public const SATELITE = 'SATELITE';

    public const PRIORITY_VERY_LOW = 1;

    public const PRIORITY_LOW = 2;

    public const PRIORITY_MEDIUM = 3;

    public const PRIORITY_HIGH = 4;

    public const PRIORITY_VERY_HIGH = 5;

    protected $fillable = [
        'technical_sheet_id',
        'consecutive',
        'production_place',
        'supplier_id',
        'efficiency',
        'cut',
        'width',
        'pocket_fabric',
        'observation',
        'settings',
        'status',
    ];

    protected $auditInclude = [
        'technical_sheet_id',
        'consecutive',
        'production_place',
        'supplier_id',
        'efficiency',
        'cut',
        'width',
        'pocket_fabric',
        'observation',
        'settings',
        'status',
    ];

    protected $casts = [
        'pocket_fabric' => 'boolean',
        'settings' => 'object',
        'date' => 'datetime',
    ];

    /**
     * PDF de la orden: PO- + la referencia con su lote. Su dirección firmada no vence (la usan las listas y el QR).
     */
    public function pdfName(): string
    {
        return 'PO-'.($this->technical_sheet->product->code ?? '-').'-'.($this->cut ?? '-');
    }

    public function pdfUrl(): string
    {
        return URL::signedRoute('production_orders.technical_sheets.pdf', ['uuid' => $this->uuid, 'name' => $this->pdfName().'.pdf']);
    }

    /**
     * Ficha técnica del lote en PDF: TS- + la referencia con su lote (TS-BL563082-A).
     */
    public function technicalSheetPdfName(): string
    {
        return 'TS-'.($this->technical_sheet->product->code ?? '-').'-'.($this->cut ?? '-');
    }

    public function technicalSheetPdfUrl(): string
    {
        return URL::signedRoute('technical_sheets.pdf', ['uuid' => $this->uuid, 'name' => $this->technicalSheetPdfName().'.pdf']);
    }

    public function technical_sheet(): BelongsTo
    {
        return $this->belongsTo(TechnicalSheet::class);
    }

    public function derivatives(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class, 'model_id')
            ->where('model_type', ProductionOrder::class);
    }

    public function color(): MorphToMany
    {
        return $this->morphToMany(Color::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    /**
     * Tela de la orden: el detalle cuyo insumo es de un tipo marcado como tela (`settings.paragraph = fabric`). Los rollos
     * también son detalles de insumo, así que sin ese filtro MySQL podía devolver un rollo.
     */
    public function fabric(): HasOne
    {
        return $this->hasOne(ProductionOrderDetail::class)
            ->where('model_type', Supply::class)
            ->whereIn('model_id', Supply::withTrashed()
                ->whereHas('supply_type', fn (Builder $query) => $query->where('settings->paragraph', 'fabric'))
                ->select('subitems.id'));
    }

    public function production_order_details(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class);
    }

    /**
     * `settings` guarda dos cosas: las líneas del trazo (largo y cantidad; las pone la orden en Productos) y lo demás con
     * nombre (`priority_checks`, de Gestión de producción). Sin lo demás es una lista; con ello, las líneas quedan con llave
     * numérica junto a las llaves con nombre. Este método une lo que llega con lo guardado para que guardar una cosa no borre
     * la otra: si llegan líneas reemplazan a las guardadas; si no, se conservan; las llaves con nombre que llegan pisan a
     * las guardadas y las demás se conservan.
     */
    public function mergedSettings(mixed $sent): array|object
    {
        $stored = json_decode(json_encode($this->settings), true) ?: [];
        $sent = is_array($sent) ? $sent : [];

        $is_line = fn ($item) => is_array($item) && array_key_exists('large', $item);
        $named = fn (array $settings) => array_filter($settings, fn ($key) => ! is_int($key) && ! ctype_digit((string) $key), ARRAY_FILTER_USE_KEY);

        $lines = array_values(array_filter($sent, $is_line)) ?: array_values(array_filter($stored, $is_line));
        $settings = $lines + array_merge($named($stored), $named($sent));

        return $settings ?: (object) [];
    }

    /**
     * Líneas del trazo, sin importar si `settings` es la lista sola o también trae llaves con nombre.
     */
    public function traceLines(): array
    {
        return array_values(array_filter(
            json_decode(json_encode($this->settings), true) ?: [],
            fn ($item) => is_array($item) && array_key_exists('large', $item)
        ));
    }

    public function rolls(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class)
            ->where('model_type', Supply::class)
            ->whereNull('destination')
            ->whereNotNull('settings->quantity')
            ->whereDoesntHave('production_order_detail_quantities');
    }

    /**
     * Cierres del lote en el puesto que registra la curva (settings.lot_complete: true quedó completo, false le faltan
     * unidades). Con alguno en false y ninguno en true el lote sigue incompleto (lotIncomplete).
     */
    public function lot_marks(): HasMany
    {
        return $this->hasMany(ProductivityDetail::class)
            ->whereNotNull('end')
            ->whereNotNull('settings->lot_complete');
    }

    /**
     * ¿El lote se cerró dejando unidades por hacer y todavía no se ha completado? Mientras tanto la tela que tiene asignada
     * sigue reservada para él.
     */
    public function lotIncomplete(): bool
    {
        return $this->lot_marks->contains(fn (ProductivityDetail $mark) => $mark->settings->lot_complete === false)
            && ! $this->lot_marks->contains(fn (ProductivityDetail $mark) => $mark->settings->lot_complete === true);
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class)
            ->where('model_type', Piece::class);
    }

    public function reassignments(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class)
            ->where('model_type', ProductionOrder::class);
    }

    public function production_order_details_processes(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class)
            ->where('model_type', Process::class);
    }

    public function production_order_details_product(): HasMany
    {
        return $this->hasMany(ProductionOrderDetail::class)
            ->where('model_type', Product::class);
    }

    public function strokes()
    {
        return $this->morphOne(File::class, 'model')
            ->where('file_type_id', 3)
            ->where('file_subtype_id', 15);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * Lotes que la programación en cadena (CORTE) puede poner en el turno: los que tienen unidades en el proceso y les falta
     * pasar por algún puesto de la cadena que su ficha lleva, no solo por el primero (EXTENDIDO, CORTADO y ETIQUETADO hechos y
     * le falta REVISIÓN CORTE). El plan se salta los puestos ya hechos.
     *
     * Lo que ya pasó por el proceso no se ofrece (scopeNotWorkedIn). Los demás se revisan juntos
     * (ProductivityDetailService::chainPendingIds), no lote por lote.
     */
    public function scopeChainPending(Builder $query, int $process_id): Builder
    {
        $process = Process::find($process_id);
        $service = app(ProductivityDetailService::class);

        $candidates = static::query()
            ->programmableIn($process_id)
            ->notWorkedIn($process)
            ->withRollsFor($process)
            ->get();

        return $query->whereIn('production_orders.id', $service->chainPendingIds($process, $service->workstationsOf($process), $candidates));
    }

    /**
     * Sin los lotes que ya pasaron por el proceso aunque no tengan registros en sus puestos (lo migrado se trabajó en el
     * proceso, sin EXTENDIDO, CORTADO ni los demás):
     * - El que tiene un registro terminado en el proceso mismo.
     * - El que no ha iniciado ningún puesto del proceso y la trazabilidad ya lo tiene más adelante: en el primer proceso,
     *   con un ingreso aprobado en cualquier proceso (las unidades nacen ahí: si ya va por Bodega, por Corte ya pasó); en
     *   los demás, el que recibió unidades y ya las envió todas (mientras le quede saldo en el proceso, sigue saliendo).
     * El estado del lote no cuenta: se programa lo que la ficha admite en el proceso (programmableIn). Con
     * $production_order_id se pregunta por un solo lote (ProductivityDetailService::workedError) y el saldo se consulta solo
     * para él.
     */
    public function scopeNotWorkedIn(Builder $query, Process $process, ?int $production_order_id = null): Builder
    {
        $service = app(ProductivityDetailService::class);
        $workstations = $service->workstationsOf($process);

        if ($workstations->contains(fn (Model $workstation) => $workstation instanceof Process)) {
            return $query;
        }

        $started = fn () => ProductivityDetail::select('production_order_id')
            ->whereNotNull('production_order_id')
            ->whereNotNull('settings->scanned_at')
            ->where(fn ($registered) => $workstations->each(fn (Model $workstation) => $registered->orWhere(fn ($own) => $own
                ->where('model_type', $workstation::class)
                ->where('model_id', $workstation->id))));

        $query->whereNotIn('production_orders.id', ProductivityDetail::select('production_order_id')
            ->whereNotNull('production_order_id')
            ->where('model_type', Process::class)
            ->where('model_id', $process->id)
            ->whereNotNull('end'));

        if ($process->isFirst()) {
            return $query->where(fn ($lot) => $lot
                ->whereIn('production_orders.id', $started())
                ->orWhereDoesntHave('production_order_details.movements', fn ($movement) => $movement
                    ->whereHas('movement_details_input', fn ($input) => $input->where('status', MovementDetail::APPROVED))));
        }

        // «Iniciado o con saldo» es lo mismo que «no está entre los que quedaron sin saldo y nunca se iniciaron»: una sola lista
        $emptied = $service->emptiedIds($process, $production_order_id);

        return $emptied->isEmpty()
            ? $query
            : $query->whereIntegerNotInRaw('production_orders.id', $emptied->diff($started()->whereIntegerInRaw('production_order_id', $emptied)->pluck('production_order_id'))->values());
    }

    public function scopeProgrammableIn(Builder $query, int $process_id, ?Model $workstation = null, bool $pending_previous = false): Builder
    {
        $process = Process::find($process_id);
        $first = $process?->isFirst();

        if ($workstation) {
            // Lo que ya pasó por el proceso no se ofrece; los demás se revisan juntos, no lote por lote
            $candidates = static::query()
                ->programmableIn($process_id)
                ->notWorkedIn($process)
                ->withRollsFor($process)
                ->get();

            return $query->whereIn('production_orders.id', app(ProductivityDetailService::class)->programmableIds($process, $workstation, $candidates, $pending_previous));
        }

        // Un lote cancelado no se trabaja. El lugar de producción decide la rama: un lote de satélite no pasa por la rama de
        // la empresa y viceversa
        return $query->where('production_orders.status', '!=', self::CANCELLED)
            ->whereNotIn('production_place', $process ? app(ProductivityDetailService::class)->excludedPlaces($process) : [])
            // El primer proceso no recibe ingresos; en los demás, solo los lotes con algún ingreso aprobado en el proceso (la
            // lista sale de las sumas del proceso: es el descarte barato y va antes de mirar la ficha)
            ->unless($first || ! $process, fn ($lots) => $lots
                ->whereIntegerInRaw('production_orders.id', app(ProductivityDetailService::class)->lotBalances($process)[0]->keys()))
            ->whereHas('technical_sheet.technical_sheet_details', fn ($detail) => $detail
                ->where('model_type', Process::class)
                ->where('model_id', $process_id)
                ->whereIn('status', [TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED]));
    }

    /**
     * En el primer proceso, solo los lotes con algún rollo asignado: la tela se define antes de cortar
     * (ProductivityDetailService::rollsError lo valida al programar y al iniciar). En los demás procesos no filtra.
     */
    public function scopeWithRollsFor(Builder $query, Process $process): Builder
    {
        return $process->isFirst() ? $query->whereHas('rolls') : $query;
    }

    /**
     * Por qué no se puede poner fecha a este proceso del lote en Gestión de Producción, o null.
     */
    public static function planningError(int $technical_sheet_id, Process $process): ?string
    {
        $ready = TechnicalSheetDetail::where('technical_sheet_id', $technical_sheet_id)
            ->where('model_type', Process::class)
            ->where('model_id', $process->id)
            ->whereIn('status', [TechnicalSheetDetail::REVIEW, TechnicalSheetDetail::APPROVED])
            ->exists();

        return $ready ? null : "{$process->name} aún no está en revisión ni aprobado en la ficha técnica.";
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $terms = [Like::escape(preg_replace('/\s+/', ' ', $search))];

        return $query->where(function (Builder $q) use ($terms) {
            foreach ($terms as $term) {
                $q->orWhere(function (Builder $sq) use ($term) {
                    $sq->orWhere('consecutive', 'LIKE', '%'.$term.'%')
                        ->orWhere('cut', 'LIKE', '%'.$term.'%');
                });
            }
        });
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::CANCELLED,
            self::APPROVED,
        ];
    }

    public static function destinations()
    {
        return [
            self::NACIONAL,
            self::MEDELLIN,
            self::STARA,
        ];
    }

    public static function priorities()
    {
        return [
            self::PRIORITY_VERY_LOW,
            self::PRIORITY_LOW,
            self::PRIORITY_MEDIUM,
            self::PRIORITY_HIGH,
            self::PRIORITY_VERY_HIGH,
        ];
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'consecutive' => 'consecutive',
            'cut' => 'cut',
            'status' => 'status',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
