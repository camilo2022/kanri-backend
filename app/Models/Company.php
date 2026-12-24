<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Company extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'companies';

    protected $fillable = [
        'customer_id',
        'document_type_id',
        'document',
        'name',
        'email',
        'phone_country_id',
        'phone',
        'settings',
    ];

    protected $casts = [
        'settings' => 'object',
    ];

    protected $auditInclude = [
        'customer_id',
        'document_type_id',
        'document',
        'name',
        'email',
        'phone_country_id',
        'phone',
        'settings',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function document_type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function phone_country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'phone_country_id');
    }

    /**
     * Nivel de la razón social (Diamante, Oro…). El nivel es el `subitem` en model_has_subitems y tiene uno solo.
     */
    public function level(): MorphToMany
    {
        return $this->morphToMany(Level::class, 'model', 'model_has_subitems', 'model_id', 'subitem_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $term = Like::escape(preg_replace('/\s+/', ' ', $search));

        return $query->where(function (Builder $q) use ($term) {
            $q->orWhere('document', 'LIKE', '%'.$term.'%')
                ->orWhere('name', 'LIKE', '%'.$term.'%')
                ->orWhere('email', 'LIKE', '%'.$term.'%')
                ->orWhere('phone', 'LIKE', '%'.$term.'%');
        });
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'document' => 'document',
            'name' => 'name',
            'email' => 'email',
            'phone' => 'phone',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
