<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Vista de solo lectura que une las citas agendadas desde recordatorios ("Cita Agendada") con las que llegan del sitio
 * web público (tabla `citas`, Pendiente/Confirmada), para mostrarlas juntas en el itinerario del taller.
 */
class ItinerarioCita extends Model
{
    public const ORIGEN_RECORDATORIO = 'recordatorio';

    public const ORIGEN_SITIO = 'sitio';

    protected $table = 'itinerario';

    protected $primaryKey = 'uid';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['inicia_at' => 'datetime'];
    }

    /** @return Builder<self> citas de hoy en adelante del taller */
    public static function proximas(int $tallerId): Builder
    {
        $hoy = now()->startOfDay();

        $recordatorios = DB::table('recordatorios as r')
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id')
            ->leftJoin('vehiculos as v', 'v.id', '=', 'r.vehiculo_id')
            ->where('r.taller_id', $tallerId)
            ->where('r.estatus', 'Cita Agendada')
            ->whereNotNull('r.fecha_hora_cita')
            ->where('r.fecha_hora_cita', '>=', $hoy)
            ->selectRaw("CAST('r-' || r.id AS VARCHAR(30)) as uid")
            ->selectRaw("'".self::ORIGEN_RECORDATORIO."' as origen")
            ->selectRaw('r.id as origen_id')
            ->selectRaw('r.fecha_hora_cita as inicia_at')
            ->selectRaw('c.nombre as cliente')
            ->selectRaw('c.telefono as telefono')
            ->selectRaw('v.placas as placas')
            ->selectRaw("TRIM(COALESCE(v.marca, '') || ' ' || COALESCE(v.modelo, '')) as vehiculo")
            ->selectRaw('r.motivo as servicio')
            ->selectRaw('r.observaciones_seguimiento as nota')
            ->selectRaw('r.notas_internas as nota_interna')
            ->selectRaw("'Confirmada' as estatus");

        $citas = DB::table('citas as ci')
            ->leftJoin('articulos as a', 'a.id', '=', 'ci.articulo_id')
            ->where('ci.taller_id', $tallerId)
            ->whereIn('ci.estatus', Cita::ESTATUS_ACTIVOS)
            ->where('ci.inicia_at', '>=', $hoy)
            ->selectRaw("CAST('c-' || ci.id AS VARCHAR(30)) as uid")
            ->selectRaw("'".self::ORIGEN_SITIO."' as origen")
            ->selectRaw('ci.id as origen_id')
            ->selectRaw('ci.inicia_at as inicia_at')
            ->selectRaw('ci.nombre as cliente')
            ->selectRaw('ci.telefono as telefono')
            ->selectRaw('ci.vehiculo_placas as placas')
            ->selectRaw("TRIM(COALESCE(ci.vehiculo_marca, '') || ' ' || COALESCE(ci.vehiculo_modelo, '')) as vehiculo")
            ->selectRaw("COALESCE(a.nombre, 'Diagnóstico') as servicio")
            ->selectRaw('ci.notas as nota')
            ->selectRaw('CAST(NULL AS TEXT) as nota_interna')
            ->selectRaw('ci.estatus as estatus');

        return static::query()
            ->fromSub($recordatorios->unionAll($citas), 'itinerario')
            ->select('itinerario.*');
    }
}
