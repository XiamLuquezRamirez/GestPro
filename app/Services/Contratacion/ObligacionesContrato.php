<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\ObligacionContrato;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Obligaciones de un contrato (fase 8B): registrar, editar, eliminar, listar con su resumen, y el
 * aviso de obligaciones vencidas en el contrato y en los listados.
 *
 * Reglas:
 * - Una obligación tiene tipo (ObligacionContrato::TIPOS), descripción, fecha límite opcional
 *   (pasada o futura), estado (ObligacionContrato::ESTADOS, pendiente si no viene), fecha de
 *   cumplimiento, observación y un archivo de evidencia opcional.
 * - Con estado cumplida, la fecha de cumplimiento es obligatoria y no posterior a hoy (en
 *   config('contratacion.zona')); con otro estado se guarda null (la que venga se descarta). Con
 *   no aplica, la observación es obligatoria. Al editar se valida con lo que quedaría guardado: los
 *   campos que no vienen no cambian.
 * - No tienen peso (R13): no tocan el contrato, ni su avance físico ni el financiero, ni las
 *   actividades, el valor, la fecha fin, el estado o su updated_at.
 * - Un contrato anulado no recibe obligaciones nuevas; las que tiene se editan y eliminan en
 *   cualquier estado.
 * - Editar trae `actualizado`, el updated_at de la obligación que tenía el formulario: si ya no es
 *   el de la fila, 409. Sin cambios no cambia la versión ni deja historial. Si otra persona la
 *   eliminó entretanto, editar y eliminar responden 404 (NO_EXISTE).
 * - El archivo va a public/obligaciones_contratos con las reglas de ArchivosEnCarpeta (las de la 7C
 *   y la 8A). Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior; eliminar la obligación
 *   borra el suyo; si la transacción falla, el nuevo se borra y el anterior se conserva.
 * - Historial (entidad contrato, registrarContrato): `obligacion_registrada` con sus datos,
 *   `obligacion_editada` con solo lo que cambió (el archivo como su nombre; el estado antes y
 *   después cuando cambia) y `obligacion_eliminada` con los datos que tenía. Cada uno lleva
 *   `obligacion_id`.
 * - Una obligación está vencida si está pendiente, su fecha límite es anterior a hoy (la de hoy
 *   todavía no vence) y su contrato no está anulado ni liquidado (SIN_AVISO): en esos contratos
 *   ninguna está vencida, ni en `vencida` de cada una, ni en `resumen.vencidas`, ni en el aviso;
 *   así la pestaña, las filas, la franja y los chips cuentan lo mismo. Las pendientes sí se cuentan.
 *   La lista va primero con las pendientes (por fecha límite, las que no tienen al final), luego
 *   las cumplidas y las que no aplican (de la última actualizada a la primera).
 * - aviso(): un contrato que no está anulado ni liquidado avisa cuando tiene obligaciones vencidas:
 *   cuántas y la fecha límite más antigua. Los listados traen `aviso_obligaciones` y
 *   `obligaciones_pendientes` con una sola consulta agrupada para todas las filas, ninguna sin filas.
 *   La lista de obligaciones (listar()) y las respuestas de crear, editar y eliminar también los
 *   traen, para que la pantalla los aplique al contrato abierto.
 * - Las obligaciones impiden eliminar el contrato (ContratosService::CON_REGISTROS).
 */
final class ObligacionesContrato
{
    use ControlDeVersion;

    public const CARPETA = 'obligaciones_contratos';

    public const NO_EXISTE = 'La obligación no existe.';

    public const CONTRATO_NO_EXISTE = 'El contrato no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió esta obligación mientras la editabas. Ciérrala y vuelve a abrirla para ver lo último.';

    public const SIN_CUMPLIMIENTO = 'Escribe cuándo se cumplió.';

    public const CUMPLIMIENTO_FUTURO = 'La fecha de cumplimiento no puede ser posterior a hoy.';

