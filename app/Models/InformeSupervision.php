<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Informe de supervisión de un contrato (fase 7C): lo escribe InformesSupervision. */
class InformeSupervision extends Model
{
    public const SUPERVISOR = 'supervisor';
    public const INTERVENTORIA = 'interventoria';
    public const PRESENTADORES = [self::SUPERVISOR, self::INTERVENTORIA];

    protected $table = 'informes_supervision';

    protected $fillable = [
        'contrato_id', 'numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por',
        'resumen', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'periodo_desde' => 'date',
        'periodo_hasta' => 'date',
        'fecha_presentacion' => 'date',
        'usuario_creo_id' => 'integer',
    ];

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    public function usuarioCreo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_creo_id');
    }
}
