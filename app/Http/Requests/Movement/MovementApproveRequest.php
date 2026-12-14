<?php

namespace App\Http\Requests\Movement;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\ProductivityDetail;
use App\Models\Size;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Aprobar un traslado con lo mínimo: `movement_detail_id` y, si hace falta, las cantidades aceptadas por talla y la observación.
 * El origen, el destino y el estado se derivan siempre del traslado real (lo que mande el cliente se ignora). Sin cantidades se
 * acepta todo lo enviado; con cantidades, las tallas mencionadas usan su valor y las no mencionadas se aceptan completas (para
 * «no llegó nada de esta talla» se manda esa talla con 0). Sigue aceptando el cuerpo completo que manda la pantalla.
 */
class MovementApproveRequest extends FormRequest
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
        return ['movements.approve'];
    }

    public function rules(): array
    {
        return [
            'movement_origin_id' => ['required', 'exists:movements,id'],
            'movement_detail_id' => ['required', 'integer', 'exists:movement_details,id'],
            'origin' => ['required', 'array'],
            'origin.production_order_detail_id' => ['required', 'exists:production_order_details,id'],
            'origin.process' => ['required', 'array'],
            'origin.process.model_type' => ['required', 'in:'.implode(',', [Process::class, ProductivityDetail::class])],
            'origin.process.model_id' => ['required_with:origin.process.model_type',
                match ($this->input('origin.process.model_type')) {
                    Process::class => 'exists:subitems,id,item_id,'.Process::ITEM_ID,
                    ProductivityDetail::class => 'exists:productivity_details,id',
                    default => 'nullable'
                }],
            'destination' => ['required', 'array'],
            'destination.production_order_detail_id' => ['required', 'exists:production_order_details,id'],
            'destination.process' => ['required', 'array'],
            'destination.process.model_type' => ['required', 'in:'.implode(',', [Process::class])],
            'destination.process.model_id' => ['required_with:destination.process.model_type',
                match ($this->input('destination.process.model_type')) {
                    Process::class => 'exists:subitems,id,item_id,'.Process::ITEM_ID,
                    default => 'nullable'
                }],
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*.id' => ['nullable'],
            'quantities.*.size_id' => ['required', 'distinct', 'exists:subitems,id,item_id,'.Size::ITEM_ID],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'redistributions' => ['nullable', 'array'],
            'redistributions.*.output_size_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Size::ITEM_ID],
            'redistributions.*.input_size_id' => ['required', 'integer', 'exists:subitems,id,item_id,'.Size::ITEM_ID],
            'redistributions.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', 'in:'.implode(',', MovementDetail::statuses())],
            'observation' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'movement_origin_id' => 'Identificador del movimiento de origen',
            'movement_detail_id' => 'Identificador del detalle del movimiento',
            'origin.production_order_detail_id' => 'Detalle de la orden de producción de origen',
            'origin.process.model_type' => 'Tipo de modelo del proceso de origen',
            'origin.process.model_id' => 'Proceso de origen',
            'destination.production_order_detail_id' => 'Detalle de la orden de producción de destino',
            'destination.process.model_type' => 'Tipo de modelo del proceso de destino',
            'destination.process.model_id' => 'Proceso de destino',
            'quantities' => 'Cantidades del traslado',
            'quantities.*.size_id' => 'Talla',
            'quantities.*.quantity' => 'Cantidad',
            'redistributions.*.output_size_id' => 'Talla de salida',
            'redistributions.*.input_size_id' => 'Talla de entrada',
            'redistributions.*.quantity' => 'Cantidad redistribuida',
            'observation' => 'Observación',
            'status' => 'Estado del movimiento',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $movement_origin = Movement::find($this->input('movement_origin_id'));

            if ($movement_origin && ! $this->user()->processes()->whereKey($movement_origin->model_id)->exists()) {
                $validator->errors()->add('movement_origin_id', 'No tienes asignado el proceso de este movimiento.');
            }


            $origin_id = $this->input('origin.process.model_id');
            $destination_id = $this->input('destination.process.model_id');
            $from_productivity = $this->input('origin.process.model_type') === ProductivityDetail::class;

            // Al primer proceso (Corte) solo se ingresa desde Productividad: el origen debe ser un registro de trabajo
            $destination_process = is_numeric($destination_id) ? Process::find((int) $destination_id) : null;

            if ($destination_process?->isFirst()) {
                $approved_detail = $this->filled('movement_detail_id') ? MovementDetail::find($this->input('movement_detail_id')) : null;

                if (! $from_productivity
                    || ($approved_detail && (
                        $approved_detail->model_type !== ProductivityDetail::class
                        || (int) $approved_detail->model_id !== (int) $origin_id
                    ))
                ) {
                    $validator->errors()->add(
                        'origin.process.model_type',
                        "El ingreso a {$destination_process->name} solo puede venir de Productividad (un registro de trabajo)."
                    );
                }
            }

            if (! $from_productivity && $origin_id && $destination_id && is_numeric($origin_id) && is_numeric($destination_id)) {
                $origin_id = (int) $origin_id;
                $destination_id = (int) $destination_id;

                if ($origin_id !== $destination_id) {
                    $is_related_process = Process::where('id', $origin_id)
                        ->where(function ($query) use ($destination_id) {
                            $query
                                ->whereHas('after_processes', function ($subquery) use ($destination_id) {
                                    $subquery->where('id', $destination_id);
                                })
                                ->orWhereHas('before_processes', function ($subquery) use ($destination_id) {
                                    $subquery->where('id', $destination_id);
                                });
                        })
                        ->exists();

                    // Un proceso de resguardo (DISEÑO, EXTRAVIADO) recibe y devuelve unidades de cualquier proceso de la cadena, pero no hay traslados entre resguardos
                    $with_holding = Process::holding()->whereKey([$origin_id, $destination_id])->count() === 1;

                    if (! $is_related_process && ! $with_holding) {
                        $validator->errors()->add(
                            'destination.process.model_id',
                            'El proceso destino debe ser el mismo proceso o un proceso anterior o siguiente del proceso origen.'
                        );
                    }
                }
            }

            if ($this->filled('movement_detail_id') && is_array($this->input('quantities'))) {
                $movement_detail = MovementDetail::with('movement_detail_quantities')->find($this->input('movement_detail_id'));

                if ($movement_detail) {
                    if ((int) $movement_detail->movement_id !== (int) $this->input('movement_origin_id')) {
                        $validator->errors()->add(
                            'movement_detail_id',
                            'El detalle no pertenece al movimiento indicado.'
                        );
                    }

                    if ($movement_detail->status !== MovementDetail::PENDING) {
                        $validator->errors()->add(
                            'movement_detail_id',
                            'Solo se pueden aprobar movimientos que estén pendientes.'
                        );
                    }

                    $original_quantities = $movement_detail->movement_detail_quantities
                        ->keyBy('id');

                    $original_total = $movement_detail->movement_detail_quantities
                        ->sum('quantity');

                    $received_quantities = collect($this->input('quantities'));

                    $received_total = $received_quantities->sum(
                        function ($quantity) {
                            return (int) ($quantity['quantity'] ?? 0);
                        }
                    );

                    if ($received_total > $original_total) {
                        $validator->errors()->add(
                            'quantities',
                            "La cantidad total aceptada ({$received_total}) no puede superar las unidades enviadas ({$original_total})."
                        );
                    }

                    foreach ($received_quantities as $index => $quantity) {
                        $quantity_id = $quantity['id'] ?? null;
                        $size_id = $quantity['size_id'] ?? null;

                        if ($quantity_id !== null && $quantity_id !== '') {
                            $original_quantity = $original_quantities->get(
                                $quantity_id
                            );

                            if (! $original_quantity || (int) $original_quantity->size_id !== (int) $size_id
                            ) {
                                $validator->errors()->add(
                                    "quantities.{$index}.id",
                                    'La cantidad indicada no pertenece a este movimiento o no corresponde a la talla enviada.'
                                );
                            }
                        }
                    }
                }
            }

            $redistributions = $this->input('redistributions', []);

            if (! is_array($redistributions)) {
                $redistributions = [];
            }

            foreach ($redistributions as $index => $redistribution) {
                $output_size_id = $redistribution['output_size_id'] ?? null;
                $input_size_id = $redistribution['input_size_id'] ?? null;

                if (
                    $output_size_id &&
                    $input_size_id &&
                    (int) $output_size_id === (int) $input_size_id
                ) {
                    $validator->errors()->add(
                        "redistributions.{$index}.input_size_id",
                        'La talla origen y la talla destino deben ser diferentes.'
                    );
                }
            }
        });
    }

    protected function prepareForValidation()
    {
        $detail = MovementDetail::with(['movement', 'movement_detail_quantities', 'model'])->find($this->input('movement_detail_id'));

        if (! $detail || ! $detail->movement) {
            return;
        }

        $movement = $detail->movement;
        $origin = $detail->model;

        // El origen sale del traslado: otro movimiento (su proceso) o un registro de Productividad
        $origin_data = $origin instanceof Movement
            ? [
                'production_order_detail_id' => $origin->production_order_detail_id,
                'process' => ['model_type' => $origin->model_type, 'model_id' => $origin->model_id],
            ]
            : [
                'production_order_detail_id' => $movement->production_order_detail_id,
                'process' => ['model_type' => $detail->model_type, 'model_id' => $detail->model_id],
            ];

        $this->merge([
            'movement_origin_id' => $detail->movement_id,
            'origin' => $origin_data,
            'destination' => [
                'production_order_detail_id' => $movement->production_order_detail_id,
                'process' => ['model_type' => $movement->model_type, 'model_id' => $movement->model_id],
            ],
            'status' => MovementDetail::APPROVED,
            'quantities' => $this->completedQuantities($detail),
        ]);
    }

    /**
     * Las cantidades aceptadas completas: sin cantidades, todo lo enviado; con cantidades, las tallas mencionadas usan su valor
     * (con el id de su cantidad) y las que no se mencionan se aceptan completas.
     *
     * @return array<int, mixed>
     */
    private function completedQuantities(MovementDetail $detail): array
    {
        $original = $detail->movement_detail_quantities;
        $sent = $this->input('quantities');

        $sent = is_array($sent) ? $sent : [];

        $completed = [];
        $listed = [];

        foreach ($sent as $quantity) {
            if (! is_array($quantity)) {
                $completed[] = $quantity;

                continue;
            }

            $match = ($quantity['id'] ?? null) !== null && ($quantity['id'] ?? '') !== ''
                ? $original->firstWhere('id', $quantity['id'])
                : $original->firstWhere('size_id', $quantity['size_id'] ?? null);

            if ($match && (($quantity['id'] ?? null) === null || ($quantity['id'] ?? '') === '')) {
                $quantity['id'] = $match->id;
            }

            if ($match) {
                $listed[] = $match->id;
            }

            $completed[] = $quantity;
        }

        foreach ($original->whereNotIn('id', $listed) as $row) {
            $completed[] = ['id' => $row->id, 'size_id' => $row->size_id, 'quantity' => $row->quantity];
        }

        return $completed;
    }
}
