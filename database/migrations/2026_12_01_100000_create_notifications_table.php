<?php

use App\Models\User;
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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->foreignId('notification_type_id')->comment('Tipo de notificación')->constrained('subitems')->cascadeOnUpdate();
            $table->foreignIdFor(User::class)->comment('Destinatario')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('title')->comment('Título');
            $table->text('message')->comment('Mensaje');
            $table->string('path')->nullable()->comment('Pantalla a la que lleva');
            $table->string('model_type')->nullable()->comment('Tipo de registro de origen');
            $table->unsignedBigInteger('model_id')->nullable()->comment('Registro de origen');
            $table->enum('status', ['Pendiente', 'Enviada', 'Fallida'])->default('Pendiente')->comment('Estado del envío');
            $table->timestamp('sent_at')->nullable()->comment('Fecha de envío');
            $table->timestamp('read_at')->nullable()->comment('Fecha de lectura');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
            $table->index(['user_id', 'read_at']);
            $table->index(['model_type', 'model_id']);
            $table->index(['notification_type_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
