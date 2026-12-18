<?php

namespace App\Http\Middleware;

use App\Services\ActiveHeadquarter;
use Closure;
use Illuminate\Http\Request;

/**
 * Resuelve la sede con la que trabaja el usuario en la petición.
 *
 * - Cabecera X-Kanri-Headquarter con el id de una sede: el usuario debe tener acceso a ella (403 si no).
 * - Cabecera con `all`: todas las sedes, solo con el permiso headquarters.all_access.
 * - Sin cabecera: la única sede del usuario; si tiene varias 422 pidiendo que indique cuál, y si no tiene ninguna 422.
 */
class ResolveHeadquarter
{
    public const HEADER = 'X-Kanri-Headquarter';

    public const ALL_PERMISSION = 'headquarters.all_access';

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $active = app(ActiveHeadquarter::class);
        $value = trim((string) $request->header(self::HEADER));

        if ($value === 'all') {
            if (! $user->hasPermissionTo(self::ALL_PERMISSION)) {
                return response()->json(['message' => 'No tienes permiso para trabajar con todas las sedes.'], 403);
            }

            $active->set(null, true);

            return $next($request);
        }

        $headquarters = $user->headquarters()->with('enterprise')->get();

        if ($value !== '') {
            $headquarter = ctype_digit($value) ? $headquarters->firstWhere('id', (int) $value) : null;

            if (! $headquarter) {
                return response()->json(['message' => 'No tienes acceso a la sede indicada.'], 403);
            }
        } else {
            $headquarter = $headquarters->count() === 1 ? $headquarters->first() : null;

            if (! $headquarter) {
                return response()->json([
                    'message' => $headquarters->isEmpty() ? 'No tienes ninguna sede asignada.' : 'Indica la sede con la que trabajas.',
                ], 422);
            }
        }

        $active->set($headquarter);

        return $next($request);
    }
}
