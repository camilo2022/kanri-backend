<?php

namespace App\Http\Controllers;

use App\Http\Requests\Company\CompanyAllRequest;
use App\Http\Requests\Company\CompanyDeleteRequest;
use App\Http\Requests\Company\CompanyFindRequest;
use App\Http\Requests\Company\CompanyRestoreRequest;
use App\Http\Requests\Company\CompanyStoreRequest;
use App\Http\Requests\Company\CompanyUpdateRequest;
use App\Http\Resources\Company\CompanyCollection;
use App\Http\Resources\Company\CompanyResource;
use App\Models\Company;
use App\Services\FileService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Companies",
 *     description="Endpoints para gestionar las empresas del módulo comercial"
 * )
 *
 * @OA\Schema(
 *     schema="CompanyDetail",
 *     type="object",
 *     description="Empresa como la entrega `CompanyResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="document", type="string", description="NIT.", example="900123456"),
 *     @OA\Property(property="name", type="string", description="Nombre de la compañía (razón social).", example="ORGANIZACION BLESS S.A.S."),
 *     @OA\Property(property="trade_name", type="string", nullable=true, description="Nombre comercial.", example="BLESS"),
 *     @OA\Property(property="email", type="string", nullable=true, example="contacto@bless.test"),
 *     @OA\Property(property="address", type="string", example="CALLE 10 # 5-20"),
 *     @OA\Property(property="neighborhood", type="string", nullable=true, example="CENTRO"),
 *     @OA\Property(property="phone_country", type="object", description="País del teléfono."),
 *     @OA\Property(property="phone", type="string", example="3104567812"),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null),
 *     @OA\Property(property="document_type", ref="#/components/schemas/Subitem"),
 *     @OA\Property(property="country", type="object", description="País donde está la empresa."),
 *     @OA\Property(property="legal_representative", ref="#/components/schemas/Person"),
 *     @OA\Property(property="logo", nullable=true, allOf={@OA\Schema(ref="#/components/schemas/File")})
 * )
 *
 * @OA\Schema(
 *     schema="CompanyResponse",
 *     type="object",
 *     @OA\Property(property="data", type="object", @OA\Property(property="company", ref="#/components/schemas/CompanyDetail")),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="CompanyListResponse",
 *     type="object",
 *     @OA\Property(
 *         property="data",
 *         type="object",
 *         @OA\Property(property="companies", type="array", @OA\Items(ref="#/components/schemas/CompanyDetail")),
 *         @OA\Property(property="meta", ref="#/components/schemas/PaginationMeta")
 *     ),
 *     @OA\Property(property="message", type="string", example="Operación completada con éxito."),
 *     @OA\Property(property="error", type="boolean", example=false)
 * )
 *
 * @OA\Schema(
 *     schema="CompanyRequest",
 *     type="object",
 *     required={"document_type_id", "document", "name", "country_id", "legal_representative_id", "address", "phone_country_id", "phone"},
 *     description="Se envía como `multipart/form-data` para poder adjuntar el logo.",
 *     @OA\Property(property="document_type_id", type="integer", description="Tipo de documento activo.", example=422),
 *     @OA\Property(property="document", type="string", description="Único. Debe cumplir alguna regla del tipo de documento.", example="900123456"),
 *     @OA\Property(property="name", type="string", maxLength=150, example="ORGANIZACION BLESS S.A.S."),
 *     @OA\Property(property="trade_name", type="string", maxLength=150, example="BLESS"),
 *     @OA\Property(property="country_id", type="integer", description="País donde está la empresa.", example=48),
 *     @OA\Property(property="legal_representative_id", type="integer", description="Persona activa que es el representante legal.", example=57),
 *     @OA\Property(property="email", type="string", format="email"),
 *     @OA\Property(property="address", type="string", maxLength=255),
 *     @OA\Property(property="neighborhood", type="string", description="En mayúsculas.", maxLength=100),
 *     @OA\Property(property="phone_country_id", type="integer"),
 *     @OA\Property(property="phone", type="string", description="Debe cumplir alguna regla del país del teléfono."),
 *     @OA\Property(property="logo", type="string", format="binary", description="Opcional. Imagen de máximo 10 MB."),
 *     @OA\Property(property="logo_type_id", type="integer", description="Tipo de archivo del logo (no se valida)."),
 *     @OA\Property(property="logo_subtype_id", type="integer", description="Subtipo de archivo del logo (no se valida).")
 * )
 */
