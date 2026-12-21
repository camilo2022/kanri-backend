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

    public const ITEM_ID = 46;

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

    public function recipient_permissions(): MorphToMany
    {
        return $this->related(Permission::class);
    }

    public function recipient_positions(): MorphToMany
    {
        return $this->related(Position::class);
    }

    public function recipient_users(): MorphToMany
    {
        return $this->related(User::class)->with('employee.person');
    }

    public function recipient_processes(): MorphToMany
    {
        return $this->related(Process::class);
    }

    public function recipient_subprocesses(): MorphToMany
    {
        return $this->related(Subprocess::class);
    }

    public function recipient_operations(): MorphToMany
    {
        return $this->related(Operation::class);
    }

    public function scopeKey(Builder $query, string $key): Builder
    {
        return $query->where('settings->key', $key);
    }

    /**
     * Variables del mensaje: las de una alerta salen de su evento más las de su disparador; los tipos sin evento llevan las suyas.
     */
    public function resolvedVariables(): array
    {
        if (! isset($this->settings->event)) {
            return $this->settings->variables ?? [];
        }

        $event = NotificationEvent::key($this->settings->event)->first();
        $trigger = collect($event?->settings->triggers ?? [])->firstWhere('key', $this->settings->trigger ?? null);

        return array_merge($event?->settings->variables ?? [], $trigger->variables ?? []);
    }

    public function scopeEvent(Builder $query, string $key): Builder
    {
        return $query->where('settings->event', $key);
    }

    public function scopeTrigger(Builder $query, string $key): Builder
    {
        return $query->where('settings->trigger', $key);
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
