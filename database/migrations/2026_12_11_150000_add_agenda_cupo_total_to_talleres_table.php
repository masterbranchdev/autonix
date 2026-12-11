<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('talleres', 'agenda_cupo_total')) {
            return;
        }

        Schema::table('talleres', function (Blueprint $table): void {
            $table->unsignedSmallInteger('agenda_cupo_total')->nullable(); // tope de vehículos por día entre TODAS las citas (null = sin tope)
        });
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table): void {
            $table->dropColumn('agenda_cupo_total');
        });
    }
};
