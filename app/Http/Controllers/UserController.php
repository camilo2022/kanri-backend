<?php

namespace App\Http\Controllers;

use App\Http\Requests\User\UserAllRequest;
use App\Http\Requests\User\UserAuthorizationAssignRequest;
use App\Http\Requests\User\UserAuthorizationRemoveRequest;
use App\Http\Requests\User\UserDeleteRequest;
use App\Http\Requests\User\UserFindRequest;
use App\Http\Requests\User\UserTrademarkAssignRequest;
use App\Http\Requests\User\UserTrademarkRemoveRequest;
use App\Http\Requests\User\UserZoningAssignRequest;
use App\Http\Requests\User\UserZoningRemoveRequest;
use App\Http\Requests\User\UserHeadquarterAssignRequest;
use App\Http\Requests\User\UserHeadquarterRemoveRequest;
use App\Http\Requests\User\UserRestoreRequest;
use App\Http\Requests\User\UserStoreRequest;
use App\Http\Requests\User\UserUpdateRequest;
use App\Http\Requests\User\UserWorkflowAssignRequest;
use App\Http\Requests\User\UserWorkflowRemoveRequest;
use App\Http\Resources\User\UserCollection;
use App\Http\Resources\User\UserResource;
use App\Models\Employee;
use App\Models\Operation;
use App\Models\Permission;
use App\Models\Process;
use App\Models\Subprocess;
use App\Models\Subzone;
use App\Models\User;
use App\Models\Zone;
use App\Services\UserHeadquarterService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * @OA\Tag(
 *     name="Users",
 *     description="Endpoints para gestionar usuarios"
 * )
 *
 * @OA\PathItem(
 *     path="/users",
 *     description="Rutas de gestión de usuarios"
 * )
 *
 * @OA\Schema(
 *     schema="User",
 *     type="object",
 *
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time"),
 *     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true),
 *     @OA\Property(
 *         property="employee",
 *         type="object",
 *         @OA\Property(property="id", type="integer", example=1),
 *         @OA\Property(property="employee_id", type="integer", example=1),
 *         @OA\Property(property="person_id", type="integer", example=1),
 *         @OA\Property(property="position_id", type="integer", example=2),
 *         @OA\Property(property="risk_manager_id", type="integer", example=5),
 *         @OA\Property(property="health_entity_id", type="integer", example=6),
 *         @OA\Property(property="pension_fund_id", type="integer", example=7),
 *         @OA\Property(property="compensation_fund_id", type="integer", example=8),
 *         @OA\Property(property="start_date", type="string", format="date-time", example="2026-03-30 00:00:00"),
 *         @OA\Property(property="end_date", type="string", format="date-time", nullable=true, example=null),
 *         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
 *         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
 *         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null),
 *         @OA\Property(
 *             property="position",
 *             ref="#/components/schemas/Position"
 *         ),
 *         @OA\Property(
 *             property="person",
 *             type="object",
 *             @OA\Property(property="id", type="integer", example=1),
 *             @OA\Property(property="document", type="string", example="0000000000"),
 *             @OA\Property(property="names", type="string", example="Super"),
 *             @OA\Property(property="last_names", type="string", example="Admin"),
 *             @OA\Property(property="gender_id", type="integer", example=15),
 *             @OA\Property(property="birth_date", type="string", format="date", example="1990-01-01"),
 *             @OA\Property(property="blood_type_id", type="integer", example=16),
 *             @OA\Property(property="address", type="string", example="Dirección principal"),
 *             @OA\Property(property="phone", type="string", example="0000000000"),
 *             @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
 *             @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-31T15:37:40.000000Z"),
 *             @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
 *         )
 *     ),
 *     @OA\Property(
 *         property="roles",
 *         type="array",
 *
 *         @OA\Items(
 *             allOf={
 *
 *                  @OA\Schema(ref="#/components/schemas/Role"),
 *                  @OA\Schema(
 *
 *                      @OA\Property(
 *                          property="pivot",
 *                          type="object",
 *                          @OA\Property(property="model_type", type="string", example="App\\Models\\User"),
 *                          @OA\Property(property="model_id", type="integer", example=1),
 *                          @OA\Property(property="role_id", type="integer", example=1)
 *                      )
 *                  )
 *             }
 *         )
 *     ),
 *     @OA\Property(
 *         property="permissions",
 *         type="array",
 *
 *         @OA\Items(
 *             allOf={
 *
 *                  @OA\Schema(ref="#/components/schemas/Permission"),
 *                  @OA\Schema(
 *
 *                      @OA\Property(
 *                          property="pivot",
 *                          type="object",
 *                          @OA\Property(property="model_type", type="string", example="App\\Models\\User"),
 *                          @OA\Property(property="model_id", type="integer", example=1),
 *                          @OA\Property(property="role_id", type="integer", example=1)
 *                      )
 *                  )
 *             }
 *         )
 *     )
 * )
 */
