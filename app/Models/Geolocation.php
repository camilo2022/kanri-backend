<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Punto GPS de un empleado (entrada, salida o seguimiento). Son muchos registros por día, por eso no se audita ni se
 * desactiva, y tampoco se borran.
 */
class Geolocation extends Model
{
    public const ENTRY = 'Entrada';

    public const EXIT = 'Salida';

    public const TRACKING = 'Seguimiento';

    public const UPDATED_AT = null;

    protected $table = 'geolocations';

    protected $fillable = [
        'employee_id',
        'type',
        'latitude',
        'longitude',
        'accuracy',
        'recorded_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'recorded_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public static function sortable_columns(): array
    {
        return [
            'id' => 'id',
            'type' => 'type',
            'recorded_at' => 'recorded_at',
            'created_at' => 'created_at',
        ];
    }

    public static function types()
    {
        return [
            self::ENTRY,
            self::EXIT,
            self::TRACKING,
        ];
    }
}
