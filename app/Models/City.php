<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

class City extends Model
{
    use SortableByRelation;

    protected $table = 'cities';

    protected $fillable = [
        'source_id',
        'department_id',
        'name',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Zona a la que pertenece la ciudad. Es de muchos a muchos, pero una ciudad solo pertenece a una: se lee con first(). La ciudad es el `model` en model_has_subitems.
     */
    public function zone(): MorphToMany
    {
        return $this->morphToMany(Zone::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    /**
     * Subzona a la que pertenece la ciudad (cuando su zona tiene subzonas). Una ciudad solo pertenece a una: se lee con first().
     */
    public function subzone(): MorphToMany
    {
        return $this->morphToMany(Subzone::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    public function people(): MorphMany
    {
        return $this->morphMany(Person::class, 'location');
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);

        return $search === '' ? $query : $query->where('name', 'LIKE', '%'.Like::escape($search).'%');
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'name' => 'name',
        ];
    }
}
