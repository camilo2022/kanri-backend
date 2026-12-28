<?php

use App\Models\Branch;
use App\Models\Collection;
use App\Models\Headquarter;
use App\Models\Visit;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->uuid('uuid')->unique()->comment('Identificador público no predecible (lo asigna el servicio que crea el pedido)');
            $table->foreignIdFor(Headquarter::class)->comment('Sede')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('consecutive', 15)->unique()->comment('Consecutivo del pedido: OR, fecha (aammdd) y número del día, único de la empresa (no depende de la sede)');
            $table->foreignIdFor(Branch::class)->comment('Sucursal del cliente')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Collection::class)->comment('Colección (correría) en la que se creó el pedido')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Visit::class)->nullable()->comment('Visita en la que se tomó el pedido')->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->enum('status_seller', ['Pendiente', 'Aprobado', 'Cancelado'])->default('Pendiente')->comment('Estado del vendedor');
            $table->enum('status_managed', ['Pendiente', 'Aprobado', 'Autorizado', 'Suspendido', 'Rechazado', 'Cancelado'])->default('Pendiente')->comment('Estado de gestión (cartera)');
            $table->enum('dispatch_type', ['Inmediato', 'Antes', 'Después'])->default('Inmediato')->comment('Cuándo se despacha: Inmediato, Antes o Después de la fecha');
            $table->date('dispatch_date')->nullable()->comment('Fecha de despacho (Antes o Después)');
            $table->text('observation_seller')->nullable()->comment('Observación comercial');
            $table->text('observation_managed')->nullable()->comment('Observación de cartera');
            $table->json('settings')->nullable()->comment('Datos de origen del pedido migrado: legacy {id, origin, consecutive}');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
        });

        DB::unprepared('DROP PROCEDURE IF EXISTS generate_order_consecutive');

        DB::unprepared("
            CREATE PROCEDURE generate_order_consecutive()
                BEGIN

                    DECLARE date_consecutive CHAR(6);
                    DECLARE last_consecutive VARCHAR(11);
                    DECLARE next_consecutive INT;

                    SET date_consecutive = DATE_FORMAT(CURDATE(), '%y%m%d');

                    SELECT consecutive INTO last_consecutive FROM orders
                    WHERE consecutive LIKE CONCAT('OR', date_consecutive , '%') ORDER BY consecutive DESC LIMIT 1;

                    IF last_consecutive IS NULL THEN
                        SELECT CONCAT('OR', date_consecutive , '001') AS consecutive;
                    ELSE
                        SET next_consecutive = CAST(RIGHT(last_consecutive, 3) AS UNSIGNED) + 1;

                        SELECT CONCAT('OR', date_consecutive , LPAD(next_consecutive, 3, '0')) AS consecutive;
                    END IF;

                END
            ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS generate_order_consecutive');

        Schema::dropIfExists('orders');
    }
};
