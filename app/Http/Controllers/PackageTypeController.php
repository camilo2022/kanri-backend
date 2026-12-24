<?php

namespace App\Http\Controllers;

use App\Http\Requests\PackageType\PackageTypeAllRequest;
use App\Http\Requests\PackageType\PackageTypeDeleteRequest;
use App\Http\Requests\PackageType\PackageTypeFindRequest;
use App\Http\Requests\PackageType\PackageTypeRestoreRequest;
use App\Http\Requests\PackageType\PackageTypeStoreRequest;
use App\Http\Requests\PackageType\PackageTypeUpdateRequest;
use App\Http\Resources\PackageType\PackageTypeCollection;
use App\Http\Resources\PackageType\PackageTypeResource;
use App\Models\PackageType;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="PackageTypes",
 *     description="Catálogo de tipos de empaque de los paquetes (CAJA, BOLSA, SACO…)"
 * )
 */
class PackageTypeController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/package_types/all",
     *     tags={"PackageTypes"},
     *     summary="Listar los tipos de empaque",
     *     description="También la puede consultar quien abre paquetes en el empaque.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/Search"),
     *     @OA\Parameter(name="column", in="query", required=false, @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashedOptional"),
     *     @OA\Response(response=200, description="Lista de tipos de empaque cargada correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(PackageTypeAllRequest $request)
    {
        try {
            $package_types = PackageType::with(['item'])
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->boolean('with_trashed'), fn ($query) => $query->withTrashed())
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $package_types = $package_types->paginate($request->integer('per_page', $package_types->count()));

            return $this->successResponse(new PackageTypeCollection($package_types), $this->getMessage('Success'), 200);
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
     *     path="/package_types/find/{id}",
     *     tags={"PackageTypes"},
     *     summary="Obtener un tipo de empaque",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Tipo de empaque cargado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(PackageTypeFindRequest $request, $id)
    {
        try {
            $package_type = PackageType::with(['item'])->withTrashed()->findOrFail($id);

            return $this->successResponse(new PackageTypeResource($package_type), $this->getMessage('Success'), 200);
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
     *     path="/package_types/store",
     *     tags={"PackageTypes"},
     *     summary="Crear un tipo de empaque",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name", "description"}, @OA\Property(property="name", type="string", example="CAJA"), @OA\Property(property="description", type="string", example="CAJA DE CARTÓN"))),
     *     @OA\Response(response=201, description="Tipo de empaque creado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(PackageTypeStoreRequest $request)
    {
        try {
            $package_type = new PackageType;
            $package_type->name = $request->input('name');
            $package_type->description = $request->input('description');
            $package_type->save();

            $package_type->load(['item']);

            return $this->successResponse(new PackageTypeResource($package_type), $this->getMessage('Success'), 201);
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
     *     path="/package_types/update/{id}",
     *     tags={"PackageTypes"},
     *     summary="Editar un tipo de empaque",
     *     description="Edición parcial: solo se actualizan los campos que se envían. Sin campos, o sin cambios, responde 422 bajo la llave `fields`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(@OA\Property(property="name", type="string"), @OA\Property(property="description", type="string"))),
     *     @OA\Response(response=200, description="Tipo de empaque editado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(PackageTypeUpdateRequest $request, $id)
    {
        try {
            $package_type = PackageType::findOrFail($id);

            if ($request->has('name')) {
                $package_type->name = $request->input('name');
            }

            if ($request->has('description')) {
                $package_type->description = $request->input('description');
            }

            $package_type->save();

            $package_type->load(['item']);

            return $this->successResponse(new PackageTypeResource($package_type), $this->getMessage('Success'), 200);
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
     *     path="/package_types/delete/{id}",
     *     tags={"PackageTypes"},
     *     summary="Desactivar un tipo de empaque",
     *     description="Desactivación lógica: el registro se conserva y puede restaurarse.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Tipo de empaque desactivado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(PackageTypeDeleteRequest $request, $id)
    {
        try {
            $package_type = PackageType::findOrFail($id);
            $package_type->delete();

            $package_type->load(['item']);

            return $this->successResponse(new PackageTypeResource($package_type), $this->getMessage('Success'), 200);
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
     *     path="/package_types/restore/{id}",
     *     tags={"PackageTypes"},
     *     summary="Restaurar un tipo de empaque desactivado",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Tipo de empaque restaurado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(PackageTypeRestoreRequest $request, $id)
    {
        try {
            $package_type = PackageType::withTrashed()->findOrFail($id);
            $package_type->restore();

            $package_type->load(['item']);

            return $this->successResponse(new PackageTypeResource($package_type), $this->getMessage('Success'), 200);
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
