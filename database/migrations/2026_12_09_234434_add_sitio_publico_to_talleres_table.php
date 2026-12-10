<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('talleres', 'slug')) {
            Schema::table('talleres', function (Blueprint $table): void {
                $table->string('slug')->nullable()->unique();
                $table->boolean('sitio_activo')->default(false); // lo habilita Autonix (plan)
                $table->boolean('sitio_publicado')->default(false); // lo publica el taller
                $table->text('sitio_descripcion')->nullable();
                $table->string('sitio_color', 7)->default('#1f2937');
                $table->string('sitio_portada')->nullable();
                $table->json('sitio_galeria')->nullable();
                $table->string('sitio_instagram')->nullable();
                $table->string('sitio_tiktok')->nullable();
                $table->string('sitio_facebook')->nullable();
                $table->string('sitio_maps_url')->nullable();

                // Agenda en línea
                $table->string('agenda_modo', 12)->default('ambos'); // calendario | whatsapp | ambos
                $table->json('agenda_horario')->nullable(); // [{weekday, start, end}]
                $table->unsignedSmallInteger('agenda_intervalo_min')->default(30);
                $table->unsignedSmallInteger('agenda_capacidad')->default(1);
                $table->unsignedSmallInteger('agenda_dias_max')->default(30);
                $table->unsignedSmallInteger('agenda_anticipacion_horas')->default(2);
            });
        }

        // Slug de los talleres existentes, único.
        $usados = DB::table('talleres')->whereNotNull('slug')->pluck('slug')->all();

        foreach (DB::table('talleres')->whereNull('slug')->orderBy('id')->get(['id', 'nombre_comercial']) as $taller) {
            $base = Str::slug((string) $taller->nombre_comercial) ?: 'taller';
            $slug = $base;

            for ($i = 2; in_array($slug, $usados, true); $i++) {
                $slug = "{$base}-{$i}";
            }

            $usados[] = $slug;
            DB::table('talleres')->where('id', $taller->id)->update(['slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('talleres', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn([
                'slug', 'sitio_activo', 'sitio_publicado', 'sitio_descripcion', 'sitio_color', 'sitio_portada', 'sitio_galeria',
                'sitio_instagram', 'sitio_tiktok', 'sitio_facebook', 'sitio_maps_url', 'agenda_modo', 'agenda_horario',
                'agenda_intervalo_min', 'agenda_capacidad', 'agenda_dias_max', 'agenda_anticipacion_horas',
            ]);
        });
    }
};
