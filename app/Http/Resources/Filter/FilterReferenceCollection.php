<?php

namespace App\Http\Resources\Filter;

use Illuminate\Http\Resources\Json\ResourceCollection;

class FilterReferenceCollection extends ResourceCollection
{
    /** @param  int|null  $current  Referencia en la que está el usuario (para saber su posición). */
    public function __construct($resource, protected ?int $current = null)
    {
        parent::__construct($resource);
    }

    public function toArray($request)
    {
        $total = $this->collection->count();
        $index = $this->current ? $this->collection->search(fn ($row) => $row['product']->id === $this->current) : false;

        return [
            'references' => $this->collection->map(fn ($row) => [
                'position' => $row['position'],
                'product' => $row['product']->only(['id', 'code']),
                'details' => $row['details'],
                'units' => $row['units'],
            ])->values(),
            'total' => $total,
            'current' => $index === false ? null : [
                'position' => $index + 1,
                'is_first' => $index === 0,
                'is_last' => $index === $total - 1,
                'previous_product_id' => $this->collection[$index - 1]['product']->id ?? null,
                'next_product_id' => $this->collection[$index + 1]['product']->id ?? null,
            ],
        ];
    }
}
