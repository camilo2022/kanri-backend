<?php

namespace App\Http\Controllers;

use App\Http\Requests\Rule\RuleAllRequest;
use App\Http\Requests\Rule\RuleDeleteRequest;
use App\Http\Requests\Rule\RuleFindRequest;
use App\Http\Requests\Rule\RuleRestoreRequest;
use App\Http\Requests\Rule\RuleSettingRequest;
use App\Http\Requests\Rule\RuleStoreRequest;
use App\Http\Requests\Rule\RuleUpdateRequest;
use App\Http\Resources\Rule\RuleCollection;
use App\Http\Resources\Rule\RuleResource;
use App\Models\Item;
use App\Models\Rule;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use App\Traits\ModelTypes;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * @OA\Tag(
 *     name="Rules",
 *     description="Endpoints para gestionar reglas de estandar"
 * )
 *
 * @OA\PathItem(
 *     path="/rules",
 *     description="Rutas de gestión de reglas de estandar"
 * )
 *
 * @OA\Schema(
 *     schema="Rule",
 *     type="object",
 *
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="item_id", type="integer", example=21),
 *     @OA\Property(property="name", type="string", example="NO APLICA"),
 *     @OA\Property(property="description", type="string", example="NO APLICA"),
 *     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:29.000000Z"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-04-06T15:21:16.000000Z"),
 *     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null),
 *     @OA\Property(
 *         property="item",
 *         type="object",
 *         @OA\Property(property="id", type="integer", example=1),
 *         @OA\Property(property="name", type="string", example="Reglas"),
 *         @OA\Property(property="description", type="string", example="Listado de reglas de estandar."),
 *         @OA\Property(property="settings", type="string", example="{}"),
 *         @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-30T13:17:29.000000Z"),
 *         @OA\Property(property="updated_at", type="string", format="date-time", example="2026-04-06T15:21:16.000000Z"),
 *         @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
 *     )
 * )
 */
class RuleController extends Controller
{
    use ApiMessage, ApiResponser, ModelTypes;

