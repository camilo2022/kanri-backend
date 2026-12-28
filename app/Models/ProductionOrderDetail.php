<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as Auditing;

class ProductionOrderDetail extends Model implements Auditable
{
    use Auditing;

    protected $table = 'production_order_details';

    protected $fillable = [
        'model_id',
        'model_type',
        'production_order_id',
        'destination',
        'settings'
    ];

    protected $auditInclude = [
        'model_id',
        'model_type',
        'production_order_id',
        'destination',
        'settings'
    ];

    protected $casts = [
        'settings' => 'object'
    ];

    public function production_order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class);
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    public function production_order_detail_quantities(): HasMany
    {
        return $this->hasMany(ProductionOrderDetailQuantities::class);
    }

    /**
     * Movimientos del destino en los procesos (ingresos y salidas del lote-destino en cada proceso).
     */
    /**
     * Metros que este detalle le compromete a su rollo:
     * - Lote cancelado o eliminado: solo lo utilizado (lo que no gastó queda libre).
     * - Sin tela registrada todavía: lo asignado.
     * - Lote incompleto (se cerró faltándole unidades): lo asignado sigue reservado para lo que falta (el mayor entre
     *   asignado y utilizado); ninguna otra orden toma el sobrante.
     * - Lote completo: lo utilizado; el sobrante queda libre.
     */
    public function committedMeters(): float
    {
        $used = $this->settings->used ?? null;

        if (! $this->production_order || $this->production_order->status === ProductionOrder::CANCELLED) {
            return (float) ($used ?? 0);
        }

        $assigned = (float) ($this->settings->quantity ?? 0);

        if ($used === null) {
            return $assigned;
        }

        return $this->production_order->lotIncomplete() ? max($assigned, (float) $used) : (float) $used;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(Movement::class);
    }


}
