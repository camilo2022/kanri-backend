<?php

namespace App\Http\Requests\Movement;

use App\Models\Movement;
use App\Models\MovementDetail;
use App\Models\Process;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Size;
use App\Services\PermissionService;
use App\Services\ProcessAccessService;
use App\Services\ProductivityDetailService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class MovementSaveRequest extends FormRequest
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
        return ['movements.save'];
    }

    public function rules(): array
    {
        return [
            'movement_origin_id' => ['required', 'exists:movements,id'],
            'movement_detail_id' => ['sometimes', 'exists:movement_details,id'],
            'origin' => ['required', 'array'],
            'origin.production_order_detail_id' => ['required', 'exists:production_order_details,id'],
            'origin.process' => ['required', 'array'],
            'origin.process.model_type' => ['required', 'in:'.implode(',', [Process::class])],
            'origin.process.model_id' => ['required_with:origin.process.model_type',
                match ($this->input('origin.process.model_type')) {
                    Process::class => 'exists:subitems,id,item_id,'.Process::ITEM_ID,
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

            if ($movement_origin && ! app(ProcessAccessService::class)->allows($this->user(), [$movement_origin->model_id])) {
                $validator->errors()->add('movement_origin_id', 'No tienes asignado el proceso de este movimiento.');
            }

            // Al crear, el origen que se valida (movement_origin_id) es el que se guarda: el lote y el proceso enviados tienen que ser los suyos
            if ($movement_origin && ! $this->filled('movement_detail_id') && (
                (int) $this->input('origin.production_order_detail_id') !== (int) $movement_origin->production_order_detail_id
                || $this->input('origin.process.model_type') !== $movement_origin->model_type
                || (int) $this->input('origin.process.model_id') !== (int) $movement_origin->model_id
            )) {
                $validator->errors()->add('movement_origin_id', 'El origen indicado no corresponde al movimiento de origen.');
            }

            foreach (['origin', 'destination'] as $side) {
                $detail_id = $this->input("$side.production_order_detail_id");

                if (is_numeric($detail_id) && ProductionOrderDetail::whereKey($detail_id)->whereHas('production_order', fn ($query) => $query->where('status', ProductionOrder::CANCELLED))->exists()) {
                    $validator->errors()->add("$side.production_order_detail_id", 'La orden de producción está cancelada.');
                }
            }

            $origin_id = $this->input('origin.process.model_id');
            $destination_id = $this->input('destination.process.model_id');

            if (
                $origin_id &&
                $destination_id &&
                is_numeric($origin_id) &&
                is_numeric($destination_id)
            ) {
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

                    // Un proceso de resguardo (DISEÑO, EXTRAVIADO) recibe unidades de cualquier proceso de la cadena y las devuelve a
                    // cualquiera (menos al primero), aunque el lote no haya pasado por él, pero no hay traslados entre resguardos
                    $origin_is_holding = Process::holding()->whereKey($origin_id)->exists();
                    $destination_is_holding = Process::holding()->whereKey($destination_id)->exists();
                    $to_holding = $destination_is_holding && ! $origin_is_holding;
                    $from_holding = $origin_is_holding && ! $destination_is_holding;

                    if ($from_holding && Process::find($destination_id)?->isFirst()) {
                        $validator->errors()->add('destination.process.model_id', 'El primer proceso solo recibe ingresos de Productividad.');
                    }

                    if (! $is_related_process && ! $to_holding && ! $from_holding) {
                        $validator->errors()->add(
                            'destination.process.model_id',
                            'El proceso destino debe ser el mismo proceso o un proceso anterior o siguiente del proceso origen.'
                        );
                    }
                }
            }

            if ($this->filled('movement_detail_id') && MovementDetail::where('id', $this->input('movement_detail_id'))->where('status', '!=', MovementDetail::PENDING)->exists()) {
                $validator->errors()->add(
                    'status',
                    'Solo se pueden guardar movimientos que estén pendientes.'
                );
            }

            if (
                $this->input('status') === MovementDetail::APPROVED &&
                $this->filled('movement_detail_id') &&
                is_array($this->input('quantities'))
            ) {
                $movement_detail = MovementDetail::with(
                    'movement_detail_quantities'
                )->find($this->input('movement_detail_id'));

                if ($movement_detail) {

                    if (
                        (int) $movement_detail->movement_id !==
                        (int) $this->input('movement_origin_id')
                    ) {
                        $validator->errors()->add(
                            'movement_detail_id',
                            'El detalle no pertenece al movimiento indicado.'
                        );
                    }

                    $original_quantities = $movement_detail
                        ->movement_detail_quantities
                        ->keyBy('id');

                    $original_total = $movement_detail
                        ->movement_detail_quantities
                        ->sum('quantity');

                    $received_quantities = collect(
                        $this->input('quantities')
                    );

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

                            if (
                                ! $original_quantity ||
                                (int) $original_quantity->size_id !==
                                (int) $size_id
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

            $with_holding = $origin_id && $destination_id && is_numeric($origin_id) && is_numeric($destination_id)
                && Process::holding()->whereKey([(int) $origin_id, (int) $destination_id])->exists();

            if ($with_holding && ! $this->filled('movement_detail_id')) {
                $origin_lot = Movement::find($this->input('movement_origin_id'));

                if ($origin_lot && (int) $origin_lot->production_order_detail_id !== (int) $this->input('destination.production_order_detail_id')) {
                    $validator->errors()->add('destination.production_order_detail_id', 'Desde o hacia el proceso de resguardo solo se trasladan unidades del mismo lote.');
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

            // Un traslado nuevo o editado (sin estado) no puede sacar de una talla más de lo que el proceso tiene en inventario:
            // ingresos aprobados − salidas aprobadas y pendientes (sin contar el traslado que se edita), igual que la curva de la pantalla.
            // Lo que sale de una talla es lo trasladado − lo que recibe por redistribución + lo que dona
            if (! $this->filled('status') && is_array($this->input('quantities'))) {
                $movement = Movement::find($this->input('movement_origin_id'));

                if ($movement) {
                    $available_by_size = $movement->availableBySize((int) $this->input('movement_detail_id'));

                    $requested_by_size = collect($this->input('quantities'))->groupBy('size_id')->map->sum('quantity');
                    $receiving_now = collect($redistributions)->groupBy('input_size_id')->map->sum('quantity');
                    $donating_now = collect($redistributions)->groupBy('output_size_id')->map->sum('quantity');

                    $size_ids = $requested_by_size->keys()->merge($receiving_now->keys())->merge($donating_now->keys())->unique();

                    foreach ($size_ids as $size_id) {
                        $available = (int) $available_by_size->get($size_id, 0);

                        $leaving = (int) $requested_by_size->get($size_id, 0)
                            - (int) $receiving_now->get($size_id, 0)
                            + (int) $donating_now->get($size_id, 0);

                        if ($leaving <= 0 || $leaving <= $available) {
                            continue;
                        }

                        $index = collect($this->input('quantities'))->search(fn ($quantity) => (int) ($quantity['size_id'] ?? 0) === (int) $size_id);

                        $validator->errors()->add(
                            $index === false ? 'redistributions' : "quantities.{$index}.quantity",
                            'No hay suficientes unidades en el proceso. Disponible: '.max(0, $available).'.'
                        );
                    }
                }
            }

            // Traslados solo de lo trabajado (configuración del proceso de origen): hacia un proceso siguiente no sale más de lo
            // que el lote ya trabajó en Productividad, por total y sin talla (la productividad no dice qué talla se hizo), menos
            // lo que ya salió (aprobado o pendiente, sin contar el traslado que se edita)
            if (! $this->filled('status') && is_array($this->input('quantities')) && $validator->errors()->isEmpty()) {
                $movement = Movement::find($this->input('movement_origin_id'));
                $origin_process = $movement?->model_type === Process::class ? Process::find($movement->model_id) : null;
                $service = app(ProductivityDetailService::class);

                if ($origin_process && $service->transfersWorkedOnly($origin_process)) {
                    $following = $origin_process->after_processes()->get()->pluck('id');
                    $production_order = $movement->production_order_detail?->production_order;
                    $worked = $production_order && $following->contains((int) $this->input('destination.process.model_id'))
                        ? $service->workedUnits($production_order, $origin_process)
                        : null;

                    if ($worked !== null) {
                        $sent = (int) MovementDetail::with(['movement_detail_quantities'])
                            ->where('model_type', Movement::class)
                            ->whereIn('model_id', Movement::select('id')
                                ->where('model_type', Process::class)
                                ->where('model_id', $origin_process->id)
                                ->whereIn('production_order_detail_id', ProductionOrderDetail::select('id')->where('production_order_id', $production_order->id)))
                            ->whereIn('status', [MovementDetail::PENDING, MovementDetail::APPROVED])
                            ->where('id', '!=', (int) $this->input('movement_detail_id'))
                            ->whereHas('movement', fn ($query) => $query->where('model_type', Process::class)->whereIn('model_id', $following))
                            ->get()
                            ->sum(fn (MovementDetail $detail) => $detail->movement_detail_quantities->sum('quantity'));
                        $requested = (int) collect($this->input('quantities'))->sum('quantity');
                        $left = max(0, $worked - $sent);

                        if ($requested > $left) {
                            $validator->errors()->add('quantities', "En {$origin_process->name} se han trabajado {$worked} unidades de esta referencia".($sent ? " y ya se trasladaron {$sent}" : '').": puedes trasladar hasta {$left}.");
                        }
                    }
                }
            }
        });
    }
}
