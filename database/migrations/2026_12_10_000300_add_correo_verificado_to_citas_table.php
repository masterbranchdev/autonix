<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('citas', 'correo_verificado_at')) {
            return;
        }

        Schema::table('citas', function (Blueprint $table): void {
            $table->timestamp('correo_verificado_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table): void {
            $table->dropColumn('correo_verificado_at');
        });
    }
};