class CompanyController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/companies/all",
     *     tags={"Companies"},
     *     summary="Listar las empresas",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en documento, nombre, nombre comercial, correo y teléfono.", @OA\Schema(type="string", example="BLESS")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string", enum={"id", "document", "name", "trade_name", "address", "phone", "created_at", "updated_at", "deleted_at"})),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista de empresas cargada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(CompanyAllRequest $request)
    {
        try {
            $companies = Company::with(['document_type', 'country', 'legal_representative', 'phone_country', 'logo'])
                ->when($request->filled('search'), function ($query) use ($request) {
                    return $query->search($request->input('search'));
                })
                ->when($request->boolean('with_trashed'), function ($query) {
                    return $query->withTrashed();
                })
                ->when($request->filled('column') && $request->filled('dir'), function ($query) use ($request) {
                    return $query->sort($request->input('column'), $request->input('dir'));
                });

            $companies = $companies->paginate($request->integer('per_page', $companies->count()));

            return $this->successResponse(
                new CompanyCollection($companies),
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
     *     path="/companies/find/{id}",
     *     tags={"Companies"},
     *     summary="Consultar una empresa",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Empresa consultada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="La empresa no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(CompanyFindRequest $request, $id)
    {
        try {
            $company = Company::with(['document_type' => ['person_type'], 'country', 'legal_representative', 'phone_country', 'logo'])
                ->withTrashed()
                ->findOrFail($id);

            return $this->successResponse(
                new CompanyResource($company),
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
     *     path="/companies/store",
     *     tags={"Companies"},
     *     summary="Crear una empresa",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\MediaType(mediaType="multipart/form-data", @OA\Schema(ref="#/components/schemas/CompanyRequest"))),
     *     @OA\Response(response=201, description="Empresa creada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="Datos inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function store(CompanyStoreRequest $request)
    {
        try {
            $company = new Company;
            $company->document_type_id = $request->integer('document_type_id');
            $company->document = $request->input('document');
            $company->name = $request->input('name');
            $company->trade_name = $request->input('trade_name');
            $company->country_id = $request->integer('country_id');
            $company->legal_representative_id = $request->integer('legal_representative_id');
            $company->email = $request->input('email');
            $company->address = $request->input('address');
            $company->neighborhood = $request->input('neighborhood');
            $company->phone_country_id = $request->integer('phone_country_id');
            $company->phone = $request->input('phone');
            $company->save();

            if ($request->hasFile('logo')) {
                app(FileService::class)->save(
                    $company,
                    $request->file('logo'),
                    $request->integer('logo_type_id'),
                    $request->integer('logo_subtype_id'),
                    'public',
                    'company'
                );
            }

            return $this->successResponse(
                new CompanyResource($company),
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
     *     path="/companies/update/{id}",
     *     tags={"Companies"},
     *     summary="Editar una empresa",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\RequestBody(required=true, @OA\MediaType(mediaType="multipart/form-data", @OA\Schema(ref="#/components/schemas/CompanyRequest"))),
     *     @OA\Response(response=200, description="Empresa actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function update(CompanyUpdateRequest $request, $id)
    {
        try {
            $company = Company::findOrFail($id);

            foreach (['document_type_id', 'country_id', 'legal_representative_id', 'phone_country_id'] as $field) {
                if ($request->has($field)) {
                    $company->{$field} = $request->integer($field);
                }
            }

            foreach (['document', 'name', 'trade_name', 'email', 'address', 'neighborhood', 'phone'] as $field) {
                if ($request->has($field)) {
                    $company->{$field} = $request->input($field);
                }
            }

            $company->save();

            if ($request->hasFile('logo')) {
                app(FileService::class)->save(
                    $company,
                    $request->file('logo'),
                    $request->integer('logo_type_id'),
                    $request->integer('logo_subtype_id'),
                    'public',
                    'company'
                );
            }

            return $this->successResponse(
                new CompanyResource($company),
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
     *     path="/companies/delete/{id}",
     *     tags={"Companies"},
     *     summary="Desactivar una empresa",
     *     description="No se puede desactivar mientras tenga sedes activas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Empresa desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="La empresa no existe, ya está desactivada o tiene sedes activas.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function delete(CompanyDeleteRequest $request, $id)
    {
        try {
            $company = Company::findOrFail($id);
            $company->delete();

            return $this->successResponse(
                new CompanyResource($company),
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
     *     path="/companies/restore/{id}",
     *     tags={"Companies"},
     *     summary="Restaurar una empresa",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer", example=1)),
     *     @OA\Response(response=200, description="Empresa restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="La empresa no existe o no está desactivada.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function restore(CompanyRestoreRequest $request, $id)
    {
        try {
            $company = Company::withTrashed()->findOrFail($id);
            $company->restore();

            return $this->successResponse(
                new CompanyResource($company),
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
}
