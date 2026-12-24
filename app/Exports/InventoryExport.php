<?php

namespace App\Exports;

use App\Models\Inventory;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Inventario de una bodega con las mismas columnas que recibe la carga masiva.
 */
class InventoryExport implements FromCollection, WithHeadings
{
    public function __construct(private int $warehouse_id) {}

    public function headings(): array
    {
        return ['referencia', 'talla', 'color', 'cantidad'];
    }

    public function collection(): Collection
    {
        return Inventory::with(['product', 'size', 'color'])
            ->where('warehouse_id', $this->warehouse_id)
            ->get()
            ->map(fn (Inventory $inventory) => [
                $inventory->product->code,
                $inventory->size->name,
                $inventory->color->name,
                $inventory->quantity,
            ])
            ->sortBy(fn ($row) => $row[0].'|'.$row[1].'|'.$row[2])
            ->values();
    }
}
