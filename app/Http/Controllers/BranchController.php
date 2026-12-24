<?php

namespace App\Http\Controllers;

use App\Http\Requests\Branch\BranchAllRequest;
use App\Http\Requests\Branch\BranchDeleteRequest;
use App\Http\Requests\Branch\BranchEmployeeAssignRequest;
use App\Http\Requests\Branch\BranchEmployeeRemoveRequest;
use App\Http\Requests\Branch\BranchFindRequest;
use App\Http\Requests\Branch\BranchRestoreRequest;
use App\Http\Requests\Branch\BranchStoreRequest;
use App\Http\Requests\Branch\BranchUpdateRequest;
use App\Http\Resources\Branch\BranchCollection;
use App\Http\Resources\Branch\BranchResource;
use App\Models\Branch;
use App\Models\City;
use App\Models\Department;
use App\Services\BranchZoningService;
use App\Services\MapService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;
use Illuminate\Support\Facades\Auth;

/**
 * @OA\Tag(
 *     name="Branches",
 *     description="Endpoints para gestionar las sucursales de las razones sociales"
 * )
 *
 * @OA\Schema(
 *     schema="BranchDetail",
 *     type="object",
 *     description="Sucursal como la entrega `BranchResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="company", type="object", description="Razón social a la que pertenece."),
 *     @OA\Property(property="code", type="string", description="Número de la sucursal: 3 dígitos, de 001 a 100. Único dentro de la razón social.", example="001"),
 *     @OA\Property(property="name", type="string", description="Nombre de la sucursal.", example="SUCURSAL CENTRO"),
 *     @OA\Property(property="location_type", type="string", description="Nivel de la ubicación: country, department o city.", example="city"),
 *     @OA\Property(property="location", type="object", description="País, departamento o ciudad según `location_type`. Si es una ciudad trae `zone` y `subzone`: cada una un objeto (o null)."),
 *     @OA\Property(property="address", type="string", description="Dirección.", example="CALLE 10 # 5-20"),
 *     @OA\Property(property="latitude", type="number", format="double", description="Latitud.", example=7.8939, nullable=true),
 *     @OA\Property(property="longitude", type="number", format="double", description="Longitud.", example=-72.5078, nullable=true),
 *     @OA\Property(property="has_impulse", type="boolean", description="Tiene impulso: admite una impulsadora a cargo.", example=false),
 *     @OA\Property(property="has_display", type="boolean", description="Tiene exhibidores de mercancía.", example=false),
 *     @OA\Property(property="neighborhood", type="string", description="Barrio.", example="CENTRO", nullable=true),
 *     @OA\Property(property="phone_country", type="object", description="País del teléfono."),
 *     @OA\Property(property="phone", type="string", description="Teléfono.", example="3104567812"),
 *     @OA\Property(property="email", type="string", description="Correo.", example="sucursal@ejemplo.test", nullable=true),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null)
 * )
 *
 * @OA\Schema(
 *     schema="BranchResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="branch", ref="#/components/schemas/BranchDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="BranchListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="branches", type="array", @OA\Items(ref="#/components/schemas/BranchDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="BranchRequest",
 *     type="object",
 *     required={"company_id", "code", "name", "location_type", "location_id", "address", "phone_country_id", "phone"},
 *     @OA\Property(property="company_id", type="integer", description="Razón social activa.", example=1),
 *     @OA\Property(property="code", type="string", pattern="^(00[1-9]|0[1-9][0-9]|100)$", description="Número de la sucursal: 3 dígitos, de 001 a 100. Único dentro de la razón social.", example="001"),
 *     @OA\Property(property="name", type="string", maxLength=150, description="En mayúsculas. Nombre de la sucursal.", example="SUCURSAL CENTRO"),
 *     @OA\Property(property="location_type", type="string", enum={"country", "department", "city"}, description="Debe ser el último nivel disponible."),
 *     @OA\Property(property="location_id", type="integer"),
 *     @OA\Property(property="address", type="string", maxLength=255, description="En mayúsculas."),
 *     @OA\Property(property="latitude", type="number", format="double", minimum=-90, maximum=90, nullable=true, description="Latitud. Se envía junto con la longitud.", example=7.8939),
 *     @OA\Property(property="longitude", type="number", format="double", minimum=-180, maximum=180, nullable=true, description="Longitud. Se envía junto con la latitud.", example=-72.5078),
 *     @OA\Property(property="neighborhood", type="string", description="En mayúsculas.", maxLength=100),
 *     @OA\Property(property="phone_country_id", type="integer"),
 *     @OA\Property(property="phone", type="string", description="Debe cumplir alguna regla del país del teléfono."),
 *     @OA\Property(property="email", type="string", format="email", nullable=true)
 * )
 */
