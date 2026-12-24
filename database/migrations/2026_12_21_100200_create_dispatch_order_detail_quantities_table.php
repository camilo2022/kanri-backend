<?php

use App\Models\DispatchOrderDetail;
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
        Schema::create('dispatch_order_detail_quantities', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(DispatchOrderDetail::class)->comment('Línea de la orden de despacho')->constrained('dispatch_order_details', 'id', 'dispatch_order_detail_quantities_line_foreign')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(Size::class)->comment('Talla')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Unidades que se despachan');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['dispatch_order_detail_id', 'size_id'], 'dispatch_order_detail_quantities_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dispatch_order_detail_quantities');
    }
};
