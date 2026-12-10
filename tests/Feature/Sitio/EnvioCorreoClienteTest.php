<?php

declare(strict_types=1);

namespace Tests\Feature\Sitio;

use App\Mail\ServicioClienteMail;
use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\Taller;
use App\Models\Vehiculo;
use App\Services\Correo\EnvioAlCliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnvioCorreoClienteTest extends TestCase
{
    use RefreshDatabase;

    private function orden(?string $correo): OrdenServicio
    {
        $taller = Taller::create(['nombre_comercial' => 'Taller López', 'horario_atencion' => 'Lun-Vie 9-6', 'domicilio' => 'Av. Reforma 100']);
        $cliente = Cliente::create(['taller_id' => $taller->id, 'nombre' => 'Ana Pérez', 'telefono' => '8112345678', 'correo' => $correo]);
        $vehiculo = Vehiculo::create(['taller_id' => $taller->id, 'cliente_id' => $cliente->id, 'marca' => 'VW', 'modelo' => 'Jetta', 'anio' => 2020]);

        return OrdenServicio::create(['taller_id' => $taller->id, 'vehiculo_id' => $vehiculo->id, 'estatus' => 'Listo']);
    }

    public function test_email_option_exists_only_when_client_has_a_valid_email(): void
    {
        $this->assertSame('ana@example.com', EnvioAlCliente::correoDe($this->orden('ana@example.com')));
        $this->assertNull(EnvioAlCliente::correoDe($this->orden(null)));
        $this->assertNull(EnvioAlCliente::correoDe($this->orden('no-es-correo')));
        $this->assertNull(EnvioAlCliente::correoDe(null));
    }

    #[DataProvider('tipos')]
    public function test_each_mail_type_renders_with_the_portal_link(string $tipo, string $asunto, string $texto): void
    {
        $orden = $this->orden('ana@example.com');
        $mail = new ServicioClienteMail($orden, $tipo);

        $this->assertStringContainsString($asunto, $mail->envelope()->subject);
        $mail->assertSeeInHtml($texto);
        $mail->assertSeeInHtml(route('portal.status', $orden->token_url), false);
        $mail->assertSeeInHtml('Ana Pérez');
    }

    /** @return array<string, array{string, string, string}> */
    public static function tipos(): array
    {
        return [
            'orden' => ['orden', 'Seguimiento de tu servicio', 'Hemos recibido tu'],
            'listo' => ['listo', 'listo', 'listo para recogerse'],
            'inspeccion' => ['inspeccion', 'inspección', 'inspección técnica'],
            'cotizacion' => ['cotizacion', 'Presupuesto', 'presupuesto'],
        ];
    }
}
