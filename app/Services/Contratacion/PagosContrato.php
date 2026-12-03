<?php

namespace App\Services\Contratacion;

use App\Exceptions\ReglaNegocioException;
use App\Models\Contrato;
use App\Models\PagoContrato;
use App\Models\User;
use App\Services\Viabilizacion\HistorialChecklist;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

/**
 * Pagos reales de un contrato (fase 8A): registrar, editar, eliminar, listar con su resumen y lo
 * pagado en los listados de contratos.
 *
 * Reglas:
 * - Cada pago es de un acta de avance financiero del mismo contrato (`concepto` = acta, con
 *   `acta_id`) o del anticipo (`concepto` = anticipo, sin acta: un `acta_id` que venga se ignora).
 *   Un acta se puede pagar en varias partes.
 * - Lo pagado es una medida aparte (R13): no cambia el avance financiero ni el físico del contrato,
 *   ni su valor, su fecha fin, su estado o su updated_at. "Facturado" sigue siendo lo de las actas.
 * - Topes (el exceso se rechaza en `valor`, con lo que queda por pagar en pesos):
 *   - Un acta: por pagar = valor_presente_acta; si es null, valor_facturado; si también, 0. La
 *     suma de los pagos del acta no lo supera.
 *   - El anticipo: solo si el contrato tiene anticipo (si no: "El contrato no tiene anticipo.") y
 *     porcentaje (si no: "Escribe primero el porcentaje…"); tope = valor_inicial × porcentaje / 100,
 *     a 2 decimales (HALF_UP). La suma de los pagos del anticipo no lo supera.
 *   - Al editar, el tope descuenta los demás pagos (no el propio); cambiar de acta o de concepto usa
 *     el tope del destino. Se comprueba solo si cambia el valor, el concepto o el acta.
 *   - Todo con BigDecimal y con la fila del contrato bloqueada (y la del acta): dos pagos a la vez
 *     no superan el tope.
 * - Fechas: la de pago no es posterior a hoy (en config('contratacion.zona')) ni anterior a la del
 *   acta que paga, si la tiene. Al editar se comprueban si cambia la fecha, el concepto o el acta.
 * - Un contrato anulado no recibe pagos nuevos; los que tiene se editan y eliminan.
 * - Editar trae `actualizado`, el updated_at del pago que tenía el formulario: si ya no es el de la
 *   fila, 409. Sin cambios no cambia la versión ni deja historial. Si otro lo eliminó entretanto,
 *   editar y eliminar responden 404.
 * - El archivo del comprobante va a public/pagos_contratos con las reglas de ArchivosEnCarpeta
 *   (las de la 7C). Reemplazarlo o quitarlo (`quitar_archivo`) borra el anterior; eliminar el pago
 *   borra el suyo; si la transacción falla, el nuevo se borra y el anterior se conserva.
 * - Historial (entidad contrato, registrarContrato): `pago_registrado` con sus datos,
 *   `pago_editado` con solo lo que cambió (el archivo como su nombre) y `pago_eliminado` con los
 *   datos que tenía. Cada uno lleva `pago_id`.
 * - Un acta con pagos no se elimina (ProyectoController::eliminarActaFinanciera) y los pagos
 *   impiden eliminar el contrato (ContratosService::CON_REGISTROS).
 * - Los listados traen `pagado` (texto, 2 decimales) y `porcentaje_pagado` (pagado / valor vigente
 *   × 100, 2 decimales; null si el valor es 0 o null) con una consulta para todas las filas
 *   (ninguna sin filas), y `pagado` por acta con otra (ninguna sin actas).
 */
final class PagosContrato
{
    use ControlDeVersion;

    public const CARPETA = 'pagos_contratos';

    public const NO_EXISTE = 'El pago no existe.';

    public const ANULADO = 'El contrato está anulado.';

    public const DESACTUALIZADO = 'Otra persona cambió este pago mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.';

    public const SIN_ANTICIPO = 'El contrato no tiene anticipo.';

    public const SIN_PORCENTAJE = 'Escribe primero el porcentaje del anticipo del contrato.';

    public const SIN_ACTA = 'Elige el acta que se paga.';

