<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\AuthPushTokenRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Mcp\ActorResolver;
use App\Models\File;
use App\Models\Module;
use App\Models\Permission;
use App\Models\User;
use App\Support\LoginThrottle;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use OpenApi\Annotations as OA;

/**
 * @OA\Tag(
 *     name="Auth",
 *     description="Endpoints para gestionar la autenticación (inicio y cierre de sesión)"
 * )
 *
 * @OA\Schema(
 *     schema="AuthUser",
 *     description="Usuario autenticado, anidado y solo con lo que tiene asignado: `roles` (cada rol trae en `permissions` únicamente los permisos del rol que el usuario tiene) y `processes` (cada proceso trae en `subprocesses` los subprocesos que el usuario tiene, y cada subproceso trae en `operations` las operaciones que tiene). No trae `permissions`, `subprocesses` ni `operations` sueltos.",
 *     allOf={
 *         @OA\Schema(ref="#/components/schemas/User"),
 *         @OA\Schema(
 *
 *             @OA\Property(property="roles", type="array", description="Roles del usuario, cada uno con `permissions`: solo los permisos de ese rol que el usuario tiene.", @OA\Items(type="object")),
 *             @OA\Property(property="processes", type="array", description="Procesos asignados (con `pivot`), cada uno con `subprocesses` y cada subproceso con `operations`: solo los que el usuario tiene. Un subproceso u operación asignado sin su proceso o subproceso padre no aparece.", @OA\Items(ref="#/components/schemas/Subitem"))
 *         )
 *     }
 * )
 *
 * @OA\Schema(
 *     schema="LoginRequest",
 *     type="object",
 *     required={"username", "password"},
 *
 *     @OA\Property(property="username", type="string", example="lauragomezr", description="Nombre de usuario, con o sin @"),
 *     @OA\Property(property="password", type="string", format="password", example="Calidad2026*")
 * )
 *
 * @OA\Schema(
 *     schema="LoginResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="user", ref="#/components/schemas/AuthUser"),
 *         @OA\Property(property="token", type="string", description="Token de Sanctum en texto plano. Se muestra una sola vez y no caduca.", example="15|Xk9pQ2vR7mT4wL8nB3cY6hJ1dF5gS0aZ2eU7iO9p")
 *     ),
 *     @OA\Property(property="message", type="string", example="Autenticación exitosa"),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="AuthProfileResponse",
 *     type="object",
 *
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(
 *             property="user",
 *             description="Además de lo de `AuthUser`, el empleado trae `person.gender`, `person.blood_type`, `position.area`, `risk_manager`, `health_entity`, `pension_fund` y `compensation_fund`. Cada permiso de `roles.permissions` trae `videos`: los archivos de sus videos de guía (lista vacía si no tiene).",
 *             allOf={@OA\Schema(ref="#/components/schemas/AuthUser")}
 *         ),
 *         @OA\Property(
 *             property="navegation",
 *             type="array",
 *             description="Menú del usuario: módulos con solo los submódulos cuyo permiso tiene asignado directamente.",
 *
 *             @OA\Items(ref="#/components/schemas/Module")
 *         )
 *     ),
 *
 *     @OA\Property(property="message", type="string", example="Usuario obtenido"),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 */
