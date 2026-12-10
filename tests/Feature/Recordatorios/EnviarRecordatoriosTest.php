<?php

namespace Tests\Feature\Recordatorios;

use App\Models\Recordatorio;
use App\Models\Taller;
use App\Services\Recordatorios\EnviarRecordatoriosWhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EnviarRecordatoriosTest extends TestCase
{
    use RefreshDatabase;

    private function recordatorio(Taller $taller, array $over = []): Recordatorio
    {
        $now = now();
        $cliente = DB::table('clientes')->insertGetId(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '9931017178', 'created_at' => $now, 'updated_at' => $now]);
        $vehiculo = DB::table('vehiculos')->insertGetId(['taller_id' => $taller->id, 'cliente_id' => $cliente, 'marca' => 'VW', 'modelo' => 'Jetta', 'anio' => 2020, 'created_at' => $now, 'updated_at' => $now]);

        return Recordatorio::create(array_merge([
            'taller_id' => $taller->id, 'cliente_id' => $cliente, 'vehiculo_id' => $vehiculo,
            'fecha_programada' => now()->addDays(5), 'motivo' => 'Cambio de balatas', 'enviar_whatsapp_automatico' => true,
        ], $over));
    }

    private function taller(array $over = []): Taller
    {
        return Taller::create(array_merge([
            'nombre_comercial' => 'T', 'recordatorios_activo' => true, 'zernio_profile_id' => 'p1', 'zernio_account_id' => 'acc1', 'tope_mensajes_mensual' => 150,
        ], $over));
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.zernio.api_key' => 'k']);
    }

    private function fakeOk(): void
    {
        Http::fake(['*/inbox/conversations' => Http::response(['data' => ['messageId' => 'wamid.9', 'conversationId' => 'c']], 201)]);
    }

    public function test_sends_once_marks_contactado_and_counts(): void
    {
        $this->fakeOk();
        $taller = $this->taller();
        $r = $this->recordatorio($taller);

        $stats = app(EnviarRecordatoriosWhatsApp::class)->run();
        app(EnviarRecordatoriosWhatsApp::class)->run(); // segunda corrida: no reenvía

        $this->assertSame(1, $stats['enviados']);
        Http::assertSentCount(1);
        $r = $r->fresh();
        $this->assertSame('wamid.9', $r->whatsapp_message_id);
        $this->assertSame('Contactado', $r->estatus);
        $this->assertSame(1, $taller->fresh()->mensajes_wa_mes);
    }

    public function test_respects_monthly_cap(): void
    {
        $this->fakeOk();
        $taller = $this->taller(['tope_mensajes_mensual' => 1]);
        $this->recordatorio($taller);
        $segundo = $this->recordatorio($taller);

        $stats = app(EnviarRecordatoriosWhatsApp::class)->run();

        $this->assertSame(1, $stats['enviados']);
        $this->assertSame(1, $stats['topados']);
        $this->assertNull($segundo->fresh()->whatsapp_enviado_at);
    }

    public function test_skips_inactive_service_far_future_and_stale(): void
    {
        $this->fakeOk();
        $this->recordatorio($this->taller(['recordatorios_activo' => false]));
        $this->recordatorio($this->taller(), ['fecha_programada' => now()->addDays(60)]);
        $this->recordatorio($this->taller(), ['fecha_programada' => now()->subDays(90)]);

        $this->assertSame(0, app(EnviarRecordatoriosWhatsApp::class)->run()['enviados']);
        Http::assertNothingSent();
    }

    public function test_failed_send_releases_claim_and_quota(): void
    {
        Http::fake(['*/inbox/conversations' => Http::response(['error' => 'x'], 500)]);
        $taller = $this->taller();
        $r = $this->recordatorio($taller);

        $stats = app(EnviarRecordatoriosWhatsApp::class)->run();

        $this->assertSame(1, $stats['fallidos']);
        $this->assertNull($r->fresh()->whatsapp_enviado_at);
        $this->assertNotNull($r->fresh()->whatsapp_error);
        $this->assertSame(0, $taller->fresh()->mensajes_wa_mes);
    }

    public function test_client_without_phone_is_skipped(): void
    {
        $this->fakeOk();
        $taller = $this->taller();
        $r = $this->recordatorio($taller);
        DB::table('clientes')->where('id', $r->cliente_id)->update(['telefono' => null]);

        $this->assertSame(1, app(EnviarRecordatoriosWhatsApp::class)->run()['omitidos']);
        Http::assertNothingSent();
    }
}
