<?php

namespace App\Http\Controllers;

use App\Http\Requests\Carrier\CarrierAllRequest;
use App\Http\Requests\Carrier\CarrierDeleteRequest;
use App\Http\Requests\Carrier\CarrierFindRequest;
use App\Http\Requests\Carrier\CarrierRestoreRequest;
use App\Http\Requests\Carrier\CarrierStoreRequest;
use App\Http\Requests\Carrier\CarrierUpdateRequest;
use App\Http\Resources\Carrier\CarrierCollection;
use App\Http\Resources\Carrier\CarrierResource;
use App\Models\Carrier;
use App\Services\FileService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Carriers",
 *     description="Catálogo de transportadoras que llevan las órdenes de despacho"
 * )
 */
class CarrierController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/carriers/all",
     *     tags={"Carriers"},
     *     summary="Listar las transportadoras",
     *     description="También la puede consultar quien registra las facturas y la guía de la orden de despacho.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/Search"),
     *     @OA\Parameter(name="column", in="query", required=false, @OA\Schema(type="string", enum={"id", "name", "description", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashedOptional"),
     *     @OA\Response(response=200, description="Lista de transportadoras cargada correctamente"),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(CarrierAllRequest $request)
    {
        try {
            $carriers = Carrier::with(['item', 'logo'])
                ->when($request->filled('search'), fn ($query) => $query->search($request->input('search')))
                ->when($request->boolean('with_trashed'), fn ($query) => $query->withTrashed())
                ->when($request->filled('column') && $request->filled('dir'), fn ($query) => $query->sort($request->input('column'), $request->input('dir')));

            $carriers = $carriers->paginate($request->integer('per_page', $carriers->count()));

            return $this->successResponse(new CarrierCollection($carriers), $this->getMessage('Success'), 200);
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
     *     path="/carriers/find/{id}",
     *     tags={"Carriers"},
     *     summary="Obtener una transportadora",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Transportadora cargado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(CarrierFindRequest $request, $id)
    {
        try {
            $carrier = Carrier::with(['item', 'logo'])->withTrashed()->findOrFail($id);

            return $this->successResponse(new CarrierResource($carrier), $this->getMessage('Success'), 200);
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
     *     path="/carriers/store",
     *     tags={"Carriers"},
     *     summary="Crear una transportadora",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name", "description"}, @OA\Property(property="name", type="string", example="CAJA"), @OA\Property(property="description", type="string", example="CAJA DE CARTÓN"))),
     *     @OA\Response(response=201, description="Transportadora creado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(CarrierStoreRequest $request)
    {
        try {
            $carrier = new Carrier;
            $carrier->name = $request->input('name');
            $carrier->description = $request->input('description');
            $carrier->settings = (object) ($request->input('settings') ?? []);
            $carrier->save();

            $this->saveLogo($request, $carrier);

            $carrier->load(['logo', 'item']);

            return $this->successResponse(new CarrierResource($carrier), $this->getMessage('Success'), 201);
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
     *     path="/carriers/update/{id}",
     *     tags={"Carriers"},
     *     summary="Editar una transportadora",
     *     description="Edición parcial: solo se actualizan los campos que se envían. Sin campos, o sin cambios, responde 422 bajo la llave `fields`.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(@OA\Property(property="name", type="string"), @OA\Property(property="description", type="string"))),
     *     @OA\Response(response=200, description="Transportadora editado correctamente"),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(CarrierUpdateRequest $request, $id)
    {
        try {
            $carrier = Carrier::findOrFail($id);

            if ($request->has('name')) {
                $carrier->name = $request->input('name');
            }

            if ($request->has('description')) {
                $carrier->description = $request->input('description');
            }

            if ($request->has('settings')) {
                $carrier->settings = (object) ($request->input('settings') ?? []);
            }

            $carrier->save();

            $this->saveLogo($request, $carrier);

            $carrier->load(['logo', 'item']);

            return $this->successResponse(new CarrierResource($carrier), $this->getMessage('Success'), 200);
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
     *     path="/carriers/delete/{id}",
     *     tags={"Carriers"},
     *     summary="Desactivar una transportadora",
     *     description="Desactivación lógica: el registro se conserva y puede restaurarse.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Transportadora desactivado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(CarrierDeleteRequest $request, $id)
    {
        try {
            $carrier = Carrier::findOrFail($id);
            $carrier->delete();

            $carrier->load(['logo', 'item']);

            return $this->successResponse(new CarrierResource($carrier), $this->getMessage('Success'), 200);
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
     *     path="/carriers/restore/{id}",
     *     tags={"Carriers"},
     *     summary="Restaurar una transportadora desactivado",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Transportadora restaurado correctamente"),
     *     @OA\Response(response=422, ref="#/components/responses/RecordNotFound"),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(CarrierRestoreRequest $request, $id)
    {
        try {
            $carrier = Carrier::withTrashed()->findOrFail($id);
            $carrier->restore();

            $carrier->load(['logo', 'item']);

            return $this->successResponse(new CarrierResource($carrier), $this->getMessage('Success'), 200);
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

    /** Logo de la transportadora: un solo archivo, al subir otro reemplaza al anterior. */
    private function saveLogo($request, Carrier $carrier): void
    {
        if ($request->hasFile('logo')) {
            // Archivos multimedia (2) / Imagen (12), como el logo de las marcas
            app(FileService::class)->save($carrier, $request->file('logo'), 2, 12, 'public', 'carriers');
        }
    }
}
