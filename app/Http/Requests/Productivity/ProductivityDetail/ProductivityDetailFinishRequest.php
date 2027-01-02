<?php

namespace App\Http\Requests\Productivity\ProductivityDetail;

use App\Models\ProductivityDetailModel;
use App\Services\PermissionService;
use App\Services\ProductivityDetailService;
use App\Services\RollRedistributionService;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Finalizar el trabajo en curso. En el último puesto de la cadena del primer proceso (Corte → ETIQUETADO) llegan las
 * unidades por destino y talla: cada destino y talla debe ser de la orden y debe haber al menos una unidad. En los
 * demás puestos no se envían unidades.
 */
class ProductivityDetailFinishRequest extends FormRequest
{
    private ?bool $lot_complete = null;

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
        return ['productivity.workstation'];
    }

    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'uuid'],
            'productivity_detail_id' => ['nullable', 'integer'],
            'quantities' => ['nullable', 'array'],
            'quantities.*.production_order_detail_id' => ['required', 'integer'],
            'quantities.*.size_id' => ['required', 'integer'],
            'quantities.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            // Puestos que digitan el total al finalizar (sin +1)
            'units' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // Puesto que registra la curva por partes: si con este registro el lote quedó completo
            'lot_complete' => ['nullable', 'boolean'],
            // Metros realmente utilizados de cada rollo de la orden (solo el puesto que registra la curva)
            'rolls' => ['nullable', 'array'],
            'rolls.*.production_order_detail_id' => ['required', 'integer', 'distinct'],
            'rolls.*.used' => ['required', 'numeric', 'min:0', 'max:100000'],
            'rolls.*.redistribute' => ['nullable', 'array'],
            'rolls.*.redistribute.*.production_order_id' => ['required', 'integer'],
            'rolls.*.redistribute.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $context = app(ProductivityDetailService::class)->workstationContext((string) $this->input('token'));

            if ($context['error']) {
                $validator->errors()->add('token', $context['error']);

                return;
            }

            $workstation = $context['workstation'];
            $process = $context['process'];

            $service = app(ProductivityDetailService::class);

            $productivity_detail = $service->inProgress($workstation, $this->integer('productivity_detail_id'));

            if (! $productivity_detail) {
                $validator->errors()->add('token', 'Este puesto no tiene un trabajo en curso.');

                return;
            }

            // Con una parada en curso nadie está trabajando: no se finaliza. Esperando unidades sí: el grupo puede cerrar e
            // irse a otra referencia
            if (($open = app(ProductivityDetailService::class)->openStop($productivity_detail)) && ! ($open->settings->automatic ?? false)) {
                $validator->errors()->add('token', $service->stopTypeOf($open) === ProductivityDetailModel::PROGRAMMED
                    ? sprintf('Están en la parada %s hasta las %s. Finaliza el trabajo cuando termine.', $open->stop?->name ?? '', Carbon::parse($open->settings->end)->format('g:i A'))
                    : sprintf('Hay una parada en curso (%s). Termínala antes de finalizar el trabajo.', $open->stop?->name ?? ''));

                return;
            }

            // Tela realmente utilizada: el puesto que registra la curva dice cuántos metros gastó de cada rollo de la orden en
            // este cierre; se suman a los de los cierres anteriores del lote (settings.used) y el máximo y el sobrante se miran
            // con el acumulado. Puede ser menos de lo asignado o más, hasta lo que el rollo tenga libre; lo asignado siempre se
            // acepta (rollos migrados con más metros asignados que su largo)
            $roll_room = [];

            if (! $service->createsIngress($process, $workstation)) {
                if ($this->filled('rolls')) {
                    $validator->errors()->add('rolls', 'Este puesto no registra la tela utilizada.');
                }
            } else {
                $rolls = $productivity_detail->production_order->rolls()->with(['model'])->get()->keyBy('id');

                foreach ($this->input('rolls') ?? [] as $i => $roll) {
                    $production_order_detail = $rolls->get((int) $roll['production_order_detail_id']);

                    if (! $production_order_detail) {
                        $validator->errors()->add("rolls.$i.production_order_detail_id", 'El rollo no es de la orden que se está trabajando.');

                        continue;
                    }

                    $assigned = (float) ($production_order_detail->settings->quantity ?? 0);
                    $supply = $production_order_detail->model;
                    $available = $supply
                        ? max($assigned, round((float) ($supply->settings->values->meters ?? 0) - $supply->committedMeters($production_order_detail->production_order_id), 2))
                        : $assigned;

                    $before = (float) ($production_order_detail->settings->used ?? 0);
                    $used = round($before + (float) $roll['used'], 2);
                    $roll_room[$i] = round($available - $before, 2);

                    if ($used > $available) {
                        $validator->errors()->add("rolls.$i.used", sprintf('Del rollo %s solo hay %s m disponibles para esta orden%s.', $supply->name ?? '', $available, $before > 0 ? " y ya se registraron {$before} m" : ''));
                    }

                    // Lo que sobró del rollo se puede pasar a otras órdenes de la misma tela
                    foreach (app(RollRedistributionService::class)->errors($production_order_detail, $used, $roll['redistribute'] ?? null) as $key => $message) {
                        $validator->errors()->add("rolls.$i.$key", $message);
                    }
                }

                if ($rolls->keys()->diff(collect($this->input('rolls'))->pluck('production_order_detail_id')->map(fn ($id) => (int) $id))->isNotEmpty()) {
                    $validator->errors()->add('rolls', 'Registra cuántos metros se utilizaron de cada rollo de la orden.');
                }
            }

            // Sin +1: digitan cuántas hicieron, hasta lo que le falta al lote en el paso (su parte es solo la meta)
            if ($service->totalAtFinish($process, $workstation)) {
                $cap = $service->finishCap($productivity_detail, $process);

                if (! $this->filled('units')) {
                    $validator->errors()->add('units', 'Digita cuántas unidades hicieron.');
                } elseif ($this->integer('units') > $cap) {
                    $validator->errors()->add('units', "Máximo {$cap} unidades: es lo que tiene disponible este puesto.");
                }

                return;
            }

            if (! $service->createsIngress($process, $workstation)) {
                if ($this->filled('quantities')) {
                    $validator->errors()->add('quantities', 'Este puesto no registra unidades; solo se finaliza el trabajo.');
                }

                return;
            }

            $production_order = $productivity_detail->production_order;
            $sent = (int) collect($this->input('quantities'))->sum('quantity');
            $counts_at_finish = $service->countsAtFinish($process, $workstation);
            // Lo que le falta registrar al lote en el puesto (sin los ingresos rechazados o cancelados)
            $pending = $counts_at_finish
                ? (int) collect($service->pendingCurve($production_order, $workstation))->sum(fn ($destination) => collect($destination['sizes'])->sum('quantity'))
                : 0;
            // Cierre: el lote ya tiene unidades registradas y no van a llegar más; se finaliza sin unidades y completo
            $closes = $counts_at_finish && $sent < 1 && $this->boolean('lot_complete') && $service->lotUnits($production_order) > $pending;

            if (! $this->filled('quantities') && ! $closes) {
                $validator->errors()->add('quantities', 'Registra al menos un destino y talla.');

                return;
            }

            // Tallas permitidas por destino de la orden: [production_order_detail_id => [size_id, …]]
            $allowed = collect($service->destinations($productivity_detail->production_order))
                ->mapWithKeys(fn ($destination) => [
                    $destination['production_order_detail_id'] => collect($destination['sizes'])->pluck('size_id')->all(),
                ]);

            // Cada talla va una sola vez por destino: repetida, el ingreso quedaría con dos cantidades de la misma talla y
            // Movimientos no lo deja aprobar
            $sent_sizes = [];

            foreach ($this->input('quantities') ?? [] as $i => $quantity) {
                if (! in_array((int) $quantity['size_id'], $allowed->get((int) $quantity['production_order_detail_id'], []), true)) {
                    $validator->errors()->add("quantities.$i.size_id", 'El destino o la talla no son de la orden que se está trabajando.');
                }

                $pair = (int) $quantity['production_order_detail_id'].'-'.(int) $quantity['size_id'];

                if (isset($sent_sizes[$pair])) {
                    $validator->errors()->add("quantities.$i.size_id", 'La talla está repetida en este destino.');
                }

                $sent_sizes[$pair] = true;
            }

            if ($sent < 1 && ! $closes) {
                $validator->errors()->add('quantities', 'Registra al menos una unidad.');
            }

            // Unidades sin tela: si se registran unidades y al lote le queda tela por registrar, algún rollo trae metros
            if ($sent > 0 && (float) collect($this->input('rolls'))->sum('used') <= 0) {
                foreach ($roll_room as $i => $room) {
                    if ($room > 0) {
                        $validator->errors()->add("rolls.$i.used", 'Se registran unidades: indica los metros de tela utilizados.');
                    }
                }
            }

            // Con el lote incompleto la tela que sobra sigue reservada para lo que falta: no se redistribuye
            if ($counts_at_finish && $sent < $pending && $this->input('lot_complete') !== null && ! $this->boolean('lot_complete')) {
                foreach ($this->input('rolls') ?? [] as $i => $roll) {
                    if (! empty($roll['redistribute'])) {
                        $validator->errors()->add("rolls.$i.redistribute", 'Al lote le faltan unidades: la tela que sobra queda reservada para él y no se puede redistribuir.');
                    }
                }
            }

            if (! $counts_at_finish || $validator->errors()->isNotEmpty()) {
                return;
            }

            // Con todo lo pendiente (o más) el lote queda completo; con menos lo dice quien finaliza
            if ($sent < $pending && $this->input('lot_complete') === null) {
                $validator->errors()->add('lot_complete', "Se registran {$sent} de las {$pending} unidades que le faltan al lote: indica si el lote quedó completo.");

                return;
            }

            $this->lot_complete = $sent >= $pending || $this->boolean('lot_complete');
        });
    }

    public function attributes(): array
    {
        return [
            'token' => 'Código QR del puesto de trabajo',
            'quantities' => 'Unidades por destino y talla',
            'quantities.*.production_order_detail_id' => 'Destino',
            'quantities.*.size_id' => 'Talla',
            'quantities.*.quantity' => 'Unidades',
            'units' => 'Unidades hechas',
            'lot_complete' => 'Lote completo',
            'rolls' => 'Tela utilizada',
            'rolls.*.production_order_detail_id' => 'Rollo',
            'rolls.*.redistribute' => 'Tela redistribuida',
            'rolls.*.redistribute.*.production_order_id' => 'Orden que recibe',
            'rolls.*.redistribute.*.quantity' => 'Metros redistribuidos',
            'rolls.*.used' => 'Metros utilizados',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['token' => $this->route('token')]);
    }

    protected function passedValidation()
    {
        $this->merge(['lot_complete' => $this->lot_complete]);
    }
}
