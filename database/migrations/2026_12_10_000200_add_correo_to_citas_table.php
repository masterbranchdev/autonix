<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('citas', 'correo')) {
            return;
        }

        Schema::table('citas', function (Blueprint $table): void {
            $table->string('correo', 120)->nullable(); // sin verificar: no se copia al cliente de forma automática
        });
    }

    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table): void {
            $table->dropColumn('correo');
        });
    }
};
