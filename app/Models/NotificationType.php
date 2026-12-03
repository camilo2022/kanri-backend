<?php

namespace App\Models;

use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class NotificationType extends Model implements Auditable
{
    use Auditing, SoftDeletes;
    use SortableByRelation;

    public const ITEM_ID = 45;

    public const TECHNICAL_SHEET_CREATED = 'technical_sheet_created';
    public const TECHNICAL_SHEET_APPROVED = 'technical_sheet_approved';
    public const TECHNICAL_SHEET_CANCELLED = 'technical_sheet_cancelled';
    public const TECHNICAL_SHEET_IN_REVIEW = 'technical_sheet_in_review';
    public const TECHNICAL_SHEET_PENDING = 'technical_sheet_pending';
    public const TECHNICAL_SHEET_PROCESSES_UPDATED = 'technical_sheet_processes_updated';
    public const PRODUCTION_ORDER_CREATED = 'production_order_created';
    public const PRODUCTION_ORDER_SCHEDULED = 'production_order_scheduled';
    public const PRODUCTION_ORDER_APPROVED = 'production_order_approved';
    public const PRODUCTIVITY_REFERENCE_FINISHED = 'productivity_reference_finished';
    public const MOVEMENT_SENT_ORIGIN = 'movement_sent_origin';
    public const MOVEMENT_SENT_DESTINATION = 'movement_sent_destination';
    public const MOVEMENT_CANCELLED = 'movement_cancelled';
    public const MOVEMENT_APPROVED = 'movement_approved';
    public const MOVEMENT_DECLINED = 'movement_declined';
    public const REFERENCE_WITHOUT_MOVEMENT = 'reference_without_movement';

    protected $table = 'subitems';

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

    public static function keys()
    {
        return [
            self::TECHNICAL_SHEET_CREATED,
            self::TECHNICAL_SHEET_APPROVED,
            self::TECHNICAL_SHEET_CANCELLED,
            self::TECHNICAL_SHEET_IN_REVIEW,
            self::TECHNICAL_SHEET_PENDING,
            self::TECHNICAL_SHEET_PROCESSES_UPDATED,
            self::PRODUCTION_ORDER_CREATED,
            self::PRODUCTION_ORDER_SCHEDULED,
            self::PRODUCTION_ORDER_APPROVED,
            self::PRODUCTIVITY_REFERENCE_FINISHED,
            self::MOVEMENT_SENT_ORIGIN,
            self::MOVEMENT_SENT_DESTINATION,
            self::MOVEMENT_CANCELLED,
            self::MOVEMENT_APPROVED,
            self::MOVEMENT_DECLINED,
            self::REFERENCE_WITHOUT_MOVEMENT,
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function related(string $model): MorphToMany
    {
        return $this->morphedByMany($model, 'model', 'model_has_subitems', 'subitem_id', 'model_id');
    }

    public function scopeKey(Builder $query, string $key): Builder
    {
        return $query->where('settings->key', $key);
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
