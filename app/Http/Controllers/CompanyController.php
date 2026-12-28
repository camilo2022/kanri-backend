<?php

namespace App\Http\Controllers;

use App\Http\Requests\Company\CompanyAllRequest;
use App\Http\Requests\Company\CompanyDeleteRequest;
use App\Http\Requests\Company\CompanyFindRequest;
use App\Http\Requests\Company\CompanyRestoreRequest;
use App\Http\Requests\Company\CompanySettingRequest;
use App\Http\Requests\Company\CompanyStoreRequest;
use App\Http\Requests\Company\CompanyUpdateRequest;
use App\Http\Resources\Company\CompanyCollection;
use App\Http\Resources\Company\CompanyResource;
use App\Models\Company;
use App\Services\BranchZoningService;
use App\Traits\ApiMessage;
use App\Traits\ApiResponser;

/**
 * @OA\Tag(
 *     name="Companies",
 *     description="Endpoints para gestionar las razones sociales de los clientes"
 * )
 *
 * @OA\Schema(
 *     schema="CompanyDetail",
 *     type="object",
 *     description="Razón social como la entrega `CompanyResource` (find, store, update, delete, restore).",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="customer", type="object", description="Cliente al que pertenece."),
 *     @OA\Property(property="document_type", type="object", description="Tipo de documento."),
 *     @OA\Property(property="document", type="string", description="NIT. Único.", example="900123456"),
 *     @OA\Property(property="name", type="string", description="Razón social.", example="EJEMPLO S.A.S."),
 *     @OA\Property(property="email", type="string", description="Correo.", example="contacto@ejemplo.test"),
 *     @OA\Property(property="phone_country", type="object", description="País del teléfono."),
 *     @OA\Property(property="phone", type="string", description="Teléfono.", example="3104567812"),
 *     @OA\Property(property="created_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="updated_at", type="string", example="2026-12-17 10:00:00"),
 *     @OA\Property(property="deleted_at", type="string", nullable=true, example=null)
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
 *     required={"customer_id", "document_type_id", "document", "name", "phone_country_id", "phone"},
 *     @OA\Property(property="customer_id", type="integer", description="Cliente activo al que pertenece.", example=1),
 *     @OA\Property(property="document_type_id", type="integer", description="Tipo de documento activo.", example=422),
 *     @OA\Property(property="document", type="string", description="Único. Debe cumplir alguna regla del tipo de documento.", example="900123456"),
 *     @OA\Property(property="name", type="string", maxLength=150, description="En mayúsculas. Razón social.", example="EJEMPLO S.A.S."),
 *     @OA\Property(property="email", type="string", format="email", nullable=true),
 *     @OA\Property(property="phone_country_id", type="integer"),
 *     @OA\Property(property="phone", type="string", description="Debe cumplir alguna regla del país del teléfono.")
 * )
 */
class CompanyController extends Controller
{
    use ApiMessage, ApiResponser;

