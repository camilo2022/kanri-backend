<?php

namespace App\Traits;

use App\Models\Headquarter;
use App\Services\ActiveHeadquarter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Para los modelos con columna headquarter_id: las consultas se limitan a la sede activa de la petición y los
 * registros nuevos nacen en ella. Si la petición trabaja con todas las sedes (o no pasó por el middleware
 * ResolveHeadquarter, por ejemplo en comandos o colas) no se filtra.
 */
trait BelongsToHeadquarter
{
    protected static function bootBelongsToHeadquarter(): void
    {
        static::addGlobalScope('headquarter', function (Builder $builder) {
            $active = app(ActiveHeadquarter::class);

            if ($active->id()) {
                $builder->where($builder->getModel()->qualifyColumn('headquarter_id'), $active->id());
            }
        });

        static::creating(function ($model) {
            $id = app(ActiveHeadquarter::class)->id();

            if ($id && empty($model->headquarter_id)) {
                $model->headquarter_id = $id;
            }
        });
    }

    public function headquarter(): BelongsTo
    {
        return $this->belongsTo(Headquarter::class)->withTrashed();
    }
}
