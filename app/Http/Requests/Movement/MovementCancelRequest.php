<?php

namespace App\Http\Requests\Movement;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MovementCancelRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['movements.cancel'];
    }

    public function rules(): array
    {
        return [
            'movement_detail_id' => ['required', 'integer', 'exists:movement_details,id'],
            'observation' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'movement_detail_id' => 'Traslado',
            'observation' => 'Observación',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $movement_detail = MovementDetail::with('model')->find($this->input('movement_detail_id'));

            if ($movement_detail && $movement_detail->model_type !== Movement::class) {
                $validator->errors()->add(
                    'movement_detail_id',
                    'Este ingreso viene de productividad: las unidades ya se trabajaron y no se puede cancelar. Apruébalo con las unidades que realmente hay.'
                );
            } elseif ($movement_detail && ! app(ProcessAccessService::class)->allows($this->user(), [$movement_detail->model?->model_id])) {
                // Cancelar lo hace el proceso que envía: el del movimiento de origen del traslado
                $validator->errors()->add('movement_detail_id', 'No tienes asignado el proceso que envía este traslado.');
            }

            // Cancelar no crea ni mueve unidades: el traslado ya se validó al guardarse, solo debe seguir pendiente
            if ($movement_detail && $movement_detail->status !== MovementDetail::PENDING) {
                $validator->errors()->add(
                    'movement_detail_id',
                    'Solo se pueden cancelar movimientos que estén pendientes.'
                );
            }
        });
    }
}
