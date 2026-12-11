<?php

declare(strict_types=1);

namespace Tests\Feature\Sitio;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\ItinerarioCita;
use App\Models\Recordatorio;
use App\Models\Taller;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItinerarioCitasTest extends TestCase
{
    use RefreshDatabase;

    private function taller(string $nombre): Taller
    {
        return Taller::create(['nombre_comercial' => $nombre, 'activo' => true]);
    }

    private function cita(Taller $taller, array $over = []): Cita
    {
        return Cita::create(array_merge([
            'taller_id' => $taller->id, 'nombre' => 'Visitante Web', 'telefono' => '8112345678',
            'inicia_at' => now()->addDay()->setTime(10, 0), 'termina_at' => now()->addDay()->setTime(11, 0),
            'estatus' => 'Pendiente', 'origen' => 'sitio', 'es_diagnostico' => true,
        ], $over));
    }

    public function test_includes_website_appointments_next_to_scheduled_followups_for_the_workshop_only(): void
    {
        $taller = $this->taller('Uno');
        $otro = $this->taller('Dos');
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Cliente CRM', 'telefono' => '5511112222']);

        $vehiculo = Vehiculo::create(['taller_id' => $taller->id, 'cliente_id' => $cliente->id, 'marca' => 'Nissan', 'modelo' => 'Versa', 'anio' => 2020, 'placas' => 'ABC123']);
        Recordatorio::create([
            'taller_id' => $taller->id, 'cliente_id' => $cliente->id, 'vehiculo_id' => $vehiculo->id, 'motivo' => 'Cambio de aceite',
            'estatus' => 'Cita Agendada', 'fecha_programada' => now()->toDateString(), 'fecha_hora_cita' => now()->addDays(2)->setTime(9, 0),
        ]);
        $this->cita($taller);
        $this->cita($taller, ['nombre' => 'Cancelada', 'estatus' => 'Cancelada']);
        $this->cita($taller, ['nombre' => 'Pasada', 'inicia_at' => now()->subDays(3), 'termina_at' => now()->subDays(3)->addHour()]);
        $this->cita($otro, ['nombre' => 'De otro taller']);

        $filas = ItinerarioCita::proximas($taller->id)->orderBy('inicia_at')->get();

        $this->assertSame(['Visitante Web', 'Cliente CRM'], $filas->pluck('cliente')->all());
        $this->assertSame([ItinerarioCita::ORIGEN_SITIO, ItinerarioCita::ORIGEN_RECORDATORIO], $filas->pluck('origen')->all());
        $this->assertSame('Diagnóstico', $filas->first()->servicio);
        $this->assertSame('Cambio de aceite', $filas->last()->servicio);
    }
}
