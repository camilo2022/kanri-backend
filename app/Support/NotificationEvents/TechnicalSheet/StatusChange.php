<?php

namespace App\Support\NotificationEvents\TechnicalSheet;

use App\Models\TechnicalSheet;
use App\Support\NotificationEvents\NotificationEventHandler;

class StatusChange extends NotificationEventHandler
{
    public function resolve(array $photo): ?array
    {
        $technical_sheet = TechnicalSheet::withTrashed()->find($photo['id']);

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
        return match ($status) {
            TechnicalSheet::REVIEW => 'En revisión',
            TechnicalSheet::APPROVED => 'Aprobada',
            TechnicalSheet::CANCELLED => 'Cancelada',
            default => $status,
        };
    }
}
