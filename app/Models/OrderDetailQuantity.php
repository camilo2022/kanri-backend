<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class OrderDetailQuantity extends Model implements Auditable
{
    use Auditing;

    protected $table = 'order_detail_quantities';

    protected $fillable = [
        'order_detail_id',
        'size_id',
        'quantity',
    ];

    protected $auditInclude = [
        'order_detail_id',
        'size_id',
        'quantity',
    ];

    public function order_detail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
