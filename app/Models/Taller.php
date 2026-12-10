<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Taller extends Model
{
    use HasFactory;

    protected $casts = [
        'fecha_vencimiento' => 'datetime',
        'recordatorios_activo' => 'boolean',
        'zernio_necesita_reconexion' => 'boolean',
    ];

    protected $fillable = [
        'nombre_comercial',
        'plan',
        'activo',
        'fecha_suscripcion',
        'vencimiento_suscripcion',
        'twilio_sid',
        'twilio_token',
        'twilio_whatsapp',
        'twilio_tpl_estatus',
        'twilio_tpl_cotizacion',
        'twilio_tpl_recordatorio',
        'logo_path',
        'telefono',
        'whatsapp_publico',
        'domicilio',
        'horario_atencion',
        'openai_api_key',
        'limite_ia_mensual',
        'consumo_ia_mes',
        'facturapi_key_test',
        'facturapi_key_live',
        'facturacion_produccion',
        'rfc',
        'razon_social',
        'codigo_postal',
        'regimen_fiscal',
        'fiscalapi_tenant_test',
        'fiscalapi_tenant_live',
        'recordatorios_activo',
        'zernio_profile_id',
        'zernio_account_id',
        'zernio_necesita_reconexion',
        'tope_mensajes_mensual',
        'mensajes_wa_mes',
        'mensajes_wa_periodo',
        'intervalo_km_menor',
        'intervalo_km_mayor',
        'intervalo_meses_menor',
        'intervalo_meses_mayor',
        'recordatorios_precio',
        'recordatorios_contratado_at',
    ];



    protected static function booted(): void
    {
        // Fecha en que se contrató el Plus de recordatorios
        static::saving(function (Taller $taller) {
            if ($taller->recordatorios_activo && ! $taller->recordatorios_contratado_at) {
                $taller->recordatorios_contratado_at = now();
            }
        });
    }

    /** El Plus de recordatorios solo se puede usar si está contratado y la suscripción del taller está al corriente. */
    public function plusRecordatoriosVigente(): bool
    {
        return (bool) $this->recordatorios_activo
            && (bool) $this->activo
            && (! $this->vencimiento_suscripcion || \Illuminate\Support\Carbon::parse($this->vencimiento_suscripcion)->endOfDay()->isFuture());
    }

    /** Mensajes de WhatsApp enviados en el mes en curso (el contador se reinicia al cambiar de mes). */
    public function mensajesDelMes(): int
    {
        return $this->mensajes_wa_periodo === now()->format('Y-m') ? (int) $this->mensajes_wa_mes : 0;
    }

    public function usoRecordatorios()
    {
        return $this->hasMany(UsoRecordatorio::class);
    }

    // 1. Le decimos el nombre exacto de la tabla en español
    protected $table = 'talleres';

    // 2. Permitimos insertar datos masivamente (como lo hace el Seeder)
    protected $guarded = [];

    // 3. Dejamos lista la relación: Un taller tiene muchos usuarios
    public function usuarios()
    {
        return $this->hasMany(User::class);
    }
}
