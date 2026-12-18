<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Enterprise extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    protected $table = 'enterprises';

    protected $fillable = [
        'document_type_id',
        'document',
        'name',
        'trade_name',
        'country_id',
        'legal_representative_id',
        'email',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
    ];

    protected $auditInclude = [
        'document_type_id',
        'document',
        'name',
        'trade_name',
        'country_id',
        'legal_representative_id',
        'email',
        'address',
        'neighborhood',
        'phone_country_id',
        'phone',
    ];

    public function document_type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function legal_representative(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'legal_representative_id')->withTrashed();
    }

    public function phone_country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'phone_country_id');
    }

    public function logo(): MorphOne
    {
        return $this->morphOne(File::class, 'model');
    }

    public function headquarters(): HasMany
    {
        return $this->hasMany(Headquarter::class);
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
                ->orWhere('trade_name', 'LIKE', '%'.$term.'%')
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
            'trade_name' => 'trade_name',
            'address' => 'address',
            'phone' => 'phone',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'deleted_at' => 'deleted_at',
        ];
    }
}
