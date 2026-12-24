<?php

use App\Models\OrderDetail;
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
        Schema::create('order_detail_quantities', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(OrderDetail::class)->comment('Detalle del pedido')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignIdFor(Size::class)->comment('Talla')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Cantidad');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['order_detail_id', 'size_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_detail_quantities');
    }
};
