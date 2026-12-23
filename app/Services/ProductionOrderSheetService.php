<?php

namespace App\Services;

use App\Models\ProductionOrder;
use App\Models\TechnicalSheet;

/**
 * Una ficha técnica solo admite lotes (órdenes de producción) si está En revisión o Aprobado. Se bloquea crear lotes y pasarlos
 * a Aprobado; los lotes que ya existen se pueden seguir editando y cancelando aunque la ficha se haya cancelado después.
 */
class ProductionOrderSheetService
{
    private const ALLOWED = [TechnicalSheet::REVIEW, TechnicalSheet::APPROVED];

    private const LABELS = [
        TechnicalSheet::PENDING => 'Pendiente',
        TechnicalSheet::REVIEW => 'En revisión',
        TechnicalSheet::APPROVED => 'Aprobado',
        TechnicalSheet::CANCELLED => 'Cancelado',
    ];

    /**
     * Error al crear un lote para la ficha, o null si la ficha lo admite.
     */
    public function creationError(mixed $sheet_id): ?string
    {
        $status = $this->blockedStatus($sheet_id);

        return $status ? "No se pueden crear órdenes de producción para una ficha técnica {$status}. Debe estar En revisión o Aprobado." : null;
    }

    /**
     * Error del estado de una ficha que nace con su lote (una transformación), o null si ese estado admite lotes.
     */
    public function newSheetError(mixed $status): ?string
    {
        return in_array($status, self::ALLOWED, true) ? null : 'La ficha nace con su lote: debe quedar En revisión o Aprobado.';
    }

    /**
     * Error al pasar un lote a Aprobado, o null si su ficha lo admite.
     */
    public function approvalError(mixed $sheet_id): ?string
    {
        $status = $this->blockedStatus($sheet_id);

        return $status ? "No se puede aprobar el lote: su ficha técnica está {$status}. Debe estar En revisión o Aprobado." : null;
    }

    /**
     * Error si el producto de la curva de un destino no es el de la ficha: NACIONAL y MEDELLIN llevan el producto de la ficha;
     * STARA, uno de sus productos STARA.
     */
    public function productError(?TechnicalSheet $sheet, mixed $destination, mixed $product_id): ?string
    {
        if (! $sheet || ! is_string($destination) || $destination === '' || ! is_numeric($product_id)) {
            return null;
        }

        $right_product = $destination === 'STARA'
            ? $sheet->products->contains('id', (int) $product_id)
            : (int) $product_id === (int) $sheet->product_id;

        return $right_product ? null : "El producto no corresponde al destino $destination de la ficha técnica.";
    }

    /**
     * Error de la letra (corte) de un lote nuevo: no se repite en la ficha (contando los eliminados), el primero es A y cada
     * uno sigue al último creado.
     */
    public function newCutError(mixed $sheet_id, mixed $cut): ?string
    {
        $cut = mb_strtoupper(trim((string) $cut), 'UTF-8');

        if (! $sheet_id || $cut === '') {
            return null;
        }

        $same_sheet = ProductionOrder::withTrashed()->where('technical_sheet_id', $sheet_id);

        if ((clone $same_sheet)->where('cut', $cut)->exists()) {
            return 'Ya existe un lote con ese corte para esta referencia.';
        }

        $last = $same_sheet->orderByDesc('id')->first();

        if (! $last) {
            return $cut === 'A' ? null : 'El primer corte de esta ficha técnica debe ser A.';
        }

        $last_cut = mb_strtoupper(trim((string) $last->cut), 'UTF-8');

        if (! preg_match('/^[A-Y]$/', $last_cut)) {
            return 'No se pueden crear más lotes: el último lote de esta referencia es el Z.';
        }

        return $cut === chr(ord($last_cut) + 1) ? null : 'No es consecutivo.';
    }

    /**
     * Error de la cantidad de una pieza del lote: un número mayor que cero.
     */
    public function pieceQuantityError(mixed $quantity): ?string
    {
        return is_numeric($quantity) && $quantity > 0 ? null : 'La cantidad de la pieza debe ser un valor numérico mayor que cero.';
    }

    private function blockedStatus(mixed $sheet_id): ?string
    {
        $status = TechnicalSheet::where('id', $sheet_id)->value('status');

        return $status && ! in_array($status, self::ALLOWED, true) ? (self::LABELS[$status] ?? $status) : null;
    }
}
