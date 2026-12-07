<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('movements', ['production_order_detail_id', 'model_type', 'model_id'], 'unique')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->unique(['production_order_detail_id', 'model_type', 'model_id']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('movements', ['production_order_detail_id', 'model_type', 'model_id'], 'unique')) {
            Schema::table('movements', function (Blueprint $table) {
                $table->dropUnique(['production_order_detail_id', 'model_type', 'model_id']);
            });
        }
    }
};
