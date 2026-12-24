<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PackingOrderPackageDetail extends Model implements Auditable
{
    use Auditing;

    protected $table = 'packing_order_package_details';

    protected $fillable = [
        'packing_order_package_id',
        'dispatch_order_detail_id',
        'size_id',
        'quantity',
    ];

    protected $auditInclude = [
        'packing_order_package_id',
        'dispatch_order_detail_id',
        'size_id',
        'quantity',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(PackingOrderPackage::class, 'packing_order_package_id');
    }

    public function dispatch_order_detail(): BelongsTo
    {
        return $this->belongsTo(DispatchOrderDetail::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
