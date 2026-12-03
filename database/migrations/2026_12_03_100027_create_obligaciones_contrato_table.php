<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Obligaciones de un contrato (fase 8B): cada una tiene su tipo (general o específica), la
 * descripción, una fecha límite opcional, el estado (pendiente, cumplida o no aplica), la fecha en
 * que se cumplió (solo con cumplida), una observación (la evidencia en texto o el porqué del "no
 * aplica") y un archivo de evidencia opcional en public/obligaciones_contratos (`ruta_archivo`,
 * relativa a public/; `nombre_archivo`, el original). No tienen peso: no tocan el avance físico ni
 * el financiero del contrato. Caen con el contrato; el usuario que la registró queda en null si se
 * elimina. Nace vacía.
 */
return new class extends Migration
{
    private const TABLA = 'obligaciones_contrato';

    /** Nombre => columnas. */
    private const INDICES = [
        'obligaciones_contrato_contrato_estado_index' => ['contrato_id', 'estado'],
        'obligaciones_contrato_contrato_fecha_index' => ['contrato_id', 'fecha_limite'],
    ];

    /** Columna => [tabla, acción al eliminar]. */
    private const FORANEAS = [
        'contrato_id' => ['contratos', 'cascade'],
        'usuario_creo_id' => ['users', 'set null'],
    ];

    public function up(): void
    {
        // En MariaDB el DDL no es transaccional y Laravel agrega los índices y las claves foráneas
        // con sentencias aparte: cada paso lleva su guarda, para poder reintentar sin dejar nada
        // a medias. Los índices van antes de las claves foráneas: la del contrato los usa.
        if (! Schema::hasTable(self::TABLA)) {
            Schema::create(self::TABLA, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contrato_id');
                $table->string('tipo', 20);
                $table->text('descripcion');
                $table->date('fecha_limite')->nullable();
                $table->string('estado', 20)->default('pendiente');
                $table->date('fecha_cumplimiento')->nullable();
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
            throw new RuntimeException('No se puede revertir: hay obligaciones de contratos registradas, que se perderían. Restaure un respaldo.');
        }

        // La tabla cae con sus índices y sus claves foráneas. Los archivos de la carpeta no: sin
        // filas, no queda ninguno que sea de una obligación.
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
