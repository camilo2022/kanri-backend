<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\HasAuditAuthors;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\URL;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class DispatchOrder extends Model implements Auditable
{
    use Auditing;
    use HasAuditAuthors;
    use SortableByRelation;

    public const PREPARING = 'Preparando';

    public const PICKING = 'Alistando';

    public const PACKING = 'Empacando';

    public const INVOICING = 'Facturando';

    public const DISPATCHED = 'Despachado';

    public const CANCELLED = 'Cancelado';

    protected $table = 'dispatch_orders';

    protected $fillable = [
        'headquarter_id',
        'consecutive',
        'branch_id',
        'collection_id',
        'status',
        'carrier_id',
        'guide',
        'settings',
    ];

    protected $auditInclude = [
        'headquarter_id',
        'consecutive',
        'branch_id',
        'collection_id',
        'status',
        'carrier_id',
        'guide',
        'settings',
    ];

    protected $casts = [
        'settings' => 'array',
    ];

    /** Dirección firmada del PDF de la orden de despacho (la usan la respuesta y el QR): solo uuid, sin id ni consecutivo. */
    public function pdfUrl(): string
    {
        return URL::signedRoute('dispatch_orders.pdf', ['uuid' => $this->uuid, 'name' => 'orden-de-despacho.pdf']);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class)->withTrashed();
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

    /** Quién pasó la orden a Alistando y cuándo. */
    public function picking_audit(): MorphOne
    {
        return $this->status_audit_to(self::PICKING);
    }

    /** Quién pasó la orden a Empacando y cuándo. */
    public function packing_audit(): MorphOne
    {
        return $this->status_audit_to(self::PACKING);
    }

    /** Quién pasó la orden a Facturando y cuándo. */
    public function invoicing_audit(): MorphOne
    {
        return $this->status_audit_to(self::INVOICING);
    }

    /** Quién registró las facturas, la transportadora y la guía, y cuándo (la del pedido autorizado nace despachada, con sus facturas). */
    public function invoiced_audit(): MorphOne
    {
        return $this->last_audit(fn (Builder $audits) => $audits->where(fn (Builder $any) => $any
            ->where(fn (Builder $audit) => $audit->where('event', 'updated')->where(fn (Builder $values) => $values->whereJsonContainsKey('new_values->settings')->orWhereJsonContainsKey('new_values->guide')->orWhereJsonContainsKey('new_values->carrier_id')))
            ->orWhere(fn (Builder $audit) => $audit->where('event', 'created')->where('new_values->status', self::DISPATCHED))));
    }

    /** Quién despachó la orden y cuándo. */
    public function dispatched_audit(): MorphOne
    {
        return $this->status_audit_to(self::DISPATCHED);
    }

    /** Quién canceló la orden y cuándo. */
    public function cancelled_audit(): MorphOne
    {
        return $this->status_audit_to(self::CANCELLED);
    }

    public function details(): HasMany
    {
        return $this->hasMany(DispatchOrderDetail::class);
    }

    /** Último alistamiento que no esté cancelado; quién alistó es su created_by. */
    public function picking_order(): HasOne
    {
        return $this->hasOne(PickingOrder::class)->ofMany(['id' => 'max'], fn (Builder $orders) => $orders->where('status', '<>', PickingOrder::CANCELLED));
    }

    /** Último empaque que no esté cancelado; quién empacó es su created_by. */
    public function packing_order(): HasOne
    {
        return $this->hasOne(PackingOrder::class)->ofMany(['id' => 'max'], fn (Builder $orders) => $orders->where('status', '<>', PackingOrder::CANCELLED));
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
            'status' => 'status',
            'branch' => 'branch.name',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }

    public static function statuses()
    {
        return [
            self::PREPARING,
            self::PICKING,
            self::PACKING,
            self::INVOICING,
            self::DISPATCHED,
            self::CANCELLED,
        ];
    }

    /** Estado de la línea que corresponde a cada estado de la orden (al avanzar o cancelar solo se mueven esas líneas). */
    public static function line_statuses()
    {
        return [
            self::PREPARING => DispatchOrderDetail::PREPARED,
            self::PICKING => DispatchOrderDetail::PICKED,
            self::PACKING => DispatchOrderDetail::PACKED,
            self::INVOICING => DispatchOrderDetail::INVOICED,
            self::DISPATCHED => DispatchOrderDetail::DISPATCHED,
        ];
    }
}
