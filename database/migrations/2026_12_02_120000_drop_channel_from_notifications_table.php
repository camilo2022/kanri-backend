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
        if (Schema::hasColumn('notifications', 'channel')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropColumn('channel');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('notifications', 'channel')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->string('channel')->default('Sistema')->after('user_id')->comment('Canal');
            });
        }
    }
};
