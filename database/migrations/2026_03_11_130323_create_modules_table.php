<?php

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
        Schema::create('modules', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->string('name')->unique()->comment('Nombre');
            $table->string('icon')->comment('Icono');
            $table->boolean('has_submodules')->default(true)->comment('Tiene submódulos (carpeta) o es una página directa');
            $table->string('url')->nullable()->unique()->comment('Dirección (solo si es página directa)');
            $table->foreignId('permission_id')->nullable()->unique()->comment('Permiso (solo si es página directa)')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->softDeletes()->comment('Fecha de desactivación');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modules');
    }
};