    public const SIN_OBSERVACION = 'Explica por qué no aplica.';

    /** Campos de la obligación, en el orden del historial. */
    private const CAMPOS = ['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion'];

    private const FECHAS = ['fecha_limite', 'fecha_cumplimiento'];

    /** Estados en los que el contrato no avisa obligaciones vencidas. */
    private const SIN_AVISO = [Contrato::ANULADO, Contrato::LIQUIDADO];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Las obligaciones del contrato en el orden de la lista, el resumen, y el aviso y las pendientes
     * del contrato (los de datosDeContrato(), calculados con las mismas filas).
     *
     * @return array{obligaciones: list<array<string, mixed>>, resumen: array<string, int>, aviso_obligaciones: ?array, obligaciones_pendientes: int}
     */
    public function listar(Contrato $contrato): array
    {
        $hoy = $this->hoy();
        $estado = $contrato->estado;
        $obligaciones = $contrato->obligaciones()->with('usuarioCreo:id,name')->get();
        $pendientes = $obligaciones
            ->filter(fn (ObligacionContrato $o) => $o->estado === ObligacionContrato::PENDIENTE)
            ->sortBy([
                fn ($a, $b) => ($a->fecha_limite === null) <=> ($b->fecha_limite === null),
                fn ($a, $b) => $a->fecha_limite?->format('Y-m-d') <=> $b->fecha_limite?->format('Y-m-d'),
                fn ($a, $b) => $a->id <=> $b->id,
            ]);
        $cerradas = $obligaciones
            ->reject(fn (ObligacionContrato $o) => $o->estado === ObligacionContrato::PENDIENTE)
            ->sortBy([
                fn ($a, $b) => $b->updated_at?->getTimestamp() <=> $a->updated_at?->getTimestamp(),
                fn ($a, $b) => $b->id <=> $a->id,
            ]);

        $resumen = self::resumenDe($obligaciones->map(fn (ObligacionContrato $o) => [$o->estado, $o->fecha_limite?->format('Y-m-d')]), $hoy, $estado);
        $proxima = $pendientes
            ->map(fn (ObligacionContrato $o) => $o->fecha_limite?->format('Y-m-d'))
            ->filter(fn (?string $limite) => $limite !== null && $limite < $hoy)
            ->min();

        return [
            'obligaciones' => $pendientes->concat($cerradas)->map(fn (ObligacionContrato $o) => $this->presentar($o, $hoy, $estado))->values()->all(),
            'resumen' => $resumen,
            'aviso_obligaciones' => self::aviso($estado, ['vencidas' => $resumen['vencidas'], 'proxima_vencida' => $proxima]),
            'obligaciones_pendientes' => $resumen['pendientes'],
        ];
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): ObligacionContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: así no se elimina ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->first();
                if ($actual === null) {
                    // Otra persona lo eliminó entre la lectura del controlador y el bloqueo.
                    throw new HttpResponseException(response()->json(['mensaje' => self::CONTRATO_NO_EXISTE], 404));
                }
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $guardados = $this->exigirReglas([
                    ...array_fill_keys(self::CAMPOS, null),
                    'estado' => ObligacionContrato::PENDIENTE,
                    ...$valores,
                ]);

