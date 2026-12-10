<?php

namespace Tests\Feature\Zernio;

use App\Jobs\ProcessZernioWebhook;
use App\Models\Recordatorio;
use App\Models\Taller;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ZernioWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.zernio.webhook_secret' => self::SECRET, 'services.zernio.webhook_max_age_minutes' => 0]);
    }

    private function hook(string|array $payload, ?string $secret = self::SECRET, string $header = 'X-Zernio-Signature')
    {
        $body = is_array($payload) ? json_encode($payload) : $payload;
        $headers = ['CONTENT_TYPE' => 'application/json'];

        if ($secret !== null) {
            $headers['HTTP_'.strtoupper(str_replace('-', '_', $header))] = hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/webhooks/zernio', [], [], [], $headers, $body);
    }

    public function test_invalid_or_missing_signature_is_401(): void
    {
        $this->hook(['event' => 'message.sent'], 'wrong')->assertStatus(401);
        $this->hook(['event' => 'message.sent'], null)->assertStatus(401);
        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_fails_closed_without_configured_secret(): void
    {
        config(['services.zernio.webhook_secret' => null]);
        $this->hook(['event' => 'message.sent'])->assertStatus(401);
    }

    public function test_legacy_header_and_previous_secret_work(): void
    {
        Bus::fake();
        config(['services.zernio.webhook_secret' => 'new', 'services.zernio.webhook_secret_previous' => self::SECRET]);

        $this->hook(['event' => 'message.sent', 'n' => 1], self::SECRET, 'X-Late-Signature')->assertOk();
        Bus::assertDispatched(ProcessZernioWebhook::class);
    }

    public function test_oversized_body_is_413(): void
    {
        config(['services.zernio.webhook_max_bytes' => 50]);
        $this->hook(['event' => 'x', 'pad' => str_repeat('a', 200)])->assertStatus(413);
    }

    public function test_non_object_body_is_400(): void
    {
        $this->hook('[1,2,3]')->assertStatus(400);
        $this->hook('"hola"')->assertStatus(400);
    }

    public function test_stale_event_is_acknowledged_but_not_stored(): void
    {
        config(['services.zernio.webhook_max_age_minutes' => 10]);

        $this->hook(['event' => 'message.sent', 'timestamp' => now()->subHour()->toIso8601String()])
            ->assertOk()->assertJson(['ignored' => true]);

        $this->assertSame(0, WebhookEvent::count());
    }

    public function test_duplicate_is_stored_and_dispatched_once(): void
    {
        Bus::fake();
        $payload = ['event' => 'message.sent', 'id' => 'e1'];

        $this->hook($payload)->assertOk();
        $this->hook($payload)->assertOk();

        $this->assertSame(1, WebhookEvent::count());
        Bus::assertDispatchedTimes(ProcessZernioWebhook::class, 1);
    }

    private function recordatorio(array $over = []): Recordatorio
    {
        $taller = Taller::create(['nombre_comercial' => 'T', 'zernio_account_id' => 'acc1']);
        $now = now();
        $cliente = DB::table('clientes')->insertGetId(['taller_id' => $taller->id, 'nombre' => 'Ana', 'created_at' => $now, 'updated_at' => $now]);
        $vehiculo = DB::table('vehiculos')->insertGetId(['taller_id' => $taller->id, 'cliente_id' => $cliente, 'marca' => 'VW', 'modelo' => 'Jetta', 'anio' => 2020, 'created_at' => $now, 'updated_at' => $now]);

        return Recordatorio::create(array_merge([
            'taller_id' => $taller->id, 'cliente_id' => $cliente, 'vehiculo_id' => $vehiculo,
            'fecha_programada' => now()->addMonth(), 'motivo' => 'Servicio mayor',
            'whatsapp_message_id' => 'wamid.1', 'whatsapp_estado' => 'enviado',
        ], $over));
    }

    public function test_delivered_read_and_late_delivered_never_regress(): void
    {
        $r = $this->recordatorio();
        $msg = ['id' => 'z1', 'platformMessageId' => 'wamid.1', 'direction' => 'outgoing'];

        $this->hook(['event' => 'message.delivered', 'id' => 'a', 'message' => $msg, 'account' => ['accountId' => 'acc1']])->assertOk();
        $this->assertSame('entregado', $r->fresh()->whatsapp_estado);

        $this->hook(['event' => 'message.read', 'id' => 'b', 'message' => $msg])->assertOk();
        $this->assertSame('leido', $r->fresh()->whatsapp_estado);

        $this->hook(['event' => 'message.delivered', 'id' => 'c', 'message' => $msg])->assertOk();
        $this->assertSame('leido', $r->fresh()->whatsapp_estado);
    }

    public function test_failed_records_error(): void
    {
        $r = $this->recordatorio();

        $this->hook([
            'event' => 'message.failed', 'id' => 'f',
            'message' => ['platformMessageId' => 'wamid.1', 'direction' => 'outgoing'],
            'error' => ['code' => 131026, 'title' => 'Message undeliverable'],
        ])->assertOk();

        $r = $r->fresh();
        $this->assertSame('fallido', $r->whatsapp_estado);
        $this->assertStringContainsString('131026', $r->whatsapp_error);
    }

    public function test_unknown_message_and_test_events_are_ignored(): void
    {
        $r = $this->recordatorio();

        $this->hook(['event' => 'message.read', 'id' => 'x', 'message' => ['platformMessageId' => 'nope']])->assertOk();
        $this->hook(['event' => 'message.read', 'id' => 'y', 'test' => true, 'message' => ['platformMessageId' => 'wamid.1']])->assertOk();

        $this->assertSame('enviado', $r->fresh()->whatsapp_estado);
    }

    public function test_account_disconnected_flags_taller_and_connected_clears_it(): void
    {
        $r = $this->recordatorio();
        $taller = Taller::find($r->taller_id);

        $this->hook(['event' => 'account.disconnected', 'id' => 'd1', 'account' => ['accountId' => 'acc1', 'disconnectionType' => 'intentional']])->assertOk();
        $this->assertFalse($taller->fresh()->zernio_necesita_reconexion);

        $this->hook(['event' => 'account.disconnected', 'id' => 'd2', 'account' => ['accountId' => 'acc1', 'disconnectionType' => 'unintentional']])->assertOk();
        $this->assertTrue($taller->fresh()->zernio_necesita_reconexion);

        $this->hook(['event' => 'account.connected', 'id' => 'd3', 'account' => ['accountId' => 'acc1']])->assertOk();
        $this->assertFalse($taller->fresh()->zernio_necesita_reconexion);
    }

    public function test_unknown_account_is_ignored(): void
    {
        $this->hook(['event' => 'account.disconnected', 'id' => 'u', 'account' => ['accountId' => 'ghost', 'disconnectionType' => 'unintentional']])->assertOk();
        $this->assertSame(WebhookEvent::PROCESSED, WebhookEvent::first()->status);
    }
}
