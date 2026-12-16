<?php

namespace App\Console\Commands;

use App\Models\ProductionOrder;
use App\Services\ProductionOrderCurveService;
use Illuminate\Console\Command;

class CleanFabricDetails extends Command
{
    protected $signature = 'production-orders:clean-fabric-details {--dry-run : Solo lista lo que se borraría, sin borrar nada}';

    protected $description = 'Borra el detalle de tela vacío de las órdenes que tienen dos o más detalles de tela, cuando otro detalle de tela tiene las cantidades';

    public function handle(ProductionOrderCurveService $service): int
    {
        $dry_run = (bool) $this->option('dry-run');
        $deleted = 0;
        $ambiguous = [];

        ProductionOrder::withTrashed()->orderBy('id')->each(function (ProductionOrder $order) use ($service, $dry_run, &$deleted, &$ambiguous) {
            $details = $service->fabricDetails($order->id);

            if ($details->count() < 2) {
                return;
            }

            $with_quantities = $details->filter(fn ($detail) => $detail->production_order_detail_quantities_count > 0);

            if ($with_quantities->count() !== 1) {
                $ambiguous[] = [$order->id, $order->consecutive, $with_quantities->isEmpty() ? 'ninguno tiene cantidades' : 'más de uno tiene cantidades'];

                return;
            }

            foreach ($details->diff($with_quantities) as $detail) {
                if ($detail->movements_count > 0) {
                    $ambiguous[] = [$order->id, $order->consecutive, "el detalle {$detail->id} está vacío pero tiene movimientos"];

                    continue;
                }

                $this->line(($dry_run ? 'Se borraría' : 'Borrado').": detalle {$detail->id} de la orden {$order->consecutive} (id {$order->id})");

                if (! $dry_run) {
                    $detail->delete();
                }

                $deleted++;
            }
        });

        $this->info(($dry_run ? 'Detalles que se borrarían: ' : 'Detalles borrados: ').$deleted);

        if ($ambiguous) {
            $this->warn('Casos que no se tocaron: '.count($ambiguous));
            $this->table(['Orden (id)', 'Consecutivo', 'Motivo'], $ambiguous);
        }

        return self::SUCCESS;
    }
}
