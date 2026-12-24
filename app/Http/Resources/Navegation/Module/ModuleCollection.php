<?php

namespace App\Http\Resources\Navegation\Module;

use App\Models\Module;
use App\Support\AuditResolver;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Carbon;

class ModuleCollection extends ResourceCollection
{
    public function toArray($request)
    {
        $audited = AuditResolver::auditedIds(Module::class, $this->collection->pluck('id')->all());

        return [
            'modules' => $this->collection->map(function ($module) use ($audited) {
                return [
                    'id' => $module->id,
                    'has_audits' => isset($audited[$module->id]),
                    'name' => $module->name,
                    'icon' => $module->icon,
                    'has_submodules' => $module->has_submodules,
                    'url' => $module->url,
                    'permission_id' => $module->permission_id,
                    'permission' => $module->permission,
                    'created_at' => $this->formatDate($module->created_at),
                    'updated_at' => $this->formatDate($module->updated_at),
                    'deleted_at' => $this->formatDate($module->deleted_at),
                    'submodules' => $module->submodules,
                ];
            }),
            'meta' => [
                'pagination' => $this->paginationMeta(),
            ],
        ];
    }

    protected function formatDate($date, $format = 'Y-m-d H:i:s')
    {
        return $date ? Carbon::parse($date)->format($format) : null;
    }

    protected function paginationMeta()
    {
        return [
            'total' => $this->total(),
            'count' => $this->count(),
            'per_page' => $this->perPage(),
            'current_page' => $this->currentPage(),
            'total_pages' => $this->lastPage(),
        ];
    }
}
