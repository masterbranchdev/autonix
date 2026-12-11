<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('articulos', 'precio_desde')) {
            return;
        }

        Schema::table('articulos', function (Blueprint $table): void {
            $table->boolean('precio_desde')->default(false); // en el sitio público se muestra "Desde $X"
        });
    }

    public function down(): void
    {
        Schema::table('articulos', function (Blueprint $table): void {
            $table->dropColumn('precio_desde');
        });
    }
};
