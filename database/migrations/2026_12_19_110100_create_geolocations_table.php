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
        Schema::create('geolocations', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Employee::class)->comment('Empleado')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->enum('type', ['Entrada', 'Salida', 'Seguimiento'])->comment('Tipo');
            $table->decimal('latitude', 10, 7)->comment('Latitud');
            $table->decimal('longitude', 10, 7)->comment('Longitud');
            $table->unsignedSmallInteger('accuracy')->nullable()->comment('Precisión en metros');
            $table->timestamp('recorded_at')->comment('Fecha y hora en que el dispositivo tomó el punto');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->index(['employee_id', 'recorded_at']);
            $table->index(['type', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('geolocations');
    }
};