class UserController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/users/all",
     *     tags={"Users"},
     *     summary="Listar los usuarios",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="search",
     *         in="query",
     *         description="Filtro de Busqueda.",
     *         required=false,
     *
     *         @OA\Schema(type="string", example="juan")
     *     ),
     *
     *     @OA\Parameter(
     *         name="column",
     *         in="query",
     *         description="Columna a ordenar.",
     *         required=false,
     *
     *         @OA\Schema(type="string", enum={"id","username","created_at", "updated_at"}, example="username")
     *     ),
     *
     *     @OA\Parameter(
     *         name="dir",
     *         in="query",
     *         description="Dirección de ordenamiento.",
     *         required=false,
     *
     *         @OA\Schema(type="string", enum={"asc","desc"}, example="asc")
     *     ),
     *
     *     @OA\Parameter(
     *         name="per_page",
     *         in="query",
     *         description="Registros por página.",
     *         required=false,
     *
     *         @OA\Schema(type="integer", example=10)
     *     ),
     *
     *     @OA\Parameter(
     *         name="with_trashed",
     *         in="query",
     *         description="Registros inactivos.",
     *         required=false,
     *
     *         @OA\Schema(type="boolean", example=true)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Lista de usuarios cargada con éxito",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property= "users",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/User")
     *                 ),
     *
     *                 @OA\Property(
     *                     property="meta",
     *                     type="object",
     *                     @OA\Property(
     *                         property="pagination",
     *                         type="object",
     *                         @OA\Property(property="total", type="integer", example=1),
     *                         @OA\Property(property="count", type="integer", example=1),
     *                         @OA\Property(property="per_page", type="integer", example=1),
     *                         @OA\Property(property="current_page", type="integer", example=1),
     *                         @OA\Property(property="total_pages", type="integer", example=1)
     *                     )
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function all(UserAllRequest $request)
    {
        try {
            $users = User::with(['employee' => ['person' => ['photo'], 'position' => ['area']], 'roles', 'permissions', 'headquarters', 'zones', 'subzones', 'trademarks'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $users = $users->paginate($request->integer('per_page', $users->count()), ['*'], 'page', $request->integer('page', 1));

            return $this->successResponse(
                new UserCollection($users),
                $this->getMessage('Success'),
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
     *     path="/users/find/{id}",
     *     tags={"Users"},
     *     summary="Obtener un usuario específico",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Usuario obtenido correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                   property="user",
     *                   ref="#/components/schemas/User"
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Identificador de usuario no registrado.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example="Identificador del usuario")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="No hay ningún registro.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function find(UserFindRequest $request, $id)
    {
        try {
            $user = User::with(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks'])
                ->findOrFail($id);

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     *     path="/users/store",
     *     tags={"Users"},
     *     summary="Crear un usuario",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"employee_id","password","password_confirmation"},
     *
     *             @OA\Property(
     *                 property="employee_id",
     *                 type="string",
     *                 example="1",
     *                 description="Empleado"
     *             ),
     *             @OA\Property(
     *                 property="password",
     *                 type="string",
     *                 format="password",
     *                 example="Contrasena12!",
     *                 description="Contraseña del usuario"
     *              ),
     *              @OA\Property(
     *                  property="password_confirmation",
     *                  type="string",
     *                  format="password",
     *                  example="Contrasena12!",
     *                  description="Confirmación contraseña del usuario"
     *              )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Usuario creado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property= "user",
     *                     type="object",
     *                     @OA\Property(property="employee_id", type="integer", example=1),
     *                     @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time"),
     *                     @OA\Property(property="created_at", type="string", format="date-time"),
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(
     *                         property="employee",
     *                         type="object",
     *                         @OA\Property(property="id", type="integer", example=1),
     *                         @OA\Property(property="person_id", type="integer", example=1),
     *                         @OA\Property(property="position_id", type="integer", example=2),
     *                         @OA\Property(property="risk_manager_id", type="integer", example=5),
     *                         @OA\Property(property="health_entity_id", type="integer", example=6),
     *                         @OA\Property(property="pension_fund_id", type="integer", example=7),
     *                         @OA\Property(property="compensation_fund_id", type="integer", example=8),
     *                         @OA\Property(property="start_date", type="string", format="date-time", example="2026-03-30 00:00:00"),
     *                         @OA\Property(property="end_date", type="string", format="date-time", nullable=true, example=null),
     *                         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null),
     *                         @OA\Property(
     *                             property="position",
     *                             ref="#/components/schemas/PositionWithRelations"
     *                         ),
     *                     )
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Contenido inválido.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="employee_id", type="string", example="Empleado"),
     *                 @OA\Property(property="password", type="string", example="Contraseña del usuario"),
     *                 @OA\Property(property="password_confirmation", type="string", example="Confirmación contraseña del usuario")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="employee_id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="Ya está registrado.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function store(UserStoreRequest $request)
    {
        try {
            $user = new User;
            $user->employee_id = $request->input('employee_id');
            // El nombre de usuario lo arma el procedimiento: nombres completos + inicial de cada apellido (2, 3… si existe)
            $user->username = DB::select('CALL generate_username(?)', [Employee::findOrFail($request->integer('employee_id'))->person_id])[0]->username;
            $user->password = Hash::make($request->input('password'));
            $user->save();

            $user->load(['employee' => ['position' => ['area', 'roles', 'permissions']]]);
            $user->syncRoles($user->employee->position->roles);
            $user->syncPermissions($user->employee->position->permissions);

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
                201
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
     *     path="/users/update/{id}",
     *     tags={"Users"},
     *     summary="Editar un usuario específico",
     *     description="Edición parcial: todo es opcional y solo se actualiza lo que se envía. `employee_id` no se puede vaciar (el usuario siempre tiene un empleado) y cambiarlo no regenera el nombre de usuario ni vuelve a sincronizar sus roles y permisos desde el cargo. La contraseña nunca cambia ni se borra por no llegar: solo se cambia si se envía una nueva distinta de la actual (con su confirmación), y entonces se cierran las sesiones del usuario; una contraseña igual a la actual cuenta como no enviada. Si no se envía ningún campo, o si todo es igual a lo guardado, responde 422 bajo la llave `fields`.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"employee_id","password","password_confirmation"},
     *
     *             @OA\Property(
     *                 property="employee_id",
     *                 type="string",
     *                 example="1",
     *                 description="Empleado"
     *             ),
     *             @OA\Property(
     *                 property="password",
     *                 type="string",
     *                 format="password",
     *                 example="Contrasena12!",
     *                 description="Contraseña del usuario"
     *              ),
     *              @OA\Property(
     *                  property="password_confirmation",
     *                  type="string",
     *                  format="password",
     *                  example="Contrasena12!",
     *                  description="Confirmación contraseña del usuario"
     *              )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Información del usuario actualizada correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property= "user",
     *                     type="array",
     *
     *                     @OA\Items(
     *                         type="object",
     *
     *                         @OA\Property(property="id", type="integer", example=2),
     *                         @OA\Property(property="employee_id", type="integer", example=4),
     *                         @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true)
     *                     )
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *      @OA\Response(
     *         response=422,
     *         description="Contenido inválido.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="employee_id", type="string", example="Empleado"),
     *                 @OA\Property(property="password", type="string", example="Contraseña del usuario"),
     *                 @OA\Property(property="password_confirmation", type="string", example="Confirmación contraseña del usuario")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="employee_id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="Ya está registrado.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function update(UserUpdateRequest $request, $id)
    {
        try {
            $user = User::findorFail($id);

            if ($request->has('employee_id')) {
                $user->employee_id = $request->integer('employee_id');
            }

            // La contraseña solo cambia si se escribe una nueva distinta de la actual (nunca se borra por no llegar)
            if ($request->boolean('change_password')) {
                $user->password = Hash::make($request->input('password'));
            }
            $user->save();

            if ($request->boolean('change_password')) {
                $user->tokens()->delete();
            }

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     * @OA\Delete(
     *     path="/users/delete/{id}",
     *     tags={"Users"},
     *     summary="Desactivar un usuario específico",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Usuario eliminado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property= "user",
     *                     type="array",
     *
     *                     @OA\Items(
     *                         type="object",
     *
     *                         @OA\Property(property="id", type="integer", example=14),
     *                         @OA\Property(property="employee_id", type="integer", example=1),
     *                         @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
     *                         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                         @OA\Property(property="deleted_at", type="string", format="date-time", example="2026-03-12 20:01:03")
     *                     ),
     *                 ),
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Identificador de usuario no registrado.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example="Identificador del usuario")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="No hay ningún registro.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function delete(UserDeleteRequest $request, $id)
    {
        try {
            // Conserva roles y permisos: al activarlo vuelve como estaba (desactivado no puede entrar)
            $user = User::findOrFail($id);
            $user->tokens()->delete();
            $user->delete();

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     * @OA\Patch(
     *     path="/users/restore/{id}",
     *     tags={"Users"},
     *     summary="Activar un usuario específico",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *    @OA\Response(
     *         response=200,
     *         description="Usuario creado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property= "user",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="employee_id", type="integer", example=1),
     *                     @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time"),
     *                     @OA\Property(property="created_at", type="string", format="date-time"),
     *                     @OA\Property(
     *                         property="employee",
     *                         type="object",
     *                         @OA\Property(property="id", type="integer", example=1),
     *                         @OA\Property(property="person_id", type="integer", example=1),
     *                         @OA\Property(property="position_id", type="integer", example=2),
     *                         @OA\Property(property="risk_manager_id", type="integer", example=5),
     *                         @OA\Property(property="health_entity_id", type="integer", example=6),
     *                         @OA\Property(property="pension_fund_id", type="integer", example=7),
     *                         @OA\Property(property="compensation_fund_id", type="integer", example=8),
     *                         @OA\Property(property="start_date", type="string", format="date-time", example="2026-03-30 00:00:00"),
     *                         @OA\Property(property="end_date", type="string", format="date-time", nullable=true, example=null),
     *                         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null),
     *                         @OA\Property(
     *                             property="position",
     *                             ref="#/components/schemas/PositionWithRelations"
     *                         ),
     *                     )
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Identificador de usuario no registrado.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example="Identificador del usuario")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="No hay ningún registro.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function restore(UserRestoreRequest $request, $id)
    {
        try {
            $user = User::withTrashed()->findOrFail($id);
            $user->restore();

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     *     path="/users/authorization/assign/{id}",
     *     tags={"Users"},
     *     summary="Asignar un permiso a un usuario específio",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="query",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"permission_id"},
     *
     *             @OA\Property(
     *                 property="permission_id",
     *                 type="integer",
     *                 example=1,
     *                 description="Identificador del Permiso"
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Permiso asignado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                   property="user",
     *                   ref="#/components/schemas/User"
     *                 )
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Contenido inválido.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example="Identificador del usuario"),
     *                 @OA\Property(property="permission_id", type="string", example="Identificador del permiso"),
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example= "No hay ningún registro.")
     *                 ),
     *
     *                 @OA\Property(
     *                     property="permission_id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example= "No hay ningún registro.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function assign_authorization(UserAuthorizationAssignRequest $request, $id)
    {
        try {
            $permission = Permission::findOrFail($request->integer('permission_id'));
            $user = User::findOrFail($id);

            $user->givePermissionTo($permission);

            if (! $user->hasRole($permission->roles)) {
                $user->assignRole($permission->roles);
            }

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions']);

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     *     path="/users/authorization/remove/{id}",
     *     tags={"Users"},
     *     summary="Remover un permiso a un usuario específico",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="query",
     *         description="Identificador del usuario",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"permission_id"},
     *
     *             @OA\Property(
     *                 property="permission_id",
     *                 type="integer",
     *                 example=1,
     *                 description="Identificador del Permiso"
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Permiso removido correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="id", type="integer", example=1),
     *                 @OA\Property(property="username", type="string", example="juancarlospg", description="Generado por el procedimiento generate_username; en pantalla se muestra con @"),
     *                 @OA\Property(property="created_at", type="string", format="date-time"),
     *                 @OA\Property(property="updated_at", type="string", format="date-time"),
     *                 @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true),
     *                 @OA\Property(
     *                     property="roles",
     *                     type="array",
     *
     *                     @OA\Items(
     *                         allOf={
     *
     *                              @OA\Schema(ref="#/components/schemas/Role"),
     *                              @OA\Schema(
     *
     *                                  @OA\Property(
     *                                      property="pivot",
     *                                      type="object",
     *                                      @OA\Property(property="model_type", type="string", example="App\\Models\\User"),
     *                                      @OA\Property(property="model_id", type="integer", example=1),
     *                                      @OA\Property(property="role_id", type="integer", example=1)
     *                                  )
     *                              )
     *                         }
     *                     )
     *                 ),
     *                 @OA\Property(
     *                     property="permissions",
     *                     type="array",
     *
     *                     @OA\Items(
     *                         allOf={
     *
     *                              @OA\Schema(ref="#/components/schemas/Permission"),
     *                              @OA\Schema(
     *
     *                                  @OA\Property(
     *                                      property="pivot",
     *                                      type="object",
     *                                      @OA\Property(property="model_type", type="string", example="App\\Models\\User"),
     *                                      @OA\Property(property="model_id", type="integer", example=1),
     *                                      @OA\Property(property="role_id", type="integer", example=1)
     *                                  )
     *                              )
     *                         }
     *                     )
     *                 ),
     *                 @OA\Property(
     *                     property="employee",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="employee_id", type="integer", example=1),
     *                     @OA\Property(property="person_id", type="integer", example=1),
     *                     @OA\Property(property="position_id", type="integer", example=2),
     *                     @OA\Property(property="risk_manager_id", type="integer", example=5),
     *                     @OA\Property(property="health_entity_id", type="integer", example=6),
     *                     @OA\Property(property="pension_fund_id", type="integer", example=7),
     *                     @OA\Property(property="compensation_fund_id", type="integer", example=8),
     *                     @OA\Property(property="start_date", type="string", format="date-time", example="2026-03-30 00:00:00"),
     *                     @OA\Property(property="end_date", type="string", format="date-time", nullable=true, example=null),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null),
     *                     @OA\Property(
     *                         property="position",
     *                         ref="#/components/schemas/Position"
     *                     ),
     *                     @OA\Property(
     *                         property="person",
     *                         type="object",
     *                         @OA\Property(property="id", type="integer", example=1),
     *                         @OA\Property(property="document", type="string", example="0000000000"),
     *                         @OA\Property(property="names", type="string", example="Super"),
     *                         @OA\Property(property="last_names", type="string", example="Admin"),
     *                         @OA\Property(property="gender_id", type="integer", example=15),
     *                         @OA\Property(property="birth_date", type="string", format="date", example="1990-01-01"),
     *                         @OA\Property(property="blood_type_id", type="integer", example=16),
     *                         @OA\Property(property="address", type="string", example="Dirección principal"),
     *                         @OA\Property(property="phone", type="string", example="0000000000"),
     *                         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:31.000000Z"),
     *                         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-31T15:37:40.000000Z"),
     *                         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
     *                     )
     *                 ),
     *
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Contenido inválido.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example="Identificador del usuario"),
     *                 @OA\Property(property="permission_id", type="string", example="Identificador del permiso"),
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example= "No hay ningún registro.")
     *                 ),
     *
     *                 @OA\Property(
     *                     property="permission_id",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example= "No hay ningún registro.")
     *                 )
     *             )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=401,
     *         description="No autenticado",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/UnauthorizedResponse"
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=500,
     *         description="Error del servidor",
     *
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ServerErrorResponse"
     *         )
     *     )
     * )
     */
    public function remove_authorization(UserAuthorizationRemoveRequest $request, $id)
    {
        try {
            $permission = Permission::findOrFail($request->integer('permission_id'));
            $user = User::findOrFail($id);

            $user->revokePermissionTo($permission);

            $user->roles->each(function ($role) use ($user) {
                if ($user->permissions->pluck('name')->intersect($role->permissions->pluck('name'))->isEmpty()) {
                    $user->removeRole($role);
                }
            });

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions']);

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     *     path="/users/workflow/assign/{id}",
     *     tags={"Users"},
     *     summary="Asignar un proceso, subproceso u operación a un usuario",
     *     description="`model_type` indica el nivel del flujo. Al asignar un proceso se asignan también sus subprocesos y operaciones; al remover, se quitan en cascada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model_type", "model_id"},
     *             @OA\Property(
     *                 property="model_type",
     *                 type="string",
     *                 enum={"App\Models\Process", "App\Models\Subprocess", "App\Models\Operation"},
     *                 description="Nivel del flujo de trabajo.",
     *                 example="App\Models\Process"
     *             ),
     *             @OA\Property(property="model_id", type="integer", description="Identificador del proceso, subproceso u operación.", example=4)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Flujo de trabajo asignado correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos o usuario no registrado.",
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Identificador del usuario", "model_type": "Tipo de modelo", "model_id": "Identificador del elemento"},
     *                 "errors": {"model_id": {"Es obligatorio."}}
     *             }
     *         )
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_workflow(UserWorkflowAssignRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            if ($request->input('model_type') === Process::class) {

                $process = Process::with(['subprocesses' => ['operations']])->findOrFail($request->integer('model_id'));

                $user->auditAttach('processes', collect([$process->id])->diff($user->processes()->pluck('subitems.id'))->all());
                $user->auditAttach('subprocesses', $process->subprocesses->pluck('id')->diff($user->subprocesses()->pluck('subitems.id'))->all());
                $user->auditAttach('operations', $process->subprocesses->flatMap->operations->pluck('id')->diff($user->operations()->pluck('subitems.id'))->all());

            } elseif ($request->input('model_type') === Subprocess::class) {

                $subprocess = Subprocess::with('process', 'operations')->findOrFail($request->integer('model_id'));

                $process = $subprocess->process->first();

                if ($process) {
                    $user->auditAttach('processes', collect([$process->id])->diff($user->processes()->pluck('subitems.id'))->all());
                }

                $user->auditAttach('subprocesses', collect([$subprocess->id])->diff($user->subprocesses()->pluck('subitems.id'))->all());
                $user->auditAttach('operations', $subprocess->operations->pluck('id')->diff($user->operations()->pluck('subitems.id'))->all());

            } elseif ($request->input('model_type') === Operation::class) {

                $operation = Operation::with(['subprocess'])->findOrFail($request->integer('model_id'));

                $subprocess = $operation->subprocess->first();
                $process = $subprocess?->process->first();

                if ($process) {
                    $user->auditAttach('processes', collect([$process->id])->diff($user->processes()->pluck('subitems.id'))->all());
                }

                if ($subprocess) {
                    $user->auditAttach('subprocesses', collect([$subprocess->id])->diff($user->subprocesses()->pluck('subitems.id'))->all());
                }

                $user->auditAttach('operations', collect([$operation->id])->diff($user->operations()->pluck('subitems.id'))->all());
            }

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/workflow/remove/{id}",
     *     tags={"Users"},
     *     summary="Remover un proceso, subproceso u operación de un usuario",
     *     description="`model_type` indica el nivel del flujo. Al asignar un proceso se asignan también sus subprocesos y operaciones; al remover, se quitan en cascada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model_type", "model_id"},
     *             @OA\Property(
     *                 property="model_type",
     *                 type="string",
     *                 enum={"App\Models\Process", "App\Models\Subprocess", "App\Models\Operation"},
     *                 description="Nivel del flujo de trabajo.",
     *                 example="App\Models\Subprocess"
     *             ),
     *             @OA\Property(property="model_id", type="integer", description="Identificador del proceso, subproceso u operación.", example=12)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Flujo de trabajo removido correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Datos inválidos o usuario no registrado.",
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Identificador del usuario", "model_type": "Tipo de modelo", "model_id": "Identificador del elemento"},
     *                 "errors": {"model_id": {"Es obligatorio."}}
     *             }
     *         )
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_workflow(UserWorkflowRemoveRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            if ($request->input('model_type') === Process::class) {

                $process = Process::with(['subprocesses' => ['operations']])
                    ->findOrFail($request->integer('model_id'));

                $operation_ids = $process->subprocesses->flatMap->operations->pluck('id')->all();

                if ($operation_ids) {
                    $user->auditDetach('operations', $operation_ids);
                }

                if ($process->subprocesses->isNotEmpty()) {
                    $user->auditDetach('subprocesses', $process->subprocesses->pluck('id')->all());
                }

                $user->auditDetach('processes', $process->id);

            } elseif ($request->input('model_type') === Subprocess::class) {

                $subprocess = Subprocess::with('operations')
                    ->findOrFail($request->integer('model_id'));

                if ($subprocess->operations->isNotEmpty()) {
                    $user->auditDetach('operations', $subprocess->operations->pluck('id')->all());
                }

                $user->auditDetach('subprocesses', $subprocess->id);

            } elseif ($request->input('model_type') === Operation::class) {

                $operation = Operation::findOrFail($request->integer('model_id'));

                $user->auditDetach('operations', $operation->id);

            } else {
                return $this->errorResponse([
                    'message' => 'El tipo de modelo no es válido.',
                ], 422);
            }

            $user->load([
                'employee' => ['person', 'position' => ['area']],
                'roles',
                'permissions',
                'processes',
                'subprocesses',
                'operations',
            ]);

            return $this->successResponse(
                new UserResource($user),
                $this->getMessage('Success'),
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
     *     path="/users/headquarter/assign/{id}",
     *     tags={"Users"},
     *     summary="Dar acceso a una sede a un usuario",
     *     description="Se asigna de a una sede por petición. Si el usuario ya la tenía no pasa nada. Con varias sedes, el usuario indica en cada petición con cuál trabaja (cabecera `X-Kanri-Headquarter`).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"headquarter_id"},
     *             @OA\Property(property="headquarter_id", type="integer", description="Sede activa a la que se da acceso.", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Sede asignada correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_headquarter(UserHeadquarterAssignRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            app(UserHeadquarterService::class)->assign($user, $request->integer('headquarter_id'));

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/headquarter/remove/{id}",
     *     tags={"Users"},
     *     summary="Quitar el acceso a una sede de un usuario",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"headquarter_id"},
     *             @OA\Property(property="headquarter_id", type="integer", description="Sede que el usuario tiene y se le quita.", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Sede removida correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos o sede que el usuario no tiene.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_headquarter(UserHeadquarterRemoveRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            app(UserHeadquarterService::class)->remove($user, $request->integer('headquarter_id'));

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/trademark/assign/{id}",
     *     tags={"Users"},
     *     summary="Asignar una marca a un usuario",
     *     description="Se asigna de a una por petición. Si el usuario ya la tenía no pasa nada. El usuario puede tener varias.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"trademark_id"},
     *             @OA\Property(property="trademark_id", type="integer", description="Identificador de la marca.", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Operación realizada correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_trademark(UserTrademarkAssignRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));
            if (! $user->trademarks()->whereKey($request->integer('trademark_id'))->exists()) {
                $user->auditAttach('trademarks', [$request->integer('trademark_id')]);
            }

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/trademark/remove/{id}",
     *     tags={"Users"},
     *     summary="Quitar una marca de un usuario",
     *     description="Quita la marca al usuario. Solo se puede quitar una que el usuario tiene.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"trademark_id"},
     *             @OA\Property(property="trademark_id", type="integer", description="Identificador de la marca.", example=1)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Operación realizada correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_trademark(UserTrademarkRemoveRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));
            $user->auditDetach('trademarks', [$request->integer('trademark_id')]);

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/zoning/assign/{id}",
     *     tags={"Users"},
     *     summary="Asignar una zona o una subzona a un usuario",
     *     description="Se asigna de a una por petición. Al asignar una subzona se asigna también su zona. Al asignar una zona se asignan también todas sus subzonas. Si el usuario ya las tenía no pasa nada.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model_type", "model_id"},
     *             @OA\Property(property="model_type", type="string", enum={"App\\Models\\Zone", "App\\Models\\Subzone"}, example="App\\Models\\Subzone"),
     *             @OA\Property(property="model_id", type="integer", description="Identificador de la zona o de la subzona.", example=28041)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Zona o subzona asignada correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_zoning(UserZoningAssignRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            if ($request->input('model_type') === Zone::class) {

                $zone = Zone::with('subzones')->findOrFail($request->integer('model_id'));

                $user->auditAttach('zones', collect([$zone->id])->diff($user->zones()->pluck('subitems.id'))->all());
                $user->auditAttach('subzones', $zone->subzones->pluck('id')->diff($user->subzones()->pluck('subitems.id'))->all());

            } else {

                $subzone = Subzone::with('zone')->findOrFail($request->integer('model_id'));

                $zone = $subzone->zone->first();

                if ($zone) {
                    $user->auditAttach('zones', collect([$zone->id])->diff($user->zones()->pluck('subitems.id'))->all());
                }

                $user->auditAttach('subzones', collect([$subzone->id])->diff($user->subzones()->pluck('subitems.id'))->all());

            }

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
     *     path="/users/zoning/remove/{id}",
     *     tags={"Users"},
     *     summary="Quitar una zona o una subzona de un usuario",
     *     description="Al quitar una zona se quitan también sus subzonas. Al quitar una subzona la zona se conserva.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"model_type", "model_id"},
     *             @OA\Property(property="model_type", type="string", enum={"App\\Models\\Zone", "App\\Models\\Subzone"}, example="App\\Models\\Zone"),
     *             @OA\Property(property="model_id", type="integer", description="Identificador de la zona o de la subzona que el usuario tiene.", example=28040)
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Zona o subzona quitada correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="object", @OA\Property(property="user", ref="#/components/schemas/User")),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(response=422, description="Datos inválidos o elemento que el usuario no tiene.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_zoning(UserZoningRemoveRequest $request)
    {
        try {
            $user = User::findOrFail($request->integer('id'));

            if ($request->input('model_type') === Zone::class) {

                $zone = Zone::with('subzones')->findOrFail($request->integer('model_id'));

                if ($zone->subzones->isNotEmpty()) {
                    $user->auditDetach('subzones', $zone->subzones->pluck('id')->all());
                }

                $user->auditDetach('zones', $zone->id);

            } else {

                $user->auditDetach('subzones', $request->integer('model_id'));

            }

            $user->load(['employee' => ['person', 'position' => ['area']], 'roles', 'permissions', 'processes', 'subprocesses', 'operations', 'headquarters', 'zones', 'subzones', 'trademarks']);

            return $this->successResponse(new UserResource($user), $this->getMessage('Success'), 200);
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
