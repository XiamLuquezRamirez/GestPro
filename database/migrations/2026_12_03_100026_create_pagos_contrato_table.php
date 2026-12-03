<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Pagos reales de un contrato (fase 8A): cada pago es de un acta de avance financiero (`acta_id`)
 * o del anticipo (`acta_id` null), con su fecha, su valor, el número de la orden o comprobante de
 * pago, una observación y un archivo opcional en public/pagos_contratos (`ruta_archivo`, relativa a
 * public/; `nombre_archivo`, el original). Cae con el contrato; un acta con pagos no se puede
 * eliminar (restrict); el usuario que lo registró queda en null si se elimina. No toca el avance
 * financiero ni el físico del contrato. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'pagos_contrato';

    /** Nombre => columnas. */
    private const INDICES = [
        'pagos_contrato_contrato_fecha_index' => ['contrato_id', 'fecha_pago'],
        'pagos_contrato_acta_index' => ['acta_id'],
    ];

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'acta_id' => ['avance_financiero', 'restrict'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega los índices y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. Los índices van antes de las claves foráneas: las del contrato y del acta los usan.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->unsignedBigInteger('acta_id')->nullable();
                $table->string('concepto', 20);
                $table->date('fecha_pago');
                $table->decimal('valor', 15, 2);
                $table->string('numero_comprobante', 50)->nullable();
                $table->text('observacion')->nullable();
                $table->string('nombre_archivo')->nullable();
                $table->string('ruta_archivo')->nullable();
                $table->unsignedBigInteger('usuario_creo_id')->nullable();
                $table->timestamps();
            });
        }
        foreach (self::INDICES as $nombre => $columnas) {
            if (! $this->indice($columnas)) {
                Schema::table(self::TABLA, function (Blueprint $table) use ($columnas, $nombre) {
                    $table->index($columnas, $nombre);
                });
            }
        }
        foreach (self::FORANEAS as $columna => [$tabla, $accion]) {
            if (! $this->foranea($columna)) {
                Schema::table(self::TABLA, function (Blueprint $table) use ($columna, $tabla, $accion) {
                    $table->foreign($columna)->references('id')->on($tabla)->onDelete($accion);
                });
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLA)) {
            return;
        }
        if (DB::table(self::TABLA)->exists()) {
            throw new RuntimeException('No se puede revertir: hay pagos de contratos registrados, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con sus índices y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de un pago.
        Schema::drop(self::TABLA);
    }

    private function indice(array $columnas): ?array
    {
        return collect(Schema::getIndexes(self::TABLA))
            ->first(fn ($i) => ! $i['primary'] && $i['columns'] === $columnas);
    }

    private function foranea(string $columna): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLA))->first(fn ($f) => $f['columns'] === [$columna]);
    }
};
