<?php

use App\Models\Employee;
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
        Schema::create('model_has_employees', function (Blueprint $table) {
            $table->foreignIdFor(Employee::class)->comment('Empleado a cargo')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->string('model_type')->comment('Tipo de registro a cargo (razón social o sucursal)');
            $table->unsignedBigInteger('model_id')->comment('Registro a cargo');
            $table->index(['model_type', 'model_id']);
            $table->unique(['employee_id', 'model_id', 'model_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('model_has_employees');
    }
};