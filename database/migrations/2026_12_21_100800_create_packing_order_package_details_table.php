<?php

use App\Models\DispatchOrderDetail;
use App\Models\PackingOrderPackage;
use App\Models\Size;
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
        Schema::create('packing_order_package_details', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(PackingOrderPackage::class)->comment('Paquete')->constrained('packing_order_packages', 'id', 'packing_order_package_details_package_foreign')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(DispatchOrderDetail::class)->comment('Línea de la orden de despacho (referencia) que va en el paquete')->constrained('dispatch_order_details', 'id', 'packing_order_package_details_line_foreign')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Size::class)->comment('Talla')->constrained('subitems', 'id', 'packing_order_package_details_size_foreign')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Unidades de la talla que van en el paquete; una referencia puede repartirse en varios paquetes');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['packing_order_package_id', 'dispatch_order_detail_id', 'size_id'], 'packing_order_package_details_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packing_order_package_details');
    }
};
