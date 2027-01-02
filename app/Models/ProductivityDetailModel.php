<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Lo asociado a un registro de trabajo: empleados (Employee) y paradas (Stop). Las paradas guardan en settings solo lo
 * que no está en la parada del catálogo: inicio, fin (una no programada abierta no tiene fin), automatic y people. El
 * nombre y si es programada o no salen de la parada relacionada (`stop` y su `stop_type`).
 */
class ProductivityDetailModel extends Model
{
    public const PROGRAMMED = 'programmed';

    public const UNPROGRAMMED = 'unprogrammed';

    protected $table = 'productivity_detail_models';

    protected $fillable = [
        'productivity_detail_id',
        'model_type',
        'model_id',
        'settings',
    ];

    protected $casts = [
        'settings' => 'object',
    ];

    public function productivity_detail(): BelongsTo
    {
        return $this->belongsTo(ProductivityDetail::class);
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * La parada del catálogo de una fila de parada (también si ya se desactivó). Solo tiene sentido en filas con
     * model_type Stop: `ProductivityDetail::stops()` la carga siempre con su tipo.
     */
    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'model_id')->withTrashed();
    }
}
