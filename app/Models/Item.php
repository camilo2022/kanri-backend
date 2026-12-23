<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable as Auditing;
use OwenIt\Auditing\Contracts\Auditable;

class Item extends Model implements Auditable
{
    use Auditing;

    protected $auditInclude = [
        'settings',
    ];

    protected $casts = [
        'settings' => 'object'
    ];
}
