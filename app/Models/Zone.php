<?php

namespace App\Models;

use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Zone extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    public const ITEM_ID = 48;

    protected $table = 'subitems';

    protected $guard_name = 'api';

    protected $fillable = [
        'item_id',
        'name',
        'description',
        'settings',
    ];

    protected $auditInclude = [
        'item_id',
        'name',
        'description',
        'settings',
    ];

    protected $casts = [
        'settings' => 'object',
    ];

    protected static function booted()
    {
        static::addGlobalScope('item_id', function (Builder $builder) {
            $builder->where('item_id', self::ITEM_ID);
        });

        static::creating(function ($model) {
            $model->item_id = self::ITEM_ID;
        });

        static::updating(function ($model) {
            $model->item_id = self::ITEM_ID;
        });
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Ciudades de la zona (la ciudad es el `model` en model_has_subitems). Una ciudad pertenece a una sola zona o subzona.
     */
    public function cities(): MorphToMany
    {
        return $this->morphedByMany(City::class, 'model', 'model_has_subitems', 'subitem_id', 'model_id');
    }

    /**
     * Subzonas de la zona. Solo las admite si settings.subzones es verdadero.
     */
    public function subzones(): MorphToMany
    {
        return $this->morphedByMany(Subzone::class, 'model', 'model_has_subitems', 'subitem_id', 'model_id');
    }

    /**
     * Usuario a cargo (model_type User en model_has_subitems). Se maneja como uno solo: se toma el primero.
     */
    public function users(): MorphToMany
    {
        return $this->morphedByMany(User::class, 'model', 'model_has_subitems', 'subitem_id', 'model_id');
    }

    /**
     * Empleados asociados a la zona; el usuario a cargo es de uno de ellos.
     */
    public function employees(): MorphToMany
    {
        return $this->morphedByMany(Employee::class, 'model', 'model_has_subitems', 'subitem_id', 'model_id');
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $terms = [preg_replace('/\s+/', ' ', $search)];

        return $query->where(function (Builder $q) use ($terms) {
            foreach ($terms as $term) {
                $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
                $q->where(function (Builder $sq) use ($like) {
                    $sq->orWhere('name', 'LIKE', $like)
                        ->orWhere('description', 'LIKE', $like);
                });
            }
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'name' => 'name',
            'description' => 'description',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
