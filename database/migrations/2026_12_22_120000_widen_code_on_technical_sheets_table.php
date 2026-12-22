<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * El código de la ficha pasa de 11 a 15 caracteres solo en la base: las referencias antiguas del Siver de la marca
     * OUTLET (OUT-Y11615-DM) tienen 13. Los Requests de ficha siguen validando máximo 11 para lo nuevo.
     */
    public function up(): void
    {
        if (Schema::hasColumn('technical_sheets', 'code')) {
            Schema::table('technical_sheets', function (Blueprint $table) {
                $table->string('code', 15)->nullable()->comment('Código')->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('technical_sheets', 'code')) {
            Schema::table('technical_sheets', function (Blueprint $table) {
                $table->string('code', 11)->nullable()->comment('Código')->change();
            });
        }
    }
};
