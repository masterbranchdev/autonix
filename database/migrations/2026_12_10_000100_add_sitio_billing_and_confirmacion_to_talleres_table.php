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
        if (Schema::hasColumn('talleres', 'sitio_precio')) {
            return;
        }

        Schema::table('talleres', function (Blueprint $table): void {
            $table->decimal('sitio_precio', 8, 2)->default(299);
            $table->timestamp('sitio_contratado_at')->nullable();
            $table->string('agenda_confirmacion', 12)->default('manual'); // manual | automatica
            $table->string('agenda_notificar_correo')->nullable();
        });

        DB::table('talleres')->where('sitio_activo', true)->whereNull('sitio_contratado_at')->update(['sitio_contratado_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table): void {
            $table->dropColumn(['sitio_precio', 'sitio_contratado_at', 'agenda_confirmacion', 'agenda_notificar_correo']);
        });
    }
};