    /**
     * @OA\Get(
     *     path="/rules/all",
     *     tags={"Rules"},
     *     summary="Listar las reglas de estandar",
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
     *         @OA\Schema(type="string", enum={"id","name","description","created_at", "updated_at"}, example="name")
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
     *         description="Lista de reglas de estandar cargada correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rules",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/Rule")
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
    public function all(RuleAllRequest $request)
    {
        try {
            $rules = Rule::with(['item'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when(
                    $request->filled('column') && $request->filled('dir'),
                    function ($query) use ($request) {
                        return $query->orderBy(
                            $request->input('column'),
                            $request->input('dir')
                        );
                    }
                );

            $rules = $rules->paginate(
                $request->integer('per_page', $rules->count())
            );

            $item = DB::table('items')
                ->where('id', Rule::ITEM_ID)
                ->first();

            if ($item && isset($item->settings)) {
                $item->settings = json_decode($item->settings);
            }

            return $this->successResponse(
                new RuleCollection($rules, $item),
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
     *     path="/rules/find/{id}",
     *     tags={"Rules"},
     *     summary="Obtener una regla especifica",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador de la regla",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Regla cargada correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rule",
     *                     type="array",
     *
     *                     @OA\Items(ref="#/components/schemas/Rule")
     *                 )
     *             ),
     *
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=422,
     *         description="Identificador de la regla no registrado.",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="message", type="string", example="Error de validación."),
     *             @OA\Property(
     *                 property="attributes",
     *                 type="object",
     *                 @OA\Property(property="id", type="string", example=1)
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
    public function find(RuleFindRequest $request, $id)
    {
        try {
            $rule = Rule::with(['item'])
                ->findOrFail($id);

            return $this->successResponse(
                new RuleResource($rule),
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
     *     path="/rules/store",
     *     tags={"Rules"},
     *     summary="Crear una regla",
     *     security={{"sanctum":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name","description"},
     *
     *             @OA\Property(
     *                 property="name",
     *                 type="string",
     *                 example="BOLSILLO",
     *                 description="Nombre de la Regla"
     *             ),
     *             @OA\Property(
     *                 property="description",
     *                 type="string",
     *                 example="BOLSILLO",
     *                 description="Descripción de la Regla"
     *              )
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Regla creada correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rule",
     *                     type="object",
     *                     @OA\Property(property="name", type="string", example="NAME_RULE"),
     *                     @OA\Property(property="description", type="string", example="DESCRIPTION_RULE"),
     *                     @OA\Property(property="item_id", type="integer", example=21),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="id", type="integer", example=1)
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
     *                 @OA\Property(property="name", type="string", example="Nombre de la Regla"),
     *                 @OA\Property(property="description", type="string", example="Descripción de la Regla")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="name",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="Formato Inválido. El campo debe estar en mayúsculas.")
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
    public function store(RuleStoreRequest $request)
    {
        try {
            $rule = new Rule;
            $rule->name = $request->input('name');
            $rule->description = $request->input('description');
            $rule->settings = $request->input('settings');
            $rule->save();

            $models = $this->getModelTypesFromRules();

            collect($request->input('relations', []))
                ->filter(fn ($value, $key) => filled($value) && isset($models[$key]['model']))
                ->each(function ($value, $key) use ($rule, $models) {
                    $rule->auditSync($key, Arr::wrap($value));
                });

            return $this->successResponse(
                new RuleResource($rule),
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
     *     path="/rules/update/{id}",
     *     tags={"Rules"},
     *     summary="Editar una regla específica",
     *     description="Edición parcial: solo se actualiza lo que se envía. `name`, `description` y `settings` son opcionales; `settings` se reemplaza como bloque (exige `capacities` con al menos una). `relations` es un mapa por tipo: una llave **ausente** deja esa relación como está, una llave presente con valor la reemplaza y una llave presente con `null` (también `""` o `[]`) la vacía; el proceso no se puede vaciar. Las validaciones usan las relaciones que quedarían (las enviadas encima de las guardadas): el subproceso debe ser del proceso y la operación del subproceso (si cambia el proceso y lo guardado queda incoherente, responde 422 y hay que enviar o vaciar el subproceso y la operación); la medición del alcance más específico decide cómo se validan las capacidades; y la combinación de relaciones no puede repetirse en otra regla activa. Si no se envía nada, o si lo enviado es igual a lo guardado, responde 422 bajo la llave `fields`. Antes, omitir una relación la borraba: ahora hay que enviarla con `null`.",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador de la regla",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\RequestBody(
     *         required=true,
     *         description="Todas las llaves son opcionales.",
     *         @OA\JsonContent(
     *             @OA\Property(property="name", type="string", example="BOLSILLO", description="Nombre de la regla."),
     *             @OA\Property(property="description", type="string", nullable=true, maxLength=255, description="Descripción."),
     *             @OA\Property(property="settings", type="object", description="Reemplaza el bloque.",
     *                 @OA\Property(property="capacities", type="array", @OA\Items(type="object",
     *                     @OA\Property(property="people", type="integer", example=3),
     *                     @OA\Property(property="time", type="number", example=60),
     *                     @OA\Property(property="time_unit", type="string", enum={"seg", "min"})
     *                 ))
     *             ),
     *             @OA\Property(property="relations", type="object", description="Una llave por tipo (process, subprocess, operation, trademark, group…). Ausente: no se toca. Con `null`: se vacía."),
     *             example={"relations": {"subprocess": null, "operation": null}}
     *         )
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Regla editada correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rule",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="item_id", type="integer", example=1),
     *                     @OA\Property(property="name", type="string", example="NAME_RULE_EXAMPLE"),
     *                     @OA\Property(property="description", type="string", example="NAME_DESCRIPTION_EXAMPLE"),
     *                     @OA\Property(property="settings", type="string", example="{}"),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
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
     *                 @OA\Property(property="name", type="string", example="Nombre de la Regla"),
     *                 @OA\Property(property="description", type="string", example="Descripción de la Regla")
     *             ),
     *             @OA\Property(
     *                 property="errors",
     *                 type="object",
     *                 @OA\Property(
     *                     property="name",
     *                     type="array",
     *
     *                     @OA\Items(type="string", example="Formato Inválido. El campo debe estar en mayúsculas.")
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
    public function update(RuleUpdateRequest $request, $id)
    {
        try {
            $rule = Rule::findOrFail($id);

            foreach (['name', 'description'] as $field) {
                if ($request->has($field)) {
                    $rule->{$field} = $request->input($field);
                }
            }

            if ($request->has('settings')) {
                $rule->settings = $request->input('settings');
            }

            $rule->save();

            // Solo las relaciones que llegan: una llave ausente no se toca y una presente vacía se vacía
            $relations = $request->input('relations');

            if (is_array($relations)) {
                collect($this->getModelTypesFromRules())
                    ->filter(fn ($config, $key) => isset($config['model']) && array_key_exists($key, $relations))
                    ->each(function ($config, $key) use ($rule, $relations) {
                        $value = $relations[$key];

                        $rule->auditSync($key, filled($value) ? Arr::wrap($value) : []);
                    });
            }

            return $this->successResponse(
                new RuleResource($rule),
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
     *     path="/rules/delete/{id}",
     *     tags={"Rules"},
     *     summary="Desactivar una regla específica",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador de la regla",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Regla desactivado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rule",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="item_id", type="integer", example=21),
     *                     @OA\Property(property="name", type="string", example="NAME_RULE_EXAMPLE"),
     *                     @OA\Property(property="description", type="string", example="NAME_DESCRIPTION_EXAMPLE"),
     *                     @OA\Property(property="settings", type="string", example="{}"),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="deleted_at", type="string", format="date-time", example="2026-03-12 20:01:03")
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
     *                 @OA\Property(property="id", type="string", example="Identificador de la regla")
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
    public function delete(RuleDeleteRequest $request, $id)
    {
        try {
            $rule = Rule::findOrFail($id);
            $rule->delete();

            return $this->successResponse(
                new RuleResource($rule),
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
     *     path="/rules/restore/{id}",
     *     tags={"Rules"},
     *     summary="Restaurar una regla específica",
     *     security={{"sanctum":{}}},
     *
     *     @OA\Parameter(
     *         name="id",
     *         in="path",
     *         description="Identificador de la regla",
     *         required=true,
     *
     *         @OA\Schema(type="integer", example=1)
     *     ),
     *
     *     @OA\Response(
     *         response=200,
     *         description="Regla restaurado correctamente",
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(
     *                     property="rule",
     *                     type="object",
     *                     @OA\Property(property="id", type="integer", example=1),
     *                     @OA\Property(property="item_id", type="integer", example=21),
     *                     @OA\Property(property="name", type="string", example="NAME_RULE_EXAMPLE"),
     *                     @OA\Property(property="description", type="string", example="NAME_DESCRIPTION_EXAMPLE"),
     *                     @OA\Property(property="settings", type="string", example="{}"),
     *                     @OA\Property(property="created_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="updated_at", type="string", format="date-time", example="2026-03-12 20:01:03"),
     *                     @OA\Property(property="deleted_at", type="string", format="date-time", nullable=true, example=null)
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
     *                 @OA\Property(property="id", type="string", example="Identificador de la regla")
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
    public function restore(RuleRestoreRequest $request, $id)
    {
        try {
            $rule = Rule::withTrashed()->findOrFail($id);
            $rule->restore();

            return $this->successResponse(
                new RuleResource($rule),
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
     * @OA\Put(
     *     path="/rules/setting/{id}",
     *     tags={"Rules"},
     *     summary="Configurar los pesos de las reglas",
     *     description="Guarda los pesos (`settings.weights`) con los que se puntúa cada criterio de comparación de las reglas. **`{id}` no es el de una regla: es el del ítem 'Reglas' (44)**; cualquier otro identificador responde 422. Cada clave de `weights` es un criterio de las reglas (por ejemplo `trademark`, `group`, `subgroup`, `category`, `subcategory`, `garment_type`, `wash_tone`); el alcance (`process`, `subprocess`, `operation`) no pesa y se rechaza. Reemplaza solo `weights` y conserva el resto de `settings` del ítem. Requiere el permiso `rules.setting`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, description="Identificador del ítem de reglas (siempre 44).", @OA\Schema(type="integer", example=44)),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"settings"},
     *             @OA\Property(
     *                 property="settings",
     *                 type="object",
     *                 required={"weights"},
     *                 @OA\Property(property="weights", type="object", description="Peso entero (0 o más) por criterio. La clave es el nombre del criterio.", example={"trademark": 1, "group": 2, "subgroup": 4, "category": 8})
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Pesos guardados correctamente",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="object",
     *                 @OA\Property(property="id", type="integer", description="El identificador del ítem recibido en la ruta.", example=44),
     *                 @OA\Property(property="settings", type="object", description="Todo el `settings` del ítem tras guardar.", example={"weights": {"trademark": 1, "group": 2, "subgroup": 4, "category": 8}})
     *             ),
     *             @OA\Property(property="message", type="string", example="Operación completada con éxito."),
     *             @OA\Property(property="error", type="boolean", example=false)
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Identificador distinto del ítem de reglas, pesos que no son enteros o criterio inexistente.",
     *         @OA\JsonContent(
     *             ref="#/components/schemas/ValidationErrorResponse",
     *             example={
     *                 "message": "Error de validación.",
     *                 "attributes": {"id": "Identificador del ítem", "settings": "Configuraciones"},
     *                 "errors": {"id": {"Solo se configura el ítem de reglas."}}
     *             }
     *         )
     *     ),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function setting(RuleSettingRequest $request, $id)
    {
        try {

            $item = Item::findOrFail($id);

            $settings = (array) ($item->settings ?? []);
            $weights = (array) $request->input('settings.weights');
            $stored = (array) ($settings['weights'] ?? []);
            ksort($weights);
            ksort($stored);

            // Los mismos pesos no se vuelven a guardar: no hay cambio que dejar en el historial
            if ($weights != $stored) {
                $settings['weights'] = $request->input('settings.weights');
                $item->settings = (object) $settings;
                $item->save();
            }

            return $this->successResponse(
                ['id' => $id, 'settings' => $settings],
                $this->getMessage('Success'),
                200
            );
        } catch (\Throwable $e) {
            return $this->errorResponse(
                ['message' => $this->getMessage(class_basename($e)), 'error' => $e->getMessage()],
                $this->getCode(class_basename($e))
            );
        }
    }
}