class BranchController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/customers/companies/branches/all/{company_id}",
     *     tags={"Branches"},
     *     summary="Listar las sucursales",
     *     description="Cada sucursal trae su ubicación y, si es una ciudad, `location.zone` y `location.subzone` (objetos, o null si la ciudad no tiene zona).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="company_id", in="path", required=false, description="Solo las sucursales de esta razón social. Sin ella, todas.", @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en número, nombre, dirección, barrio, teléfono y correo.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="zone_id", in="query", required=false, description="Solo las sucursales de ciudades de esta zona.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="subzone_id", in="query", required=false, description="Solo las sucursales de ciudades de esta subzona.", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(BranchAllRequest $request)
    {
        try {
            $branches = app(BranchZoningService::class)->visibleTo(Branch::query(), Auth::user()?->employee)->with(['company', 'phone_country', 'range', 'location' => fn ($morph) => $morph->morphWith([City::class => ['zone', 'subzone']])])
                ->when($request->filled('company_id'), fn ($query) => $query->where('company_id', $request->integer('company_id')))
                ->tap(fn ($query) => app(BranchZoningService::class)->inZone($query, $request->integer('zone_id') ?: null, $request->integer('subzone_id') ?: null))
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $branches = $branches->paginate($request->integer('per_page', $branches->count()));

            return $this->successResponse(
                new BranchCollection($branches),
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
     *     path="/customers/companies/branches/find/{id}",
     *     tags={"Branches"},
     *     summary="Consultar una sucursal",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Sucursal consultada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="Sucursal no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(BranchFindRequest $request, $id)
    {
        try {
            $branch = app(BranchZoningService::class)->visibleTo(Branch::query(), Auth::user()?->employee)->with(['company', 'phone_country', 'range', 'employee'])->withTrashed()->findOrFail($id);
            $branch->loadMorph('location', [City::class => ['department' => ['country'], 'zone', 'subzone'], Department::class => ['country']]);

            return $this->successResponse(
                new BranchResource($branch),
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
     *     path="/customers/companies/branches/store",
     *     tags={"Branches"},
     *     summary="Crear una sucursal",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/BranchRequest")),
     *     @OA\Response(response=201, description="Sucursal creada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(BranchStoreRequest $request)
    {
        try {
            $branch = new Branch;
            $branch->code = $request->input('code');
            $branch->name = $request->input('name');
            $branch->location_type = $request->input('location_type');
            $branch->address = $request->input('address');
            $branch->latitude = $request->input('latitude');
            $branch->longitude = $request->input('longitude');
            $branch->has_impulse = $request->boolean('has_impulse');
            $branch->has_display = $request->boolean('has_display');
            $branch->neighborhood = $request->input('neighborhood');
            $branch->phone = $request->input('phone');
            $branch->email = $request->input('email');
            $branch->company_id = $request->integer('company_id');
            $branch->location_id = $request->integer('location_id');
            $branch->phone_country_id = $request->integer('phone_country_id');
            $branch->save();

            $branch->load(['company', 'phone_country', 'range', 'employee', 'location']);

            return $this->successResponse(
                new BranchResource($branch),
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
     *     path="/customers/companies/branches/update/{id}",
     *     tags={"Branches"},
     *     summary="Editar una sucursal",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/BranchRequest")),
     *     @OA\Response(response=200, description="Sucursal actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(BranchUpdateRequest $request, $id)
    {
        try {
            $branch = Branch::findOrFail($id);

            foreach (['company_id', 'location_id', 'phone_country_id'] as $field) {
                if ($request->has($field)) {
                    $branch->{$field} = $request->integer($field);
                }
            }

            foreach (['code', 'name', 'location_type', 'address', 'latitude', 'longitude', 'has_impulse', 'has_display', 'neighborhood', 'phone', 'email'] as $field) {
                if ($request->has($field)) {
                    $branch->{$field} = $request->input($field);
                }
            }

            $branch->save();

            $branch->load(['company', 'phone_country', 'range', 'employee', 'location']);

            return $this->successResponse(
                new BranchResource($branch),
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
     *     path="/customers/companies/branches/delete/{id}",
     *     tags={"Branches"},
     *     summary="Desactivar una sucursal",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Sucursal desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="La sucursal no existe o ya está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(BranchDeleteRequest $request, $id)
    {
        try {
            $branch = Branch::findOrFail($id);
            $branch->delete();

            $branch->load(['employee', 'location', 'company', 'phone_country', 'range']);

            return $this->successResponse(
                new BranchResource($branch),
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
     *     path="/customers/companies/branches/restore/{id}",
     *     tags={"Branches"},
     *     summary="Restaurar una sucursal",
     *     description="La razón social de la sucursal debe estar activa.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Sucursal restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="La sucursal no existe, no está desactivada o su razón social está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(BranchRestoreRequest $request, $id)
    {
        try {
            $branch = Branch::withTrashed()->findOrFail($id);
            $branch->restore();

            $branch->load(['employee', 'location', 'company', 'phone_country', 'range']);

            return $this->successResponse(
                new BranchResource($branch),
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
     *     path="/customers/companies/branches/geolocation",
     *     tags={"Branches"},
     *     summary="Sucursales con coordenadas para el mapa",
     *     description="FeatureCollection de puntos (`[longitud, latitud]`) para el mapa. Solo trae las sucursales que el usuario ve por sus zonas y que tienen latitud y longitud. Acepta los mismos filtros de `all` (`company_id`, `search`).",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="company_id", in="query", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", required=false, @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Sucursales cargadas correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function geolocation(BranchAllRequest $request)
    {
        try {
            $map = app(MapService::class);

            $branches = app(BranchZoningService::class)->visibleTo(Branch::query(), Auth::user()?->employee)->with('company')
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->when($request->filled('company_id'), fn ($query) => $query->where('company_id', $request->integer('company_id')))
                ->tap(fn ($query) => app(BranchZoningService::class)->inZone($query, $request->integer('zone_id') ?: null, $request->integer('subzone_id') ?: null))
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->get();

            return $this->successResponse(
                $map->collection($branches->map(fn ($branch) => $map->point($branch->latitude, $branch->longitude, [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'address' => $branch->address,
                    'company_id' => $branch->company_id,
                    'company' => $branch->company?->name,
                ]))->all()),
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
     *     path="/customers/companies/branches/employee/assign/{id}",
     *     tags={"Branches"},
     *     summary="Asignar la impulsadora de una sucursal",
     *     description="Solo sucursales con impulso. La sucursal debe estar en las zonas del empleado. Una sucursal tiene una sola impulsadora: si ya tenía otra, se reemplaza.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"employee_id"}, @OA\Property(property="employee_id", type="integer", example=1))),
     *     @OA\Response(response=200, description="Operación completada", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function assign_employee(BranchEmployeeAssignRequest $request, $id)
    {
        try {
            $branch = Branch::findOrFail($id);

            $branch->auditSync('employee', [$request->integer('employee_id')]);

            $branch->load(['company', 'employee', 'location', 'phone_country', 'range']);

            return $this->successResponse(new BranchResource($branch), $this->getMessage('Success'), 200);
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
     *     path="/customers/companies/branches/employee/remove/{id}",
     *     tags={"Branches"},
     *     summary="Quitar la impulsadora de una sucursal",
     *     description="Deja la sucursal sin impulsadora a cargo.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Operación completada", @OA\JsonContent(ref="#/components/schemas/BranchResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function remove_employee(BranchEmployeeRemoveRequest $request, $id)
    {
        try {
            $branch = Branch::findOrFail($id);

            $branch->auditDetach('employee', $branch->employee()->pluck('employees.id')->all());

            $branch->load(['company', 'employee', 'location', 'phone_country', 'range']);

            return $this->successResponse(new BranchResource($branch), $this->getMessage('Success'), 200);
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
