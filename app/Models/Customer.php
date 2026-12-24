<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Customer extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'customers';

    protected $fillable = [
        'name',
    ];

    protected $auditInclude = [
        'name',
    ];

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function branches(): HasManyThrough
    {
        return $this->hasManyThrough(Branch::class, Company::class);
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = Like::escape(preg_replace('/\s+/', ' ', $search));

        return $query->where(function (Builder $q) use ($term) {
            $q->orWhere('name', 'LIKE', '%'.$term.'%');
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'name' => 'name',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
