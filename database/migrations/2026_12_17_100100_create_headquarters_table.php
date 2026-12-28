<?php

use App\Models\Enterprise;
use App\Models\Country;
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
        Schema::create('headquarters', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Enterprise::class)->comment('Empresa')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->string('code', 5)->comment('Código de la sede');
            $table->string('name', 100)->comment('Nombre');
            $table->morphs('location');
            $table->string('address')->comment('Dirección');
            $table->string('neighborhood', 100)->comment('Barrio');
            $table->foreignIdFor(Country::class, 'phone_country_id')->nullable()->comment('País del teléfono')->constrained('countries')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('phone')->nullable()->comment('Teléfono');
            $table->json('settings')->nullable()->comment('Configuración de la sede: sistemas (siesa, tns) y el código con el que factura en cada uno');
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
        Schema::dropIfExists('headquarters');
    }
};
