<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PackingOrderPackage extends Model implements Auditable
{
    use Auditing;

    public const OPEN = 'Abierto';

    public const CLOSED = 'Cerrado';

    protected $table = 'packing_order_packages';

    protected $fillable = [
        'packing_order_id',
        'package_type_id',
        'number',
        'status',
        'weight',
    ];

    protected $auditInclude = [
        'packing_order_id',
        'package_type_id',
        'number',
        'status',
        'weight',
    ];

    protected $casts = [
        'weight' => 'decimal:2',
    ];

    public function packing_order(): BelongsTo
    {
        return $this->belongsTo(PackingOrder::class);
    }

    public function package_type(): BelongsTo
    {
        return $this->belongsTo(PackageType::class)->withTrashed();
    }

    public function details(): HasMany
    {
        return $this->hasMany(PackingOrderPackageDetail::class);
    }

    public static function statuses()
    {
        return [
            self::OPEN,
            self::CLOSED,
        ];
    }
}
