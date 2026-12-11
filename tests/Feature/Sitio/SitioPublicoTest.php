<?php

declare(strict_types=1);

namespace Tests\Feature\Sitio;

use App\Livewire\Sitio\AgendarCita as AgendarCitaComponent;
use App\Mail\CitaRecibidaMail;
use App\Models\Articulo;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Taller;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\Sitio\AgendarCita;
use App\Services\Sitio\Disponibilidad;
use App\Services\Sitio\HorarioNoDisponible;
use App\Services\Sitio\SitioHorario;
use App\Services\Sitio\SitioPerfil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SitioPublicoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Lunes a sábado 9:00-14:00; el siguiente lunes siempre cae dentro de 30 días. */
    private function taller(array $over = []): Taller
    {
        return Taller::create(array_merge([
            'nombre_comercial' => 'Taller López',
            'activo' => true,
            'sitio_activo' => true,
            'sitio_publicado' => true,
            'domicilio' => 'Av. Reforma 100',
            'whatsapp_publico' => '8112345678',
            'agenda_modo' => 'ambos',
            'agenda_intervalo_min' => 60,
            'agenda_capacidad' => 1,
            'agenda_dias_max' => 30,
            'agenda_anticipacion_horas' => 0,
            'agenda_horario' => collect([1, 2, 3, 4, 5, 6])->map(fn (int $d): array => ['weekday' => $d, 'start' => '09:00', 'end' => '14:00'])->all(),
        ], $over));
    }

    private function servicio(Taller $taller, array $over = []): Articulo
    {
        return Articulo::create(array_merge([
            'taller_id' => $taller->id, 'tipo' => 'Servicio', 'nombre' => 'Afinación', 'precio' => 800,
            'visible_en_sitio' => true, 'agendable' => true,
        ], $over));
    }

    private function proximoLunes(): CarbonImmutable
    {
        return CarbonImmutable::today()->next(CarbonImmutable::MONDAY);
    }

    private function datos(array $over = []): array
    {
        return array_merge(['nombre' => 'Ana', 'telefono' => '81 1234 5678', 'placas' => 'abc-123'], $over);
    }

    // --- Publicación ---------------------------------------------------------------------------------------------

    public function test_published_site_renders_and_unpublished_404s(): void
    {
        $taller = $this->taller();

        $this->get($taller->sitioUrl())->assertOk()->assertSee('Taller López');

        $taller->update(['sitio_publicado' => false]);
        $this->get($taller->sitioUrl())->assertNotFound();
    }

    public function test_feature_off_inactive_tenant_and_expired_subscription_404(): void
    {
        $taller = $this->taller();

        $taller->update(['sitio_activo' => false]);
        $this->get($taller->sitioUrl())->assertNotFound();

        $taller->update(['sitio_activo' => true, 'activo' => false]);
        $this->get($taller->sitioUrl())->assertNotFound();

        $taller->update(['activo' => true, 'vencimiento_suscripcion' => now()->subDay()]);
        $this->get($taller->sitioUrl())->assertNotFound();

        $this->get(config('sitio.esquema').'://no-existe.'.config('sitio.dominio'))->assertNotFound();
    }

    public function test_legacy_path_redirects_to_subdomain(): void
    {
        $taller = $this->taller();

        $this->get("/t/{$taller->slug}")->assertRedirect($taller->sitioUrl())->assertStatus(301);

        $taller->update(['sitio_publicado' => false]);
        $this->get("/t/{$taller->slug}")->assertNotFound();
    }

    public function test_slug_is_generated_unique(): void
    {
        $a = $this->taller();
        $b = $this->taller();

        $this->assertSame('taller-lopez', $a->slug);
        $this->assertSame('taller-lopez-2', $b->slug);
    }

    public function test_page_exposes_nothing_private_and_filters_services(): void
    {
        $taller = $this->taller(['openai_api_key' => 'sk-secret-key', 'rfc' => 'XAXX010101000', 'twilio_token' => 'tok-secret']);
        $this->servicio($taller, ['nombre' => 'Servicio visible']);
        $this->servicio($taller, ['nombre' => 'Servicio oculto', 'visible_en_sitio' => false]);
        Articulo::create(['taller_id' => $taller->id, 'tipo' => 'Producto', 'nombre' => 'Refacción interna', 'precio' => 10, 'visible_en_sitio' => true]);
        $otro = $this->taller(['nombre_comercial' => 'Otro']);
        $this->servicio($otro, ['nombre' => 'Servicio ajeno']);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Cliente Privado', 'telefono' => '8112345678', 'correo' => 'privado@example.com']);

        $this->get($taller->sitioUrl())->assertOk()
            ->assertSee('Servicio visible')
            ->assertDontSee('Servicio oculto')
            ->assertDontSee('Refacción interna')
            ->assertDontSee('Servicio ajeno')
            ->assertDontSee('sk-secret-key')->assertDontSee('XAXX010101000')->assertDontSee('tok-secret')
            ->assertDontSee('Cliente Privado')->assertDontSee('privado@example.com');
    }

    public function test_whatsapp_and_calendar_cta_follow_the_mode(): void
    {
        $taller = $this->taller(['agenda_modo' => 'whatsapp']);
        $this->get($taller->sitioUrl())->assertSee('wa.me/528112345678', false)->assertDontSee('Agenda tu cita');

        $taller->update(['agenda_modo' => 'calendario']);
        $this->get($taller->sitioUrl())->assertDontSee('wa.me/', false)->assertSee('Agenda tu cita');

        // Calendario sin horario configurado → cae a WhatsApp
        $taller->update(['agenda_horario' => []]);
        $this->get($taller->sitioUrl())->assertSee('wa.me/528112345678', false)->assertDontSee('Agenda tu cita');
    }

    // --- Horario y estado ----------------------------------------------------------------------------------------

    public function test_hours_labels_and_open_status(): void
    {
        $semanal = SitioHorario::semanal($this->taller());
        $labels = SitioHorario::etiquetas($semanal);

        $this->assertSame('9:00 – 14:00', $labels[1]);
        $this->assertSame('Cerrado', $labels[0]);

        $lunes = $this->proximoLunes();
        $this->assertTrue(SitioHorario::estado($semanal, $lunes->setTime(10, 0))['open']);
        $this->assertFalse(SitioHorario::estado($semanal, $lunes->setTime(15, 0))['open']);
        $this->assertSame('Cerrado hoy', SitioHorario::estado($semanal, $lunes->subDay()->setTime(10, 0))['today']);
        $this->assertFalse(SitioHorario::estado([], $lunes)['known']);
    }

    // --- Redes sociales ------------------------------------------------------------------------------------------

    #[DataProvider('urls')]
    public function test_social_url_validation(string $network, mixed $url, bool $valido): void
    {
        $this->assertSame($valido, SitioPerfil::isSocialUrl($network, $url));
    }

    /** @return array<string, array{string, mixed, bool}> */
    public static function urls(): array
    {
        return [
            'instagram ok' => ['instagram', 'https://www.instagram.com/taller', true],
            'http rechazado' => ['instagram', 'http://instagram.com/taller', false],
            'host ajeno' => ['instagram', 'https://evil.com/instagram.com', false],
            'sufijo engañoso' => ['instagram', 'https://notinstagram.com/x', false],
            'userinfo' => ['facebook', 'https://instagram.com@evil.com/x', false],
            'red incorrecta' => ['tiktok', 'https://instagram.com/x', false],
            'maps corto' => ['google_maps', 'https://maps.app.goo.gl/abc123', true],
            'javascript' => ['facebook', 'javascript:alert(1)', false],
            'no string' => ['facebook', null, false],
        ];
    }

    // --- Archivos huérfanos --------------------------------------------------------------------------------------

    public function test_orphan_files_are_deleted_and_kept_files_stay(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('a.jpg', 'x');
        Storage::disk('s3')->put('b.jpg', 'x');

        SitioPerfil::eliminarHuerfanos(['a.jpg', 'b.jpg', null], ['b.jpg']);

        Storage::disk('s3')->assertMissing('a.jpg');
        Storage::disk('s3')->assertExists('b.jpg');
    }

    public function test_articulo_image_is_deleted_on_change_and_delete(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('old.jpg', 'x');
        Storage::disk('s3')->put('new.jpg', 'x');
        $articulo = $this->servicio($this->taller(), ['imagen' => 'old.jpg']);

        $articulo->update(['imagen' => 'new.jpg']);
        Storage::disk('s3')->assertMissing('old.jpg');

        $articulo->delete();
        Storage::disk('s3')->assertMissing('new.jpg');
    }

    // --- Disponibilidad ------------------------------------------------------------------------------------------

    public function test_slots_follow_hours_interval_and_capacity(): void
    {
        $taller = $this->taller();
        $agenda = new Disponibilidad($taller);
        $lunes = $this->proximoLunes();

        $this->assertSame(['09:00', '10:00', '11:00', '12:00', '13:00'], $agenda->horas($lunes, 1));
        $this->assertSame([], $agenda->horas($lunes->next(CarbonImmutable::SUNDAY), 1));

        app(AgendarCita::class)->crear($taller, null, $lunes->setTime(10, 0), $this->datos());

        $this->assertNotContains('10:00', $agenda->horas($lunes, 1));
        $this->assertContains('11:00', $agenda->horas($lunes, 1));
    }

    public function test_service_with_duration_blocks_several_slots_and_unknown_duration_takes_one(): void
    {
        $taller = $this->taller();
        $largo = $this->servicio($taller, ['duracion_minutos' => 150]); // 3 bloques de 60
        $sinDuracion = $this->servicio($taller, ['nombre' => 'Reparación', 'duracion_minutos' => null]);
        $agenda = new Disponibilidad($taller);
        $lunes = $this->proximoLunes();

        $this->assertSame(3, $agenda->bloques($largo));
        $this->assertSame(1, $agenda->bloques($sinDuracion));
        $this->assertSame(['09:00', '10:00', '11:00'], $agenda->horas($lunes, 3)); // debe caber antes de las 14:00

        app(AgendarCita::class)->crear($taller, $largo, $lunes->setTime(10, 0), $this->datos());

        $this->assertSame(['09:00', '13:00'], $agenda->horas($lunes, 1)); // 10, 11 y 12 ocupados
    }

    public function test_cannot_book_taken_past_closed_or_beyond_window(): void
    {
        $taller = $this->taller(['agenda_anticipacion_horas' => 2]);
        $lunes = $this->proximoLunes();
        $servicio = app(AgendarCita::class);

        $servicio->crear($taller, null, $lunes->setTime(9, 0), $this->datos());

        foreach ([$lunes->setTime(9, 0), $lunes->setTime(15, 0), $lunes->setTime(9, 30), CarbonImmutable::yesterday()->setTime(10, 0), $lunes->addDays(60)->setTime(10, 0)] as $invalido) {
            try {
                $servicio->crear($taller, null, $invalido, $this->datos());
                $this->fail('Debió rechazar '.$invalido);
            } catch (HorarioNoDisponible) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(1, Cita::count());
    }

    public function test_cancelled_appointment_frees_the_slot(): void
    {
        $taller = $this->taller();
        $lunes = $this->proximoLunes();
        $cita = app(AgendarCita::class)->crear($taller, null, $lunes->setTime(9, 0), $this->datos());

        $cita->update(['estatus' => 'Cancelada']);

        $this->assertContains('09:00', (new Disponibilidad($taller))->horas($lunes, 1));
    }

    // --- Identificación silenciosa -------------------------------------------------------------------------------

    public function test_links_existing_client_and_vehicle_by_phone_and_plates(): void
    {
        $taller = $this->taller();
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana Registrada', 'telefono' => '(81) 1234-5678']);
        $vehiculo = Vehiculo::create(['taller_id' => $taller->id, 'cliente_id' => $cliente->id, 'placas' => 'ABC-123', 'marca' => 'VW', 'modelo' => 'Jetta', 'anio' => 2020]);

        $cita = app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime(9, 0), $this->datos());

        $this->assertSame($cliente->id, $cita->cliente_id);
        $this->assertSame($vehiculo->id, $cita->vehiculo_id);
        $this->assertSame('Pendiente', $cita->estatus);
    }

    public function test_never_links_other_talleres_or_ambiguous_clients_or_foreign_vehicles(): void
    {
        $taller = $this->taller();
        $otro = $this->taller(['nombre_comercial' => 'Otro']);
        $ajeno = Cliente::create(['taller_id' => $otro->id, 'nombre' => 'De otro taller', 'telefono' => '8112345678']);
        $lunes = $this->proximoLunes();

        $this->assertNull(app(AgendarCita::class)->crear($taller, null, $lunes->setTime(9, 0), $this->datos())->cliente_id);

        // Dos clientes con el mismo teléfono: ambiguo, no se vincula
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Uno', 'telefono' => '8112345678']);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Dos', 'telefono' => '81 1234 5678']);
        $this->assertNull(app(AgendarCita::class)->crear($taller, null, $lunes->setTime(10, 0), $this->datos())->cliente_id);

        // Placas de OTRO cliente del taller: el vehículo no se vincula
        $taller2 = $this->taller(['nombre_comercial' => 'Tercero']);
        $dueno = Cliente::create(['taller_id' => $taller2->id, 'nombre' => 'Dueño', 'telefono' => '5511112222']);
        Cliente::create(['taller_id' => $taller2->id, 'nombre' => 'Visitante', 'telefono' => '8112345678']);
        Vehiculo::create(['taller_id' => $taller2->id, 'cliente_id' => $dueno->id, 'placas' => 'ABC123', 'marca' => 'X', 'modelo' => 'Y', 'anio' => 2020]);
        $cita = app(AgendarCita::class)->crear($taller2, null, $lunes->setTime(9, 0), $this->datos());

        $this->assertNotNull($cita->cliente_id);
        $this->assertNull($cita->vehiculo_id);
        $this->assertNotSame($ajeno->id, $cita->cliente_id);
    }

    // --- Componente público --------------------------------------------------------------------------------------

    public function test_known_phone_with_stored_email_skips_email_and_shows_only_masked_info(): void
    {
        $taller = $this->taller();
        $servicio = $this->servicio($taller);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana Registrada', 'telefono' => '8112345678', 'correo' => 'ana.real@example.com']);
        $lunes = $this->proximoLunes();

        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $servicio->id)
            ->call('elegirFecha', $lunes->toDateString())
            ->call('elegirHora', '10:00')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')
            ->assertSet('conocido', ['nombre' => 'A··· R···', 'correo' => 'an···@e···.com'])
            ->assertDontSee('ana.real@example.com')
            ->assertDontSee('Ana Registrada')
            ->call('agendar')
            ->assertHasNoErrors()
            ->assertSet('agendada', true);

        $this->assertSame('ana.real@example.com', Cita::sole()->correo);
    }

    public function test_unknown_phone_still_requires_email(): void
    {
        $taller = $this->taller();
        $servicio = $this->servicio($taller);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '8112345678', 'correo' => 'ana@example.com']);
        $lunes = $this->proximoLunes();

        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $servicio->id)
            ->call('elegirFecha', $lunes->toDateString())
            ->call('elegirHora', '10:00')
            ->set('nombre', 'Luis')->set('telefono', '5599998888')
            ->assertSet('conocido', null)
            ->call('agendar')
            ->assertHasErrors('correo');
    }

    public function test_known_client_without_stored_email_must_provide_one(): void
    {
        $taller = $this->taller();
        $servicio = $this->servicio($taller);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '8112345678']);
        $lunes = $this->proximoLunes();

        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $servicio->id)
            ->call('elegirFecha', $lunes->toDateString())
            ->call('elegirHora', '10:00')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')
            ->assertSet('conocido', null)
            ->call('agendar')
            ->assertHasErrors('correo');
    }

    public function test_component_books_an_appointment_and_reveals_nothing_about_clients(): void
    {
        $taller = $this->taller();
        $servicio = $this->servicio($taller);
        Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana Registrada', 'telefono' => '8112345678']);
        $lunes = $this->proximoLunes();

        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $servicio->id)
            ->call('elegirFecha', $lunes->toDateString())
            ->call('elegirHora', '10:00')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', 'ana@example.com')->set('placas', 'abc123')
            ->call('agendar')
            ->assertHasNoErrors()
            ->assertSet('agendada', true)
            ->assertDontSee('Ana Registrada');

        $cita = Cita::sole();
        $this->assertSame($servicio->id, $cita->articulo_id);
        $this->assertSame('10:00', $cita->inicia_at->format('H:i'));
        $this->assertNotNull($cita->cliente_id);
    }

    public function test_component_rejects_invalid_service_foreign_service_and_unavailable_times(): void
    {
        $taller = $this->taller();
        $ajeno = $this->servicio($this->taller(['nombre_comercial' => 'Otro']));
        $noAgendable = $this->servicio($taller, ['agendable' => false]);
        $lunes = $this->proximoLunes();

        foreach (['abc', (string) $ajeno->id, (string) $noAgendable->id] as $servicio) {
            Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
                ->set('servicio', $servicio)->set('fecha', $lunes->toDateString())->set('hora', '10:00')
                ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', 'ana@example.com')
                ->call('agendar')->assertHasErrors('servicio');
        }

        // Hora fuera del horario: elegirHora la ignora y agendar exige la hora
        $valido = $this->servicio($taller, ['nombre' => 'Válido']);
        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $valido->id)->call('elegirFecha', $lunes->toDateString())->call('elegirHora', '20:00')
            ->assertSet('hora', '')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', 'ana@example.com')->call('agendar')->assertHasErrors('hora');

        $this->assertSame(0, Cita::count());
    }

    public function test_component_honeypot_tamper_protection_and_no_diagnostic_option(): void
    {
        $taller = $this->taller();
        $svc = $this->servicio($taller);
        $lunes = $this->proximoLunes();

        // La opción "Diagnóstico" ya no existe: 'dx' es un servicio inválido.
        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', 'dx')->set('fecha', $lunes->toDateString())->set('hora', '10:00')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', 'ana@example.com')->call('agendar')->assertHasErrors('servicio');

        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $svc->id)->call('elegirFecha', $lunes->toDateString())->call('elegirHora', '11:00')
            ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', 'ana@example.com')->call('agendar')->assertSet('agendada', true);

        $this->assertFalse(Cita::sole()->es_diagnostico);
        $this->assertSame('Pendiente', Cita::sole()->estatus);

        // Un bot llena el señuelo: parece éxito, no se guarda
        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
            ->set('servicio', (string) $svc->id)->set('fecha', $lunes->toDateString())->set('hora', '12:00')
            ->set('nombre', 'Bot')->set('telefono', '8112345678')->set('correo', 'bot@example.com')->set('sitioWeb', 'http://spam')
            ->call('agendar')->assertSet('agendada', true);

        $this->assertSame(1, Cita::count());

        // El id del taller no se puede cambiar desde el cliente
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])->set('tallerId', 999);
    }

    public function test_automatic_services_have_own_quota_and_manual_ones_share_one_pool(): void
    {
        $taller = $this->taller(['agenda_capacidad' => 10, 'agenda_cupo_pendientes' => 2]);
        $menor = $this->servicio($taller, ['nombre' => 'Servicio menor', 'confirmacion_automatica' => true, 'cupo_diario' => 1]);
        $aire = $this->servicio($taller, ['nombre' => 'Inspección aire', 'confirmacion_automatica' => false]);
        $frenos = $this->servicio($taller, ['nombre' => 'Inspección frenos', 'confirmacion_automatica' => false]);
        $agenda = new Disponibilidad($taller);
        $lunes = $this->proximoLunes();

        // Automático: se confirma solo y su cupo propio (1) lo saca del día.
        $this->assertSame('Confirmada', app(AgendarCita::class)->crear($taller, $menor, $lunes->setTime(9, 0), $this->datos())->estatus);
        $this->assertSame([], $agenda->horas($lunes, 1, $menor));

        // No automáticos: quedan pendientes y comparten el pool de 2, sin importar de qué inspección sean.
        $this->assertSame('Pendiente', app(AgendarCita::class)->crear($taller, $aire, $lunes->setTime(10, 0), $this->datos())->estatus);
        $this->assertNotEmpty($agenda->horas($lunes, 1, $frenos));
        app(AgendarCita::class)->crear($taller, $aire, $lunes->setTime(11, 0), $this->datos());

        // Pool lleno: ninguna inspección se ofrece ese día (ni siquiera frenos, que nadie había reservado).
        $this->assertSame([], $agenda->horas($lunes, 1, $frenos));
        $this->assertSame([], $agenda->horas($lunes, 1, $aire));
        $this->assertFalse($agenda->diasDelMes($lunes->startOfMonth(), 1, $frenos)[$lunes->toDateString()]);

        $this->expectException(\App\Services\Sitio\HorarioNoDisponible::class);
        app(AgendarCita::class)->crear($taller, $frenos, $lunes->setTime(12, 0), $this->datos());
    }

    public function test_total_daily_limit_counts_automatic_and_pending_together(): void
    {
        $taller = $this->taller(['agenda_capacidad' => 10, 'agenda_cupo_total' => 2]);
        $auto = $this->servicio($taller, ['nombre' => 'Menor', 'confirmacion_automatica' => true]);
        $manual = $this->servicio($taller, ['nombre' => 'Inspección', 'confirmacion_automatica' => false]);
        $agenda = new Disponibilidad($taller);
        $lunes = $this->proximoLunes();

        app(AgendarCita::class)->crear($taller, $auto, $lunes->setTime(9, 0), $this->datos());
        $this->assertNotEmpty($agenda->horas($lunes, 1, $manual));
        app(AgendarCita::class)->crear($taller, $manual, $lunes->setTime(10, 0), $this->datos());

        // 2 de 2 autos: el día se cierra para todos los servicios.
        $this->assertSame([], $agenda->horas($lunes, 1, $auto));
        $this->assertSame([], $agenda->horas($lunes, 1, $manual));
        $this->assertFalse($agenda->diasDelMes($lunes->startOfMonth(), 1, $auto)[$lunes->toDateString()]);
    }

    // --- Confirmación, avisos y cobro ----------------------------------------------------------------------------

    public function test_confirmation_mode_manual_vs_automatic(): void
    {
        $lunes = $this->proximoLunes();
        $taller = $this->taller(['agenda_capacidad' => 5]);
        $manual = $this->servicio($taller, ['confirmacion_automatica' => false]);
        $auto = $this->servicio($taller, ['nombre' => 'Menor', 'confirmacion_automatica' => true]);

        $this->assertSame('Pendiente', app(AgendarCita::class)->crear($taller, $manual, $lunes->setTime(9, 0), $this->datos())->estatus);
        $this->assertSame('Confirmada', app(AgendarCita::class)->crear($taller, $auto, $lunes->setTime(9, 0), $this->datos())->estatus);
    }

    public function test_new_appointment_notifies_authorized_users_and_email_only(): void
    {
        Mail::fake();
        $taller = $this->taller(['agenda_notificar_correo' => 'taller@example.com']);
        Permission::findOrCreate('view_any_cita', 'web');
        $con = User::factory()->create(['taller_id' => $taller->id]);
        $con->givePermissionTo('view_any_cita');
        $sin = User::factory()->create(['taller_id' => $taller->id]);
        $otroTaller = User::factory()->create(['taller_id' => $this->taller(['nombre_comercial' => 'Otro'])->id]);
        $otroTaller->givePermissionTo('view_any_cita');

        app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime(9, 0), $this->datos());

        $this->assertSame(1, $con->notifications()->count());
        $this->assertSame(0, $sin->notifications()->count());
        $this->assertSame(0, $otroTaller->notifications()->count());
        Mail::assertNothingSent(); // sin correo del cliente (service directo) y Mail::raw no es Mailable
    }

    public function test_notification_failure_does_not_break_booking(): void
    {
        $taller = $this->taller(['agenda_notificar_correo' => 'x@example.com']);
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('smtp caído'));

        $cita = app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime(9, 0), $this->datos());

        $this->assertNotNull($cita->id);
    }

    public function test_plus_contract_date_and_price_default(): void
    {
        $taller = $this->taller(['sitio_activo' => false]);
        $this->assertNull($taller->fresh()->sitio_contratado_at);

        $taller->update(['sitio_activo' => true]);

        $this->assertNotNull($taller->fresh()->sitio_contratado_at);
        $this->assertEquals(299, $taller->fresh()->sitio_precio);
    }

    // --- Correo al cliente ---------------------------------------------------------------------------------------

    public function test_customer_gets_email_and_it_is_not_copied_to_the_client_record(): void
    {
        Mail::fake();
        $taller = $this->taller();
        $servicio = $this->servicio($taller, ['confirmacion_automatica' => true]);
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '8112345678']);

        $cita = app(AgendarCita::class)->crear($taller, $servicio, $this->proximoLunes()->setTime(9, 0), $this->datos(['correo' => 'Ana@Example.com']));

        Mail::assertSent(CitaRecibidaMail::class, fn ($m) => $m->hasTo('ana@example.com') && $m->cita->is($cita) && $m->envelope()->subject === 'Tu cita en Taller López fue confirmada');
        $this->assertSame($cliente->id, $cita->cliente_id);
        $this->assertNull($cliente->fresh()->correo); // el correo sin verificar nunca llega solo al cliente
    }

    public function test_email_content_and_pending_subject(): void
    {
        $cita = app(AgendarCita::class)->crear($this->taller(), null, $this->proximoLunes()->setTime(9, 0), $this->datos(['correo' => 'a@example.com']));

        $mail = new CitaRecibidaMail($cita->load('taller'));

        $mail->assertSeeInHtml('pendiente de confirmar por cupo');
        $mail->assertSeeInHtml('Av. Reforma 100');
        $this->assertSame('Tu cita en Taller López fue registrada como pendiente de confirmar por cupo', $mail->envelope()->subject);
    }

    public function test_email_is_limited_per_address_and_failure_keeps_booking(): void
    {
        Mail::fake();
        $taller = $this->taller(['agenda_capacidad' => 10]);

        foreach ([9, 10, 11, 12] as $hora) {
            app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime($hora, 0), $this->datos(['correo' => 'a@example.com']));
        }

        Mail::assertSentCount(3);
        $this->assertSame(4, Cita::count());

        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caído'));
        $cita = app(AgendarCita::class)->crear($this->taller(['nombre_comercial' => 'Otro']), null, $this->proximoLunes()->setTime(9, 0), $this->datos(['correo' => 'b@example.com']));
        $this->assertNotNull($cita->id);
    }

    public function test_signed_link_verifies_email_and_copies_it_only_after_completed_visit(): void
    {
        Mail::fake();
        $taller = $this->taller();
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '8112345678']);
        $cita = app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime(9, 0), $this->datos(['correo' => 'ana@example.com']));

        $url = null;
        Mail::assertSent(CitaRecibidaMail::class, function (CitaRecibidaMail $m) use (&$url): bool {
            $url = $m->content()->with['urlCorreo'];

            return true;
        });

        $this->get($taller->sitioUrl("cita/{$cita->id}/correo"))->assertForbidden(); // sin firma
        $this->get($url)->assertOk()->assertSee('Correo confirmado');

        $this->assertNotNull($cita->fresh()->correo_verificado_at);
        $this->assertSame('ana@example.com', $cliente->fresh()->correo); // verificado: se guarda solo
    }

    public function test_email_is_never_copied_unverified_or_over_an_existing_one(): void
    {
        $taller = $this->taller();
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana', 'telefono' => '8112345678']);
        $cita = app(AgendarCita::class)->crear($taller, null, $this->proximoLunes()->setTime(9, 0), $this->datos(['correo' => 'intruso@example.com']));
        $cita->update(['estatus' => 'Completada']);

        $this->assertFalse($cita->fresh()->aplicarCorreoAlCliente()); // sin verificar

        $cita->update(['correo_verificado_at' => now()]);
        $cliente->update(['correo' => 'real@example.com']);

        $this->assertFalse($cita->fresh()->aplicarCorreoAlCliente()); // no sobrescribe
        $this->assertSame('real@example.com', $cliente->fresh()->correo);
    }

    public function test_component_requires_a_valid_email(): void
    {
        $taller = $this->taller();
        $lunes = $this->proximoLunes();

        $svc = $this->servicio($taller);

        foreach (['', 'no-es-correo'] as $correo) {
            Livewire::test(AgendarCitaComponent::class, ['tallerId' => $taller->id])
                ->set('servicio', (string) $svc->id)->call('elegirFecha', $lunes->toDateString())->call('elegirHora', '10:00')
                ->set('nombre', 'Ana')->set('telefono', '8112345678')->set('correo', $correo)
                ->call('agendar')->assertHasErrors('correo');
        }

        $this->assertSame(0, Cita::count());
    }

    // --- Permisos ------------------------------------------------------------------------------------------------

    public function test_cita_policy_requires_permission(): void
    {
        $taller = $this->taller();
        $sin = User::factory()->create(['taller_id' => $taller->id]);
        $con = User::factory()->create(['taller_id' => $taller->id]);
        Permission::findOrCreate('view_any_cita', 'web');
        $con->givePermissionTo('view_any_cita');

        $this->assertFalse($sin->can('viewAny', Cita::class));
        $this->assertTrue($con->can('viewAny', Cita::class));
    }
}
