<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Models\Audit;

class OrderDetail extends Model implements Auditable
{
    use Auditing;

    public const PENDING = 'Pendiente';

    public const APPROVED = 'Aprobado';

    public const SUSPENDED = 'Suspendido';

    public const CANCELLED = 'Cancelado';

    public const REJECTED = 'Rechazado';

    public const SOLD_OUT = 'Agotado';

    public const COMMITTED = 'Comprometido';

    public const DISPATCHED = 'Despachado';

    protected $table = 'order_details';

    protected $fillable = [
        'order_id',
        'product_id',
        'warehouse_id',
        'status',
    ];

    protected $auditInclude = [
        'order_id',
        'product_id',
        'warehouse_id',
        'status',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /** Creación de la referencia: quién la agregó al pedido. */
    public function created_audit(): MorphOne
    {
        return $this->morphOne(Audit::class, 'auditable')->ofMany(['id' => 'min'], fn (Builder $audits) => $audits->where('event', 'created'));
    }

    /** Último cambio del estado: quién dejó la referencia como está. */
    public function status_audit(): MorphOne
    {
        return $this->morphOne(Audit::class, 'auditable')->ofMany(['id' => 'max'], fn (Builder $audits) => $audits->whereJsonContainsKey('new_values->status'));
    }

    public function quantities(): HasMany
    {
        return $this->hasMany(OrderDetailQuantity::class);
    }

    /** Líneas de las órdenes de despacho en las que se filtró la referencia. */
    public function dispatch_lines(): HasMany
    {
        return $this->hasMany(DispatchOrderDetail::class);
    }

    /** Unidades realmente despachadas de la referencia. */
    public function dispatched_quantities(): HasManyThrough
    {
        return $this->hasManyThrough(DispatchOrderDetailQuantity::class, DispatchOrderDetail::class)->where('dispatch_order_details.status', DispatchOrderDetail::DISPATCHED);
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::APPROVED,
            self::SUSPENDED,
            self::CANCELLED,
            self::REJECTED,
            self::SOLD_OUT,
            self::COMMITTED,
            self::DISPATCHED,
        ];
    }
}
