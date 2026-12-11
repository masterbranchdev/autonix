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
        'sitio_activo' => 'boolean',
        'sitio_contratado_at' => 'datetime',
        'sitio_publicado' => 'boolean',
        'sitio_galeria' => 'array',
        'agenda_horario' => 'array',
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
        'slug',
        'sitio_activo',
        'sitio_publicado',
        'sitio_descripcion',
        'sitio_color',
        'sitio_portada',
        'sitio_galeria',
        'sitio_instagram',
        'sitio_tiktok',
        'sitio_facebook',
        'sitio_maps_url',
        'agenda_modo',
        'agenda_horario',
        'agenda_intervalo_min',
        'agenda_capacidad',
        'agenda_cupo_pendientes',
        'agenda_cupo_total',
        'agenda_dias_max',
        'agenda_anticipacion_horas',
        'agenda_confirmacion',
        'agenda_notificar_correo',
        'sitio_precio',
        'sitio_contratado_at',
    ];



    protected static function booted(): void
    {
        // Dirección pública única, a partir del nombre
        static::creating(function (Taller $taller) {
            if (blank($taller->slug)) {
                $base = \Illuminate\Support\Str::slug((string) $taller->nombre_comercial) ?: 'taller';
                $slug = $base;

                for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
                    $slug = "{$base}-{$i}";
                }

                $taller->slug = $slug;
            }
        });

        // Fecha en que se contrató el Plus del sitio web
        static::saving(function (Taller $taller) {
            if ($taller->sitio_activo && ! $taller->sitio_contratado_at) {
                $taller->sitio_contratado_at = now();
            }
        });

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

    /** El sitio público solo se sirve si Autonix lo habilitó, el taller lo publicó y la suscripción está al corriente. */
    public function sitioVisible(): bool
    {
        return (bool) $this->sitio_activo
            && (bool) $this->sitio_publicado
            && (bool) $this->activo
            && (! $this->vencimiento_suscripcion || \Illuminate\Support\Carbon::parse($this->vencimiento_suscripcion)->endOfDay()->isFuture());
    }

    /** URL pública del sitio: https://{slug}.{dominio}. */
    public function sitioUrl(string $path = ''): string
    {
        return config('sitio.esquema').'://'.$this->slug.'.'.config('sitio.dominio').($path !== '' ? '/'.ltrim($path, '/') : '');
    }

    public function citas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Cita::class);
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
