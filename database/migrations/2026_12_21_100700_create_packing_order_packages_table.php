<?php

use App\Models\PackageType;
use App\Models\PackingOrder;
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
        Schema::create('packing_order_packages', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            // Sin cascade: MySQL no lo permite en la columna base de una columna generada almacenada
            $table->foreignIdFor(PackingOrder::class)->comment('Orden de empaque')->constrained()->restrictOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(PackageType::class)->comment('Tipo de empaque (caja, bolsa, saco…): se elige al abrir el paquete')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('number')->comment('Número del paquete dentro de la orden de empaque: el «X» de «paquete X de N»');
            $table->enum('status', ['Abierto', 'Cerrado'])->default('Abierto')->comment('Estado');
            $table->decimal('weight', 8, 2)->nullable()->comment('Peso en kilogramos: se registra al cerrar el paquete y se vuelve a pedir al cerrarlo de nuevo');
            // Un solo paquete abierto a la vez por orden de empaque, garantizado por el índice único
            $table->unsignedBigInteger('open_packing_order_id')->nullable()->storedAs("IF(status = 'Abierto', packing_order_id, NULL)")->unique()->comment('Orden de empaque mientras el paquete está abierto: garantiza un solo paquete abierto por orden');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['packing_order_id', 'number'], 'packing_order_packages_number_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packing_order_packages');
    }
};
