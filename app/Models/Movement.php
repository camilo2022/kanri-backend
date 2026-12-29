<?php

namespace App\Models;

use App\Support\Like;
use App\Traits\FilterableByRelation;
use App\Traits\SortableByRelation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Movement extends Model implements Auditable
{
    use Auditing;
    use FilterableByRelation;
    use SortableByRelation;

    protected $table = 'movements';

    protected $fillable = [
        'model_id',
        'model_type',
        'production_order_detail_id',
        'status',
    ];

    protected $auditInclude = [
        'model_id',
        'model_type',
        'production_order_detail_id',
        'status',
    ];

    public function production_order_detail(): BelongsTo
    {
        return $this->belongsTo(ProductionOrderDetail::class);
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }

    public function movement_details_input(): HasMany
    {
        return $this->hasMany(MovementDetail::class);
    }

    public function movement_details_output(): HasMany
    {
        return $this->hasMany(MovementDetail::class, 'model_id')
            ->where('model_type', Movement::class);
    }

    /**
     * Unidades que el proceso puede enviar, por talla (id de la talla => unidades): ingresos aprobados − salidas aprobadas y
     * pendientes ± redistribuciones, la misma cuenta que muestra la pantalla de movimientos. Lo que sale de una talla es lo trasladado
     * − lo que recibe por redistribución + lo que dona. Se puede dejar fuera un traslado (el que se edita) para no contarlo.
     *
     * @return Collection<int, int>
     */
    public function availableBySize(?int $except_detail_id = null): Collection
    {
        $this->load([
            'movement_details_input' => ['movement_detail_quantities'],
            'movement_details_output' => ['movement_detail_quantities', 'movement_detail_redistributions'],
        ]);

        $received_by_size = $this->movement_details_input
            ->where('status', MovementDetail::APPROVED)
            ->flatMap->movement_detail_quantities
            ->groupBy('size_id')
            ->map->sum('quantity');

        $details_outputs = $this->movement_details_output
            ->whereIn('status', [MovementDetail::PENDING, MovementDetail::APPROVED])
            ->where('id', '!=', (int) $except_detail_id);

        $sent_by_size = $details_outputs->flatMap->movement_detail_quantities->groupBy('size_id')->map->sum('quantity');
        $redistributions_received = $details_outputs->flatMap->movement_detail_redistributions->groupBy('input_size_id')->map->sum('quantity');
        $redistributions_donated = $details_outputs->flatMap->movement_detail_redistributions->groupBy('output_size_id')->map->sum('quantity');

        return $received_by_size->keys()
            ->merge($sent_by_size->keys())
            ->merge($redistributions_received->keys())
            ->merge($redistributions_donated->keys())
            ->filter()
            ->unique()
            ->mapWithKeys(fn ($size_id) => [(int) $size_id => (int) $received_by_size->get($size_id, 0)
                - (int) $sent_by_size->get($size_id, 0)
                + (int) $redistributions_received->get($size_id, 0)
                - (int) $redistributions_donated->get($size_id, 0)]);
    }

    public static function sortable_columns(): array
    {
        $sheet = 'production_order_detail.production_order.technical_sheet';

        return [
            'id' => 'id',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'status' => 'status',
            'trademark' => "{$sheet}.product.trademark.name",
            'collection' => "{$sheet}.collection.name",
            'garment_type' => "{$sheet}.garment_type.name",
            'reference' => ["{$sheet}.product.code", 'production_order_detail.production_order.cut'],
            'color' => "{$sheet}.color.name",
            'category' => "{$sheet}.product.subcategory.category.name",
            'destination' => 'production_order_detail.destination',
            'process' => 'model:Process.name',
        ];
    }

    // Marca y categoría salen del producto del detalle (el que muestra la lista: en STARA no es el de la ficha); el resto, de la ficha de la orden
    public static function filterable_columns(): array
    {
        $sheet = 'production_order_detail.production_order.technical_sheet';

        return [
            'process' => 'model_id',
            'trademark' => 'production_order_detail.model:Product.trademark_id',
            'category' => 'production_order_detail.model:Product.subcategory.category.id',
            'collection' => "{$sheet}.collection_id",
            'garment_type' => "{$sheet}.garment_type_id",
            'color' => "{$sheet}.color_id",
            'destination' => 'production_order_detail.destination',
            'status' => 'status',
        ];
    }

    public function scopeWithStock(Builder $query): Builder
    {
        $units = 'SELECT COALESCE(SUM(quantities.quantity), 0) FROM movement_details AS details JOIN movement_detail_quantities AS quantities ON quantities.movement_detail_id = details.id AND quantities.size_id IS NOT NULL';

        return $query->whereRaw(
            "(({$units} WHERE details.movement_id = movements.id AND details.status = ?) > ({$units} WHERE details.model_type = ? AND details.model_id = movements.id AND details.status IN (?, ?))
            OR EXISTS (SELECT 1 FROM movement_details AS details WHERE details.movement_id = movements.id AND details.status = ?))",
            [MovementDetail::APPROVED, self::class, MovementDetail::APPROVED, MovementDetail::PENDING, MovementDetail::PENDING]
        );
    }

    public function scopeSearch(Builder $query, ?string $search = null): Builder
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $combined = null;

        // BÚSQUEDAS COMBINADAS CON GUION
        if (str_contains($search, '-')) {

            [$code, $value] = array_pad(explode('-', $search, 2), 2, null);

            $code = Like::escape(trim($code));
            $value = Like::escape(trim($value));

            if ($code !== '' && $value !== '') {

                $combined = function (Builder $q) use ($code, $value) {

                    // REFERENCIA + CORTE
                    $q->whereHas('production_order_detail', function (Builder $detail) use ($code, $value) {
                        $detail->whereHasMorph('model', [Product::class], function (Builder $product) use ($code) {
                            $product->where('code', 'LIKE', "%{$code}%");
                        });
                        $detail->whereHas('production_order', function (Builder $order) use ($value) {
                            $order->where('cut', 'LIKE', "%{$value}%");
                        });
                    })

                    // CÓDIGO + NOMBRE DE COLECCIÓN
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($code, $value) {

                            $detail->whereHas('production_order', function (Builder $order) use ($code, $value) {

                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($code, $value) {

                                    $sheet->whereHas('collection', function (Builder $collection) use ($code, $value) {

                                        $collection->where('settings->code', 'LIKE', "%{$code}%")
                                            ->where('name', 'LIKE', "%{$value}%");

                                    });
                                });
                            });
                        })

                    // CÓDIGO + NOMBRE DE TIPO DE PRENDA
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($code, $value) {
                            $detail->whereHas('production_order', function (Builder $order) use ($code, $value) {
                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($code, $value) {
                                    $sheet->whereHas('garment_type', function (Builder $type) use ($code, $value) {
                                        $type->where('settings->code', 'LIKE', "%{$code}%")
                                            ->where('name', 'LIKE', "%{$value}%");
                                    });
                                });
                            });
                        })

                    // CÓDIGO + NOMBRE DE COLOR
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($code, $value) {
                            $detail->whereHas('production_order', function (Builder $order) use ($code, $value) {
                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($code, $value) {
                                    $sheet->whereHas('color', function (Builder $color) use ($code, $value) {
                                        $color->where('settings->code', 'LIKE', "%{$code}%")
                                            ->where('name', 'LIKE', "%{$value}%");
                                    });
                                });
                            });
                        });

                };
            }
        }

        if ($combined !== null) {
            $reference = null;
            $cut = null;

            // REFERENCIA CON SUFIJO + CORTE (MV2444-SH-A): la referencia ya trae guion, así que el primer guion no separa el corte
            if (preg_match('/^(.+-.+)-([A-Za-z]{1,2})$/', $search, $parts)) {
                $reference = Like::escape(trim($parts[1]));
                $cut = trim($parts[2]);
            }

            return $query->where(function (Builder $all) use ($combined, $search, $reference, $cut) {
                $all->where($combined)
                    ->when($reference !== null, function (Builder $q) use ($reference, $cut) {
                        return $q->orWhereHas('production_order_detail', function (Builder $detail) use ($reference, $cut) {
                            $detail->whereHasMorph('model', [Product::class], function (Builder $product) use ($reference) {
                                $product->where('code', 'LIKE', "%{$reference}%");
                            });
                            $detail->whereHas('production_order', function (Builder $order) use ($cut) {
                                $order->where('cut', $cut);
                            });
                        });
                    })
                    ->orWhere(function (Builder $q) use ($search) {
                        $q->searchTerms($search);
                    });
            });
        }

        return $query->searchTerms($search);
    }

    public function scopeSearchTerms(Builder $query, string $search): Builder
    {
        // BÚSQUEDA NORMAL POR TÉRMINOS
        $terms = [Like::escape(preg_replace('/\s+/', ' ', $search))];

        return $query->where(function (Builder $q) use ($terms) {

            foreach ($terms as $term) {

                $q->where(function (Builder $sq) use ($term) {

                    // REFERENCIA
                    $sq->whereHas('production_order_detail', function (Builder $detail) use ($term) {
                        $detail->whereHasMorph('model', [Product::class], function (Builder $product) use ($term) {
                            $product->where('code', 'LIKE', "%{$term}%");
                        });
                    })

                    // CORTE
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHas('production_order', function (Builder $order) use ($term) {
                                $order->where('cut', 'LIKE', "%{$term}%");
                            });
                        })

                    // MARCA
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHasMorph('model', [Product::class], function (Builder $product) use ($term) {
                                $product->whereHas('trademark', function (Builder $trademark) use ($term) {
                                    $trademark->where('name', 'LIKE', "%{$term}%");
                                });
                            });
                        })

                    // COLECCIÓN
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHas('production_order', function (Builder $order) use ($term) {
                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($term) {
                                    $sheet->whereHas('collection', function (Builder $collection) use ($term) {
                                        $collection->where('name', 'LIKE', "%{$term}%")
                                            ->orWhere('settings->code', 'LIKE', "%{$term}%");
                                    });
                                });
                            });
                        })

                    // TIPO DE PRENDA
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHas('production_order', function (Builder $order) use ($term) {
                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($term) {
                                    $sheet->whereHas('garment_type', function (Builder $type) use ($term) {
                                        $type->where('name', 'LIKE', "%{$term}%")
                                            ->orWhere('settings->code', 'LIKE', "%{$term}%");
                                    });
                                });
                            });
                        })

                    // COLOR
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHas('production_order', function (Builder $order) use ($term) {
                                $order->whereHas('technical_sheet', function (Builder $sheet) use ($term) {
                                    $sheet->whereHas('color', function (Builder $color) use ($term) {
                                        $color->where('name', 'LIKE', "%{$term}%")
                                            ->orWhere('settings->code', 'LIKE', "%{$term}%");
                                    });
                                });
                            });
                        })

                    // CATEGORÍA
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->whereHasMorph('model', [Product::class], function (Builder $product) use ($term) {
                                $product->whereHas('subcategory', function (Builder $subcategory) use ($term) {
                                    $subcategory->whereHas('category', function (Builder $category) use ($term) {
                                        $category->where('name', 'LIKE', "%{$term}%");
                                    });
                                });
                            });
                        })

                    // DESTINO
                        ->orWhereHas('production_order_detail', function (Builder $detail) use ($term) {
                            $detail->where('destination', 'LIKE', "%{$term}%");
                        })

                    // PROCESO
                        ->orWhereHasMorph('model', [Process::class], function (Builder $detail) use ($term) {
                            $detail->where('name', 'LIKE', "%{$term}%");
                        });
                });
            }
        });
    }
}
