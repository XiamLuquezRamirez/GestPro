<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Informes de supervisión de un contrato (fase 7C): un registro liviano con el número, el periodo,
 * la fecha de presentación, quién lo presenta (supervisor o interventoría), el resumen y un archivo
 * opcional en public/informes_supervision (`ruta_archivo`, relativa a public/; `nombre_archivo`, el
 * original). Cae con el contrato; el usuario que lo registró queda en null si se elimina. No toca
 * el avance físico ni el financiero. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'informes_supervision';
    private const INDICE = 'informes_supervision_contrato_fecha_index';

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega el índice y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. El índice va antes de las claves foráneas: la del contrato lo usa.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->string('numero', 50)->nullable();
                $table->date('periodo_desde');
                $table->date('periodo_hasta');
                $table->date('fecha_presentacion');
                $table->string('presentado_por', 20);
                $table->text('resumen');
                $table->string('nombre_archivo')->nullable();
                $table->string('ruta_archivo')->nullable();
                $table->unsignedBigInteger('usuario_creo_id')->nullable();
                $table->timestamps();
            });
        }
        if (! $this->indice()) {
            Schema::table(self::TABLA, function (Blueprint $table) {
                $table->index(['contrato_id', 'fecha_presentacion'], self::INDICE);
            });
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
            throw new RuntimeException('No se puede revertir: hay informes de supervisión registrados, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con su índice y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de un informe.
        Schema::drop(self::TABLA);
    }

    private function indice(): ?array
    {
        return collect(Schema::getIndexes(self::TABLA))
            ->first(fn ($i) => ! $i['primary'] && $i['columns'] === ['contrato_id', 'fecha_presentacion']);
    }

    private function foranea(string $columna): ?array
    {
        return collect(Schema::getForeignKeys(self::TABLA))->first(fn ($f) => $f['columns'] === [$columna]);
    }
};
