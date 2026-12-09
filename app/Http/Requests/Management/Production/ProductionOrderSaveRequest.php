<?php

namespace App\Http\Requests\Management\Production;

use App\Models\Color;
use App\Models\Piece;
use App\Models\Process;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderDetail;
use App\Models\Supplier;
use App\Models\Supply;
use App\Models\TechnicalSheet;
use App\Services\PermissionService;
use App\Services\ProductionPlanService;
use App\Services\ProductionOrderCurveService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ProductionOrderSaveRequest extends FormRequest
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
        return ['management.production.save'];
    }

    public function rules(): array
    {
        return [
            'id' => ['nullable', 'exists:production_orders,id'],
            'technical_sheet_id' => ['required', 'exists:technical_sheets,id'],
            'cut' => ['required', 'string', 'regex:/^[A-Z]$/'],
            'status' => ['required', 'in:'.implode(',', [ProductionOrder::PENDING, ProductionOrder::APPROVED, ProductionOrder::CANCELLED])],
            'production_place' => ['required', 'string', 'in:BLESS,SATELITE'],
            'supplier_id' => ['nullable', 'required_if:production_place,SATELITE', 'exists:subitems,id,item_id,'.Supplier::ITEM_ID],
            'priority' => ['required', 'in:'.implode(',', ProductionOrder::priorities())],
            'color_id' => ['required', 'exists:subitems,id,item_id,'.Color::ITEM_ID],
            'settings' => ['nullable', 'array'],
            'reasigned_curve' => ['boolean'],
            'reassigned_origins' => ['nullable', 'required_if:reasigned_curve,true', 'array', 'min:1'],
            'reassigned_origins.*.production_order_id' => ['required', 'integer', 'exists:production_orders,id'],
            'reassigned_origins.*.selected_rows' => ['required', 'array', 'min:1'],
            'reassigned_origins.*.selected_rows.*' => ['string', 'in:NACIONAL,MEDELLIN,STARA'],
            'reassigned_origins.*.reassigned_details' => ['required', 'array', 'min:1'],
            'production_order_details' => ['required', 'array', 'min:1'],
            'production_order_details.*.model_type' => ['required',  'in:'.implode(',', [Product::class, Supply::class, Color::class, Process::class, Piece::class, ProductionOrder::class])],
            'production_order_details.*.model_id' => ['nullable', 'numeric'],
            'production_order_details.*.destination' => ['nullable', 'string', 'in:NACIONAL,MEDELLIN,STARA'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'No puede ser posterior a :date.',
            'cut.regex' => 'Debe ser una sola letra de la A a la Z.',
        ];
    }

    public function attributes(): array
    {
        return [
            'technical_sheet_id' => 'Identificador de la ficha técnica',
            'efficiency' => 'Eficiencia',
            'cut' => 'Identificador de lote',
            'fabric_id' => 'Identificador de la tela',
            'color_id' => 'Color',
            'width' => 'Ancho de la tela',
            'pocket_fabric' => 'Indicador de uso de tela de bolsillo',
            'observation' => 'Observación',
            'status' => 'Estado de la orden de producción',
        ];
    }

    private function getNextCut(string $cut): ?string
    {
        $cut = mb_strtoupper(trim($cut), 'UTF-8');

        return preg_match('/^[A-Y]$/', $cut) ? chr(ord($cut) + 1) : null;
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->boolean('reasigned_curve')) {
                $started_orders = app(ProductionOrderCurveService::class)->startedAmong(collect($this->input('reassigned_origins'))->pluck('production_order_id')->all());

                $reassign_origins = $this->input('reassigned_origins');

                foreach (app(ProductionOrderCurveService::class)->reassignmentErrors(is_array($reassign_origins) ? $reassign_origins : [], $this->id ? (int) $this->id : null) as $index => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add("reassigned_origins.$index.reassigned_details", $message);
                    }
                }

                foreach ($this->input('reassigned_origins') ?? [] as $index => $origin) {
                    if (in_array((int) ($origin['production_order_id'] ?? 0), $started_orders, true)) {
                        $validator->errors()->add(
                            "reassigned_origins.$index.production_order_id",
                            'No se puede reasignar curva de un lote que ya se empezó a trabajar o está programado.'
                        );
                    }
                }
            }

            // Cada detalle que llega con id debe ser de esta orden; una orden nueva no trae ninguno
            $sent_ids = [];

            foreach ((array) $this->input('production_order_details', []) as $index => $item) {
                if (is_array($item) && filled($item['id'] ?? null)) {
                    $sent_ids[$index] = $item['id'];
                }
            }

            if ($sent_ids) {
                $own_ids = $this->id
                    ? ProductionOrderDetail::where('production_order_id', (int) $this->id)->whereIn('id', array_filter($sent_ids, 'is_numeric'))->pluck('id')->map(fn ($id) => (int) $id)->all()
                    : [];

                foreach ($sent_ids as $index => $detail_id) {
                    if (! is_numeric($detail_id) || ! in_array((int) $detail_id, $own_ids, true)) {
                        $validator->errors()->add("production_order_details.$index.id", 'El detalle no pertenece a esta orden.');
                    }
                }
            }

            // Un lote ya empezado no cambia de estado ni de curva, ni recibe curva reasignada
            $curve_service = app(ProductionOrderCurveService::class);
            $started_order = $this->id ? ProductionOrder::find((int) $this->id) : null;

            if ($started_order?->status === ProductionOrder::CANCELLED && $this->input('status') !== ProductionOrder::CANCELLED) {
                $validator->errors()->add('status', 'Una orden cancelada no se puede reactivar.');
            }

            if ($started_order && $curve_service->isStarted($started_order->id)) {
                $input_details = $this->input('production_order_details', []);

                foreach ($curve_service->startedChanges($started_order, $this->input('status'), is_array($input_details) ? $input_details : [], $this->boolean('reasigned_curve'), $this->input('cut')) as $change) {
                    $validator->errors()->add(match ($change['field']) {
                        'status' => 'status',
                        'cut' => 'cut',
                        'curve' => $change['destination'] ? 'curve.'.$change['destination'] : 'curve',
                        default => 'reassigned_origins',
                    }, $change['message']);
                }
            }

            $current_cut = mb_strtoupper(trim($this->cut ?? ''), 'UTF-8');

            if ($this->technical_sheet_id && $current_cut && ! $validator->errors()->has('cut')) {
                // Los lotes borrados conservan su letra: cuentan igual que los demás
                $same_sheet = ProductionOrder::withTrashed()->where('technical_sheet_id', $this->technical_sheet_id);

                if ((clone $same_sheet)->where('cut', $current_cut)->when($this->id, fn ($query) => $query->where('id', '!=', $this->id))->exists()) {
                    $validator->errors()->add('cut', 'Ya existe un lote con ese corte para esta referencia.');
                } elseif ($this->id === null) {
                    $last_production_order = $same_sheet->orderByDesc('id')->first();

                    if ($last_production_order) {
                        $expectedCut = $this->getNextCut($last_production_order->cut);

                        if ($expectedCut === null) {
                            $validator->errors()->add('cut', 'No se pueden crear más lotes: el último lote de esta referencia es el Z.');
                        } elseif ($current_cut !== $expectedCut) {
                            $validator->errors()->add('cut', 'No es consecutivo.');
                        }
                    } elseif ($current_cut !== 'A') {
                        $validator->errors()->add('cut', 'El primer corte de esta ficha técnica debe ser A.');
                    }
                }
            }

            $details = $this->production_order_details ?? [];

            $hasSupply = collect($details)->contains(function ($detail) {
                return ($detail['model_type'] ?? null) === Supply::class;
            });

            if (! $hasSupply) {
                $validator->errors()->add('fabric_id', 'Es obligatorio.');
            }

            $hasProducts = collect($details)->contains(function ($detail) {
                return ($detail['model_type'] ?? null) === Product::class;
            });

            if (! $hasProducts) {
                $validator->errors()->add('curve', 'Es obligatorio.');
            }

            $technical_sheet = TechnicalSheet::with(['products'])->find($this->technical_sheet_id);

            foreach ($details as $index => $detail) {
                $model = $detail['model_type'] ?? null;
                $destination = $detail['destination'] ?? null;

                // Cada error va a la celda que lo muestra en Gestión de producción
                $cell = match ($model) {
                    Product::class => $destination ? "curve.$destination" : 'curve',
                    Supply::class => 'fabric_id',
                    Color::class => 'color_id',
                    default => "production_order_details.$index.model_id",
                };

                if (! $model || ! class_exists($model)) {
                    $validator->errors()->add($cell, 'El tipo de modelo no es válido.');

                    continue;
                }

                if (! isset($detail['model_id']) || ! is_scalar($detail['model_id'])) {
                    $validator->errors()->add($cell, 'No hay identificador del detalle.');

                    continue;
                }

                if (! $model::whereKey($detail['model_id'])->exists()) {
                    $validator->errors()->add($cell, 'El modelo seleccionado no existe.');

                    continue;
                }

                if ($model === Product::class) {
                    $size_errors = app(ProductionOrderCurveService::class)->sizeErrors($detail['sizes'] ?? null);

                    foreach ($size_errors as $size_error) {
                        $validator->errors()->add($cell, $size_error);
                    }

                    if ($size_errors) {
                        continue;
                    }

                    if (empty($destination)) {
                        $validator->errors()->add($cell, 'El destino es obligatorio para los productos.');
                    }

                    // NACIONAL y MEDELLIN llevan el producto de la ficha; STARA, uno de sus productos STARA
                    $right_product = $destination === 'STARA'
                        ? (bool) $technical_sheet?->products->contains('id', (int) $detail['model_id'])
                        : (int) $detail['model_id'] === (int) $technical_sheet?->product_id;

                    if ($destination && ! $right_product) {
                        $validator->errors()->add($cell, "El producto no corresponde al destino $destination de la ficha técnica.");
                    }

                    if ((array_sum(array_column($detail['sizes'], 'quantity')) === 0) && $detail['id'] === null) {
                        $validator->errors()->add(
                            "curve.$destination",
                            'Es obligatorio ingresar curva.'
                        );

                        continue;
                    }
                }

                if ($model === Supply::class) {
                    if (! empty($detail['model_id'])) {
                        $supply = Supply::with('supply_type')->find($detail['model_id']);
                        $supply_type = $supply->supply_type->first();

                        if (! $supply_type) {
                            $validator->errors()->add('fabric_id', 'El insumo seleccionado no tiene tipo de insumo.');

                            continue;
                        }

                        $settings = $supply_type->settings;

                        if (! empty($this->color_id)) {
                            $exists = $supply
                                ->related(Color::class)
                                ->where('id', $this->color_id)
                                ->exists();

                            if (! $exists) {
                                $validator->errors()->add(
                                    'color_id',
                                    'El color seleccionado no esta asociado a la tela.'
                                );
                            }
                        }

                        if (empty($settings->in_production_order) && ($settings->paragraph ?? null) !== 'fabric') {
                            $validator->errors()->add(
                                'fabric_id',
                                'El tipo de insumo no es apto para asociar una orden de producción'
                            );
                        }
                    }
                }

                if ($model === Color::class) {
                    if ($detail['model_id'] !== $this->color_id) {
                        $validator->errors()->add(
                            "production_order_details.$index.model_id",
                            'El modelo seleccionado no corresponde con el color de la tela seleccionada.'
                        );

                        continue;
                    }
                }

                if ($model === Process::class) {

                    $process = Process::with(['before_processes', 'after_processes'])->find($detail['model_id']);

                    if (! $process) {
                        continue;
                    }

                    $current_date = data_get($detail, 'settings.date');
                    $saved_date = $this->filled('id')
                        ? (ProductionOrderDetail::where('production_order_id', $this->integer('id'))
                            ->where('model_type', Process::class)
                            ->where('model_id', $process->id)
                            ->whereNull('destination')
                            ->first()?->settings->date ?? null)
                        : null;

                    // Con trabajo hecho en el proceso (completo o a medias), la fecha que tenía no se cambia ni se quita
                    if ($saved_date && $current_date !== $saved_date && $this->filled('id')
                        && app(ProductionPlanService::class)->workedInProcess($this->integer('id'), $process->id)) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", "Esta referencia ya se trabajó en {$process->name}: su fecha no se puede cambiar.");

                        continue;
                    }

                    // Una orden cancelada no se programa: no admite fecha nueva ni cambiada en ningún proceso (quitarla sí se puede)
                    if ($current_date && $current_date !== $saved_date && $this->input('status') === ProductionOrder::CANCELLED) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", 'Una orden cancelada no se puede programar: no admite fecha en ningún proceso.');

                        continue;
                    }

                    // Una orden pendiente tampoco se programa: primero debe aprobarse
                    if ($current_date && $current_date !== $saved_date && $this->input('status') === ProductionOrder::PENDING) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", 'Una orden pendiente no se puede programar: debe estar aprobada para tener fecha en un proceso.');

                        continue;
                    }

                    if (! $current_date) {
                        continue;
                    }

                    // Solo se revisa la fecha nueva o cambiada: las que ya estaban no impiden guardar otros datos

                    if ($current_date !== $saved_date
                        && ($error = ProductionOrder::planningError($this->integer('technical_sheet_id'), $process))) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", $error);

                        continue;
                    }

                    // Una fecha nueva o cambiada no puede haber pasado; hoy, solo antes o durante el turno del proceso
                    if ($current_date !== $saved_date
                        && ($error = app(ProductionPlanService::class)->dateError($process, $current_date))) {
                        $validator->errors()->add("production_order_details.$process->id.settings.date", $error);

                        continue;
                    }

                    // Varios procesos del lote pueden ir el mismo día (p. ej. Corte rápido y Alistamiento urgente)
                    foreach ($process->before_processes ?? [] as $before_process) {

                        $before_detail = collect($details)->first(function ($other_detail) use ($before_process) {
                            return ($other_detail['model_type'] ?? null) === Process::class
                                && (int) ($other_detail['model_id'] ?? 0) === (int) $before_process->id;
                        });

                        if (! $before_detail) {
                            continue;
                        }

                        $before_date = data_get($before_detail, 'settings.date');

                        if (! $before_date) {
                            continue;
                        }

                        if ($current_date < $before_date) {
                            $validator->errors()->add(
                                "production_order_details.$process->id.settings.date",
                                "La fecha de programación del proceso {$process->name} no puede ser anterior a la fecha de programación del proceso {$before_process->name}."
                            );
                        }
                    }

                    foreach ($process->after_processes ?? [] as $after_process) {

                        $after_detail = collect($details)->first(function ($other_detail) use ($after_process) {
                            return ($other_detail['model_type'] ?? null) === Process::class
                                && (int) ($other_detail['model_id'] ?? 0) === (int) $after_process->id;
                        });

                        if (! $after_detail) {
                            continue;
                        }

                        $after_date = data_get($after_detail, 'settings.date');

                        if (! $after_date) {
                            continue;
                        }

                        if ($current_date > $after_date) {
                            $validator->errors()->add(
                                "production_order_details.$index.settings.date",
                                "La fecha de programación del proceso {$process->name} no puede ser posterior a la fecha de programación del proceso {$after_process->name}."
                            );
                        }
                    }
                }
            }

        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['pocket_fabric' => $this->boolean('pocket_fabric')]);
        $this->merge(['reasigned_curve' => $this->boolean('reasigned_curve')]);
    }
}
