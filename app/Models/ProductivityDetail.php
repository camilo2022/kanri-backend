<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class ProductivityDetail extends Model implements Auditable
{
    use Auditing;

    /** Cola de los avisos en tiempo real de los puestos de trabajo (App\Events\WorkstationUpdated); la atiende su propio worker. */
    public const QUEUE = 'workstations';

    protected $table = 'productivity_details';

    protected $fillable = [
        'productivity_id',
        'model_type',
        'model_id',
        'production_order_id',
        'rule_id',
        'start',
        'end',
        'settings',
    ];

    protected $auditInclude = [
        'productivity_id',
        'model_type',
        'model_id',
        'production_order_id',
        'rule_id',
        'start',
        'end',
        'settings',
    ];

    protected $casts = [
        'start' => 'datetime',
        'end' => 'datetime',
        'settings' => 'object',
    ];

    /**
     * Lo producido antes y después del clic que se está auditando, `['old' => mapa, 'new' => mapa]` con
     * `{movement_detail_id: unidades}`. Solo lo lee `transformAudit` para el registro de auditoría: no es un atributo del modelo ni
     * se guarda nunca en la columna `settings`.
     *
     * @var array{old: array<int, int>, new: array<int, int>}|null
     */
    public ?array $audit_produced = null;

    protected static function booted(): void
    {
        // Lo producido no tiene llave foránea hacia el trabajo (solo el vínculo en productivity_detail_models, que se borra en cascada)
        static::deleting(function (ProductivityDetail $detail) {
            MovementDetailQuantity::produced()
                ->whereIn('id', $detail->models()->where('model_type', MovementDetailQuantity::class)->select('model_id'))
                ->delete();
        });
    }

    /**
     * La hora de cada unidad ya está en el registro: copiarla en cada +1 hace crecer la auditoría sin aportar nada. En cambio, lo
     * producido (que vive en filas sin talla, no en `settings`) se agrega solo a los valores de la auditoría como `settings.produced`,
     * con la forma que tenía el JSON, para que la línea de tiempo siga mostrando las unidades antes y después de cada clic.
     */
    public function transformAudit(array $data): array
    {
        foreach (['old_values' => 'old', 'new_values' => 'new'] as $side => $when) {
            if (isset($data[$side]['settings'])) {
                $settings = json_decode(is_string($data[$side]['settings']) ? $data[$side]['settings'] : json_encode($data[$side]['settings']), true);
                unset($settings['units_at']);
                $data[$side]['settings'] = $settings;
            }

            if ($this->audit_produced !== null && ($this->audit_produced[$when] ?? [])) {
                $data[$side]['settings'] = [...($data[$side]['settings'] ?? []), 'produced' => $this->audit_produced[$when]];
            }
        }

        return $data;
    }

    public function productivity(): BelongsTo
    {
        return $this->belongsTo(Productivity::class)->withTrashed();
    }

    public function model(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function production_order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(Rule::class)->withTrashed();
    }

    /** Todos los vínculos (empleados, paradas y producido): para leer o borrar, filtrar siempre por model_type. */
    public function models(): HasMany
    {
        return $this->hasMany(ProductivityDetailModel::class);
    }

    public function employees(): MorphToMany
    {
        return $this->morphedByMany(Employee::class, 'model', 'productivity_detail_models', 'productivity_detail_id', 'model_id')
            ->withTrashed()
            ->withPivot('settings')
            ->withTimestamps();
    }

    /** Lo que produjo el trabajo, una fila sin talla por cada traslado recibido (filtro `produced` del scope de MovementDetailQuantity). */
    public function produced_quantities(): MorphToMany
    {
        return $this->morphedByMany(MovementDetailQuantity::class, 'model', 'productivity_detail_models', 'productivity_detail_id', 'model_id')
            ->withoutGlobalScope('received')
            ->whereNull('movement_detail_quantities.size_id')
            ->withTimestamps();
    }

    /**
     * Lo que produjo el trabajo por traslado recibido, `{movement_detail_id: unidades}`, o null si todavía no tiene filas de
     * producido (no ha dado +1). Usa las filas cargadas con `produced_quantities` o las consulta.
     *
     * @return array<int, int>|null
     */
    public function producedMap(): ?array
    {
        $rows = $this->relationLoaded('produced_quantities') ? $this->produced_quantities : $this->produced_quantities()->get();

        return $rows->isEmpty() ? null : $rows->mapWithKeys(fn ($row) => [$row->movement_detail_id => (int) $row->quantity])->all();
    }

    /**
     * El trabajo como lo recibe el frontend: sus columnas y relaciones cargadas, más `produced` en el nivel superior.
     *
     * @return array<string, mixed>
     */
    public function withProduced(): array
    {
        $produced = $this->producedMap();

        return [...$this->makeHidden('produced_quantities')->toArray(), 'produced' => $produced];
    }

    public function stops(): HasMany
    {
        return $this->hasMany(ProductivityDetailModel::class)->where('model_type', Stop::class)->with(['stop' => ['stop_type']])->orderBy('id');
    }

    public function movement_details(): MorphMany
    {
        return $this->morphMany(MovementDetail::class, 'model');
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->whereNull('end')->whereNotNull('settings->scanned_at');
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->whereNull('settings->scanned_at');
    }
}
