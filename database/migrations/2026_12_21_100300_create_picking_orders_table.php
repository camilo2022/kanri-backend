<?php

use App\Models\DispatchOrder;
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
        Schema::create('picking_orders', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->uuid('uuid')->unique()->comment('Identificador público no predecible: va en las rutas firmadas y en los códigos QR en lugar del id o del consecutivo (lo asigna el servicio que crea la orden)');
            // Sin cascadeOnUpdate: MySQL no lo permite en la columna base de una columna generada almacenada
            $table->foreignIdFor(DispatchOrder::class)->comment('Orden de despacho que se alista')->constrained()->restrictOnUpdate()->restrictOnDelete();
            $table->enum('status', ['Pendiente', 'En revisión', 'Aprobado', 'Cancelado'])->default('Pendiente')->comment('Estado');
            // Mientras el alistamiento está vivo (distinto de Cancelado) repite la orden de despacho; al cancelarse queda NULL.
            // Con el índice único garantiza un solo alistamiento vivo por orden de despacho aunque dos personas le den «alistar» a la vez
            $table->unsignedBigInteger('live_dispatch_order_id')->nullable()->storedAs("IF(status <> 'Cancelado', dispatch_order_id, NULL)")->unique()->comment('Orden de despacho mientras el alistamiento está vivo (no cancelado): garantiza uno solo por orden');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('picking_orders');
    }
};
