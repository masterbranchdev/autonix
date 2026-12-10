<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_servicio', function (Blueprint $table) {
            // Km al momento del servicio (el de vehiculos se sobrescribe) y tipo de servicio
            $table->unsignedInteger('kilometraje_servicio')->nullable();
            $table->string('tipo_servicio')->nullable(); // Mayor | Menor | Otro
        });

        Schema::table('recordatorios', function (Blueprint $table) {
            $table->unsignedInteger('km_servicio')->nullable();
            $table->unsignedInteger('km_proximo')->nullable();
            $table->string('tipo_servicio')->nullable();
            $table->boolean('enviar_whatsapp_automatico')->default(false)->change();
        });

        Schema::table('talleres', function (Blueprint $table) {
            $table->boolean('recordatorios_activo')->default(false);
            $table->string('zernio_profile_id')->nullable();
            $table->unsignedInteger('tope_mensajes_mensual')->default(150);
            $table->unsignedInteger('mensajes_wa_mes')->default(0);
            $table->string('mensajes_wa_periodo', 7)->nullable(); // Y-m del contador

            $table->unsignedInteger('intervalo_km_menor')->default(5000);
            $table->unsignedInteger('intervalo_km_mayor')->default(10000);
            $table->unsignedSmallInteger('intervalo_meses_menor')->default(3);
            $table->unsignedSmallInteger('intervalo_meses_mayor')->default(6);
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->dropColumn([
                'recordatorios_activo', 'zernio_profile_id', 'tope_mensajes_mensual',
                'mensajes_wa_mes', 'mensajes_wa_periodo', 'intervalo_km_menor',
                'intervalo_km_mayor', 'intervalo_meses_menor', 'intervalo_meses_mayor',
            ]);
        });

        Schema::table('recordatorios', function (Blueprint $table) {
            $table->dropColumn(['km_servicio', 'km_proximo', 'tipo_servicio']);
            $table->boolean('enviar_whatsapp_automatico')->default(true)->change();
        });

        Schema::table('ordenes_servicio', function (Blueprint $table) {
            $table->dropColumn(['kilometraje_servicio', 'tipo_servicio']);
        });
    }
};
