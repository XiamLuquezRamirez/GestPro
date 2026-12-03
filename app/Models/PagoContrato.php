<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago real de un contrato (fase 8A): de un acta o del anticipo. Lo escribe PagosContrato. */
class PagoContrato extends Model
{
    public const ACTA = 'acta';
    public const ANTICIPO = 'anticipo';
    public const CONCEPTOS = [self::ACTA, self::ANTICIPO];

    protected $table = 'pagos_contrato';

    protected $fillable = [
        'contrato_id', 'acta_id', 'concepto', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion',
        'nombre_archivo', 'ruta_archivo', 'usuario_creo_id',
    ];

    protected $casts = [
        'contrato_id' => 'integer',
        'acta_id' => 'integer',
        'fecha_pago' => 'date',
        'valor' => 'decimal:2',
        'usuario_creo_id' => 'integer',
    ];

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(Contrato::class, 'contrato_id');
    }

    /** El acta de avance financiero que se paga; null en el pago del anticipo. */
    public function acta(): BelongsTo
    {
        return $this->belongsTo(AvanceFinanciero::class, 'acta_id');
    }

    public function usuarioCreo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_creo_id');
    }
}
