<?php

namespace App\Models;

use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inventory extends Model
{
    use SortableByRelation;

    protected $table = 'inventories';

    protected $fillable = [
        'warehouse_id',
        'product_id',
        'size_id',
        'color_id',
        'quantity',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class)->withTrashed();
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class)->withTrashed();
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        return $query->whereHas('product', fn (Builder $q) => $q->where('code', 'LIKE', $like));
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'quantity' => 'quantity',
            'warehouse' => 'warehouse.name',
            'product' => 'product.code',
            'size' => 'size.name',
            'color' => 'color.name',
            'updated_at' => 'updated_at',
        ];
    }
}
