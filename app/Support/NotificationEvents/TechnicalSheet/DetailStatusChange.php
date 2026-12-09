<?php

namespace App\Support\NotificationEvents\TechnicalSheet;

use App\Models\Process;
use App\Models\TechnicalSheet;
use App\Models\TechnicalSheetDetail;
use App\Support\NotificationEvents\NotificationEventHandler;

class DetailStatusChange extends NotificationEventHandler
{
    public function resolve(array $photo): ?array
    {
        $detail = TechnicalSheetDetail::with(['model'])->find($photo['id']);

        if (! $detail || $detail->model_type !== Process::class) {
            return null;
        }

        $technical_sheet = TechnicalSheet::withTrashed()->find($detail->technical_sheet_id);

        if (! $technical_sheet) {
            return null;
        }

        return [
            'root' => $technical_sheet,
            'values' => [
                'status' => $photo['changes']['status']['new'],
            ],
            'path' => '/products?product='.$technical_sheet->product_id.'&action=edit_technical_sheet',
            'context' => [
                'technical_sheet' => $technical_sheet,
                'process' => $detail->model,
                'change' => [
                    'old' => $this->label($photo['changes']['status']['old']),
                    'new' => $this->label($photo['changes']['status']['new']),
                ],
                'user' => $this->actor($photo),
            ],
        ];
    }

    private function label(?string $status): ?string
    {
        return $status === TechnicalSheetDetail::REVIEW ? 'En revisión' : $status;
    }
}
