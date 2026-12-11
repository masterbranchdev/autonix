<?php

declare(strict_types=1);

namespace Tests\Feature\Sitio;

use App\Mail\CitaRecordatorioMail;
use App\Models\Cita;
use App\Models\Taller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecordatorioCitaCorreoTest extends TestCase
{
    use RefreshDatabase;

    private function cita(array $attrs = []): Cita
    {
        $taller = Taller::first() ?? Taller::create(['nombre_comercial' => 'Taller López', 'horario_atencion' => 'Lun-Vie 9-6', 'domicilio' => 'Av. Reforma 100']);

        return Cita::create($attrs + [
            'taller_id' => $taller->id, 'nombre' => 'Ana Pérez', 'telefono' => '8112345678', 'correo' => 'ana@example.com',
            'inicia_at' => now()->addDay()->setTime(10, 0), 'termina_at' => now()->addDay()->setTime(11, 0), 'estatus' => 'Confirmada',
            'created_at' => now()->subDays(3),
        ]);
    }

    public function test_sends_once_for_confirmed_booked_on_a_previous_day(): void
    {
        Mail::fake();
        $cita = $this->cita();

        $this->artisan('citas:recordar')->assertSuccessful();
        $this->artisan('citas:recordar')->assertSuccessful();

        Mail::assertSent(CitaRecordatorioMail::class, 1);
        $this->assertNotNull($cita->fresh()->recordatorio_enviado_at);
    }

    public function test_skips_same_day_bookings_pending_far_future_and_no_email(): void
    {
        Mail::fake();
        $this->cita(['created_at' => now()->addDay()->setTime(8, 0)]);
        $this->cita(['estatus' => 'Pendiente']);
        $this->cita(['inicia_at' => now()->addDays(2), 'termina_at' => now()->addDays(2)->addHour()]);
        $this->cita(['correo' => null]);

        $this->artisan('citas:recordar')->assertSuccessful();

        Mail::assertNothingSent();
    }
}
