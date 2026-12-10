<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talleres', function (Blueprint $table) {
            $table->decimal('recordatorios_precio', 8, 2)->default(300);
            $table->timestamp('recordatorios_contratado_at')->nullable();
        });

        // Histórico mensual de mensajes enviados por taller (el contador de talleres se reinicia cada mes).
        Schema::create('uso_recordatorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taller_id')->constrained('talleres')->cascadeOnDelete();
            $table->string('periodo', 7); // Y-m
            $table->unsignedInteger('mensajes')->default(0);
            $table->timestamps();

            $table->unique(['taller_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uso_recordatorios');

        Schema::table('talleres', function (Blueprint $table) {
            $table->dropColumn(['recordatorios_precio', 'recordatorios_contratado_at']);
        });
    }
};
