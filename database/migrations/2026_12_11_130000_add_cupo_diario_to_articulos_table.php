<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('articulos', 'confirmacion_automatica')) {
            return;
        }

        Schema::table('articulos', function (Blueprint $table): void {
            $table->boolean('confirmacion_automatica')->default(false); // true: se confirma sola; false: queda pendiente y entra al pool del taller
            $table->unsignedSmallInteger('cupo_diario')->nullable(); // solo servicios automáticos: tope de citas por día de ese servicio
        });

        Schema::table('talleres', function (Blueprint $table): void {
            $table->unsignedSmallInteger('agenda_cupo_pendientes')->nullable(); // tope diario compartido por todos los servicios no automáticos
        });

        // Talleres que ya confirmaban todo automáticamente conservan ese comportamiento en sus servicios.
        DB::table('articulos')
            ->whereIn('taller_id', DB::table('talleres')->where('agenda_confirmacion', 'automatica')->select('id'))
            ->update(['confirmacion_automatica' => true]);
    }

    public function down(): void
    {
        Schema::table('articulos', function (Blueprint $table): void {
            $table->dropColumn(['confirmacion_automatica', 'cupo_diario']);
        });

        Schema::table('talleres', function (Blueprint $table): void {
            $table->dropColumn('agenda_cupo_pendientes');
        });
    }
};
