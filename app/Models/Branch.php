<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Branch extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'branches';

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'location_type',
        'location_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
        'email',
    ];

    protected $auditInclude = [
        'company_id',
        'code',
        'name',
        'location_type',
        'location_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
        'email',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    /**
     * Rango de la sucursal (S+, S, A…). El rango es el `subitem` en model_has_subitems y tiene uno solo.
     */
    public function range(): MorphToMany
    {
        return $this->morphToMany(Range::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    public function phone_country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'phone_country_id');
    }

    public function location(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Ubicación de la sucursal. Si es una ciudad, trae su `zone` y su `subzone` como un solo objeto (o null): la relación
     * es de muchos a muchos, pero una ciudad solo pertenece a una zona o subzona, así que se toma el first().
     */
    public function locationWithZone(): ?Model
    {
        if ($this->location instanceof City) {
            foreach (['zone', 'subzone'] as $relation) {
                $value = $this->location->{$relation};

                if ($value instanceof Collection) {
                    $this->location->setRelation($relation, $value->first());
                }
            }
        }

        return $this->location;
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = Like::escape(preg_replace('/\s+/', ' ', $search));

        return $query->where(function (Builder $q) use ($term) {
            $q->orWhere('code', 'LIKE', '%'.$term.'%')
                ->orWhere('name', 'LIKE', '%'.$term.'%')
                ->orWhere('address', 'LIKE', '%'.$term.'%')
                ->orWhere('neighborhood', 'LIKE', '%'.$term.'%')
                ->orWhere('phone', 'LIKE', '%'.$term.'%')
                ->orWhere('email', 'LIKE', '%'.$term.'%');
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'company_id' => 'company_id',
            'code' => 'code',
            'name' => 'name',
            'address' => 'address',
            'neighborhood' => 'neighborhood',
            'phone' => 'phone',
            'email' => 'email',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
