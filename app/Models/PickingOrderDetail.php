<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PickingOrderDetail extends Model implements Auditable
{
    use Auditing;

    protected $table = 'picking_order_details';

    protected $fillable = [
        'picking_order_id',
        'dispatch_order_detail_id',
    ];

    protected $auditInclude = [
        'picking_order_id',
        'dispatch_order_detail_id',
    ];

    public function picking_order(): BelongsTo
    {
        return $this->belongsTo(PickingOrder::class);
    }

    public function dispatch_order_detail(): BelongsTo
    {
        return $this->belongsTo(DispatchOrderDetail::class);
    }

    public function quantities(): HasMany
    {
        return $this->hasMany(PickingOrderDetailQuantity::class);
    }
}
