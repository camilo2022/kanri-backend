<?php

namespace App\Models;

use App\Traits\HasAuditAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class DispatchOrderDetail extends Model implements Auditable
{
    use Auditing;
    use HasAuditAuthors;

    public const PREPARED = 'Preparado';

    public const PICKED = 'Alistado';

    public const PACKED = 'Empacado';

    public const INVOICED = 'Facturado';

    public const DISPATCHED = 'Despachado';

    public const PENDING = 'Pendiente';

    public const CANCELLED = 'Cancelado';

    protected $table = 'dispatch_order_details';

    protected $fillable = [
        'dispatch_order_id',
        'order_detail_id',
        'status',
    ];

    protected $auditInclude = [
        'dispatch_order_id',
        'order_detail_id',
        'status',
    ];

    public function dispatch_order(): BelongsTo
    {
        return $this->belongsTo(DispatchOrder::class);
    }

    public function order_detail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }

    /** Quién filtró la referencia por última vez: la creó en la orden o la volvió a filtrar después de quedar pendiente o cancelada. */
    public function filtered_audit(): MorphOne
    {
        return $this->last_audit(fn (Builder $audits) => $audits->where(fn (Builder $values) => $values->where('event', 'created')->orWhere(fn (Builder $again) => $again->whereIn('old_values->status', [self::PENDING, self::CANCELLED])->where('new_values->status', self::PREPARED))));
    }

    public function quantities(): HasMany
    {
        return $this->hasMany(DispatchOrderDetailQuantity::class);
    }

    public function picking_details(): HasMany
    {
        return $this->hasMany(PickingOrderDetail::class);
    }

    public function package_details(): HasMany
    {
        return $this->hasMany(PackingOrderPackageDetail::class);
    }

    public static function statuses()
    {
        return [
            self::PREPARED,
            self::PICKED,
            self::PACKED,
            self::INVOICED,
            self::DISPATCHED,
            self::PENDING,
            self::CANCELLED,
        ];
    }

    /** Estados en los que la línea todavía aparta unidades de la bodega (antes de salir). */
    public static function committing_statuses()
    {
        return [
            self::PREPARED,
            self::PICKED,
            self::PACKED,
            self::INVOICED,
        ];
    }
}
