<?php

use App\Models\DispatchOrderDetail;
use App\Models\PickingOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('picking_order_details', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(PickingOrder::class)->comment('Orden de alistamiento')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(DispatchOrderDetail::class)->comment('Línea de la orden de despacho (referencia del pedido) que se alista')->constrained('dispatch_order_details', 'id', 'picking_order_details_line_foreign')->cascadeOnUpdate()->restrictOnDelete();
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['picking_order_id', 'dispatch_order_detail_id'], 'picking_order_details_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('picking_order_details');
    }
};
