<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PickingOrderDetailQuantity extends Model implements Auditable
{
    use Auditing;

    protected $table = 'picking_order_detail_quantities';

    protected $fillable = [
        'picking_order_detail_id',
        'size_id',
        'expected',
        'quantity',
    ];

    protected $auditInclude = [
        'picking_order_detail_id',
        'size_id',
        'expected',
        'quantity',
    ];

    public function picking_order_detail(): BelongsTo
    {
        return $this->belongsTo(PickingOrderDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
