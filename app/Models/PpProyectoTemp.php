<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PpProyectoTemp extends Model
{
    use HasFactory;

    protected $table = 'pp_proyectos_temp';

    protected $fillable = [
        'id_postulacion_green',
        'id_convocatoria_green',
        'convocatoria_nombre',
        'convocatoria_estado',
        'convocatoria_fecha_publicacion',
        'convocatoria_fecha_apertura',
        'convocatoria_fecha_cierre',
        'vigencia_detectada',
        'green_comuna_id',
        'green_comuna_nombre',
        'vota_comuna_id',
        'nombre_proyecto',
        'descripcion_proyecto',
        'numero_tarjeton',
        'viabilidad_ronda',
        'viabilidad_fecha',
        'viabilidad_documento_generado',
        'es_ganadora_green',
        'ganador_registrado_en',
        'request_id_envio',
        'estado_sync',
        'id_proyecto_local',
        'id_evento_vigencia',
        'sincronizado_at',
        'payload_raw',
    ];

    protected $casts = [
        'viabilidad_fecha' => 'datetime',
        'viabilidad_documento_generado' => 'boolean',
        'es_ganadora_green' => 'boolean',
        'ganador_registrado_en' => 'datetime',
        'sincronizado_at' => 'datetime',
        'payload_raw' => 'array',
    ];

    public function comunaVota()
    {
        return $this->belongsTo(ParametrosDetalle::class, 'vota_comuna_id', 'id');
    }

    public function proyectoLocal()
    {
        return $this->belongsTo(Proyectos::class, 'id_proyecto_local', 'id');
    }

    public function eventoVigencia()
    {
        return $this->belongsTo(Eventos::class, 'id_evento_vigencia', 'id');
    }
}
