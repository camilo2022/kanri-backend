<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Module extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'modules';

    protected $guard_name = 'api';

    protected $fillable = [
        'name',
        'icon',
        'has_submodules',
        'url',
        'permission_id',
    ];

    protected $auditInclude = [
        'name',
        'icon',
        'has_submodules',
        'url',
        'permission_id',
    ];

    protected $casts = [
        'has_submodules' => 'boolean',
    ];

    protected $auditEvents = [
        'created',
        'updated',
        'deleted',
        'restored',
    ];

    public function submodules(): HasMany
    {
        return $this->hasMany(Submodule::class);
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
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
                    $sq->orWhere('name', 'LIKE', '%'.$term.'%')
                        ->orWhere('icon', 'LIKE', '%'.$term.'%')
                        ->orWhere('url', 'LIKE', '%'.$term.'%');
                });
            }
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'name' => 'name',
            'icon' => 'icon',
            'url' => 'url',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }
}