    public const ACTA_AJENA = 'Elige un acta de este contrato.';

    public const FECHA_FUTURA = 'La fecha de pago no puede ser posterior a hoy.';

    public const ANTES_DEL_ACTA = 'La fecha de pago no puede ser anterior a la del acta.';

    /** Con lo que queda por pagar ($1.234,56). */
    public const EXCEDE = 'El pago supera lo que queda por pagar: %s.';

    /** Campos del pago, en el orden del historial. */
    private const CAMPOS = ['concepto', 'acta_id', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion'];

    public function __construct(
        private readonly HistorialChecklist $historial,
        private readonly AvisosContratacion $avisos,
    ) {
    }

    /**
     * Los pagos del contrato, del más reciente al más antiguo (fecha de pago, luego id), y el resumen.
     *
     * @return array{pagos: list<array<string, mixed>>, resumen: array<string, mixed>}
     */
    public function listar(Contrato $contrato): array
    {
        $pagos = $contrato->pagos()
            ->with(['usuarioCreo:id,name', 'acta:id,descripcion,fecha_acta'])
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id')
            ->get();

        return [
            'pagos' => $pagos->map(fn (PagoContrato $p) => $this->presentar($p))->all(),
            'resumen' => $this->resumen($contrato->id),
        ];
    }

    /** @param array<string, mixed> $datos campos de CAMPOS */
    public function crear(Contrato $contrato, array $datos, ?UploadedFile $archivo, ?User $usuario): PagoContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            return DB::transaction(function () use ($contrato, $valores, $archivo, $usuario, &$nueva) {
                // Con el contrato bloqueado: dos pagos a la vez no superan el tope, y no se elimina
                // ni se anula mientras se registra.
                $actual = Contrato::query()->whereKey($contrato->id)->lockForUpdate()->firstOrFail();
                if ($actual->estado === Contrato::ANULADO) {
                    throw new ReglaNegocioException(self::ANULADO);
                }
                $acta = $this->exigirDestino($actual, $valores);
                $this->exigirFechas($valores, $acta, true);
                $this->exigirTope($actual, $valores, $acta, null);

                $nueva = $archivo !== null ? $this->archivos()->guardar($archivo) : null;
                $pago = PagoContrato::create([
                    ...$valores,
                    'contrato_id' => $actual->id,
                    'nombre_archivo' => $nueva !== null ? ArchivosEnCarpeta::nombreOriginal($archivo) : null,
                    'ruta_archivo' => $nueva,
                    'usuario_creo_id' => $usuario?->id,
                ]);
                $this->historial->registrarContrato($actual, 'pago_registrado', [], $this->datosDe($pago), $usuario);

                return $pago;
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
    public function editar(PagoContrato $pago, array $datos, ?UploadedFile $archivo, bool $quitarArchivo, ?string $actualizado, ?User $usuario): PagoContrato
    {
        $valores = $this->valores($datos);
        $nueva = null;

        try {
            [$actual, $anterior] = DB::transaction(function () use ($pago, $valores, $archivo, $quitarArchivo, $actualizado, $usuario, &$nueva) {
                // Primero el contrato, luego el pago: el mismo orden que al registrar.
                $contrato = Contrato::query()->whereKey($pago->contrato_id)->lockForUpdate()->first();
                $actual = $this->bloquear($pago);
                $this->exigirVersion($actual, $actualizado, self::DESACTUALIZADO);
                $antes = $this->datosDe($actual);
                $quedaria = [...array_intersect_key($antes, array_flip(self::CAMPOS)), ...$valores];
                // El anticipo no tiene acta, aunque el pedido traiga una o el pago la tuviera.
                if ($quedaria['concepto'] === PagoContrato::ANTICIPO) {
                    $quedaria['acta_id'] = null;
                }

                $cambios = array_filter(
                    array_intersect_key($quedaria, array_flip(self::CAMPOS)),
                    fn ($valor, string $campo) => $valor !== $antes[$campo],
                    ARRAY_FILTER_USE_BOTH
                );
                $cambia = fn (string ...$campos) => array_intersect_key($cambios, array_flip($campos)) !== [];
                if ($cambia('concepto', 'acta_id', 'valor', 'fecha_pago')) {
                    $acta = $this->exigirDestino($contrato, $quedaria);
                    if ($cambia('concepto', 'acta_id', 'fecha_pago')) {
                        $this->exigirFechas($quedaria, $acta, $cambia('fecha_pago'));
                    }
                    if ($cambia('concepto', 'acta_id', 'valor')) {
                        $this->exigirTope($contrato, $quedaria, $acta, $actual->id);
                    }
                }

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
                $id = ['pago_id' => $actual->id];
                $this->historial->registrarContrato(
                    $contrato,
                    'pago_editado',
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

    public function eliminar(PagoContrato $pago, ?User $usuario): Contrato
    {
        [$contrato, $ruta] = DB::transaction(function () use ($pago, $usuario) {
            $contrato = Contrato::query()->whereKey($pago->contrato_id)->lockForUpdate()->first();
            $actual = $this->bloquear($pago);
            $this->historial->registrarContrato($contrato, 'pago_eliminado', $this->datosDe($actual), [], $usuario);
            $ruta = $actual->ruta_archivo;
            $actual->delete();

            return [$contrato, $ruta];
        });
        $this->archivos()->borrar($ruta);

        return $contrato;
    }

    /** @return array<string, mixed> el pago como lo devuelve la API */
    public function presentar(PagoContrato $pago): array
    {
        $pago->loadMissing(['usuarioCreo:id,name', 'acta:id,descripcion,fecha_acta']);
        $momento = fn (?\DateTimeInterface $valor) => $valor?->format('Y-m-d H:i:s');
        $acta = $pago->acta;

        return [
            'id' => $pago->id,
            'concepto' => $pago->concepto,
            'acta_id' => $pago->acta_id,
            'acta' => $acta !== null
                ? ['id' => $acta->id, 'descripcion' => $acta->descripcion, 'fecha_acta' => $acta->fecha_acta?->format('Y-m-d')]
                : null,
            'fecha_pago' => $pago->fecha_pago?->format('Y-m-d'),
            'valor' => self::texto(self::dinero($pago->valor)),
            'numero_comprobante' => $pago->numero_comprobante,
            'observacion' => $pago->observacion,
            'nombre_archivo' => $pago->nombre_archivo,
            'ruta_archivo' => $pago->ruta_archivo,
            'usuario_creo' => $pago->usuarioCreo?->name,
            'created_at' => $momento($pago->created_at),
            'updated_at' => $momento($pago->updated_at),
        ];
    }

    /**
     * Lo facturado, lo que se puede pagar y lo pagado del contrato. Dinero como texto con 2
     * decimales; `por_acta` por id de acta.
     *
     * @return array{facturado: string, por_pagar_actas: string, pagado_actas: string, anticipo_pactado: ?string, pagado_anticipo: string, pagado: string, saldo_por_pagar: string, porcentaje_pagado: ?float, por_acta: array<int, array{tope: string, pagado: string, saldo: string}>|stdClass}
     */
    public function resumen(int $contratoId): array
    {
        $contrato = DB::table('contratos')->where('id', $contratoId)->first(['id', 'valor', 'valor_inicial', 'anticipo', 'porcentaje_anticipo']);
        $actas = DB::table('avance_financiero')->where('contrato_id', $contratoId)->orderBy('id')
            ->get(['id', 'valor_facturado', 'valor_presente_acta']);
        $pagos = DB::table('pagos_contrato')->where('contrato_id', $contratoId)->get(['acta_id', 'concepto', 'valor']);

        $cero = BigDecimal::zero()->toScale(2);
        $pagadoPorActa = [];
        $pagadoAnticipo = $cero;
        foreach ($pagos as $p) {
            $valor = self::dinero($p->valor);
            if ($p->concepto === PagoContrato::ANTICIPO) {
                $pagadoAnticipo = $pagadoAnticipo->plus($valor);
            } else {
                $pagadoPorActa[(int) $p->acta_id] = ($pagadoPorActa[(int) $p->acta_id] ?? $cero)->plus($valor);
            }
        }

        $facturado = $cero;
        $porPagar = $cero;
        $pagadoActas = $cero;
        $porActa = [];
        foreach ($actas as $acta) {
            $tope = self::topeDeActa($acta);
            $pagado = $pagadoPorActa[(int) $acta->id] ?? $cero;
            $facturado = $facturado->plus(self::dinero($acta->valor_facturado));
            $porPagar = $porPagar->plus($tope);
            $pagadoActas = $pagadoActas->plus($pagado);
            $porActa[(int) $acta->id] = ['tope' => self::texto($tope), 'pagado' => self::texto($pagado), 'saldo' => self::texto($tope->minus($pagado))];
        }
        $anticipo = self::anticipoPactado($contrato->anticipo, $contrato->porcentaje_anticipo, $contrato->valor_inicial);
        $pagado = $pagadoActas->plus($pagadoAnticipo);

        return [
            'facturado' => self::texto($facturado),
            'por_pagar_actas' => self::texto($porPagar),
            'pagado_actas' => self::texto($pagadoActas),
            'anticipo_pactado' => $anticipo !== null ? self::texto($anticipo) : null,
            'pagado_anticipo' => self::texto($pagadoAnticipo),
            'pagado' => self::texto($pagado),
            'saldo_por_pagar' => self::texto($porPagar->minus($pagadoActas)->plus($anticipo ?? $cero)->minus($pagadoAnticipo)),
            'porcentaje_pagado' => self::porcentaje($pagado, $contrato->valor),
            // Un objeto aunque no haya actas: en JSON, {} y no [].
            'por_acta' => $porActa === [] ? new stdClass() : $porActa,
        ];
    }

    /**
     * Lo pagado de cada contrato, con una sola consulta (ninguna sin contratos). Los que no tienen
     * pagos no aparecen.
     *
     * @param list<int> $ids
     * @return array<int, BigDecimal> contrato_id => pagado
     */
    public static function pagadoDe(array $ids): array
    {
        return self::sumas('contrato_id', $ids);
    }

    /**
     * Completa filas de contratos (con id y valor) con `pagado` y `porcentaje_pagado`, con una sola
     * consulta para todas, ninguna sin filas.
     *
     * @param iterable<object> $filas
     */
    public static function agregarPagado(iterable $filas): void
    {
        $filas = Collection::make($filas);
        $pagados = self::pagadoDe($filas->map(fn ($f) => (int) $f->id)->unique()->values()->all());
        foreach ($filas as $fila) {
            $pagado = $pagados[(int) $fila->id] ?? BigDecimal::zero()->toScale(2);
            $fila->pagado = self::texto($pagado);
            $fila->porcentaje_pagado = self::porcentaje($pagado, $fila->valor ?? null);
        }
    }

    /**
     * Completa las actas (`avancesFinancieros`) de filas de contratos con `pagado` (texto, 2
     * decimales), con una sola consulta para todas, ninguna sin actas.
     *
     * @param iterable<object> $filas contratos con `avancesFinancieros`
     */
    public static function agregarPagadoActas(iterable $filas): void
    {
        $actas = Collection::make($filas)->flatMap(fn ($f) => Collection::make($f->avancesFinancieros ?? []));
        $pagados = self::sumas('acta_id', $actas->map(fn ($a) => (int) $a->id)->unique()->values()->all());
        foreach ($actas as $acta) {
            $acta->pagado = self::texto($pagados[(int) $acta->id] ?? BigDecimal::zero()->toScale(2));
        }
    }

    /** Lo pagado y el porcentaje de un contrato (presentar()): una consulta. */
    public static function pagadoDeContrato(int $id, mixed $valor): array
    {
        $pagado = self::pagadoDe([$id])[$id] ?? BigDecimal::zero()->toScale(2);

        return ['pagado' => self::texto($pagado), 'porcentaje_pagado' => self::porcentaje($pagado, $valor)];
    }

    /** @return array<int, BigDecimal> */
    private static function sumas(string $columna, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('pagos_contrato')
            ->whereIn($columna, $ids)
            ->groupBy($columna)
            ->selectRaw("{$columna} as clave, SUM(valor) as pagado")
            ->get()
            ->mapWithKeys(fn ($f) => [(int) $f->clave => self::dinero($f->pagado)])
            ->all();
    }

    /** pagado / valor × 100 con 2 decimales, o null si el valor es 0 o null. */
    private static function porcentaje(BigDecimal $pagado, mixed $valor): ?float
    {
        $valor = self::dinero($valor);
        if ($valor->isZero()) {
            return null;
        }

        return $pagado->multipliedBy(100)->dividedBy($valor, 2, RoundingMode::HALF_UP)->toFloat();
    }

    /** Lo que se puede pagar de un acta: el valor presente; sin él, lo facturado; sin nada, 0. */
    private static function topeDeActa(object $acta): BigDecimal
    {
        return self::dinero($acta->valor_presente_acta ?? $acta->valor_facturado ?? null);
    }

    /**
     * Lo pagado del anticipo de un contrato (2 decimales; 0 sin pagos del anticipo). Con el
     * contrato bloqueado, para que no cambie mientras se decide.
     */
    public static function pagadoDelAnticipo(int $contratoId): BigDecimal
    {
        return DB::table('pagos_contrato')
            ->where('contrato_id', $contratoId)
            ->where('concepto', PagoContrato::ANTICIPO)
            ->pluck('valor')
            ->reduce(fn (BigDecimal $suma, $valor) => $suma->plus(self::dinero($valor)), BigDecimal::zero()->toScale(2));
    }

    /**
     * valor_inicial × porcentaje / 100 a 2 decimales; null sin anticipo o sin porcentaje. Público:
     * ContratosService lo usa para no dejar el anticipo pactado por debajo de lo pagado.
     */
    public static function anticipoPactado(mixed $anticipo, mixed $porcentaje, mixed $valorInicial): ?BigDecimal
    {
        if (! $anticipo || $porcentaje === null) {
            return null;
        }

        return self::dinero($valorInicial)->multipliedBy((int) $porcentaje)->dividedBy(100, 2, RoundingMode::HALF_UP);
    }

    /**
     * Un valor de dinero de la base como BigDecimal con 2 decimales. SQLite (las pruebas) puede
     * devolver un float; MariaDB, texto exacto.
     */
    private static function dinero(mixed $valor): BigDecimal
    {
        if ($valor === null || $valor === '') {
            return BigDecimal::zero()->toScale(2);
        }
        $texto = is_float($valor) ? sprintf('%.2f', $valor) : (string) $valor;

        return BigDecimal::of($texto)->toScale(2, RoundingMode::HALF_UP);
    }

    private static function texto(BigDecimal $valor): string
    {
        return (string) $valor->toScale(2, RoundingMode::HALF_UP);
    }

    /** $1.234.567,89 (el formato de los mensajes de ContratosService). */
    private static function pesos(BigDecimal $valor): string
    {
        $valor = $valor->toScale(2, RoundingMode::HALF_UP);
        $signo = $valor->isNegative() ? '-' : '';
        [$entero, $decimales] = explode('.', (string) $valor->abs());

        return $signo . '$' . number_format((int) $entero, 0, ',', '.') . ',' . $decimales;
    }

    /**
     * Valores del pedido como quedarían guardados: textos recortados y vacíos como null, el valor
     * con 2 decimales y el acta como entero. Un obligatorio vacío ya lo rechazó el controlador.
     */
    private function valores(array $datos): array
    {
        $valores = array_intersect_key($datos, array_flip(self::CAMPOS));
        foreach ($valores as $campo => $valor) {
            $texto = trim((string) $valor);
            $valores[$campo] = match (true) {
                $texto === '' => null,
                $campo === 'valor' => (string) BigDecimal::of($texto)->toScale(2),
                $campo === 'acta_id' => (int) $texto,
                default => $texto,
            };
        }
        if (($valores['concepto'] ?? null) === PagoContrato::ANTICIPO) {
            $valores['acta_id'] = null;
        }

        return array_replace(array_intersect_key(array_flip(self::CAMPOS), $valores), $valores);
    }

    /**
     * Qué se paga: el acta (bloqueada) si el concepto es acta, que debe ser del contrato; null si es
     * el anticipo, que el contrato debe tener con su porcentaje.
     *
     * @param array<string, mixed> $valores el pago como quedaría
     */
    private function exigirDestino(Contrato $contrato, array $valores): ?object
    {
        if ($valores['concepto'] === PagoContrato::ANTICIPO) {
            if (! $contrato->anticipo) {
                throw ValidationException::withMessages(['concepto' => self::SIN_ANTICIPO]);
            }
            if ($contrato->porcentaje_anticipo === null) {
                throw ValidationException::withMessages(['concepto' => self::SIN_PORCENTAJE]);
            }

            return null;
        }
        if (($valores['acta_id'] ?? null) === null) {
            throw ValidationException::withMessages(['acta_id' => self::SIN_ACTA]);
        }
        $acta = DB::table('avance_financiero')->where('id', $valores['acta_id'])->lockForUpdate()->first();
        if ($acta === null || (int) $acta->contrato_id !== $contrato->id) {
            throw ValidationException::withMessages(['acta_id' => self::ACTA_AJENA]);
        }

        return $acta;
    }

    /** @param bool $futura si se comprueba que no sea posterior a hoy (al crear, o si cambia la fecha) */
    private function exigirFechas(array $valores, ?object $acta, bool $futura): void
    {
        $fecha = $valores['fecha_pago'];
        if ($futura && $fecha > $this->avisos->hoy()->toDateString()) {
            throw ValidationException::withMessages(['fecha_pago' => self::FECHA_FUTURA]);
        }
        $fechaActa = $acta?->fecha_acta !== null ? substr((string) $acta->fecha_acta, 0, 10) : null;
        if ($fechaActa !== null && $fecha < $fechaActa) {
            throw ValidationException::withMessages(['fecha_pago' => self::ANTES_DEL_ACTA]);
        }
    }

    /**
     * El valor no supera lo que queda por pagar del destino: su tope menos los demás pagos (sin
     * `$excepto`, el que se edita). Se llama con el contrato bloqueado.
     */
    private function exigirTope(Contrato $contrato, array $valores, ?object $acta, ?int $excepto): void
    {
        $tope = $acta !== null
            ? self::topeDeActa($acta)
            : self::anticipoPactado($contrato->anticipo, $contrato->porcentaje_anticipo, $contrato->getRawOriginal('valor_inicial'));
        $otros = DB::table('pagos_contrato')
            ->where('contrato_id', $contrato->id)
            ->when(
                $acta !== null,
                fn ($q) => $q->where('acta_id', $acta->id),
                fn ($q) => $q->where('concepto', PagoContrato::ANTICIPO)
            )
            ->when($excepto !== null, fn ($q) => $q->where('id', '<>', $excepto))
            ->pluck('valor')
            ->reduce(fn (BigDecimal $suma, $valor) => $suma->plus(self::dinero($valor)), BigDecimal::zero()->toScale(2));
        $saldo = $tope->minus($otros);
        if (BigDecimal::of($valores['valor'])->isGreaterThan($saldo)) {
            $disponible = $saldo->isNegative() ? BigDecimal::zero() : $saldo;
            throw ValidationException::withMessages(['valor' => sprintf(self::EXCEDE, self::pesos($disponible))]);
        }
    }

    /** @return array<string, mixed> el pago para el historial y para comparar: los CAMPOS, el id y el nombre del archivo */
    private function datosDe(PagoContrato $pago): array
    {
        return [
            'pago_id' => $pago->id,
            'concepto' => $pago->concepto,
            'acta_id' => $pago->acta_id,
            'fecha_pago' => $pago->fecha_pago?->format('Y-m-d'),
            'valor' => self::texto(self::dinero($pago->valor)),
            'numero_comprobante' => $pago->numero_comprobante,
            'observacion' => $pago->observacion,
            'archivo' => $pago->nombre_archivo,
        ];
    }

    /** El pago bloqueado; si otro lo eliminó entretanto, 404 como el controlador. */
    private function bloquear(PagoContrato $pago): PagoContrato
    {
        $actual = PagoContrato::query()->whereKey($pago->id)->lockForUpdate()->first();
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
