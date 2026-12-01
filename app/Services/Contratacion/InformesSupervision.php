<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\InformeSupervision;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Informes de supervisión de un contrato (fase 7C): registrar, editar, eliminar, listar y el aviso
 * de los contratos sin informe reciente.
 *
 * Reglas:
 * - Un informe tiene número (opcional), periodo (desde y hasta), fecha de presentación, quién lo
 *   presenta (InformeSupervision::PRESENTADORES), resumen y un archivo opcional. El periodo no
 *   termina antes de empezar; la fecha de presentación no es posterior a hoy (en
 *   config('contratacion.zona')) ni anterior al inicio del periodo. Al editar se valida con lo que
 *   quedaría guardado: los campos que no vienen no cambian.
 * - Un contrato anulado no recibe informes; los demás estados sí (también terminado y liquidado:
 *   los informes finales). Editar y eliminar los que ya tiene se permite en cualquier estado.
 * - No tocan el contrato: ni su avance físico ni el financiero, ni el valor, la fecha fin, el estado
 *   o su updated_at (el formulario del contrato no queda desactualizado por un informe).
 * - Editar trae `actualizado`, el updated_at del informe que tenía el formulario: si ya no es el de
 *   la fila, se rechaza (409). Sin cambios no cambia la versión ni deja historial. Si otro lo
 *   eliminó entretanto, editar y eliminar responden 404 (NO_EXISTE).
 * - El archivo va a public/informes_supervision con un nombre único (time()_uniqid().ext, como los
 *   anexos). La extensión es la del cliente en minúsculas solo si está en EXTENSIONES; si no, se
 *   rechaza (un PDF llamado x.html quedaría servido como página). El nombre original se guarda
 *   recortado a 255 caracteres. Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior;
 *   eliminar el informe borra el suyo. Solo se borran archivos dentro de esa carpeta, y solo cuando la fila ya cambió: si la
 *   transacción falla, el archivo nuevo se borra y el anterior se conserva.
 * - Todo queda en checklist_historial (entidad contrato, registrarContrato): `informe_registrado`
 *   con sus datos, `informe_editado` con solo lo que cambió (el archivo como su nombre) e
 *   `informe_eliminado` con los datos que tenía. Cada uno lleva `informe_id`.
 * - aviso(): un contrato en ejecución avisa cuando pasaron config('contratacion.dias_sin_informe')
 *   días o más desde la referencia: la fecha de presentación del último informe; sin informes, la
 *   del acta de inicio; sin ella, la de inicio; sin ninguna, no avisa. `referencia` dice cuál
 *   ('informe', 'acta_inicio' o 'fecha_inicio'). ultimosDe() trae el último
 *   informe de muchos contratos con una sola consulta, ninguna si no hay contratos en ejecución.
 */
final class InformesSupervision
{
    use ControlDeVersion;

    public const CARPETA = 'informes_supervision';

