<?php

use App\Models\Branch;
use App\Models\Collection;
use App\Models\Employee;
use App\Models\Trademark;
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
        Schema::create('budgets', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Collection::class)->comment('Colección (correría) del presupuesto')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Branch::class)->comment('Sucursal a la que se le debe vender')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Employee::class)->comment('Vendedor que responde por el presupuesto')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Trademark::class)->comment('Marca')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedInteger('quantity')->comment('Unidades presupuestadas');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->softDeletes()->comment('Fecha de desactivación');
            $table->unique(['collection_id', 'branch_id', 'employee_id', 'trademark_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