    /**
     * @OA\Get(
     *     path="/customers/companies/all/{customer_id}",
     *     tags={"Companies"},
     *     summary="Listar las razones sociales",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="customer_id", in="path", required=false, description="Solo las razones sociales de este cliente. Sin él, todas.", @OA\Schema(type="integer", example=1)),
     *     @OA\Parameter(name="search", in="query", required=false, description="Busca en documento, nombre, correo y teléfono.", @OA\Schema(type="string")),
     *     @OA\Parameter(name="column", in="query", required=false, description="Columna para ordenar. Solo se aplica junto con `dir`.", @OA\Schema(type="string")),
     *     @OA\Parameter(ref="#/components/parameters/Dir"),
     *     @OA\Parameter(ref="#/components/parameters/PerPage"),
     *     @OA\Parameter(ref="#/components/parameters/Page"),
     *     @OA\Parameter(ref="#/components/parameters/WithTrashed"),
     *     @OA\Response(response=200, description="Lista cargada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyListResponse")),
     *     @OA\Response(response=422, description="Parámetros de consulta inválidos.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function all(CompanyAllRequest $request)
    {
        try {
            $companies = Company::with(['customer', 'document_type' => ['person_type'], 'phone_country', 'level'])
                ->when($request->filled('customer_id'), fn ($query) => $query->where('customer_id', $request->integer('customer_id')))
                ->when($request->filled('zone_id') || $request->filled('subzone_id'), fn ($query) => $query->whereHas('branches', fn ($branches) => app(BranchZoningService::class)->inZone($branches, $request->integer('zone_id') ?: null, $request->integer('subzone_id') ?: null)))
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
     *     path="/customers/companies/find/{id}",
     *     tags={"Companies"},
     *     summary="Consultar una razón social",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Razón social consultada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="Razón social no existe.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function find(CompanyFindRequest $request, $id)
    {
        try {
            $company = Company::with(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches'])->withTrashed()->findOrFail($id);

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
     *     path="/customers/companies/store",
     *     tags={"Companies"},
     *     summary="Crear una razón social",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/CompanyRequest")),
     *     @OA\Response(response=201, description="Razón social creada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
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
            $company->document = $request->input('document');
            $company->name = $request->input('name');
            $company->email = $request->input('email');
            $company->phone = $request->input('phone');
            $company->customer_id = $request->integer('customer_id');
            $company->document_type_id = $request->integer('document_type_id');
            $company->phone_country_id = $request->integer('phone_country_id');
            $company->save();

            $company->load(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches']);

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
     *     path="/customers/companies/update/{id}",
     *     tags={"Companies"},
     *     summary="Editar una razón social",
     *     description="Solo se envía lo que cambia: un campo que no llega queda como estaba. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(ref="#/components/schemas/CompanyRequest")),
     *     @OA\Response(response=200, description="Razón social actualizada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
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

            foreach (['customer_id', 'document_type_id', 'phone_country_id'] as $field) {
                if ($request->has($field)) {
                    $company->{$field} = $request->integer($field);
                }
            }

            foreach (['document', 'name', 'email', 'phone'] as $field) {
                if ($request->has($field)) {
                    $company->{$field} = $request->input($field);
                }
            }

            $company->save();

            $company->load(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches']);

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
     * @OA\Put(
     *     path="/customers/companies/setting/{id}",
     *     tags={"Companies"},
     *     summary="Configurar las reglas comerciales de una razón social",
     *     description="Se envía solo la sección que cambia (`billing`, `dispatch`, `curve` o `visit`): las demás se conservan. Una sección en null se quita. `billing.document_percentage` es el máximo que se puede facturar por documento; lo demás es oficial. `dispatch` es un valor máximo en pesos cada cierto número de días. Si nada cambia responde 422 «No hiciste ningún cambio para actualizar.».",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\RequestBody(required=true, @OA\JsonContent(
     *         @OA\Property(property="settings", type="object",
     *             @OA\Property(property="billing", type="object", nullable=true, @OA\Property(property="document_percentage", type="number", example=30)),
     *             @OA\Property(property="dispatch", type="object", nullable=true, @OA\Property(property="limit_amount", type="integer", example=5000000), @OA\Property(property="limit_days", type="integer", example=7)),
     *             @OA\Property(property="curve", type="object", nullable=true, @OA\Property(property="allow_changes", type="boolean", example=false)),
     *             @OA\Property(property="visit", type="object", nullable=true, @OA\Property(property="radius", type="integer", description="Metros alrededor de la sucursal para detectarla al iniciar una visita (por defecto 150).", example=150))
     *         )
     *     )),
     *     @OA\Response(response=200, description="Razón social configurada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="Datos inválidos o sin cambios.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
     *     @OA\Response(response=401, ref="#/components/responses/Unauthorized"),
     *     @OA\Response(response=403, ref="#/components/responses/Forbidden"),
     *     @OA\Response(response=500, ref="#/components/responses/ServerError")
     * )
     */
    public function setting(CompanySettingRequest $request, $id)
    {
        try {
            $company = Company::findOrFail($id);
            $company->settings = $request->mergedSettings();
            $company->save();

            $company->load(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches']);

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
     *     path="/customers/companies/delete/{id}",
     *     tags={"Companies"},
     *     summary="Desactivar una razón social",
     *     description="No se puede desactivar una razón social que tenga sucursales activas.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Razón social desactivada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="La razón social no existe, ya está desactivada o tiene sucursales activas.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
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

            $company->load(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches']);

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
     *     path="/customers/companies/restore/{id}",
     *     tags={"Companies"},
     *     summary="Restaurar una razón social",
     *     description="El cliente de la razón social debe estar activo.",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(ref="#/components/parameters/PathId"),
     *     @OA\Response(response=200, description="Razón social restaurada correctamente", @OA\JsonContent(ref="#/components/schemas/CompanyResponse")),
     *     @OA\Response(response=422, description="La razón social no existe, no está desactivada o su cliente está desactivado.", @OA\JsonContent(ref="#/components/schemas/ValidationErrorResponse")),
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

            $company->load(['customer', 'document_type' => ['person_type'], 'phone_country', 'level', 'branches']);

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
