<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Item;
use App\Models\Level;
use App\Models\Range;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcula el nivel de cada razón social (Oro, Plata…) por las unidades del periodo, y el rango de cada sucursal (S+, S, A…)
 * por Pareto entre todas las sucursales. El periodo, los estados que cuentan y las razones sociales que no se clasifican (la
 * solicitud de Medellín a Nacional) están en la configuración de los niveles.
 */
class RankingService
{
    /**
     * Calcula todo primero y guarda solo lo que cambió.
     *
     * @return array{companies: int, branches: int}
     */
    public function calculate(): array
    {
        $units = $this->units();
        $companies = Company::pluck('id');
        $branches = Branch::whereIn('company_id', $companies)->pluck('company_id', 'id');
        $excluded = data_get(Item::findOrFail(Level::ITEM_ID)->settings, 'excluded_companies', []);
        $company_units = $units->groupBy(fn ($quantity, $branch_id) => $branches->get($branch_id), true)->map(fn (Collection $rows) => $rows->sum());

        $levels = Level::all()->sortByDesc(fn (Level $level) => $level->settings->units);
        $ranges = Range::all()->sortBy(fn (Range $range) => $range->settings->max_percent);

        $company_levels = $companies->mapWithKeys(fn ($id) => [
            $id => in_array($id, $excluded) ? null : $levels->first(fn (Level $level) => $company_units->get($id, 0) >= $level->settings->units)?->id,
        ]);

        // De mayor a menor: cada sucursal toma el rango en el que va el acumulado de las que están antes. Sin unidades, sin rango
        $ranked = $units->filter(fn ($quantity, $id) => $quantity > 0 && $branches->has($id) && ! in_array($branches[$id], $excluded))->sortDesc();
        $total = $ranked->sum();
        $accumulated = 0;
        $branch_ranges = $branches->map(fn () => null);

        // El último rango toma las que queden si ninguno llega al 100 %
        foreach ($ranked as $id => $quantity) {
            $branch_ranges[$id] = ($ranges->first(fn (Range $range) => $accumulated * 100 / $total < $range->settings->max_percent) ?? $ranges->last())?->id;
            $accumulated += $quantity;
        }

        return [
            'companies' => $this->saveLevels($company_levels),
            'branches' => $this->saveRanges($branch_ranges),
        ];
    }

    /** Unidades de cada sucursal (branch_id => unidades) en los pedidos del periodo, con las referencias en los estados que cuentan. */
    private function units(): Collection
    {
        $settings = Item::findOrFail(Level::ITEM_ID)->settings;

        return DB::table('orders')
            ->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->join('order_detail_quantities', 'order_detail_quantities.order_detail_id', '=', 'order_details.id')
            ->where('orders.created_at', '>=', now()->subMonths((int) data_get($settings, 'period_months')))
            ->whereIn('order_details.status', data_get($settings, 'states'))
            ->groupBy('orders.branch_id')
            ->selectRaw('orders.branch_id, SUM(order_detail_quantities.quantity) as units')
            ->pluck('units', 'branch_id')
            ->map(fn ($quantity) => (int) $quantity);
    }

    /** Deja a cada razón social con su nivel (id => level_id, null para quitarlo). Devuelve cuántas cambiaron. */
    private function saveLevels(Collection $assigned): int
    {
        $current = DB::table('companies')->pluck('level_id', 'id');
        // Las que ya no se clasifican (inactivas) quedan sin nivel
        $changed = $current->map(fn ($level_id, $id) => $assigned->get($id))->filter(fn ($level_id, $id) => $level_id !== $current->get($id));

        foreach ($changed->groupBy(fn ($level_id) => $level_id, true) as $rows) {
            foreach ($rows->chunk(1000) as $chunk) {
                DB::table('companies')->whereIn('id', $chunk->keys())->update(['level_id' => $chunk->first()]);
            }
        }

        return $changed->count();
    }

    /** Deja a cada sucursal con su rango (id => subitem_id, null para quitarlo). Devuelve cuántas cambiaron. */
    private function saveRanges(Collection $assigned): int
    {
        $table = fn () => DB::table('model_has_subitems')->where('model_type', Branch::class)
            ->whereIn('subitem_id', DB::table('subitems')->where('item_id', Range::ITEM_ID)->select('id'));

        $current = $table()->pluck('subitem_id', 'model_id');
        // Las que ya no se clasifican (inactivas) quedan sin rango
        $assigned = $assigned->union($current->diffKeys($assigned)->map(fn () => null));
        $changed = $assigned->filter(fn ($subitem_id, $id) => $subitem_id !== $current->get($id));

        foreach ($changed->chunk(1000) as $chunk) {
            $table()->whereIn('model_id', $chunk->keys())->delete();

            DB::table('model_has_subitems')->insert($chunk->filter()->map(fn ($subitem_id, $id) => [
                'subitem_id' => $subitem_id, 'model_type' => Branch::class, 'model_id' => $id,
            ])->values()->all());
        }

        return $changed->count();
    }
}
