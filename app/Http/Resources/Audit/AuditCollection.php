<?php

namespace App\Http\Resources\Audit;

use App\Support\AuditChanges;
use App\Support\AuditResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Resources\Json\ResourceCollection;

class AuditCollection extends ResourceCollection
{
    private const KEEP_WITHOUT_CHANGES = ['created', 'deleted', 'restored'];

    private const UNITS = 'Unidades';

    private const ACTIVE = 'Activo';

    private const INACTIVE = 'Inactivo';

    public function toArray($request)
    {
        $resolved = AuditResolver::forAudits($this->collection);
        $names = $this->recordNames();

        return [
            'audits' => $this->collection->map(function ($audit) use ($resolved, $names) {
                $first_click = $audit->getRelationValue('first_click');
                $changes = $first_click
                    ? [
                        'old' => [self::UNITS => AuditChanges::producedUnits($first_click->old_values)],
                        'new' => [self::UNITS => AuditChanges::producedUnits($audit->new_values)],
                    ]
                    : AuditChanges::of($audit, $resolved[$audit->id] ?? []);
                $event = $first_click ? 'units' : $audit->event;
                if (in_array($event, ['deleted', 'restored'], true) && $this->isSoftDeleted($audit->auditable_type)) {
                    $deactivated = $event === 'deleted';
                    $event = $deactivated ? 'deactivated' : 'activated';
                    $changes = [
                        'old' => ['status' => $deactivated ? self::ACTIVE : self::INACTIVE],
                        'new' => ['status' => $deactivated ? self::INACTIVE : self::ACTIVE],
                    ];
                }
                if (! $changes['old'] && ! $changes['new'] && ! in_array($audit->event, self::KEEP_WITHOUT_CHANGES, true)) {
                    return null;
                }
                $person = $audit->user?->employee?->person;

                return [
                    'id' => $audit->id,
                    'event' => $event,
                    'clicks' => $first_click ? $audit->clicks : null,
                    'started_at' => $first_click ? Carbon::parse($first_click->created_at)->format('Y-m-d H:i:s') : null,
                    'record' => $names[$audit->auditable_type][$audit->auditable_id] ?? null,
                    'user' => $person ? trim($person->names.' '.$person->last_names) : ($audit->user?->email ?? 'Sistema'),
                    'url' => $audit->url,
                    'ip_address' => $audit->ip_address,
                    'user_agent' => $audit->user_agent,
                    'origin' => $audit->origin,
                    'old_values' => (object) $changes['old'],
                    'new_values' => (object) $changes['new'],
                    'created_at' => Carbon::parse($audit->created_at)->format('Y-m-d H:i:s'),
                ];
            })->filter()->values(),
            'meta' => [
                'pagination' => [
                    'total' => $this->total(),
                    'count' => $this->count(),
                    'per_page' => $this->perPage(),
                    'current_page' => $this->currentPage(),
                    'total_pages' => $this->lastPage(),
                ],
            ],
        ];
    }

    private function isSoftDeleted(string $type): bool
    {
        return class_exists($type) && in_array(SoftDeletes::class, class_uses_recursive($type), true);
    }

    /** @return array<string, array<int, string>> tipo => [id => nombre del registro] */
    private function recordNames(): array
    {
        return $this->collection->groupBy('auditable_type')
            ->map(fn ($audits, $type) => AuditResolver::labelsOf($type, $audits->pluck('auditable_id')->unique()->values()->all()))
            ->all();
    }
}
