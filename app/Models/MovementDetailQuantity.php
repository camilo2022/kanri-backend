<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Cantidades de un detalle de movimiento. Lo recibido siempre tiene talla; lo producido por un trabajo (el +1 de la
 * estación) no la tiene (`size_id` NULL) y se vincula al trabajo por `productivity_detail_models`. Por eso, por
 * defecto, solo se ven las filas con talla: lo producido nunca se suma como recibido. Para lo producido, `produced()`.
 */
class MovementDetailQuantity extends Model implements Auditable
{
    use Auditing {
        readyForAuditing as protected auditingReady;
    }

    protected $table = 'movement_detail_quantities';

    protected $fillable = [
        'movement_detail_id',
        'size_id',
        'quantity',
    ];

    protected $auditInclude = [
        'movement_detail_id',
        'size_id',
        'quantity',

    ];

    protected static function booted(): void
    {
        static::addGlobalScope('received', fn (Builder $query) => $query->whereNotNull($query->getModel()->getTable().'.size_id'));
    }

    /** Lo producido por los trabajos (sin talla), en lugar de lo recibido. */
    public function scopeProduced(Builder $query): Builder
    {
        return $query->withoutGlobalScope('received')->whereNull($this->getTable().'.size_id');
    }

    /** Cada +1 tocaría la auditoría dos veces: la del trabajo ya guarda las unidades, así que lo producido no se audita aquí. */
    public function readyForAuditing(): bool
    {
        return $this->size_id !== null && $this->auditingReady();
    }

    public function movement_detail(): BelongsTo
    {
        return $this->belongsTo(MovementDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
