<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\HasAuditAuthors;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\URL;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Models\Audit;

class Order extends Model implements Auditable
{
    use Auditing;
    use HasAuditAuthors;
    use SortableByRelation;

    public const PENDING = 'Pendiente';

    public const APPROVED = 'Aprobado';

    public const AUTHORIZED = 'Autorizado';

    public const SUSPENDED = 'Suspendido';

    public const REJECTED = 'Rechazado';

    public const CANCELLED = 'Cancelado';

    public const IMMEDIATE = 'Inmediato';

    public const BEFORE = 'Antes';

    public const AFTER = 'Después';

    protected $table = 'orders';

    protected $fillable = [
        'headquarter_id',
        'consecutive',
        'branch_id',
        'collection_id',
        'visit_id',
        'status_seller',
        'status_managed',
        'dispatch_type',
        'dispatch_date',
        'observation_seller',
        'observation_managed',
        'settings',
    ];

    protected $auditInclude = [
        'headquarter_id',
        'consecutive',
        'branch_id',
        'collection_id',
        'visit_id',
        'status_seller',
        'status_managed',
        'dispatch_type',
        'dispatch_date',
        'observation_seller',
        'observation_managed',
        'settings',
    ];

    protected $casts = [
        'dispatch_date' => 'date:Y-m-d',
        'settings' => 'array',
    ];

    /** Dirección firmada del PDF del pedido (la usan la respuesta y el QR). */
    public function pdfUrl(): string
    {
        return URL::signedRoute('orders.pdf', ['id' => $this->id, 'name' => $this->consecutive.'.pdf']);
    }

    public function headquarter(): BelongsTo
    {
        return $this->belongsTo(Headquarter::class)->withTrashed();
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class)->withTrashed();
    }

    /** Último cambio del estado del vendedor: quién lo dejó como está (null si sigue como lo creó el vendedor). */
    public function status_seller_audit(): MorphOne
    {
        return $this->morphOne(Audit::class, 'auditable')->ofMany(['id' => 'max'], fn (Builder $audits) => $audits->whereJsonContainsKey('new_values->status_seller'));
    }

    /** Último cambio del estado de gestión (cartera): quién lo dejó como está. */
    public function status_managed_audit(): MorphOne
    {
        return $this->morphOne(Audit::class, 'auditable')->ofMany(['id' => 'max'], fn (Builder $audits) => $audits->whereJsonContainsKey('new_values->status_managed'));
    }

    public function details(): HasMany
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function quantities(): HasManyThrough
    {
        return $this->hasManyThrough(OrderDetailQuantity::class, OrderDetail::class);
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = Like::escape(preg_replace('/\s+/', ' ', $search));

        return $query->where(function (Builder $q) use ($term) {
            $q->orWhere('consecutive', 'LIKE', '%'.$term.'%')
                ->orWhereHas('branch', fn (Builder $branch) => $branch->where('name', 'LIKE', '%'.$term.'%')
                    ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'LIKE', '%'.$term.'%')));
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'consecutive' => 'consecutive',
            'status_seller' => 'status_seller',
            'status_managed' => 'status_managed',
            'dispatch_type' => 'dispatch_type',
            'dispatch_date' => 'dispatch_date',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::APPROVED,
            self::CANCELLED,
        ];
    }

    public static function portfolio_statuses()
    {
        return [
            self::PENDING,
            self::APPROVED,
            self::AUTHORIZED,
            self::SUSPENDED,
            self::REJECTED,
            self::CANCELLED,
        ];
    }

    public static function dispatch_types()
    {
        return [
            self::IMMEDIATE,
            self::BEFORE,
            self::AFTER,
        ];
    }
}
