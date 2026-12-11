<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('articulos', 'orden_sitio')) {
            return;
        }

        Schema::table('articulos', function (Blueprint $table): void {
            $table->unsignedSmallInteger('orden_sitio')->default(0); // posición en el catálogo del sitio (menor = primero)
        });
    }

    public function down(): void
    {
        Schema::table('articulos', function (Blueprint $table): void {
            $table->dropColumn('orden_sitio');
        });
    }
};
