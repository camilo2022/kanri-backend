<?php

namespace App\Models;

use App\Traits\SortableByRelation;
use App\Services\ProductionPlanService;
use App\Support\Like;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Models\Audit;
use OwenIt\Auditing\Contracts\Auditable;

class Productivity extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    public const PENDING = 'Por iniciar';

    public const IN_PROGRESS = 'En curso';

    public const FINISHED = 'Terminado';

    protected $table = 'productivity';

    protected $fillable = [
        'model_id',
        'model_type',
        'date',
        'start_time',
        'end_time',
        'settings',
    ];

    protected $auditInclude = [
        'model_id',
        'model_type',
        'date',
        'start_time',
        'end_time',
        'settings',
    ];

    protected $casts = [
        'date' => 'date',
        'settings' => 'object',
    ];

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    public function productivity_details(): HasMany
    {
        return $this->hasMany(ProductivityDetail::class);
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date->format('Y-m-d').' '.$this->start_time);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->date->format('Y-m-d').' '.$this->end_time);
    }

    /**
     * Descanso del turno (settings.break): [inicio, fin] dentro del horario, o null. No se cuenta como tiempo del turno
     * ni como tiempo trabajado de los registros que lo cruzan.
     */
    public function breakRange(): ?array
    {
        $break = $this->settings->break ?? null;

        if (empty($break->start) || empty($break->end)) {
            return null;
        }

        $date = $this->date->format('Y-m-d');
        // Una hora guardada como «8:00:» (con los dos puntos de más) también se entiende
        $from = Carbon::parse($date.' '.rtrim(trim((string) $break->start), ':'))->max($this->startsAt());
        $to = Carbon::parse($date.' '.rtrim(trim((string) $break->end), ':'))->min($this->endsAt());

        return $to->gt($from) ? [$from, $to] : null;
    }

    protected function durationHours(): Attribute
    {
        return Attribute::get(function () {
            $minutes = $this->startsAt()->diffInMinutes($this->endsAt());
            $break = $this->breakRange();

            return round(($minutes - ($break ? $break[0]->diffInMinutes($break[1]) : 0)) / 60, 2);
        });
    }

    protected function goalDay(): Attribute
    {
        return Attribute::get(fn () => isset($this->settings->goal_hour)
            ? round($this->settings->goal_hour * $this->duration_hours)
            : null);
    }

    public function status(): Attribute
    {
        return Attribute::get(function () {
            return match (true) {
                now()->lt($this->startsAt()) => self::PENDING,
                now()->lt($this->endsAt()) => self::IN_PROGRESS,
                default => self::FINISHED,
            };
        });
    }

    /**
     * Lotes programados para el turno: los que Gestión de Producción tenía planeados para este proceso en el día del turno
     * al terminar el turno (o ahora, si no ha terminado), aunque después les cambiaran la fecha, más los programados en el
     * turno mismo (registros con `settings.scheduled`), se hayan trabajado ya o no. Cada uno trae `plan_progress`: completo,
     * parcial o sin trabajar hasta ese día, con los puestos hechos y los que faltan.
     */
    public function plannedOrders(): \Illuminate\Support\Collection
    {
        if (! $this->model instanceof Process) {
            return collect();
        }

        $plan = app(ProductionPlanService::class);
        $date = $this->date->format('Y-m-d');
        $planned = $plan->plannedOrders($this->model, $date, $this->endsAt()->min(now()));
        $scheduled = $this->productivity_details
            ->filter(fn (ProductivityDetail $detail) => isset($detail->settings->scheduled) && ! $planned->contains('id', $detail->production_order_id))
            ->unique('production_order_id')
            ->values();
        $scheduled->loadMissing(['production_order' => ['technical_sheet' => ['product']]]);

        return $planned
            ->concat($scheduled->pluck('production_order')->filter())
            ->values()
            ->each(fn (ProductionOrder $production_order) => $production_order->setAttribute('plan_progress', $plan->progress($production_order, $this->model, $date)));
    }

    /**
     * Registros de trabajo de los turnos para su historial: [detalle => turno]. Incluye los eliminados, que solo quedan
     * en la auditoría (su `deleted` guarda el productivity_id).
     */
    public static function auditDetailIds(array $productivity_ids): \Illuminate\Support\Collection
    {
        $existing = ProductivityDetail::whereIn('productivity_id', $productivity_ids)->pluck('productivity_id', 'id');
        $deleted = Audit::where('auditable_type', ProductivityDetail::class)->where('event', 'deleted')
            ->whereIn('old_values->productivity_id', $productivity_ids)->get(['auditable_id', 'old_values'])
            ->mapWithKeys(fn ($audit) => [$audit->auditable_id => $audit->old_values['productivity_id']]);

        return $existing->union($deleted);
    }

    public function auditTrail(): array
    {
        return [self::class => [$this->id], ProductivityDetail::class => self::auditDetailIds([$this->id])->keys()->all()];
    }

    /**
     * Búsqueda de la lista de turnos: la fecha (Y-m-d), la hora de inicio o de fin (en 24 h o como se muestra, «10:30 PM»)
     * y el estado (Por iniciar, En curso, Terminado), que no es una columna: sale de comparar el turno con la hora actual.
     */
    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $term = preg_replace('/\s+/', ' ', $search);
        $like = '%'.Like::escape($term).'%';
        $today = now()->format('Y-m-d');
        $time = now()->format('H:i:s');

        return $query->where(function (Builder $q) use ($term, $like, $today, $time) {
            $q->where('date', 'LIKE', $like)
                ->orWhere('start_time', 'LIKE', $like)
                ->orWhere('end_time', 'LIKE', $like)
                ->orWhereRaw("DATE_FORMAT(start_time, '%l:%i %p') LIKE ?", [$like])
                ->orWhereRaw("DATE_FORMAT(end_time, '%l:%i %p') LIKE ?", [$like]);

            if (mb_stripos(self::PENDING, $term) !== false) {
                $q->orWhere(fn (Builder $pending) => $pending->whereDate('date', '>', $today)
                    ->orWhere(fn (Builder $day) => $day->whereDate('date', $today)->where('start_time', '>', $time)));
            }

            if (mb_stripos(self::IN_PROGRESS, $term) !== false) {
                $q->orWhere(fn (Builder $running) => $running->whereDate('date', $today)->where('start_time', '<=', $time)->where('end_time', '>', $time));
            }

            if (mb_stripos(self::FINISHED, $term) !== false) {
                $q->orWhere(fn (Builder $finished) => $finished->whereDate('date', '<', $today)
                    ->orWhere(fn (Builder $day) => $day->whereDate('date', $today)->where('end_time', '<=', $time)));
            }
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'date' => 'date',
            'start_time' => 'start_time',
            'end_time' => 'end_time',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }
}
