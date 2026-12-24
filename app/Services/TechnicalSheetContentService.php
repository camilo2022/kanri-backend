<?php

namespace App\Services;

use App\Models\Operation;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;

/**
 * Lo que una ficha técnica puede llevar: cada insumo es un insumo y cada proceso es un proceso, subproceso u operación del
 * tipo que dice ser. Uno desactivado solo se acepta si la ficha ya lo tenía. La tipología solo va en un proceso y es una de
 * las suyas.
 */
class TechnicalSheetContentService
{
    private const DETAIL_TYPES = [Process::class, Subprocess::class, Operation::class];

    /**
     * Errores de los procesos y los insumos que llegan: [llave del campo => mensaje]. $sheet es la ficha que ya los tenía
     * (la que se edita, o la de origen en una transformación) y $prefix, dónde vienen en el envío.
     */
    public function errors(mixed $details, mixed $supplies, ?TechnicalSheet $sheet, string $prefix = ''): array
    {
        return $this->detailErrors($details, $sheet, $prefix.'technical_sheet_details') + $this->supplyErrors($supplies, $sheet, $prefix.'supplies');
    }

    private function detailErrors(mixed $details, ?TechnicalSheet $sheet, string $key): array
    {
        if (! is_array($details)) {
            return [];
        }

        $errors = [];
        $stored = $sheet
            ? TechnicalSheetDetail::with(['typology'])->where('technical_sheet_id', $sheet->id)->get()->toBase()
                ->mapWithKeys(fn ($detail) => [$detail->model_type.':'.$detail->model_id => $detail->typology->first()?->id])->all()
            : [];

        foreach ($details as $index => $detail) {
            $type = is_array($detail) ? ($detail['model_type'] ?? null) : null;
            $id = is_array($detail) ? ($detail['model_id'] ?? null) : null;

            if (! in_array($type, self::DETAIL_TYPES, true)) {
                $errors["$key.$index.model_type"] = __('validation.exists');

                continue;
            }

            $model = is_numeric($id) ? $type::withTrashed()->find($id) : null;

            if (! $model || ($model->trashed() && ! array_key_exists($type.':'.$model->id, $stored))) {
                $errors["$key.$index.model_id"] = __('validation.exists');

                continue;
            }

            // La tipología es una de las de ese proceso (activa), o la que ese proceso ya tenía en la ficha
            $typology_id = $detail['typology'] ?? null;

            if (is_numeric($typology_id) && (int) $typology_id !== (int) ($stored[$type.':'.$model->id] ?? null)
                && ! ($type === Process::class && $model->typologies()->whereKey($typology_id)->exists())) {
                $errors["$key.$index.typology"] = __('validation.exists');
            }
        }

        return $errors;
    }

    private function supplyErrors(mixed $supplies, ?TechnicalSheet $sheet, string $key): array
    {
        if (! is_array($supplies)) {
            return [];
        }

        $errors = [];
        $stored = $sheet ? $sheet->supplies()->pluck('subitems.id')->all() : [];
        $found = Supply::withTrashed()->whereKey(array_filter($supplies, 'is_numeric'))->get()->keyBy('id');

        foreach ($supplies as $index => $id) {
            $supply = is_numeric($id) ? $found->get((int) $id) : null;

            if (! $supply || ($supply->trashed() && ! in_array($supply->id, $stored, true))) {
                $errors["$key.$index"] = __('validation.exists');
            }
        }

        return $errors;
    }
}
