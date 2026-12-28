<?php

use App\Models\Country;
use App\Models\Customer;
use App\Models\DocumentType;
use App\Models\Level;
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
        Schema::create('companies', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignIdFor(Customer::class)->comment('Cliente')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->foreignIdFor(DocumentType::class)->comment('Tipo de documento')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->string('document', 30)->unique()->comment('Documento (NIT)');
            $table->string('name', 150)->comment('Razón social');
            $table->string('email')->nullable()->comment('Correo');
            $table->foreignIdFor(Country::class, 'phone_country_id')->nullable()->comment('País del teléfono')->constrained('countries')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('phone')->nullable()->comment('Teléfono');
            $table->foreignIdFor(Level::class)->nullable()->comment('Nivel')->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->json('settings')->nullable()->comment('Configuración comercial');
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
        Schema::dropIfExists('companies');
    }
};
