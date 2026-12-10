<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('citas')) {
            return;
        }

        Schema::create('citas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('taller_id')->constrained('talleres')->cascadeOnDelete();
            $table->foreignId('articulo_id')->nullable()->constrained('articulos')->nullOnDelete();
            // Vínculo con el cliente/vehículo ya registrados (lo resuelve el servidor, nunca el visitante)
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('vehiculo_id')->nullable()->constrained('vehiculos')->nullOnDelete();

            $table->string('nombre');
            $table->string('telefono', 30);
            $table->string('vehiculo_marca')->nullable();
            $table->string('vehiculo_modelo')->nullable();
            $table->unsignedSmallInteger('vehiculo_anio')->nullable();
            $table->string('vehiculo_placas', 20)->nullable();
            $table->text('notas')->nullable();
            $table->boolean('es_diagnostico')->default(false);

            $table->dateTime('inicia_at');
            $table->dateTime('termina_at');
            $table->string('estatus', 20)->default('Pendiente'); // Pendiente|Confirmada|Completada|Cancelada|No asistió
            $table->string('origen', 20)->default('sitio');
            $table->timestamps();

            $table->index(['taller_id', 'inicia_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citas');
    }
};
