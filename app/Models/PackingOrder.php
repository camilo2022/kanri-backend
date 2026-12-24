<?php

namespace App\Models;

use App\Traits\HasAuditAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\URL;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class PackingOrder extends Model implements Auditable
{
    use Auditing;
    use HasAuditAuthors;

    public const PENDING = 'Pendiente';

    public const APPROVED = 'Aprobado';

    public const CANCELLED = 'Cancelado';

    protected $table = 'packing_orders';

    protected $fillable = [
        'dispatch_order_id',
        'status',
    ];

    protected $auditInclude = [
        'dispatch_order_id',
        'status',
    ];

    /** Dirección firmada del PDF del rótulo (la usan la respuesta y el QR): solo uuid, sin id ni consecutivo. */
    public function pdfUrl(): string
    {
        return URL::signedRoute('packing_orders.pdf', ['uuid' => $this->uuid, 'name' => 'rotulo.pdf']);
    }

    public function dispatch_order(): BelongsTo
    {
        return $this->belongsTo(DispatchOrder::class);
    }

    /** Quién aprobó el empaque y cuándo. */
    public function approved_audit(): MorphOne
    {
        return $this->status_audit_to(self::APPROVED);
    }

    /** Quién canceló el empaque y cuándo. */
    public function cancelled_audit(): MorphOne
    {
        return $this->status_audit_to(self::CANCELLED);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(PackingOrderPackage::class)->orderBy('number');
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::APPROVED,
            self::CANCELLED,
        ];
    }
}
