<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Notification extends Model
{
    public const PENDING = 'Pendiente';
    public const SENT = 'Enviada';
    public const FAILED = 'Fallida';

    /**
     * Cola propia de las notificaciones: los jobs y los eventos de Reverb van aquí y no a `default`. El worker (Supervisor)
     * la lee con `queue:work --queue=notification,default`.
     */
    public const QUEUE = 'notification';

    protected $table = 'notifications';

    protected $fillable = [
        'notification_type_id',
        'user_id',
        'title',
        'message',
        'path',
        'model_type',
        'model_id',
        'status',
        'sent_at',
        'read_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
    ];

    public static function statuses()
    {
        return [
            self::PENDING,
            self::SENT,
            self::FAILED,
        ];
    }

    public function notification_type(): BelongsTo
    {
        return $this->belongsTo(NotificationType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function model(): MorphTo
    {
        return $this->morphTo();
    }
}
