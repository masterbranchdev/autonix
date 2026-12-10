<?php

namespace Tests\Feature\Recordatorios;

use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\Recordatorio;
use App\Models\Taller;
use App\Models\Vehiculo;
use App\Services\Recordatorios\RecordatorioMensaje;
use Tests\TestCase;

class RecordatorioMensajeTest extends TestCase
{
    public function test_params_are_ordered_and_single_line(): void
    {
        $r = new Recordatorio(['motivo' => "Cambio de\nBalatas", 'km_proximo' => 132000]);
        $r->created_at = now();
        $r->setRelation('cliente', new Cliente(['nombre' => 'Ana María López']));
        $r->setRelation('vehiculo', new Vehiculo(['marca' => 'VW', 'modelo' => 'Jetta', 'anio' => 2020]));
        $r->setRelation('taller', new Taller(['nombre_comercial' => 'O\'RM', 'whatsapp_publico' => '993 101 71 78']));
        $r->setRelation('ordenServicio', new OrdenServicio(['fecha_ingreso' => '2026-08-12 10:00:00']));

        $p = RecordatorioMensaje::params($r);

        $this->assertCount(6, $p);
        $this->assertSame('Ana', $p[0]);
        $this->assertSame('VW Jetta 2020', $p[1]);
        $this->assertSame('cambio de balatas', $p[2]);
        $this->assertStringContainsString('12 de agosto de 2026', $p[3]);
        $this->assertStringContainsString('132,000 km', $p[3]);
        $this->assertSame("O'RM", $p[4]);
        $this->assertSame('https://wa.me/529931017178', $p[5]);
        $this->assertSame('https://agenda.test/x', RecordatorioMensaje::contacto(' https://agenda.test/x '));
        $this->assertSame('nuestro taller', RecordatorioMensaje::contacto(null));
        foreach ($p as $v) {
            $this->assertStringNotContainsString("\n", $v);
        }
    }
}
