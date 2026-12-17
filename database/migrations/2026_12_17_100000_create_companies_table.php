<?php

use App\Models\Country;
use App\Models\DocumentType;
use App\Models\Person;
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
            $table->foreignIdFor(DocumentType::class)->comment('Tipo de documento')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->string('document', 30)->unique()->comment('Documento (NIT)');
            $table->string('name', 150)->comment('Nombre de la compañía (razón social)');
            $table->string('trade_name', 150)->nullable()->comment('Nombre comercial');
            $table->foreignIdFor(Country::class)->comment('País')->constrained()->onUpdate('cascade')->onDelete('cascade');
            $table->foreignIdFor(Person::class, 'legal_representative_id')->comment('Representante legal')->constrained('people')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('email')->nullable()->comment('Correo');
            $table->string('address')->nullable()->comment('Dirección');
            $table->string('neighborhood', 100)->nullable()->comment('Barrio');
            $table->foreignIdFor(Country::class, 'phone_country_id')->nullable()->comment('País del teléfono')->constrained('countries')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('phone')->nullable()->comment('Teléfono');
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
