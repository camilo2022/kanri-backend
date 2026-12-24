<?php

namespace App\Traits;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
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

    /**
     * Última auditoría que dejó el registro en ese estado: quién lo pasó (`user`) y cuándo (`created_at`).
     */
    protected function status_audit_to(string $status): MorphOne
    {
        return $this->last_audit(fn (Builder $audits) => $audits->where('new_values->status', $status));
    }

    /**
     * Última auditoría que cumple la condición, con su usuario aunque esté inactivo.
     */
    protected function last_audit(Closure $condition): MorphOne
    {
        return $this->morphOne(Audit::class, 'auditable')
            ->ofMany(['id' => 'max'], $condition)
            ->select(['audits.id', 'audits.auditable_type', 'audits.auditable_id', 'audits.user_type', 'audits.user_id', 'audits.created_at'])
            ->with(['user' => fn (MorphTo $user) => $user->withTrashed()->with(['employee' => ['person']])]);
    }
}
