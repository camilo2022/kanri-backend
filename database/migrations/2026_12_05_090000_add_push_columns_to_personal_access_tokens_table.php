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
        if (! Schema::hasColumn('personal_access_tokens', 'push_token')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->string('push_token', 255)->nullable()->index()->after('abilities')->comment('Token de Expo del celular de esta sesión');
            });
        }

        if (! Schema::hasColumn('personal_access_tokens', 'push_platform')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->string('push_platform', 10)->nullable()->after('push_token')->comment('Plataforma del celular: android o ios');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('personal_access_tokens', 'push_platform')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->dropColumn('push_platform');
            });
        }

        if (Schema::hasColumn('personal_access_tokens', 'push_token')) {
            Schema::table('personal_access_tokens', function (Blueprint $table) {
                $table->dropIndex(['push_token']);
                $table->dropColumn('push_token');
            });
        }
    }
};
