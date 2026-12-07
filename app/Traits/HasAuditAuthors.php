<?php

namespace App\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use OwenIt\Auditing\Models\Audit;

trait HasAuditAuthors
{
    /**
     * Usuario que creó el registro: el de la auditoría `created`. No hay columnas, la auditoría ya lo guarda.
     */
    public function created_by(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Audit::class, 'auditable_id', 'id', 'id', 'user_id')
            ->where('audits.auditable_type', static::class)
            ->where('audits.event', 'created')
            ->where('audits.user_type', User::class)
            ->withTrashed();
    }

    /**
     * Último usuario que lo modificó: el de la auditoría `updated` más reciente.
     */
    public function updated_by(): HasOneThrough
    {
        return $this->hasOneThrough(User::class, Audit::class, 'auditable_id', 'id', 'id', 'user_id')
            ->where('audits.auditable_type', static::class)
            ->where('audits.event', 'updated')
            ->where('audits.user_type', User::class)
            ->orderByDesc('audits.id')
            ->withTrashed();
    }
}
