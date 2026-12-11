<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Articulo extends Model {
    protected $guarded = [];


    protected $fillable = [
        'taller_id',
        'tipo',
        'nombre',
        'clave_sat',
        'unidad_sat',
        'precio',
        'maneja_stock',
        'stock',
        'imagen',
        'descripcion',
        'duracion_minutos',
        'cupo_diario',
        'orden_sitio',
        'confirmacion_automatica',
        'visible_en_sitio',
        'agendable',
        'precio_desde',
    ];

    protected $casts = [
        'visible_en_sitio' => 'boolean',
        'agendable' => 'boolean',
        'precio_desde' => 'boolean',
        'confirmacion_automatica' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Al cambiar o quitar la imagen, o borrar el artículo, se elimina el archivo anterior del bucket.
        static::updated(function (Articulo $articulo): void {
            $anterior = $articulo->getOriginal('imagen');

            if ($articulo->wasChanged('imagen') && filled($anterior)) {
                \Illuminate\Support\Facades\Storage::disk('s3')->delete($anterior);
            }
        });

        static::deleted(function (Articulo $articulo): void {
            if (filled($articulo->imagen)) {
                \Illuminate\Support\Facades\Storage::disk('s3')->delete($articulo->imagen);
            }
        });
    }

    public function taller() { return $this->belongsTo(Taller::class); }
}
