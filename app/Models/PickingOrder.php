<?php

namespace App\Models;

use App\Traits\HasAuditAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PickingOrder extends Model implements Auditable
{
    use Auditing;
    use HasAuditAuthors;

    public const PENDING = 'Pendiente';

    public const REVIEWING = 'En revisión';

    public const APPROVED = 'Aprobado';

    public const CANCELLED = 'Cancelado';

    protected $table = 'picking_orders';

    protected $fillable = [
        'dispatch_order_id',
        'status',
    ];

    protected $auditInclude = [
        'dispatch_order_id',
        'status',
    ];

    public function dispatch_order(): BelongsTo
    {
        return $this->belongsTo(DispatchOrder::class);
    }

    /** Quién aprobó el alistamiento y cuándo. */
    public function approved_audit(): MorphOne
    {
        return $this->status_audit_to(self::APPROVED);
    }

    /** Quién canceló el alistamiento y cuándo. */
    public function cancelled_audit(): MorphOne
    {
        return $this->status_audit_to(self::CANCELLED);
    }

    public function details(): HasMany
    {
        return $this->hasMany(PickingOrderDetail::class);
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::REVIEWING,
            self::APPROVED,
            self::CANCELLED,
        ];
    }
}
