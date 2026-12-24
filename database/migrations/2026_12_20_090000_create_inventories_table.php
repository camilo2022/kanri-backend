<?php

use App\Models\Color;
use App\Models\Product;
use App\Models\Size;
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
        Schema::create('inventories', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Warehouse::class)->comment('Bodega')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Product::class)->comment('Referencia')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Size::class)->comment('Talla')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Color::class)->comment('Color')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0)->comment('Unidades en la bodega');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->unique(['warehouse_id', 'product_id', 'size_id', 'color_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventories');
    }
};
