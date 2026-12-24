<?php

use App\Models\Branch;
use App\Models\Collection;
use App\Models\Headquarter;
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
        Schema::create('dispatch_orders', function (Blueprint $table) {
            $table->id()->comment('Identificador');
            $table->uuid('uuid')->unique()->comment('Identificador público no predecible: va en las rutas firmadas y en los códigos QR en lugar del id o del consecutivo (lo asigna el servicio que crea la orden)');
            $table->foreignIdFor(Headquarter::class)->comment('Sede')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->string('consecutive', 15)->unique()->comment('Consecutivo de la orden de despacho: OD, fecha (aammdd) y número del día');
            $table->foreignIdFor(Branch::class)->comment('Sucursal del cliente')->constrained()->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignIdFor(Collection::class)->comment('Colección (correría) en la que se creó la orden de despacho: puede traer pedidos de otras colecciones')->constrained('subitems')->cascadeOnUpdate()->restrictOnDelete();
            $table->enum('status', ['Preparando', 'Alistando', 'Empacando', 'Facturando', 'Despachado', 'Cancelado'])->default('Preparando')->comment('Estado');
            $table->foreignId('carrier_id')->nullable()->comment('Transportadora que lleva la orden: se guarda aunque no se empaque ni se imprima el rótulo')->constrained('subitems')->cascadeOnUpdate()->nullOnDelete();
            $table->string('guide', 50)->nullable()->comment('Número de la guía de la transportadora');
            $table->json('settings')->nullable()->comment('Facturación: invoices [{system: siesa|tns, prefix, number, verified}] (facturas con las que se despacha, verificadas en el sistema)');
            $table->timestamp('created_at')->nullable()->comment('Fecha de creación');
            $table->timestamp('updated_at')->nullable()->comment('Fecha de actualización');
        });

        DB::unprepared('DROP PROCEDURE IF EXISTS generate_dispatch_order_consecutive');

        DB::unprepared("
            CREATE PROCEDURE generate_dispatch_order_consecutive()
                BEGIN

                    DECLARE date_consecutive CHAR(6);
                    DECLARE last_consecutive VARCHAR(11);
                    DECLARE next_consecutive INT;

                    SET date_consecutive = DATE_FORMAT(CURDATE(), '%y%m%d');

                    SELECT consecutive INTO last_consecutive FROM dispatch_orders
                    WHERE consecutive LIKE CONCAT('OD', date_consecutive , '%') ORDER BY consecutive DESC LIMIT 1;

                    IF last_consecutive IS NULL THEN
                        SELECT CONCAT('OD', date_consecutive , '001') AS consecutive;
                    ELSE
                        SET next_consecutive = CAST(RIGHT(last_consecutive, 3) AS UNSIGNED) + 1;

                        SELECT CONCAT('OD', date_consecutive , LPAD(next_consecutive, 3, '0')) AS consecutive;
                    END IF;

                END
            ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP PROCEDURE IF EXISTS generate_dispatch_order_consecutive');

        Schema::dropIfExists('dispatch_orders');
    }
};
