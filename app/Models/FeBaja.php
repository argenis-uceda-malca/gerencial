<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Baja (anulación ante SUNAT) de un documento ya aceptado que se anuló en Soluflex.
 */
class FeBaja extends Model
{
    protected $connection = 'central';
    protected $table = 'fe_bajas';

    protected $fillable = [
        'control_registro_id', 'codigo_tienda', 'tipo_documento', 'serie_numero',
        'fecha_emision', 'via', 'motivo', 'resumen_id', 'estado', 'mensaje',
        'fecha_envio', 'fecha_respuesta',
    ];

    public function registro()
    {
        return $this->belongsTo(FeControlRegistro::class, 'control_registro_id');
    }
}
