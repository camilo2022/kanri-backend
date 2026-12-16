<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ConsecutiveService
{
    public const ATTEMPTS = 3;

    /**
     * Guarda un documento nuevo con el consecutivo que da su procedimiento. El procedimiento solo lee el último número: si
     * otra persona guardó el mismo entre que se pidió y se guardó (índice único del consecutivo), se pide el siguiente y se
     * reintenta. Cualquier otro error, o agotar los intentos, se relanza.
     */
    public function save(Model $model, string $procedure): void
    {
        for ($attempt = 1; ; $attempt++) {
            $model->consecutive = DB::select("CALL $procedure()")[0]->consecutive;

            try {
                $model->save();

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= self::ATTEMPTS || ! str_contains($e->getMessage(), '_consecutive_unique')) {
                    throw $e;
                }
            }
        }
    }
}