                $nueva = $archivo !== null ? $this->archivos()->guardar($archivo) : null;
                $obligacion = ObligacionContrato::create([
                    ...$guardados,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? ArchivosEnCarpeta::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'obligacion_registrada', [], $this->datosDe($obligacion), $usuario);

                return $obligacion;
            });
        } catch (Throwable $e) {
            $this->archivos()->borrar($nueva);
            throw $e;
        }
    }

    /**
     * Cambia los campos que trae el pedido; los demás no cambian. Con `$archivo` lo reemplaza; con
     * `$quitarArchivo` (y sin archivo) lo quita. `$actualizado` es el updated_at que tenía el
     * formulario.
     *
     * @param array<string, mixed> $datos campos de CAMPOS
     */
    public function editar(ObligacionContrato $obligacion, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): ObligacionContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($obligacion, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                $actual = $this->bloquear($obligacion);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $guardados = $this->exigirReglas([...array_intersect_key($antes, array_flip(self::CAMPOS)), ...$valores]);

                $cambios = array_filter($guardados, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
                $anterior = $actual->ruta_archivo;
                $columnas = $cambios;
                if ($archivo !== null) {
                    $nueva = $this->archivos()->guardar($archivo);
                    $columnas += ['nombre_archivo' => ArchivosEnCarpeta::nombreOriginal($archivo), 'ruta_archivo' => $nueva];
                } elseif ($quitarArchivo && ($actual->ruta_archivo !== null || $actual->nombre_archivo !== null)) {
                    $columnas += ['nombre_archivo' => null, 'ruta_archivo' => null];
                }
                $cambiaArchivo = array_key_exists('ruta_archivo', $columnas);
                if ($columnas === []) {
                    return [$actual, null];
                }

                $this->adelantarActualizado($actual);
                $actual->fill($columnas)->save();
                $contrato = Contrato::query()->findOrFail($actual->contrato_id);
                $id = ['obligacion_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'obligacion_editada',
                    [...$id, ...array_intersect_key($antes, $cambios), ...($cambiaArchivo ? ['archivo' => $antes['archivo']] : [])],
                    [...$id, ...$cambios, ...($cambiaArchivo ? ['archivo' => $actual->nombre_archivo] : [])],
                    $usuario
                );

                return [$actual, $cambiaArchivo ? $anterior : null];
            });
        } catch (Throwable $e) {
            $this->archivos()->borrar($nueva);
            throw $e;
        }

        // El anterior, solo cuando la fila ya no lo nombra.
        $this->archivos()->borrar($anterior);

        return $actual;
    }

    public function eliminar(ObligacionContrato $obligacion, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($obligacion, $usuario) {
            $actual = $this->bloquear($obligacion);
            $contrato = Contrato::query()->findOrFail($actual->contrato_id);
            $this->historial->registrarContrato($contrato, 'obligacion_eliminada', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->archivos()->borrar($ruta);

        return $contrato;
    }

    /**
     * La obligación como la devuelve la API. `$estadoContrato` es el estado de su contrato (si no
     * viene, se lee): en uno anulado o liquidado no está vencida.
     *
     * @return array<string, mixed>
     */
    public function presentar(ObligacionContrato $obligacion, ?string $hoy = null, ?string $estadoContrato = null): array
    {
        $obligacion->loadMissing('usuarioCreo:id,name');
        $estadoContrato ??= Contrato::query()->whereKey($obligacion->contrato_id)->value('estado');
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');
        $limite = $obligacion->fecha_limite?->format('Y-m-d');

        return [
            'id' => $obligacion->id,
            'tipo' => $obligacion->tipo,
            'descripcion' => $obligacion->descripcion,
            'fecha_limite' => $limite,
            'estado' => $obligacion->estado,
            'fecha_cumplimiento' => $obligacion->fecha_cumplimiento?->format('Y-m-d'),
            'observacion' => $obligacion->observacion,
            'nombre_archivo' => $obligacion->nombre_archivo,
            'ruta_archivo' => $obligacion->ruta_archivo,
            'vencida' => self::esVencida($obligacion->estado, $limite, $hoy ?? $this->hoy(), $estadoContrato),
            'usuario_creo' => $obligacion->usuarioCreo?->name,
            'created_at' => $momento($obligacion->created_at),
            'updated_at' => $momento($obligacion->updated_at),
        ];
    }

    /**
     * Cuántas obligaciones tiene el contrato por estado, y cuántas vencidas (ninguna si está anulado
     * o liquidado): una consulta.
     *
     * @return array{total: int, pendientes: int, cumplidas: int, no_aplica: int, vencidas: int}
     */
    public function resumen(Contrato $contrato): array
    {
        $filas = DB::table('obligaciones_contrato')->where('contrato_id', $contrato->id)->get(['estado', 'fecha_limite'])
            ->map(fn ($f) => [$f->estado, $f->fecha_limite !== null ? substr((string) $f->fecha_limite, 0, 10) : null]);

        return self::resumenDe($filas, $this->hoy(), $contrato->estado);
    }

    /**
     * `aviso_obligaciones` y `obligaciones_pendientes` de un contrato (ContratosService::presentar):
     * una consulta.
     *
     * @return array{aviso_obligaciones: ?array, obligaciones_pendientes: int}
     */
    public function datosDeContrato(int $id, ?string $estado): array
    {
        $conteo = self::conteosDe([$id], $this->hoy())[$id] ?? null;

        return [
            'aviso_obligaciones' => self::aviso($estado, $conteo),
            'obligaciones_pendientes' => $conteo['pendientes'] ?? 0,
        ];
    }

    /**
     * Completa filas de contratos (con id y estado) con `aviso_obligaciones` y
     * `obligaciones_pendientes`, con una sola consulta para todas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public function agregarAviso(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $conteos = self::conteosDe($filas->map(fn ($f) => (int) $f->id)->unique()->values()->all(), $this->hoy());
        foreach ($filas as $fila) {
            $conteo = $conteos[(int) $fila->id] ?? null;
            $fila->aviso_obligaciones = self::aviso($fila->estado ?? null, $conteo);
            $fila->obligaciones_pendientes = $conteo['pendientes'] ?? 0;
        }
    }

    /**
     * Las obligaciones pendientes de muchos contratos, cuántas vencidas y la fecha límite vencida
     * más antigua, en una sola consulta agrupada (ninguna sin contratos). Los que no tienen
     * pendientes no aparecen.
     *
     * @param list<int> $ids
     * @return array<int, array{pendientes: int, vencidas: int, proxima_vencida: ?string}>
     */
    public static function conteosDe(array $ids, string $hoy): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('obligaciones_contrato')
            ->whereIn('contrato_id', $ids)
            ->where('estado', ObligacionContrato::PENDIENTE)
            ->groupBy('contrato_id')
            ->selectRaw(
                'contrato_id, COUNT(*) as pendientes, '
                . 'SUM(CASE WHEN fecha_limite < ? THEN 1 ELSE 0 END) as vencidas, '
                . 'MIN(CASE WHEN fecha_limite < ? THEN fecha_limite END) as proxima',
                [$hoy, $hoy]
            )
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->contrato_id => [
                'pendientes' => (int) $f->pendientes,
                'vencidas' => (int) $f->vencidas,
                'proxima_vencida' => $f->proxima !== null ? substr((string) $f->proxima, 0, 10) : null,
            ]])
            ->all();
    }

    /**
     * El aviso de obligaciones vencidas de un contrato, o null si está anulado o liquidado o no
     * tiene vencidas.
     *
     * @param ?array{vencidas: int, proxima_vencida: ?string} $conteo el de conteosDe()
     * @return ?array{vencidas: int, proxima_vencida: string}
     */
    public static function aviso(?string $estado, ?array $conteo): ?array
    {
        if (in_array($estado, self::SIN_AVISO, true) || $conteo === null || $conteo['vencidas'] === 0) {
            return null;
        }

        return ['vencidas' => $conteo['vencidas'], 'proxima_vencida' => $conteo['proxima_vencida']];
    }

    /**
     * Pendiente con fecha límite anterior a hoy (año-mes-día), en un contrato que no está anulado ni
     * liquidado (`$estadoContrato`: el estado del contrato).
     */
    public static function esVencida(?string $estado, ?string $fechaLimite, string $hoy, ?string $estadoContrato = null): bool
    {
        return $estado === ObligacionContrato::PENDIENTE && $fechaLimite !== null && $fechaLimite < $hoy
            && ! in_array($estadoContrato, self::SIN_AVISO, true);
    }

    /**
     * @param iterable<array{0: ?string, 1: ?string}> $filas [estado, fecha límite año-mes-día]
     * @param ?string $estadoContrato el del contrato: anulado o liquidado, ninguna vencida
     * @return array{total: int, pendientes: int, cumplidas: int, no_aplica: int, vencidas: int}
     */
    private static function resumenDe(iterable $filas, string $hoy, ?string $estadoContrato): array
    {
        $resumen = ['total' => 0, 'pendientes' => 0, 'cumplidas' => 0, 'no_aplica' => 0, 'vencidas' => 0];
        foreach ($filas as [$estado, $limite]) {
            $resumen['total']++;
            match ($estado) {
                ObligacionContrato::PENDIENTE => $resumen['pendientes']++,
                ObligacionContrato::CUMPLIDA => $resumen['cumplidas']++,
                ObligacionContrato::NO_APLICA => $resumen['no_aplica']++,
                default => null,
            };
            if (self::esVencida($estado, $limite, $hoy, $estadoContrato)) {
                $resumen['vencidas']++;
            }
        }

        return $resumen;
    }

    private function hoy(): string
    {
        return $this->avisos->hoy()->toDateString();
    }

    /** Valores del pedido como quedarían guardados: textos recortados; los vacíos como null. */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = $texto !== '' ? $texto : null;
        }

        return $valores;
    }

    /**
     * Comprueba las reglas que dependen de varios campos sobre lo que quedaría guardado y lo
     * devuelve en el orden de CAMPOS, con la fecha de cumplimiento en null si no está cumplida.
     *
     * @param array<string, ?string> $valores todos los CAMPOS
     * @return array<string, ?string>
     */
    private function exigirReglas(array $valores): array
    {
        $valores = array_replace(array_fill_keys(self::CAMPOS, null), $valores);
        $estado = $valores['estado'];
        if ($estado !== ObligacionContrato::CUMPLIDA) {
            $valores['fecha_cumplimiento'] = null;
        }
        if ($estado === ObligacionContrato::CUMPLIDA) {
            if ($valores['fecha_cumplimiento'] === null) {
                throw ValidationException::withMessages(['fecha_cumplimiento' => self::SIN_CUMPLIMIENTO]);
            }
            if ($valores['fecha_cumplimiento'] > $this->hoy()) {
                throw ValidationException::withMessages(['fecha_cumplimiento' => self::CUMPLIMIENTO_FUTURO]);
            }
        }
        if ($estado === ObligacionContrato::NO_APLICA && $valores['observacion'] === null) {
            throw ValidationException::withMessages(['observacion' => self::SIN_OBSERVACION]);
        }

        return $valores;
    }

    /** @return array<string, mixed> la obligación para el historial y para comparar: el id, los CAMPOS y el nombre del archivo */
    private function datosDe(ObligacionContrato $obligacion): array
    {
        $datos = ['obligacion_id' => $obligacion->id];
        foreach (self::CAMPOS as $campo) {
            $valor = $obligacion->{$campo};
            $datos[$campo] = in_array($campo, self::FECHAS, true) ? $valor?->format('Y-m-d') : $valor;
        }

        return [...$datos, 'archivo' => $obligacion->nombre_archivo];
    }

    /** La obligación bloqueada; si otra persona la eliminó entretanto, 404 como el controlador. */
    private function bloquear(ObligacionContrato $obligacion): ObligacionContrato
    {
        $actual = ObligacionContrato::query()->whereKey($obligacion->id)->lockForUpdate()->first();
        if ($actual === null) {
            throw new HttpResponseException(response()->json(['mensaje' => self::NO_EXISTE], 404));
        }

        return $actual;
    }

    private function archivos(): ArchivosEnCarpeta
    {
        return new ArchivosEnCarpeta(self::CARPETA);
    }
}
