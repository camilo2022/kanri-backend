<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\City;
use App\Models\Country;
use App\Models\Department;
use App\Models\DispatchOrderDetail;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Query\Builder;

/**
 * Filas del reporte de presupuesto (settings.service de su reporte apunta a esta clase): una fila por presupuesto (correría, sucursal, vendedor y marca) con las
 * unidades presupuestadas y las que ese vendedor le pidió a esa sucursal, de esa marca y en esa correría, en una columna por estado de la referencia.
 * Debajo de cada vendedor y marca va su TOTAL y al final el TOTAL de todo lo filtrado. La página es por correría, vendedor y marca: un vendedor con su
 * marca nunca queda partido entre dos páginas.
 *
 * Cada fila es ['values' => [clave => valor], 'style' => estilo de la fila, 'level' => agrupación en Excel, 'model' => Budget].
 * ReportController la proyecta a las columnas que eligió el usuario.
 */
class BudgetReportService
{
    public const COLUMNS = [
        'collection', 'seller', 'headquarter', 'seller_zone', 'seller_subzone', 'trademark', 'customer', 'company', 'branch',
        'city', 'department', 'country', 'zone', 'subzone', 'quantity',
        'pending', 'approved', 'suspended', 'cancelled', 'rejected', 'sold_out', 'committed', 'dispatched', 'total', 'delivered',
    ];

    /**
     * Columna de cada estado de la referencia del pedido.
     */
    public const STATUSES = [
        'pending' => OrderDetail::PENDING,
        'approved' => OrderDetail::APPROVED,
        'suspended' => OrderDetail::SUSPENDED,
        'cancelled' => OrderDetail::CANCELLED,
        'rejected' => OrderDetail::REJECTED,
        'sold_out' => OrderDetail::SOLD_OUT,
        'committed' => OrderDetail::COMMITTED,
        'dispatched' => OrderDetail::DISPATCHED,
    ];

    public const SUBTOTAL = ['background' => '#E5E7EB'];

    public const TOTAL = ['background' => '#C2C2C2'];

    /**
     * Filas del reporte y total de grupos (correría, vendedor y marca). Con $page solo arma los grupos de esa página (en pantalla); sin ella, todos (Excel).
     * $filters trae solo los filtros que calcula el servicio (status: los estados que se cuentan; sin él, todos); los demás llegan en $scope, que los
     * aplica por su data_key sobre los presupuestos (budgets).
     *
     * @return array{rows: array, lots: int}
     */
    public function rows(array $filters, ?int $page = null, int $per_page = 50, ?Closure $scope = null): array
    {
        $statuses = array_values(array_intersect(self::STATUSES, (array) ($filters['status'] ?? []))) ?: array_values(self::STATUSES);
        $budgets = fn () => $scope ? $scope(Budget::query()) : Budget::query();

        $lots = (clone $budgets())->distinct()->count(['budgets.collection_id', 'budgets.employee_id', 'budgets.trademark_id']);
        $groups = $page ? (clone $budgets())->select(['budgets.collection_id', 'budgets.employee_id', 'budgets.trademark_id'])->distinct()
            ->orderBy('budgets.collection_id')->orderBy('budgets.employee_id')->orderBy('budgets.trademark_id')
            ->forPage($page, $per_page)->toBase()->get() : null;

        $lines = $groups?->isEmpty() ? collect() : $budgets()->with([
            'collection',
            'trademark',
            'employee' => ['person', 'headquarters', 'zones', 'subzones'],
            'branch' => [
                'company' => ['customer'],
                'location' => fn (MorphTo $morph) => $morph->morphWith([City::class => ['department' => ['country'], 'zone', 'subzone'], Department::class => ['country']]),
            ],
        ])
            ->when($groups, fn ($query) => $query->where(fn ($where) => $groups->each(fn ($group) => $where->orWhere(fn ($same) => $same
                ->where('budgets.collection_id', $group->collection_id)->where('budgets.employee_id', $group->employee_id)->where('budgets.trademark_id', $group->trademark_id)))))
            ->orderBy('budgets.collection_id')->orderBy('budgets.employee_id')->orderBy('budgets.trademark_id')->orderBy('budgets.id')
            ->get();

        $ids = $lines->pluck('id')->all();
        $ordered = $this->ordered($ids, $statuses)->groupBy('budgets.id', 'order_details.status')
            ->selectRaw('budgets.id, order_details.status, SUM(order_detail_quantities.quantity) as units')->get()->groupBy('id')->map(fn ($units) => $units->pluck('units', 'status'));
        $delivered = $this->delivered($ids, $statuses)->groupBy('budgets.id')
            ->selectRaw('budgets.id, SUM(dispatch_order_detail_quantities.quantity) as units')->pluck('units', 'id');

        $rows = [];

        foreach ($lines->groupBy(fn ($line) => "{$line->collection_id}-{$line->employee_id}-{$line->trademark_id}") as $group) {
            $details = $group->map(fn ($line) => $this->detail($line, $this->units((int) $line->quantity, $ordered->get($line->id), $delivered->get($line->id), $statuses)))->all();
            $first = $details[0]['values'];

            array_push($rows, ...$details);
            $rows[] = [
                'values' => array_merge(
                    ['collection' => $first['collection'], 'seller' => $first['seller'], 'trademark' => $first['trademark'], 'customer' => 'TOTAL', 'company' => 'TOTAL', 'branch' => 'TOTAL'],
                    $this->sum($details)
                ),
                'style' => self::SUBTOTAL,
                'level' => 0,
            ];
        }

        // La fila TOTAL va al pie de la última página (o al final del Excel) y suma todo lo filtrado, no solo la página
        if (! $page || $page >= max(1, (int) ceil($lots / $per_page))) {
            $all = fn () => $budgets()->select('budgets.id');
            $total = $page ? $this->units(
                (int) $budgets()->sum('budgets.quantity'),
                $this->ordered($all(), $statuses)->groupBy('order_details.status')->selectRaw('order_details.status, SUM(order_detail_quantities.quantity) as units')->pluck('units', 'status'),
                $this->delivered($all(), $statuses)->sum('dispatch_order_detail_quantities.quantity'),
                $statuses
            ) : $this->sum(array_filter($rows, fn ($row) => isset($row['model'])));

            $rows[] = [
                'values' => array_merge(array_fill_keys(['collection', 'seller', 'trademark', 'customer', 'company', 'branch'], 'TOTAL'), $total),
                'style' => self::TOTAL,
                'level' => 0,
            ];
        }

        return ['rows' => $rows, 'lots' => $lots];
    }

