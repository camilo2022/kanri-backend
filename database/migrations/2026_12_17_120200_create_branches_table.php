<?php

use App\Models\Company;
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
        Schema::create('branches', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Company::class)->comment('Razón social')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->string('code', 3)->comment('Número de la sucursal (001 a 100)');
            $table->string('name', 150)->comment('Nombre de la sucursal');
            $table->morphs('location');
            $table->string('address')->comment('Dirección');
            $table->decimal('latitude', 10, 7)->nullable()->comment('Latitud');
            $table->decimal('longitude', 10, 7)->nullable()->comment('Longitud');
            $table->boolean('has_impulse')->default(false)->comment('Tiene impulso: se le puede asignar una impulsadora');
            $table->boolean('has_display')->default(false)->comment('Tiene exhibidores de mercancía');
            $table->string('neighborhood', 100)->nullable()->comment('Barrio');
            $table->foreignIdFor(Country::class, 'phone_country_id')->nullable()->comment('País del teléfono')->constrained('countries')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('phone')->nullable()->comment('Teléfono');
            $table->string('email')->nullable()->comment('Correo');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->softDeletes()->comment('Fecha de desactivación');
            $table->unique(['company_id', 'code'], 'branches_company_code_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
