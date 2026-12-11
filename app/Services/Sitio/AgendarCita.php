<?php

declare(strict_types=1);

namespace App\Services\Sitio;

use App\Models\Articulo;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Taller;
use App\Models\Vehiculo;
use App\Services\Messaging\Zernio\ZernioService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Crea la cita que pide un visitante del sitio público. El visitante nunca ve ni elige datos de clientes: el servidor
 * busca, dentro del mismo taller, un cliente con ese teléfono (y, de ese cliente, un vehículo con esas placas) y los vincula
 * en silencio. La cita queda "Pendiente" (o "Confirmada" si el taller eligió confirmación automática); la respuesta al visitante es siempre la misma.
 */
final class AgendarCita
{
    /**
     * @param  array{nombre: string, telefono: string, correo?: ?string, marca?: ?string, modelo?: ?string, anio?: ?int, placas?: ?string, notas?: ?string, vehiculo_id?: ?int}  $datos
     *
     * @throws HorarioNoDisponible
     */
    public function crear(Taller $taller, ?Articulo $articulo, CarbonImmutable $inicio, array $datos): Cita
    {
        $cita = DB::transaction(function () use ($taller, $articulo, $inicio, $datos): Cita {
            // Serializa las reservas del taller para que dos visitantes no tomen el mismo hueco.
            $taller = Taller::query()->whereKey($taller->getKey())->lockForUpdate()->firstOrFail();

            $agenda = new Disponibilidad($taller);
            $bloques = $agenda->bloques($articulo);

            if (! $agenda->habilitada() || ! $agenda->libre($inicio, $bloques, $articulo)) {
                throw new HorarioNoDisponible('Ese horario ya no está disponible.');
            }

            [$cliente, $vehiculo] = $this->identificar($taller, $datos['telefono'], $datos['placas'] ?? null);

            // Vehículo elegido de la lista: solo vale si pertenece al cliente identificado por ese teléfono.
            if ($cliente !== null && filled($datos['vehiculo_id'] ?? null)) {
                $vehiculo = Vehiculo::query()
                    ->where('taller_id', $taller->getKey())
                    ->where('cliente_id', $cliente->getKey())
                    ->find((int) $datos['vehiculo_id']);

                if ($vehiculo !== null) {
                    $datos['marca'] = $vehiculo->marca;
                    $datos['modelo'] = $vehiculo->modelo;
                    $datos['anio'] = $vehiculo->anio;
                    $datos['placas'] = $vehiculo->placas;
                }
            }

            return Cita::create([
                'taller_id' => $taller->getKey(),
                'articulo_id' => $articulo?->getKey(),
                'cliente_id' => $cliente?->getKey(),
                'vehiculo_id' => $vehiculo?->getKey(),
                'nombre' => $datos['nombre'],
                'telefono' => $datos['telefono'],
                'correo' => isset($datos['correo']) ? strtolower($datos['correo']) : null,
                'vehiculo_marca' => $datos['marca'] ?? null,
                'vehiculo_modelo' => $datos['modelo'] ?? null,
                'vehiculo_anio' => $datos['anio'] ?? null,
                'vehiculo_placas' => isset($datos['placas']) ? self::placas($datos['placas']) : null,
                'notas' => $datos['notas'] ?? null,
                'es_diagnostico' => $articulo === null,
                'inicia_at' => $inicio,
                'termina_at' => $inicio->addMinutes($agenda->intervalo() * $bloques),
                // Cada servicio define si se confirma solo; el diagnóstico (sin servicio) sigue la preferencia general del taller.
                'estatus' => ($articulo !== null ? $articulo->confirmacion_automatica : $taller->agenda_confirmacion === 'automatica') ? 'Confirmada' : 'Pendiente',
                'origen' => 'sitio',
            ]);
        });

        // Avisar nunca debe tumbar la reserva ya guardada.
        try {
            NotificarCita::enviar($cita->load('taller', 'articulo'));
            app(NotificarClienteCita::class)->enviar($cita);
        } catch (\Throwable $e) {
            report($e);
        }

        return $cita;
    }

