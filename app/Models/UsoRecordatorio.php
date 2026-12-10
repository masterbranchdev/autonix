<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsoRecordatorio extends Model
{
    protected $table = 'uso_recordatorios';
    protected $guarded = [];

    public function taller()
    {
        return $this->belongsTo(Taller::class);
    }

    /** Costo estimado de los mensajes del mes (tarifa configurable en config/recordatorios.php). */
    public function costoEstimado(): float
    {
        return round($this->mensajes * (float) config('recordatorios.costo_por_mensaje'), 2);
    }
}
