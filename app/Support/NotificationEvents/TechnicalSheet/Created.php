<?php

namespace App\Support\NotificationEvents\TechnicalSheet;

use App\Models\TechnicalSheet;
use App\Support\NotificationEvents\NotificationEventHandler;

class Created extends NotificationEventHandler
{
    public function resolve(array $photo): ?array
    {
        $technical_sheet = TechnicalSheet::find($photo['id']);

        if (! $technical_sheet) {
            return null;
        }

        $is_transformation = $technical_sheet->model_type === TechnicalSheet::class;

        return [
            'root' => $technical_sheet,
            'values' => [
                'origin' => $is_transformation ? 'transformation' : 'product',
            ],
            'path' => '/products?product='.$technical_sheet->product_id.'&action=edit_technical_sheet',
            'context' => [
                'technical_sheet' => $technical_sheet,
                'origin' => $is_transformation ? $technical_sheet->model : null,
                'user' => $this->actor($photo),
            ],
        ];
    }
}
