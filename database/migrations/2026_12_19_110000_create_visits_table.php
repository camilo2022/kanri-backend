<?php

use App\Models\Branch;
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
        Schema::create('visits', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Employee::class)->comment('Empleado que visita')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->morphs('visited');
            $table->foreignIdFor(Branch::class)->nullable()->comment('Sucursal donde estaba al iniciar la visita')->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->date('scheduled_date')->comment('Fecha programada');
            $table->timestamp('started_at')->nullable()->comment('Fecha de inicio');
            $table->timestamp('ended_at')->nullable()->comment('Fecha de cierre');
            $table->decimal('start_latitude', 10, 7)->nullable()->comment('Latitud al iniciar');
            $table->decimal('start_longitude', 10, 7)->nullable()->comment('Longitud al iniciar');
            $table->decimal('end_latitude', 10, 7)->nullable()->comment('Latitud al cerrar');
            $table->decimal('end_longitude', 10, 7)->nullable()->comment('Longitud al cerrar');
            $table->unsignedInteger('distance')->nullable()->comment('Metros entre el inicio y la sucursal más cercana');
            $table->enum('status', ['Pendiente', 'Programada', 'En curso', 'Efectiva', 'Inefectiva', 'Cancelada'])->comment('Estado');
            $table->json('observations')->nullable()->comment('Observaciones de la visita');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->softDeletes()->comment('Fecha de desactivación');
            $table->index(['employee_id', 'scheduled_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
