<?php

use App\Models\DispatchOrder;
use App\Models\OrderDetail;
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
        Schema::create('dispatch_order_details', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(DispatchOrder::class)->comment('Orden de despacho')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(OrderDetail::class)->comment('Referencia del pedido que se filtró')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->enum('status', ['Preparado', 'Alistado', 'Empacado', 'Facturado', 'Despachado', 'Pendiente', 'Cancelado'])->default('Preparado')->comment('Estado');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispatch_order_details');
    }
};
