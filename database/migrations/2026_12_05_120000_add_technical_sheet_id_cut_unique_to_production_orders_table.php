<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('production_orders', ['technical_sheet_id', 'cut'], 'unique')) {
            Schema::table('production_orders', function (Blueprint $table) {
                $table->unique(['technical_sheet_id', 'cut']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('production_orders', ['technical_sheet_id', 'cut'], 'unique')) {
            Schema::table('production_orders', function (Blueprint $table) {
                $table->dropUnique(['technical_sheet_id', 'cut']);
            });
        }
    }
};
