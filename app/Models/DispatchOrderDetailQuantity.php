<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class DispatchOrderDetailQuantity extends Model implements Auditable
{
    use Auditing;

    protected $table = 'dispatch_order_detail_quantities';

    protected $fillable = [
        'dispatch_order_detail_id',
        'size_id',
        'quantity',
    ];

    protected $auditInclude = [
        'dispatch_order_detail_id',
        'size_id',
        'quantity',
    ];

    public function dispatch_order_detail(): BelongsTo
    {
        return $this->belongsTo(DispatchOrderDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
