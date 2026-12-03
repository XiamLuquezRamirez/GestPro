<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Obligación de un contrato (fase 8B): sin peso, no toca el avance. La escribe ObligacionesContrato. */
class ObligacionContrato extends Model
{
    public const GENERAL = 'general';
    public const ESPECIFICA = 'especifica';
    public const TIPOS = [self::GENERAL, self::ESPECIFICA];

    public const PENDIENTE = 'pendiente';
    public const CUMPLIDA = 'cumplida';
    public const NO_APLICA = 'no_aplica';
    public const ESTADOS = [self::PENDIENTE, self::CUMPLIDA, self::NO_APLICA];

    protected $table = 'obligaciones_contrato';

    protected $fillable = [
        'contrato_id', 'tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion',
        'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $attributes = [
        'estado' => self::PENDIENTE,
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'fecha_limite' => 'date',
        'fecha_cumplimiento' => 'date',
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