    /**
     * Fila de un presupuesto: sus datos descriptivos y sus unidades.
     */
    private function detail(Budget $line, array $units): array
    {
        $employee = $line->employee;

        return [
            'values' => array_merge(
                [
                    'collection' => $line->collection?->name,
                    'seller' => trim(($employee?->person?->names ?? '').' '.($employee?->person?->last_names ?? '')) ?: null,
                    'headquarter' => $employee?->headquarters->pluck('name')->implode(', ') ?: null,
                    'seller_zone' => $employee?->zones->pluck('name')->implode(', ') ?: null,
                    'seller_subzone' => $employee?->subzones->pluck('name')->implode(', ') ?: null,
                    'trademark' => $line->trademark?->name,
                    'customer' => $line->branch?->company?->customer?->name,
                    'company' => $line->branch?->company?->name,
                    'branch' => $line->branch?->name,
                ],
                $this->geography($line->branch?->location),
                $units
            ),
            'style' => null,
            'level' => 1,
            'model' => $line,
        ];
    }

    /**
     * Pedidos de cada presupuesto: la misma correría y sucursal, hechos por el vendedor (el usuario que creó el pedido) y con referencias de la marca.
     */
    private function orders($ids, array $statuses): Builder
    {
        return Budget::query()->whereIn('budgets.id', $ids)
            ->join('orders', fn ($join) => $join->on('orders.collection_id', '=', 'budgets.collection_id')->on('orders.branch_id', '=', 'budgets.branch_id'))
            ->join('audits', fn ($join) => $join->on('audits.auditable_id', '=', 'orders.id')->where('audits.auditable_type', Order::class)->where('audits.event', 'created')->where('audits.user_type', User::class))
            ->join('users', fn ($join) => $join->on('users.id', '=', 'audits.user_id')->on('users.employee_id', '=', 'budgets.employee_id'))
            ->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->join('products', fn ($join) => $join->on('products.id', '=', 'order_details.product_id')->on('products.trademark_id', '=', 'budgets.trademark_id'))
            ->whereIn('order_details.status', $statuses)
            ->toBase();
    }

    private function ordered($ids, array $statuses): Builder
    {
        return $this->orders($ids, $statuses)->join('order_detail_quantities', 'order_detail_quantities.order_detail_id', '=', 'order_details.id');
    }

    /**
     * Lo realmente despachado de esos pedidos, que puede ser menos de lo pedido.
     */
    private function delivered($ids, array $statuses): Builder
    {
        return $this->orders($ids, $statuses)
            ->join('dispatch_order_details', fn ($join) => $join->on('dispatch_order_details.order_detail_id', '=', 'order_details.id')->where('dispatch_order_details.status', DispatchOrderDetail::DISPATCHED))
            ->join('dispatch_order_detail_quantities', 'dispatch_order_detail_quantities.dispatch_order_detail_id', '=', 'dispatch_order_details.id');
    }

    /**
     * Presupuesto, unidades de cada estado, total pedido y total despachado. Un estado que no se eligió en el filtro queda vacío y no suma.
     */
    private function units(int $quantity, $ordered, $delivered, array $statuses): array
    {
        $units = collect(self::STATUSES)->map(fn ($status) => in_array($status, $statuses, true) ? (int) ($ordered[$status] ?? 0) : null)->all();

        return ['quantity' => $quantity] + $units + ['total' => array_sum($units), 'delivered' => (int) $delivered];
    }

    private function sum(array $rows): array
    {
        $values = collect($rows)->pluck('values');

        return collect(['quantity', ...array_keys(self::STATUSES), 'total', 'delivered'])
            ->mapWithKeys(fn ($key) => [$key => $values->isNotEmpty() && $values->every(fn ($value) => $value[$key] === null) ? null : (int) $values->sum($key)])->all();
    }

    /**
     * Ciudad, departamento, país, zona y subzona de la ubicación de una sucursal (ciudad, departamento o país), cada uno
     * según lo que la ubicación tenga: una sucursal de un departamento no trae ciudad, una de un país solo trae el país.
     *
     * @return array{city: ?string, department: ?string, country: ?string, zone: ?string, subzone: ?string}
     */
    private function geography(?Model $location): array
    {
        $city = $location instanceof City ? $location : null;
        $department = $city?->department ?? ($location instanceof Department ? $location : null);
        $country = $department?->country ?? ($location instanceof Country ? $location : null);

        return [
            'city' => $city?->name,
            'department' => $department?->name,
            'country' => $country?->name,
            'zone' => $city?->zone->first()?->name,
            'subzone' => $city?->subzone->first()?->name,
        ];
    }
}
