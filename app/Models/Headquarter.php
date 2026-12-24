<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Headquarter extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'headquarters';

    protected $fillable = [
        'enterprise_id',
        'code',
        'name',
        'location_type',
        'location_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
        'settings',
    ];

    protected $auditInclude = [
        'enterprise_id',
        'code',
        'name',
        'location_type',
        'location_id',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
        'settings',
    ];

    protected $casts = [
        'settings' => 'object',
    ];

    public function enterprise(): BelongsTo
    {
        return $this->belongsTo(Enterprise::class)->withTrashed();
    }

    /**
     * Bodegas asociadas a la sede (tabla polimórfica model_has_headquarters).
     */
    public function warehouses(): MorphToMany
    {
        return $this->morphedByMany(Warehouse::class, 'model', 'model_has_headquarters', 'headquarter_id', 'model_id');
    }

    /**
     * Zonas y subzonas que atiende la sede (tabla polimórfica model_has_headquarters). Puede atender varias de cada una.
     */
    public function zones(): MorphToMany
    {
        return $this->morphedByMany(Zone::class, 'model', 'model_has_headquarters', 'headquarter_id', 'model_id');
    }

    public function subzones(): MorphToMany
    {
        return $this->morphedByMany(Subzone::class, 'model', 'model_has_headquarters', 'headquarter_id', 'model_id');
    }

    public function phone_country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'phone_country_id');
    }

    public function location(): MorphTo
    {
        return $this->morphTo();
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
                ->orWhere('phone', 'LIKE', '%'.$term.'%');
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'enterprise_id' => 'enterprise_id',
            'code' => 'code',
            'name' => 'name',
            'address' => 'address',
            'phone' => 'phone',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
