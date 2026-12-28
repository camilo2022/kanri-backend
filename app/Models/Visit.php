<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Visit extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    public const PENDING = 'Pendiente';

    public const PROGRAMMED = 'Programada';

    public const IN_PROGRESS = 'En curso';

    public const EFFECTIVE = 'Efectiva';

    public const INEFFECTIVE = 'Inefectiva';

    public const CANCELLED = 'Cancelada';

    protected $table = 'visits';

    protected $fillable = [
        'employee_id',
        'visited_type',
        'visited_id',
        'branch_id',
        'scheduled_date',
        'started_at',
        'ended_at',
        'start_latitude',
        'start_longitude',
        'end_latitude',
        'end_longitude',
        'distance',
        'status',
        'observations',
    ];

    protected $auditInclude = [
        'employee_id',
        'visited_type',
        'visited_id',
        'branch_id',
        'scheduled_date',
        'started_at',
        'ended_at',
        'start_latitude',
        'start_longitude',
        'end_latitude',
        'end_longitude',
        'distance',
        'status',
    ];

    protected $casts = [
        'scheduled_date' => 'date:Y-m-d',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'start_latitude' => 'float',
        'start_longitude' => 'float',
        'end_latitude' => 'float',
        'end_longitude' => 'float',
        'observations' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    /**
     * Lo que se visita: una razón social o una sucursal.
     */
    public function visited(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /** Pedidos que se tomaron en la visita. */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = Like::escape(preg_replace('/\s+/', ' ', $search));

        return $query->whereHasMorph('visited', [Customer::class, Company::class, Branch::class], function (Builder $visited, string $type) use ($term) {
            $visited->where('name', 'LIKE', '%'.$term.'%')
                ->when($type === Company::class, fn (Builder $company) => $company->orWhere('document', 'LIKE', '%'.$term.'%')
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'LIKE', '%'.$term.'%')))
                ->when($type === Branch::class, fn (Builder $branch) => $branch->orWhereHas('company', fn (Builder $company) => $company
                    ->where('name', 'LIKE', '%'.$term.'%')->orWhere('document', 'LIKE', '%'.$term.'%')
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'LIKE', '%'.$term.'%'))));
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'employee_id' => 'employee_id',
            'scheduled_date' => 'scheduled_date',
            'started_at' => 'started_at',
            'ended_at' => 'ended_at',
            'status' => 'status',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }

    public static function statuses()
    {
        return [
            self::PENDING,
            self::PROGRAMMED,
            self::IN_PROGRESS,
            self::EFFECTIVE,
            self::INEFFECTIVE,
            self::CANCELLED,
        ];
    }
}
