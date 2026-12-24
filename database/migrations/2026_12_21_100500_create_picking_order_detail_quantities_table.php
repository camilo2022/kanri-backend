<?php

use App\Models\PickingOrderDetail;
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
        Schema::create('picking_order_detail_quantities', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(PickingOrderDetail::class)->comment('Línea alistada')->constrained('picking_order_details', 'id', 'picking_order_detail_quantities_line_foreign')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(Size::class)->comment('Talla')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('expected')->comment('Unidades filtradas de la talla al crear el alistamiento (lo que se esperaba alistar)');
            $table->unsignedInteger('quantity')->default(0)->comment('Unidades alistadas (contadas) de la talla; puede ser mayor que lo esperado');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['picking_order_detail_id', 'size_id'], 'picking_order_detail_quantities_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('picking_order_detail_quantities');
    }
};
