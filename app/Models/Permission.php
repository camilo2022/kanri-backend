<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission implements Auditable
{
    use Auditing;
    use SortableByRelation;

    protected $table = 'permissions';

    protected $fillable = [
        'name',
        'guard_name',
        'title',
        'description',
    ];

    protected $auditInclude = [
        'name',
        'guard_name',
        'title',
        'description',
    ];

    protected $hidden = [
        'guard_name',
    ];

    protected static function booted()
    {
        static::creating(function ($model) {
            $model->guard_name = 'api';
        });

        static::updating(function ($model) {
            $model->guard_name = 'api';
        });
    }

    public function submodule(): HasOne
    {
        return $this->hasOne(Submodule::class);
    }

    public function module(): HasOne
    {
        return $this->hasOne(Module::class);
    }

    // Videos de guía del permiso: archivos en public/storage/guides
    public function videos(): MorphMany
    {
        return $this->morphMany(File::class, 'model')
            ->where('file_type_id', 2)
            ->where('file_subtype_id', 13);
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $terms = [Like::escape(preg_replace('/\s+/', ' ', $search))];

        return $query->where(function (Builder $q) use ($terms) {
            foreach ($terms as $term) {
                $q->orWhere(function (Builder $sq) use ($term) {
                    $sq->where('name', 'LIKE', "%{$term}%")
                        ->orWhere('title', 'LIKE', "%{$term}%")
                        ->orWhere('description', 'LIKE', "%{$term}%")
                        ->orWhereHas('roles', function (Builder $roleQuery) use ($term) {
                            $roleQuery->where('name', 'LIKE', "%{$term}%")
                                ->orWhere('title', 'LIKE', "%{$term}%")
                                ->orWhere('description', 'LIKE', "%{$term}%");
                        });
                });
            }
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'name' => 'name',
            'title' => 'title',
            'description' => 'description',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }
}