class AuthController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Post(
     *     path="/auth/login",
     *     tags={"Auth"},
     *     summary="Iniciar sesión",
     *     description="Devuelve el usuario y un token nuevo, que se envía en `Authorization: Bearer <token>` (botón Authorize). Cada inicio de sesión crea su propio token: las sesiones abiertas en otros equipos (web, app móvil) siguen activas. No requiere token.",
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(ref="#/components/schemas/LoginRequest")
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Autenticación exitosa",
     *
     *         @OA\JsonContent(ref="#/components/schemas/LoginResponse")
     *     ),
     *
     *     @OA\Response(
     *         response=404,
     *         description="No existe un usuario con ese nombre de usuario.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse",
     *             example={"error": {"message": "No se encontraron resultados para la búsqueda.", "error": "No query results for model [App\Models\User]."}}
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos (formato de error de validación) o contraseña incorrecta (formato `error`).",
     *
     *         @OA\JsonContent(
     *             oneOf={
     *
     *                 @OA\Schema(ref="#/components/schemas/ValidationErrorResponse"),
     *                 @OA\Schema(ref="#/components/schemas/ServerErrorResponse")
     *             },
     *
     *             @OA\Examples(
     *                 example="validacion",
     *                 summary="Datos inválidos",
     *                 value={"message": "Error de validación.", "attributes": {"username": "Nombre de usuario", "password": "Contraseña"}, "errors": {"username": {"Es obligatorio."}}}
     *             ),
     *             @OA\Examples(
     *                 example="contrasena",
     *                 summary="Contraseña incorrecta",
     *                 value={"error": {"message": "Contraseña inválida. Asegúrate de escribirla correctamente.", "error": "Credenciales incorrectas."}}
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function login(LoginRequest $request)
    {
        $username = ltrim(trim((string) $request->input('username')), '@');
        $throttle = new LoginThrottle('api');

        if ($block = $throttle->blocked($username, $request->ip())) {
            return $this->errorResponse(
                [
                    'message' => $block['message'],
                    'error' => $block['detail'],
                ],
                429
            )->header('Retry-After', $block['seconds']);
        }

        try {
            $user = User::with(['employee' => ['person']])->where('username', $username)->first();

            if (! $user || ! Hash::check($request->input('password'), $user->password)) {
                $throttle->fail($username, $request->ip());

                return $this->errorResponse(
                    [
                        'message' => 'Usuario o contraseña incorrectos. Verifica tus datos e inténtalo de nuevo.',
                        'error' => 'Credenciales incorrectas.',
                    ],
                    422
                );
            }

            $throttle->succeed($username, $request->ip());

            $token = $user->createToken('auth_token')->plainTextToken;

            return $this->successResponse(
                [
                    'user' => $user,
                    'token' => $token,
                ],
                'Autenticación exitosa',
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * @OA\Get(
     *     path="/auth/user",
     *     tags={"Auth"},
     *     summary="Obtener el usuario autenticado y su menú",
     *     description="Perfil completo del dueño del token y los módulos/submódulos que puede ver.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Usuario obtenido",
     *
     *         @OA\JsonContent(ref="#/components/schemas/AuthProfileResponse")
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function user()
    {
        try {
            $user = Auth::user();

            $user->load([
                'employee' => ['person' => ['gender', 'blood_type', 'phone_country'], 'position' => ['area'], 'risk_manager', 'health_entity', 'pension_fund', 'compensation_fund'],
                'roles' => ['permissions'],
                'permissions',
                'processes',
                'subprocesses' => ['process'],
                'operations' => ['subprocess'],
            ]);

            $permission_ids = $user->permissions->modelKeys();

            // Videos de guía de cada permiso. Los permisos de los roles son del modelo de spatie, que no tiene la relación
            // `videos` de App\Models\Permission: se buscan los archivos aparte y se le ponen a cada permiso
            $videos = File::where('model_type', Permission::class)
                ->whereIn('model_id', $permission_ids)
                ->where('file_type_id', 2)
                ->where('file_subtype_id', 13)
                ->orderBy('name')
                ->get()
                ->groupBy('model_id');

            foreach ($user->roles as $role) {
                $role->setRelation('permissions', $role->permissions->whereIn('id', $permission_ids)->values());

                foreach ($role->permissions as $permission) {
                    $permission->setRelation('videos', $videos->get($permission->id, collect())->values());
                }
            }

            foreach ($user->processes as $process) {
                $subprocesses = $user->subprocesses->filter(fn ($subprocess) => $subprocess->process->contains('id', $process->id))->values();

                foreach ($subprocesses as $subprocess) {
                    $subprocess->setRelation('operations', $user->operations->filter(fn ($operation) => $operation->subprocess->contains('id', $subprocess->id))->values());
                }

                $process->setRelation('subprocesses', $subprocesses);
            }

            foreach ($user->subprocesses as $subprocess) {
                $subprocess->unsetRelation('process');
            }

            foreach ($user->operations as $operation) {
                $operation->unsetRelation('subprocess');
            }

            $user->unsetRelation('permissions');
            $user->unsetRelation('subprocesses');
            $user->unsetRelation('operations');

            $navegation = Module::with(['submodules' => fn ($query) => $query->whereIn('permission_id', $permission_ids)->orderBy('id')])
                ->where(fn ($query) => $query
                    ->where(fn ($folder) => $folder->where('has_submodules', true)->whereHas('submodules', fn ($submodules) => $submodules->whereIn('permission_id', $permission_ids)))
                    ->orWhere(fn ($page) => $page->where('has_submodules', false)->whereIn('permission_id', $permission_ids)))
                ->orderBy('id')
                ->get();

            foreach ($navegation->where('has_submodules', false) as $module) {
                $module->unsetRelation('submodules');
            }

            return $this->successResponse(
                [
                    'user' => $user,
                    'navegation' => $navegation,
                ],
                'Usuario obtenido',
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * @OA\Put(
     *     path="/auth/push_token",
     *     tags={"Auth"},
     *     summary="Registrar el celular para las notificaciones push",
     *     description="Guarda el token de Expo del celular en la sesión con la que se hace la petición (cada sesión es un celular o un navegador). Cerrar sesión borra el token con la sesión. Si el mismo token estaba en otra sesión, se le quita a esa otra para que el aviso no llegue a la persona equivocada. No pide permiso: cualquier usuario con sesión registra su propio celular.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"push_token", "platform"},
     *
     *             @OA\Property(property="push_token", type="string", example="ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]"),
     *             @OA\Property(property="platform", type="string", enum={"android", "ios"}, example="android")
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Celular registrado.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="data", type="object", @OA\Property(property="platform", type="string", example="android")),
     *             @OA\Property(property="message", type="string", example="Celular registrado para las notificaciones."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Error de validación.",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"push_token": "Token de notificaciones del celular"},
     *                 "errors": {"push_token": {"El token de notificaciones no es válido."}}
     *             }
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function push_token(AuthPushTokenRequest $request)
    {
        try {
            $access_token = $request->user()->currentAccessToken();

            PersonalAccessToken::where('push_token', $request->input('push_token'))
                ->where('id', '!=', $access_token->id)
                ->update(['push_token' => null, 'push_platform' => null]);

            $access_token->forceFill([
                'push_token' => $request->input('push_token'),
                'push_platform' => $request->input('platform'),
            ])->save();

            return $this->successResponse(
                ['platform' => $request->input('platform')],
                'Celular registrado para las notificaciones.',
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }

    /**
     * @OA\Post(
     *     path="/auth/logout",
     *     tags={"Auth"},
     *     summary="Cerrar sesión",
     *     description="Borra solo el token con el que se hace la petición: cierra la sesión en este equipo; las de otros equipos siguen activas.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Response(
     *         response=200,
     *         description="Cierre de sesión exitoso. `user` llega sin relaciones.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="user",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=15),
     *                     @OA\Property(property="employee_id", type="integer", example=42),
     *                     @OA\Property(property="username", type="string", example="lauragomezr"),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-05-14T09:50:00.000000Z"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-05-14T09:50:00.000000Z"),
     *                     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Cierre de sesión exitoso"),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function logout()
    {
        try {
            $user = Auth::user();
            $user->currentAccessToken()->delete();
            $user->tokens()->where('name', ActorResolver::KEY_NAME)->delete();

            return $this->successResponse(
                [
                    'user' => $user,
                ],
                'Cierre de sesión exitoso',
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                [
                    'message' => $this->getMessage(class_basename($e)),
                    'error' => $e->getMessage(),
                ],
                $this->getCode(class_basename($e))
            );
        }
    }
}
