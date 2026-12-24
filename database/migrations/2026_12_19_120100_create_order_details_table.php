<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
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
        Schema::create('order_details', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Order::class)->comment('Pedido')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(Product::class)->comment('Referencia')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Warehouse::class)->comment('Bodega de la que sale la referencia')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->enum('status', ['Pendiente', 'Aprobado', 'Suspendido', 'Cancelado', 'Rechazado', 'Agotado', 'Comprometido', 'Despachado'])->default('Pendiente')->comment('Estado');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['order_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_details');
    }
};