    /** Extensiones con que se guarda un archivo (las mismas de la regla `mimes`). */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];

    public const TIPO_DE_ARCHIVO = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

    public const NO_EXISTE = 'El informe no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió este informe mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const PERIODO_INVERTIDO = 'El periodo debe terminar después de empezar.';

    public const PRESENTACION_FUTURA = 'La fecha de presentación no puede ser posterior a hoy.';

    public const PRESENTACION_ANTES_DEL_PERIODO = 'La fecha de presentación no puede ser anterior al inicio del periodo.';

    /** Campos del informe, en el orden del historial. */
    private const CAMPOS = ['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen'];

    private const FECHAS = ['periodo_desde', 'periodo_hasta', 'fecha_presentacion'];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Los informes del contrato, del más reciente al más antiguo (fecha de presentación, luego id).
     *
     * @return list<array<string, mixed>>
     */
    public function listar(Contrato $contrato): array
    {
        return $contrato->informesSupervision()
            ->with('usuarioCreo:id,name')
            ->orderByDesc('fecha_presentacion')
            ->orderByDesc('id')
            ->get()
            ->map(fn (InformeSupervision $i) => $this->presentar($i))
            ->all();
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): InformeSupervision
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: así no se elimina ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $this->exigirFechas($valores);

                $nueva = $archivo !== null ? $this->guardarArchivo($archivo) : null;
                $informe = InformeSupervision::create([
                    ...$valores,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? self::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'informe_registrado', [], $this->datosDe($informe), $usuario);

                return $informe;
            });
        } catch (Throwable $e) {
            $this->borrarArchivo($nueva);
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
    public function editar(InformeSupervision $informe, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): InformeSupervision
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($informe, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                $actual = $this->bloquear($informe);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $this->exigirFechas([...$antes, ...$valores]);

                $cambios = array_filter($valores, fn ($valor, string $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH);
                $anterior = $actual->ruta_archivo;
                $columnas = $cambios;
                if ($archivo !== null) {
                    $nueva = $this->guardarArchivo($archivo);
                    $columnas += ['nombre_archivo' => self::nombreOriginal($archivo), 'ruta_archivo' => $nueva];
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
                $id = ['informe_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'informe_editado',
                    [...$id, ...array_intersect_key($antes, $cambios), ...($cambiaArchivo ? ['archivo' => $antes['archivo']] : [])],
                    [...$id, ...$cambios, ...($cambiaArchivo ? ['archivo' => $actual->nombre_archivo] : [])],
                    $usuario
                );

                return [$actual, $cambiaArchivo ? $anterior : null];
            });
        } catch (Throwable $e) {
            $this->borrarArchivo($nueva);
            throw $e;
        }

        // El anterior, solo cuando la fila ya no lo nombra.
        $this->borrarArchivo($anterior);

        return $actual;
    }

    public function eliminar(InformeSupervision $informe, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($informe, $usuario) {
            $actual = $this->bloquear($informe);
            $contrato = Contrato::query()->findOrFail($actual->contrato_id);
            $this->historial->registrarContrato($contrato, 'informe_eliminado', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->borrarArchivo($ruta);

        return $contrato;
    }

    /** @return array<string, mixed> el informe como lo devuelve la API */
    public function presentar(InformeSupervision $informe): array
    {
        $informe->loadMissing('usuarioCreo:id,name');
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');

        return [
            'id' => $informe->id,
            'numero' => $informe->numero,
            'periodo_desde' => $informe->periodo_desde?->format('Y-m-d'),
            'periodo_hasta' => $informe->periodo_hasta?->format('Y-m-d'),
            'fecha_presentacion' => $informe->fecha_presentacion?->format('Y-m-d'),
            'presentado_por' => $informe->presentado_por,
            'resumen' => $informe->resumen,
            'nombre_archivo' => $informe->nombre_archivo,
            'ruta_archivo' => $informe->ruta_archivo,
            'usuario_creo' => $informe->usuarioCreo?->name,
            'created_at' => $momento($informe->created_at),
            'updated_at' => $momento($informe->updated_at),
        ];
    }

    /** El aviso de un contrato: una consulta si está en ejecución, ninguna si no. */
    public function avisoDe(Contrato $contrato): ?array
    {
        $ultimo = self::ultimosDe([$contrato->id => $contrato->estado])[$contrato->id] ?? null;

        return self::aviso(
            $contrato->estado, $ultimo, $contrato->fecha_acta_inicio?->format('Y-m-d'), $contrato->fecha_inicio?->format('Y-m-d'),
            $this->avisos->hoy()->toDateString()
        );
    }

    /**
     * La fecha de presentación del último informe de los contratos en ejecución, en una sola
     * consulta (ninguna si no hay contratos en ejecución). Los que no tienen informes no aparecen.
     *
     * @param array<int, ?string> $estados contrato_id => estado
     * @return array<int, string> contrato_id => año-mes-día
     */
    public static function ultimosDe(array $estados): array
    {
        $ids = array_keys(array_filter($estados, fn (?string $estado) => $estado === Contrato::EN_EJECUCION));
        if ($ids === []) {
            return [];
        }

        return DB::table('informes_supervision')
            ->whereIn('contrato_id', $ids)
            ->groupBy('contrato_id')
            ->selectRaw('contrato_id, MAX(fecha_presentacion) as ultimo')
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->contrato_id => substr((string) $f->ultimo, 0, 10)])
            ->all();
    }

    /**
     * Cuántos días lleva sin informe un contrato en ejecución, o null si no está en ejecución, no
     * tiene desde cuándo contar o no llega al umbral (config('contratacion.dias_sin_informe')).
     * Las fechas son año-mes-día (con o sin hora).
     *
     * @return ?array{dias: int, desde: string, ultimo_informe: ?string, referencia: 'informe'|'acta_inicio'|'fecha_inicio'}
     */
    public static function aviso(?string $estado, ?string $ultimoInforme, ?string $actaInicio, ?string $inicio, string $hoy): ?array
    {
        if ($estado !== Contrato::EN_EJECUCION) {
            return null;
        }
        $dia = fn (?string $valor) => $valor === null || $valor === '' ? null : substr($valor, 0, 10);
        $ultimoInforme = $dia($ultimoInforme);
        [$desde, $referencia] = match (true) {
            $ultimoInforme !== null => [$ultimoInforme, 'informe'],
            $dia($actaInicio) !== null => [$dia($actaInicio), 'acta_inicio'],
            $dia($inicio) !== null => [$dia($inicio), 'fecha_inicio'],
            default => [null, null],
        };
        if ($desde === null) {
            return null;
        }
        $dias = (int) round(Carbon::parse($desde, 'UTC')->diffInDays(Carbon::parse($hoy, 'UTC'), false));
        if ($dias < (int) config('contratacion.dias_sin_informe', 30)) {
            return null;
        }

        return ['dias' => $dias, 'desde' => $desde, 'ultimo_informe' => $ultimoInforme, 'referencia' => $referencia];
    }

    /**
     * Completa filas de contratos (con id, estado, fecha_acta_inicio y fecha_inicio) con
     * `aviso_informe`, con una sola consulta para todas.
     *
     * @param iterable<object> $filas
     */
    public function agregarAviso(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $ultimos = self::ultimosDe($filas->mapWithKeys(fn ($f) => [(int) $f->id => $f->estado])->all());
        $hoy = $this->avisos->hoy()->toDateString();
        foreach ($filas as $fila) {
            $fila->aviso_informe = self::aviso(
                $fila->estado, $ultimos[(int) $fila->id] ?? null, $fila->fecha_acta_inicio ?? null, $fila->fecha_inicio ?? null, $hoy
            );
        }
    }

    /**
     * Valores del pedido como quedarían guardados: textos recortados; el número vacío como null.
     * Un obligatorio vacío ya lo rechazó la validación del controlador.
     */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = $texto !== '' ? $texto : null;
        }

        return array_replace(array_intersect_key(array_flip(self::CAMPOS), $valores), $valores);
    }

    /** @param array<string, ?string> $valores las fechas como quedarían guardadas */
    private function exigirFechas(array $valores): void
    {
        $desde = $valores['periodo_desde'] ?? null;
        $hasta = $valores['periodo_hasta'] ?? null;
        $presentacion = $valores['fecha_presentacion'] ?? null;
        if ($desde !== null && $hasta !== null && $hasta < $desde) {
            throw ValidationException::withMessages(['periodo_hasta' => self::PERIODO_INVERTIDO]);
        }
        if ($presentacion !== null && $presentacion > $this->avisos->hoy()->toDateString()) {
            throw ValidationException::withMessages(['fecha_presentacion' => self::PRESENTACION_FUTURA]);
        }
        if ($presentacion !== null && $desde !== null && $presentacion < $desde) {
            throw ValidationException::withMessages(['fecha_presentacion' => self::PRESENTACION_ANTES_DEL_PERIODO]);
        }
    }

    /** @return array<string, mixed> el informe para el historial y para comparar: los CAMPOS, el id y el nombre del archivo */
    private function datosDe(InformeSupervision $informe): array
    {
        $datos = ['informe_id' => $informe->id];
        foreach (self::CAMPOS as $campo) {
            $valor = $informe->{$campo};
            $datos[$campo] = in_array($campo, self::FECHAS, true) ? $valor?->format('Y-m-d') : $valor;
        }

        return [...$datos, 'archivo' => $informe->nombre_archivo];
    }

    /** El informe bloqueado; si otro lo eliminó entretanto, 404 como el controlador. */
    private function bloquear(InformeSupervision $informe): InformeSupervision
    {
        $actual = InformeSupervision::query()->whereKey($informe->id)->lockForUpdate()->first();
        if ($actual === null) {
            throw new HttpResponseException(response()->json(['mensaje' => self::NO_EXISTE], 404));
        }

        return $actual;
    }

    /** El nombre original, recortado al largo de la columna (varchar 255). */
    private static function nombreOriginal(UploadedFile $archivo): string
    {
        return mb_substr($archivo->getClientOriginalName(), 0, 255);
    }

    /**
     * La extensión con que se guarda: la del cliente en minúsculas, solo si está en EXTENSIONES.
     * `mimes` mira el contenido, no el nombre: sin esto un PDF llamado x.html quedaría servido
     * como página desde public/.
     */
    public static function extensionPermitida(UploadedFile $archivo): ?string
    {
        $extension = strtolower($archivo->getClientOriginalExtension());

        return in_array($extension, self::EXTENSIONES, true) ? $extension : null;
    }

    /** Mueve el archivo a public/informes_supervision y devuelve su ruta relativa a public/. */
    private function guardarArchivo(UploadedFile $archivo): string
    {
        $extension = self::extensionPermitida($archivo);
        if ($extension === null) {
            throw ValidationException::withMessages(['archivo' => self::TIPO_DE_ARCHIVO]);
        }
        $nombre = time() . '_' . uniqid() . '.' . $extension;
        $carpeta = public_path(self::CARPETA);
        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        $archivo->move($carpeta, $nombre);

        return self::CARPETA . '/' . $nombre;
    }

    /** Borra el archivo de un informe si existe y está dentro de public/informes_supervision. */
    private function borrarArchivo(?string $ruta): void
    {
        if ($ruta === null) {
            return;
        }
        $carpeta = realpath(public_path(self::CARPETA));
        $archivo = realpath(public_path($ruta));
        if ($carpeta !== false && $archivo !== false && is_file($archivo)
            && str_starts_with($archivo, $carpeta . DIRECTORY_SEPARATOR)) {
            unlink($archivo);
        }
    }
}
