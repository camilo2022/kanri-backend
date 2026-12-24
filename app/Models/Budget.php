<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Presupuesto en su unidad más pequeña: las unidades de una marca que un vendedor debe venderle a una sucursal en una
 * correría. El del cliente, el vendedor, la zona, la sede y la empresa es la suma de estos registros.
 */
class Budget extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'budgets';

    protected $fillable = [
        'collection_id',
        'branch_id',
        'employee_id',
        'trademark_id',
        'quantity',
    ];

    protected $auditInclude = [
        'collection_id',
        'branch_id',
        'employee_id',
        'trademark_id',
        'quantity',
    ];

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function trademark(): BelongsTo
    {
        return $this->belongsTo(Trademark::class)->withTrashed();
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = '%'.Like::escape(preg_replace('/\s+/', ' ', $search)).'%';

        return $query->where(function (Builder $q) use ($term) {
            $q->whereHas('branch', fn (Builder $branch) => $branch->where('name', 'LIKE', $term)
                ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'LIKE', $term)->orWhere('document', 'LIKE', $term)))
                ->orWhereHas('employee.person', fn (Builder $person) => $person->where('document', 'LIKE', $term)
                    ->orWhereRaw("CONCAT_WS(' ', names, last_names) LIKE ?", [$term]));
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'collection_id' => 'collection_id',
            'branch_id' => 'branch_id',
            'employee_id' => 'employee_id',
            'trademark_id' => 'trademark_id',
            'quantity' => 'quantity',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
