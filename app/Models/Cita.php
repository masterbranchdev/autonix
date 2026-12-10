<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cita extends Model
{
    public const ESTATUS = ['Pendiente', 'Confirmada', 'Completada', 'Cancelada', 'No asistió'];

    /** Estatus que ocupan lugar en la agenda. */
    public const ESTATUS_ACTIVOS = ['Pendiente', 'Confirmada'];

    protected $table = 'citas';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'inicia_at' => 'datetime',
            'termina_at' => 'datetime',
            'es_diagnostico' => 'boolean',
            'correo_verificado_at' => 'datetime',
        ];
    }

    /**
     * Guarda el correo de la cita en el cliente registrado, solo si el visitante verificó el correo por enlace Y la cita
     * quedó Completada (el cliente sí fue al taller: ahí se comprueba que es quien dijo ser) Y el cliente no tenía correo.
     * Nunca sobrescribe un correo existente.
     */
    public function aplicarCorreoAlCliente(): bool
    {
        $cliente = $this->cliente;

        if ($this->correo_verificado_at === null || $this->estatus !== 'Completada' || blank($this->correo) || $cliente === null || filled($cliente->correo)) {
            return false;
        }

        return $cliente->update(['correo' => $this->correo]);
    }

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class);
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }
}
