<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as Auditing;

class ProductionOrderDetailQuantities extends Model implements Auditable
{
    use Auditing;

    protected $table = 'production_order_detail_quantities';

    protected $fillable = [
        'production_order_detail_id',
        'size_id',
        'quantity',
    ];

    protected $auditInclude = [
        'production_order_detail_id',
        'size_id',
        'quantity',
    ];

    public function production_order_detail(): BelongsTo
    {
        return $this->belongsTo(ProductionOrderDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }


}
