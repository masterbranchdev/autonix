<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('articulos', 'imagen')) {
            return;
        }

        Schema::table('articulos', function (Blueprint $table): void {
            $table->string('imagen')->nullable();
            $table->text('descripcion')->nullable();
            $table->unsignedSmallInteger('duracion_minutos')->nullable(); // null = por definir tras diagnóstico
            $table->boolean('visible_en_sitio')->default(false);
            $table->boolean('agendable')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('articulos', function (Blueprint $table): void {
            $table->dropColumn(['imagen', 'descripcion', 'duracion_minutos', 'visible_en_sitio', 'agendable']);
        });
    }
};