    /** @return array{0: ?Cliente, 1: ?Vehiculo} solo si hay UN cliente inequívoco con ese teléfono en este taller */
    private function identificar(Taller $taller, string $telefono, ?string $placas): array
    {
        $cliente = $this->clienteDe($taller, $telefono);

        if ($cliente === null) {
            return [null, null];
        }

        $vehiculo = null;

        if (filled($placas)) {
            $buscada = self::placas($placas);
            $vehiculo = Vehiculo::query()
                ->where('taller_id', $taller->getKey())
                ->where('cliente_id', $cliente->getKey())
                ->get()
                ->first(fn (Vehiculo $v): bool => self::placas((string) $v->placas) === $buscada);
        }

        return [$cliente, $vehiculo];
    }

    /**
     * Vehículos del cliente con ese teléfono, para que elija uno al reservar. Solo datos parciales
     * (placas enmascaradas); nunca nombre del cliente.
     *
     * @return list<array{id: int, etiqueta: string}>
     */
    public function vehiculosPorTelefono(Taller $taller, string $telefono): array
    {
        $cliente = $this->clienteDe($taller, $telefono);

        if ($cliente === null) {
            return [];
        }

        return Vehiculo::query()
            ->where('taller_id', $taller->getKey())
            ->where('cliente_id', $cliente->getKey())
            ->orderBy('marca')
            ->limit(20)
            ->get()
            ->map(function (Vehiculo $v): array {
                $placas = self::placas((string) $v->placas);
                $mask = $placas !== '' ? ' · ···'.substr($placas, -3) : '';

                return ['id' => $v->getKey(), 'etiqueta' => trim("{$v->marca} {$v->modelo} {$v->anio}").$mask];
            })
            ->all();
    }

    /** Correo válido guardado en el CRM para el cliente con ese teléfono; nunca sale del servidor. */
    public function correoRegistrado(Taller $taller, string $telefono): ?string
    {
        $correo = trim((string) $this->clienteDe($taller, $telefono)?->correo);

        return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false ? strtolower($correo) : null;
    }

    /**
     * Datos parciales del cliente para mostrarle al visitante que lo reconocimos (iniciales y correo enmascarado).
     *
     * @return array{nombre: string, correo: string}|null null si no hay cliente inequívoco con correo guardado
     */
    public function perfilParcial(Taller $taller, string $telefono): ?array
    {
        $cliente = $this->clienteDe($taller, $telefono);
        $correo = $this->correoRegistrado($taller, $telefono);

        if ($cliente === null || $correo === null) {
            return null;
        }

        $nombre = collect(preg_split('/\s+/u', trim((string) $cliente->nombre), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $p): string => mb_substr($p, 0, 1).'···')
            ->implode(' ');

        [$local, $dominio] = explode('@', $correo, 2);
        $punto = strrpos($dominio, '.');
        $tld = $punto !== false ? substr($dominio, $punto) : '';

        return [
            'nombre' => $nombre,
            'correo' => mb_substr($local, 0, 2).'···@'.mb_substr($dominio, 0, 1).'···'.$tld,
        ];
    }

    /** Cliente inequívoco con ese teléfono en este taller. */
    private function clienteDe(Taller $taller, string $telefono): ?Cliente
    {
        $normal = ZernioService::normalizePhone($telefono);

        if ($normal === null) {
            return null;
        }

        $ultimos = substr($normal, -10);

        $coincidencias = Cliente::query()
            ->where('taller_id', $taller->getKey())
            ->where('telefono', 'like', '%'.substr($ultimos, -4).'%')
            ->limit(50)
            ->get()
            ->filter(fn (Cliente $c): bool => substr((string) preg_replace('/\D+/', '', (string) $c->telefono), -10) === $ultimos);

        return $coincidencias->count() === 1 ? $coincidencias->first() : null;
    }

    public static function placas(string $placas): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $placas));
    }
}
