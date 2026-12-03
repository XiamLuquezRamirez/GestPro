<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use App\Models\ModificacionContrato;
use App\Models\Proyecto;
use App\Services\Contratacion\ContratosService;
use App\Services\Contratacion\ExpedientesContratacion;
use App\Services\Contratacion\PagosContrato;
use App\Services\Contratacion\ProcesosContratacion;
use App\Services\Contratacion\SuspensionContratos;
use App\Services\Financiacion\FuentesProyecto;
use App\Services\Viabilizacion\ExpedienteService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProyectoController extends Controller
{
    /**
     * Anexos y actas: `mimes` mira el contenido y `extensions` el nombre. El archivo se guarda en
     * public/ con la extensión del cliente (en minúsculas): sin `extensions`, un archivo con
     * contenido de PDF llamado x.html (o x.svg, o sin extensión) pasaría y quedaría servido como
     * página.
     */
    private const REGLA_ARCHIVO = 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|extensions:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240';

    /** Una extensión no permitida responde igual que un tipo inválido (el mensaje de `mimes`). */
    private static function mensajesArchivo(): array
    {
        return ['archivo.extensions' => __('validation.mimes')];
    }

    public function proyectos()
    {
        $proyectos = $this->consultaProyectos()->get();

        

        $fuentesPorProyecto = DB::table('proyecto_fuentes')->get()->groupBy('proyecto_id');

        $totalPresupuesto = 0;
        foreach ($proyectos as $proyecto) {
            $proyecto->fuente_ids = $fuentesPorProyecto->get($proyecto->id, collect())
                ->map(fn ($fila) => (int) $fila->fuente_id)
                ->values();

            $componentesPresupuesto = $this->componentesPresupuesto($proyecto->id);
            $proyecto->componentesPresupuesto = $componentesPresupuesto;
            $totalPresupuesto = $componentesPresupuesto->sum('valor');

            $proyecto->totalPresupuesto = $totalPresupuesto;

            $contratos = DB::table('contratos')
                ->select(
                    'id', 'n_contrato', 'objeto', 'valor', 'estado', 'contratante', 'contratista', 'fecha_inicio', 'fecha_fin', 'interventoria', 'avance_financiero', 'avance_fisico', 'anticipo', 'porcentaje_anticipo',
                    // Para que editar desde aquí no borre datos: los iniciales, la versión y lo nuevo de la etapa 3A.
                    'proyecto', 'proceso_licitacion', 'valor_inicial', 'fecha_fin_inicial',
                    'tipo_contrato_id', 'contratista_identificacion', 'fecha_suscripcion', 'supervisor', 'numero_rp', 'fecha_rp',
                    'fecha_acta_inicio', 'estado_original', 'usuario_creo_id', 'created_at', 'updated_at',
                    'contratante_nit', 'secop_id_contrato', 'secop_proceso', 'url_secop', 'secop_consultado_at',
                    // Fase 7A: los datos de cierre (con ellos, aviso_cierre).
                    'fecha_terminacion_real', 'fecha_liquidacion', 'valor_liquidado'
                )
                ->where('proyecto', $proyecto->id)
                ->get();
                
            // Cargar anexos para cada contrato
            foreach ($contratos as $contrato) {
                $anexos = DB::table('anexos_contratos')
                    ->select('id', 'descripcion', 'nombre_archivo', 'ruta_archivo', 'fecha')
                    ->where('contrato_id', $contrato->id)
                    ->get();
                $contrato->anexos = $anexos;

                $contrato->avancesFinancieros = DB::table('avance_financiero')
                    ->select('id', 'descripcion', 'fecha_acta', 'valor_facturado', 'amortizacion_50', 'valor_presente_acta', 'porcentaje_ejecutado', 'anexo')
                    ->where('contrato_id', $contrato->id)
                    ->orderBy('fecha_acta', 'desc')
                    ->get();

                $actividades = DB::table('actividades_contrato')
                    ->select('id', 'nombre', 'peso')
                    ->where('contrato_id', $contrato->id)
                    ->get();

                foreach ($actividades as $actividad) {
                    $ultimoAvance = DB::table('actividad_avances')
                        ->where('actividad_id', $actividad->id)
                        ->orderBy('fecha', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                    $actividad->ultimo_avance = $ultimoAvance->porcentaje_ejecucion ?? null;
                    $actividad->fecha_ultimo_avance = $ultimoAvance->fecha ?? null;
                    $actividad->avances = DB::table('actividad_avances')
                        ->select('id', 'fecha', 'porcentaje_ejecucion')
                        ->where('actividad_id', $actividad->id)
                        ->orderBy('fecha', 'asc')
                        ->orderBy('id', 'asc')
                        ->get();
                }

                $contrato->actividades = $actividades;
            }



            $proyecto->contratos = $contratos;

            $proyecto->puntosUbicacion = $this->puntosUbicacion($proyecto->id);
        }

        // El proceso de cada contrato, resumido: una sola consulta para todos los proyectos.
        $todos = $proyectos->flatMap(fn ($proyecto) => $proyecto->contratos);
        app(ContratosService::class)->agregarProcesos($todos);
        // Los datos de cierre que faltan, como en el detalle y en /listarContratos (sin consultas).
        app(ContratosService::class)->agregarAvisoCierre($todos);
        // Fase 7B: desde cuándo está suspendido y si su reinicio previsto venció (una consulta).
        app(ContratosService::class)->agregarAvisoSuspension($todos);
        // Fase 7C: días sin informe de supervisión (una consulta).
        app(ContratosService::class)->agregarAvisoInforme($todos);
        // Fase 8B: obligaciones vencidas y pendientes (una consulta).
        app(ContratosService::class)->agregarAvisoObligaciones($todos);
        // Fase 8A: lo pagado de cada contrato y de cada acta (una consulta para cada cosa).
        app(ContratosService::class)->agregarPagado($todos);
        PagosContrato::agregarPagadoActas($todos);

        return response()->json($proyectos);
    }

    /**
     * Ficha del proyecto: sus datos generales (la fila de GET /proyectos sin sus contratos), el
     * resumen de su expediente (el de GET /expedientes, o null), sus procesos (los de
     * GET /proyectos/{id}/procesos) y sus contratos (los de GET /contratos/buscar?proyecto=id).
     * El id llega como texto: uno de más de 18 cifras no cabe en un entero y tampoco existe.
     */
    public function ficha(string $proyecto, ExpedienteService $expedientes, ProcesosContratacion $procesos, ContratosService $contratos)
    {
        $modelo = preg_match('/^[0-9]{1,18}$/', $proyecto) === 1 ? Proyecto::find((int) $proyecto) : null;
        if ($modelo === null) {
            return response()->json(['mensaje' => 'El proyecto no existe.'], 404);
        }

        $fila = $this->consultaProyectos()->where('proyectos.id', $modelo->id)->first();
        $fila->fuente_ids = DB::table('proyecto_fuentes')->where('proyecto_id', $modelo->id)->pluck('fuente_id')
            ->map(fn ($id) => (int) $id)
            ->values();
        $fila->componentesPresupuesto = $this->componentesPresupuesto($modelo->id);
        $fila->totalPresupuesto = $fila->componentesPresupuesto->sum('valor');
        $fila->puntosUbicacion = $this->puntosUbicacion($modelo->id);

        return response()->json([
            'proyecto' => $fila,
            'expediente' => $expedientes->resumenPorProyecto($modelo->id)[0] ?? null,
            // Los avisos de los procesos se calculan una vez: los contratos reusan los de la lista.
            'procesos' => $procesos->deProyecto($modelo, $resumenes),
            'contratos' => $contratos->buscar(['proyecto' => (string) $modelo->id], $resumenes),
        ]);
    }

    /** Los proyectos con los nombres de su municipio, entidades, fase y estado: las columnas de GET /proyectos. */
    private function consultaProyectos(): Builder
    {
        return DB::table('proyectos')
            ->leftJoin('municipios', 'proyectos.municipio', 'municipios.codigo')
            ->leftJoin('entidades as entidad_presenta', 'proyectos.entidad_presenta', 'entidad_presenta.id')
            ->leftJoin('entidades as entidad_financia', 'proyectos.entidad_financia', 'entidad_financia.id')
            ->leftJoin('fases as fase', 'proyectos.fase', 'fase.id')
            ->leftJoin('estados as estado', 'proyectos.estado', 'estado.id')
            ->select(
                'proyectos.id',
                'proyectos.nombre',
                'proyectos.descripcion',
                'proyectos.municipio',
                'proyectos.fecha_inicio',
                'proyectos.estado',
                'proyectos.fase',
                'proyectos.presupuesto',
                'proyectos.entidad_presenta',
                'proyectos.entidad_financia',
                'proyectos.fuente_financiacion',
                'proyectos.financiacion_por_definir',
                'proyectos.sector',
                'fase.color as color_fase',
                'fase.dashboard as dashboard_fase',
                'estado.color as color_estado',
                'proyectos.progreso',
                DB::raw('municipios.nombre as descripcion_municipio'),
                DB::raw('entidad_presenta.nombre as descripcion_entidad_presenta'),
                DB::raw('entidad_financia.nombre as descripcion_entidad_financia'),
                DB::raw('fase.nombre as descripcion_fase'),
                DB::raw('estado.nombre as descripcion_estado')
            );
    }

    private function componentesPresupuesto(int $proyectoId): Collection
    {
        return DB::table('presupuesto_proyecto')
            ->select('componente', 'valor', 'id',)
            ->where('proyecto', $proyectoId)
            ->get();
    }

    private function puntosUbicacion(int $proyectoId): Collection
    {
        return DB::table('proyecto_ubicaciones')
            ->select('id', 'lat', 'lng')
            ->where('proyecto', $proyectoId)
            ->get();
    }

    public function eventos()
    {
        $eventos = DB::table('eventos')
            ->leftJoin('proyectos', 'eventos.proyecto', 'proyectos.id')
            ->leftJoin('tipo_eventos', 'eventos.tipo_eventos', 'tipo_eventos.id')
            ->leftJoin('prioridades', 'eventos.prioridad', 'prioridades.id')
            ->leftJoin('responsable', 'eventos.responsable', 'responsable.id')
            ->leftJoin('municipios', 'proyectos.municipio', 'municipios.codigo')
            ->select(
                'eventos.id',
                'eventos.titulo',
                'eventos.descripcion',
                'eventos.fecha',
                'eventos.proyecto',
                'eventos.tipo_eventos',
                'eventos.prioridad',
                'eventos.responsable',
                DB::raw('eventos.estado_evento as estado'),
                'tipo_eventos.icono',
                'prioridades.color',
                'prioridades.nombre',
                DB::raw('proyectos.nombre as descripcion_proyecto'),
                DB::raw('municipios.nombre as descripcion_municipio'),
                DB::raw('tipo_eventos.nombre as descripcion_tipo_evento'),
                DB::raw('CONCAT(prioridades.color, " ", prioridades.nombre) as descripcion_prioridad'),
                DB::raw('responsable.nombre as descripcion_responsable')
            )
            ->orderBy('eventos.fecha', 'desc')
            ->get();
        return response()->json($eventos);
    }

    public function municipios()
    {
        $municipios = DB::table('municipios')
            ->select(
                'municipios.nombre',
                'municipios.codigo',
                'departamentos.nombre as departamento',
                'municipios.activo',
                'municipios.id',
                'departamentos.codigo as codigo_departamento'
            )
            ->leftJoin('departamentos', 'municipios.departamento', 'departamentos.codigo')
            ->orderBy('municipios.nombre', 'asc')
            ->get();
        return response()->json($municipios);
    }

    public function estados()
    {
        $estados = DB::table('estados')
            ->select('nombre', 'id', 'color', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($estados);
    }

    public function fases()
    {
        $fases = DB::table('fases')
            ->select('nombre', 'id', 'color', 'activo', 'dashboard')
            ->orderBy('id', 'asc')
            ->get();
        return response()->json($fases);
    }

    public function sectores()
    {
        $sectores = DB::table('sectores')
            ->select('nombre', 'id', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($sectores);
    }

    public function entidades()
    {
        $entidades = DB::table('entidades')
            ->select('nombre', 'id', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($entidades);
    }

    public function departamentos()
    {
        $departamentos = DB::table('departamentos')
            ->select('nombre', 'codigo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($departamentos);
    }

    public function tiposEventos()
    {
        $tiposEventos = DB::table('tipo_eventos')
            ->select('nombre', 'id', 'icono', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($tiposEventos);
    }

    public function prioridades()
    {
        $prioridades = DB::table('prioridades')
            ->select('nombre', 'id', 'color', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($prioridades);
    }

    public function responsables()
    {
        $responsables = DB::table('responsable')
            ->select('nombre', 'id', 'email', 'cargo', 'activo')
            ->orderBy('nombre', 'asc')
            ->get();
        return response()->json($responsables);
    }

    public function activarMunicipio(Request $request)
    {
        $municipio = $request->all();
        if ($municipio['activo']) {
            DB::table('municipios')->where('id', $municipio['id'])->update(['activo' => '0']);
        } else {
            DB::table('municipios')->where('id', $municipio['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Municipio activado correctamente']);
    }

    public function activarEstado(Request $request)
    {
        $estado = $request->all();
        if ($estado['activo']) {
            DB::table('estados')->where('id', $estado['id'])->update(['activo' => '0']);
        } else {
            DB::table('estados')->where('id', $estado['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Estado activado correctamente']);
    }

    public function activarFaseDashboard(Request $request)
    {
        $fase = $request->all();
        if ($fase['dashboard']) {
            DB::table('fases')->where('id', $fase['id'])->update(['dashboard' => '0']);
        } else {
            DB::table('fases')->where('id', $fase['id'])->update(['dashboard' => '1']);
        }
        return response()->json(['success' => 'Fase activada en Dashboard correctamente']);
    }

    public function activarFase(Request $request)
    {
        $fase = $request->all();
        if ($fase['activo']) {
            DB::table('fases')->where('id', $fase['id'])->update(['activo' => '0']);
        } else {
            DB::table('fases')->where('id', $fase['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Fase activada correctamente']);
    }

    public function guardarProyecto(Request $request, ExpedienteService $expedientes, FuentesProyecto $fuentes, ExpedientesContratacion $expedientesContratacion)
    {
        $proyecto = $request->all();
        $proyectoId = $proyecto['id'] ?? null;
        $faseAnterior = null;
        $cambiaSector = false;

        // Antes de la transacción: su catch convertiría una regla incumplida en un 500.
        // Al editar sin enviar fuentes se conservan las que tiene.
        $esNuevo = $proyecto['accion'] == 'Agregar';
        $financiacion = $esNuevo || array_key_exists('fuenteIds', $proyecto) || array_key_exists('financiacionPorDefinir', $proyecto)
            ? $fuentes->validar($proyecto, $esNuevo ? null : (int) $proyectoId)
            : null;
        // Antes de guardar, como la fase: un proyecto "por definir" que pasa a tener fuente
        // crea su expediente. Solo entonces: en cada edición volvería a nacer un borrador que
        // alguien eliminó a propósito.
        $estabaPorDefinir = ! $esNuevo
            && (bool) DB::table('proyectos')->where('id', $proyectoId)->value('financiacion_por_definir');

        DB::beginTransaction();


        try {
            if ($proyecto['accion'] == 'Agregar') {
                $proyectoId = DB::table('proyectos')->insertGetId([
                    'municipio' => $proyecto['municipio'],
                    'nombre' => $proyecto['nombre'],
                    'descripcion' => $proyecto['descripcion'],
                    'fecha_inicio' => $proyecto['fechaInicio'],
                    'estado' => $proyecto['estado'],
                    'fase' => $proyecto['fase'],
                    'presupuesto' => $proyecto['presupuesto'],
                    'entidad_presenta' => $proyecto['entidadPresenta'],
                    'entidad_financia' => $proyecto['entidadFinancia'],
                    'sector' => ($proyecto['sector'] ?? null) ?: null
                ]);

                $fuentes->guardar($proyectoId, $financiacion);

                if (isset($proyecto['componentesPresupuesto']) && count($proyecto['componentesPresupuesto']) > 0) {
                    foreach ($proyecto['componentesPresupuesto'] as $presupuesto) {
                        DB::table('presupuesto_proyecto')->insert([
                            'proyecto' => $proyectoId,
                            'componente' => $presupuesto['descripcionComponente'],
                            'valor' => $presupuesto['valor']
                        ]);
                    }
                }

                if (isset($proyecto['puntosUbicacion']) && count($proyecto['puntosUbicacion']) > 0) {
                    foreach ($proyecto['puntosUbicacion'] as $punto) {
                        DB::table('proyecto_ubicaciones')->insert([
                            'proyecto' => $proyectoId,
                            'lat' => $punto['lat'],
                            'lng' => $punto['lng']
                        ]);
                    }
                }

            } else {
                $faseAnterior = DB::table('proyectos')->where('id', $proyecto['id'])->value('fase');

                DB::table('proyectos')->where('id', $proyecto['id'])->update([
                    'municipio' => $proyecto['municipio'],
                    'nombre' => $proyecto['nombre'],
                    'descripcion' => $proyecto['descripcion'],
                    'fecha_inicio' => $proyecto['fechaInicio'],
                    'estado' => $proyecto['estado'],
                    'fase' => $proyecto['fase'],
                    'presupuesto' => $proyecto['presupuesto'],
                    'entidad_presenta' => $proyecto['entidadPresenta'],
                    'entidad_financia' => $proyecto['entidadFinancia']
                ]);

                if ($financiacion !== null) {
                    $fuentes->guardar((int) $proyecto['id'], $financiacion);
                }

                // Solo si viene en la petición: quien no lo envía no debe borrarlo.
                if (array_key_exists('sector', $proyecto)) {
                    $sectorAnterior = DB::table('proyectos')->where('id', $proyecto['id'])->value('sector');
                    $cambiaSector = (int) ($sectorAnterior ?? 0) !== (int) ($proyecto['sector'] ?: 0);
                    DB::table('proyectos')->where('id', $proyecto['id'])->update(['sector' => $proyecto['sector'] ?: null]);
                }

                DB::table('presupuesto_proyecto')->where('proyecto', $proyecto['id'])->delete();
                if (isset($proyecto['componentesPresupuesto']) && count($proyecto['componentesPresupuesto']) > 0) {
                    foreach ($proyecto['componentesPresupuesto'] as $presupuesto) {
                        DB::table('presupuesto_proyecto')->insert([
                            'proyecto' => $proyecto['id'],
                            'componente' => $presupuesto['descripcionComponente'],
                            'valor' => $presupuesto['valor']
                        ]);
                    }
                }

                DB::table('proyecto_ubicaciones')->where('proyecto', $proyecto['id'])->delete();
                if (isset($proyecto['puntosUbicacion']) && count($proyecto['puntosUbicacion']) > 0) {
                    foreach ($proyecto['puntosUbicacion'] as $punto) {
                        DB::table('proyecto_ubicaciones')->insert([
                            'proyecto' => $proyecto['id'],
                            'lat' => $punto['lat'],
                            'lng' => $punto['lng']
                        ]);
                    }
                }

            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();

        // Después del commit: el proyecto queda guardado pase lo que pase con el expediente.
        $respuesta = ['success' => 'Proyecto guardado correctamente'];
        $guardado = Proyecto::find($proyectoId);
        // Se intenta al darlo de alta, al definir su financiación o al entrar a Formulación;
        // crearAutomatico decide si corresponde: Formulación, alguna fuente y sin expediente.
        if ($guardado && (
            $esNuevo
            || ($estabaPorDefinir && ! $guardado->financiacion_por_definir)
            || $expedientes->entraAFormulacion($guardado, $faseAnterior)
        )) {
            $expedientes->crearAutomatico($guardado, $request->user());
        }
        // Con otro sector, un proceso sin expediente puede tener ahora una sola plantilla de
        // contratación compatible: nace su expediente, sin interrumpir el guardado.
        if ($guardado && $cambiaSector) {
            $expedientesContratacion->crearAutomaticosDeProyecto($guardado->id, $request->user());
        }
        if ($guardado && ! $esNuevo && ($advertencia = $expedientes->advertenciaAlSalirDeFormulacion($guardado, $faseAnterior))) {
            $respuesta['advertencia'] = $advertencia;
        }

        return response()->json($respuesta);
    }

    public function eliminarProyecto(Request $request, ExpedientesContratacion $expedientesContratacion)
    {
        $proyecto = $request->all();
        // Primero los expedientes de contratación: sin ellos, la cascada a los procesos no
        // choca con el restrict de proyectos_expedientes.proceso_id.
        DB::transaction(function () use ($proyecto, $expedientesContratacion) {
            $expedientesContratacion->eliminarDeProyecto((int) $proyecto['id']);
            DB::table('proyectos')->where('id', $proyecto['id'])->delete();
        });
        return response()->json(['success' => 'Proyecto eliminado correctamente']);
    }

    public function eliminarEvento(Request $request)
    {
        $evento = $request->all();
        DB::table('eventos')->where('id', $evento['id'])->delete();
        return response()->json(['success' => 'Evento eliminado correctamente']);
    }

    public function eliminarMunicipio(Request $request)
    {
        $municipio = $request->all();
        DB::table('municipios')->where('id', $municipio['id'])->delete();
        return response()->json(['success' => 'Municipio eliminado correctamente']);
    }

    public function guardarEvento(Request $request)
    {
        $evento = $request->all();
        DB::beginTransaction();
        try {
            if ($evento['accion'] == 'Agregar') {
                DB::table('eventos')->insert([
                    'titulo' => $evento['titulo'],
                    'descripcion' => $evento['descripcion'],
                    'fecha' => $evento['fecha'],
                    'tipo_eventos' => $evento['tipo'],
                    'prioridad' => $evento['prioridad'],
                    'estado' => $evento['estado'],
                    'responsable' => $evento['responsable'],
                    'proyecto' => $evento['proyecto']
                ]);
            } else {
                DB::table('eventos')->where('id', $evento['id'])->update(
                    [
                        'titulo' => $evento['titulo'],
                        'descripcion' => $evento['descripcion'],
                        'fecha' => $evento['fecha'],
                        'tipo_eventos' => $evento['tipo'],
                        'prioridad' => $evento['prioridad'],
                        'estado' => $evento['estado'],
                        'responsable' => $evento['responsable'],
                        'proyecto' => $evento['proyecto']
                    ]
                );
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Evento guardado correctamente']);
    }


    public function guardarMunicipio(Request $request)
    {
        $municipio = $request->all();
        DB::beginTransaction();
        try {
            if ($municipio['accion'] == 'Agregar') {
                DB::table('municipios')->insert([
                    'nombre' => $municipio['nombre'],
                    'codigo' => $municipio['codigo'],
                    'departamento' => $municipio['departamento'],
                    'activo' => $municipio['activo']
                ]);
            } else {
                DB::table('municipios')->where('id', $municipio['id'])->update([
                    'nombre' => $municipio['nombre'],
                    'codigo' => $municipio['codigo'],
                    'departamento' => $municipio['departamento']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Municipio guardado correctamente']);
    }

    public function guardarEstado(Request $request)
    {
        $estado = $request->all();
        DB::beginTransaction();
        try {
            if ($estado['accion'] == 'Agregar') {
                DB::table('estados')->insert([
                    'nombre' => $estado['nombre'],
                    'color' => $estado['color'],
                    'activo' => $estado['activo']
                ]);
            } else {
                DB::table('estados')->where('id', $estado['id'])->update([
                    'nombre' => $estado['nombre'],
                    'color' => $estado['color']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Estado guardado correctamente']);
    }

    public function eliminarEstado(Request $request)
    {
        $estado = $request->all();
        DB::table('estados')->where('id', $estado['id'])->delete();
        return response()->json(['success' => 'Estado eliminado correctamente']);
    }

    public function eliminarFase(Request $request)
    {
        $fase = $request->all();
        DB::table('fases')->where('id', $fase['id'])->delete();
        return response()->json(['success' => 'Fase eliminada correctamente']);
    }

    public function guardarFase(Request $request)
    {
        $fase = $request->all();
        DB::beginTransaction();
        try {
            if ($fase['accion'] == 'Agregar') {
                DB::table('fases')->insert([
                    'nombre' => $fase['nombre'],
                    'color' => $fase['color'],
                    'activo' => $fase['activo']
                ]);
            } else {
                DB::table('fases')->where('id', $fase['id'])->update([
                    'nombre' => $fase['nombre'],
                    'color' => $fase['color']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Fase guardada correctamente']);
    }

    public function guardarTipoEvento(Request $request)
    {
        $tipoEvento = $request->all();
        DB::beginTransaction();
        try {
            if ($tipoEvento['accion'] == 'Agregar') {
                DB::table('tipo_eventos')->insert([
                    'nombre' => $tipoEvento['nombre'],
                    'icono' => $tipoEvento['icono'],
                    'activo' => $tipoEvento['activo']
                ]);
            } else {
                DB::table('tipo_eventos')->where('id', $tipoEvento['id'])->update([
                    'nombre' => $tipoEvento['nombre'],
                    'icono' => $tipoEvento['icono']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Tipo de evento guardado correctamente']);
    }

    function guardarPrioridad(Request $request)
    {
        $prioridad = $request->all();
        DB::beginTransaction();
        try {
            if ($prioridad['accion'] == 'Agregar') {
                DB::table('prioridades')->insert([
                    'nombre' => $prioridad['nombre'],
                    'color' => $prioridad['color'],
                    'activo' => $prioridad['activo']
                ]);
            } else {
                DB::table('prioridades')->where('id', $prioridad['id'])->update([
                    'nombre' => $prioridad['nombre'],
                    'color' => $prioridad['color']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Prioridad guardada correctamente']);

    }

    public function guardarResponsable(Request $request)
    {
        $responsable = $request->all();
        DB::beginTransaction();
        try {
            if ($responsable['accion'] == 'Agregar') {
                DB::table('responsable')->insert([
                    'nombre' => $responsable['nombre'],
                    'email' => $responsable['email'],
                    'cargo' => $responsable['cargo'],
                    'activo' => $responsable['activo']
                ]);
            } else {
                DB::table('responsable')->where('id', $responsable['id'])->update([
                    'nombre' => $responsable['nombre'],
                    'email' => $responsable['email'],
                    'cargo' => $responsable['cargo']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Responsable guardado correctamente']);
    }

    public function eliminarPrioridad(Request $request)
    {
        $prioridad = $request->all();
        DB::table('prioridades')->where('id', $prioridad['id'])->delete();
        return response()->json(['success' => 'Prioridad eliminada correctamente']);
    }

    public function activarTipoEvento(Request $request)
    {
        $tipoEvento = $request->all();
        if ($tipoEvento['activo']) {
            DB::table('tipo_eventos')->where('id', $tipoEvento['id'])->update(['activo' => '0']);
        } else {
            DB::table('tipo_eventos')->where('id', $tipoEvento['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Tipo de evento activado correctamente']);
    }

    public function activarPrioridad(Request $request)
    {
        $prioridad = $request->all();
        if ($prioridad['activo']) {
            DB::table('prioridades')->where('id', $prioridad['id'])->update(['activo' => '0']);
        } else {
            DB::table('prioridades')->where('id', $prioridad['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Prioridad activada correctamente']);
    }

    public function activarResponsable(Request $request)
    {
        $responsable = $request->all();
        if ($responsable['activo']) {
            DB::table('responsable')->where('id', $responsable['id'])->update(['activo' => '0']);
        } else {
            DB::table('responsable')->where('id', $responsable['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Responsable activado correctamente']);
    }

    public function eliminarTipoEvento(Request $request)
    {
        $tipoEvento = $request->all();
        DB::table('tipo_eventos')->where('id', $tipoEvento['id'])->delete();
        return response()->json(['success' => 'Tipo de evento eliminado correctamente']);
    }

    public function eliminarResponsable(Request $request)
    {
        $responsable = $request->all();
        DB::table('responsable')->where('id', $responsable['id'])->delete();
        return response()->json(['success' => 'Responsable eliminado correctamente']);
    }

    public function guardarEntidad(Request $request)
    {
        $entidad = $request->all();
        DB::beginTransaction();
        try {
            if ($entidad['accion'] == 'Agregar') {
                DB::table('entidades')->insert([
                    'nombre' => $entidad['nombre'],
                    'activo' => $entidad['activo']
                ]);
            } else {
                DB::table('entidades')->where('id', $entidad['id'])->update([
                    'nombre' => $entidad['nombre']
                ]);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
        DB::commit();
        return response()->json(['success' => 'Entidad guardada correctamente']);
    }

    public function activarEntidad(Request $request)
    {
        $entidad = $request->all();
        if ($entidad['activo']) {
            DB::table('entidades')->where('id', $entidad['id'])->update(['activo' => '0']);
        } else {
            DB::table('entidades')->where('id', $entidad['id'])->update(['activo' => '1']);
        }
        return response()->json(['success' => 'Entidad activada correctamente']);
    }

    public function eliminarEntidad(Request $request)
    {
        $entidad = $request->all();
        DB::table('entidades')->where('id', $entidad['id'])->delete();
        return response()->json(['success' => 'Entidad eliminada correctamente']);
    }

    public function subirAnexo(Request $request)
    {
        try {
            if ($request->hasFile('archivo')) {
                $archivo = $request->file('archivo');
                $descripcion = $request->input('descripcion');
                
                // Validar el archivo
                $request->validate([
                    'archivo' => self::REGLA_ARCHIVO, // 10MB máximo
                    'descripcion' => 'required|string|max:255'
                ], self::mensajesArchivo());

                // Generar nombre único para el archivo, con la extensión de la lista blanca
                $nombreArchivo = time() . '_' . uniqid() . '.' . strtolower($archivo->getClientOriginalExtension());
                
                // Crear directorio si no existe
                $directorio = 'anexos_contratos';
                $rutaCompleta = public_path($directorio);
                if (!file_exists($rutaCompleta)) {
                    mkdir($rutaCompleta, 0755, true);
                }
                
                // Mover el archivo al directorio
                $archivo->move($rutaCompleta, $nombreArchivo);
                
                // Ruta relativa para guardar en la base de datos
                $rutaArchivo = $directorio . '/' . $nombreArchivo;
                
                return response()->json([
                    'success' => true,
                    'ruta' => $rutaArchivo,
                    'nombre_original' => $archivo->getClientOriginalName(),
                    'mensaje' => 'Archivo subido correctamente'
                ]);
            }
            
            return response()->json([
                'success' => false,
                'mensaje' => 'No se encontró ningún archivo'
            ], 400);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al subir el archivo: ' . $e->getMessage()
            ], 500);
        }
    }

    public function eliminarAnexo(Request $request)
    {
        try {
            $anexoId = $request->input('id');
            
            // Obtener información del anexo
            $anexo = DB::table('anexos_contratos')->where('id', $anexoId)->first();
            
            if (!$anexo) {
                return response()->json([
                    'success' => false,
                    'mensaje' => 'Anexo no encontrado'
                ], 404);
            }
            
            // Eliminar archivo físico
            $rutaCompleta = public_path($anexo->ruta_archivo);
            if (file_exists($rutaCompleta)) {
                unlink($rutaCompleta);
            }
            
            // Eliminar registro de la base de datos
            DB::table('anexos_contratos')->where('id', $anexoId)->delete();
            
            return response()->json([
                'success' => true,
                'mensaje' => 'Anexo eliminado correctamente'
            ]);
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'mensaje' => 'Error al eliminar el anexo: ' . $e->getMessage()
            ], 500);
        }
    }

    public function guardarActaFinanciera(Request $request)
    {
        $data = $request->all();

        $nullableDate = fn ($value) => ($value === '' || $value === null) ? null : $value;
        $nullableDecimal = fn ($value) => ($value === '' || $value === null) ? null : (float) $value;
        $nullableInt = fn ($value) => ($value === '' || $value === null) ? null : (int) $value;
        $nullableString = fn ($value) => ($value === '' || $value === null) ? null : $value;

        try {
            $id = DB::table('avance_financiero')->insertGetId([
                'contrato_id' => $data['contrato_id'],
                'descripcion' => $nullableString($data['descripcion'] ?? null),
                'fecha_acta' => $nullableDate($data['fecha_acta'] ?? null),
                'valor_facturado' => $nullableDecimal($data['valor_facturado'] ?? null),
                'amortizacion_50' => $nullableDecimal($data['amortizacion_50'] ?? null),
                'valor_presente_acta' => $nullableDecimal($data['valor_presente_acta'] ?? null),
                'porcentaje_ejecutado' => $nullableDecimal($data['porcentaje_ejecutado'] ?? null),
                'anexo' => $nullableString($data['anexo'] ?? null),
            ]);

            return response()->json(['success' => true, 'id' => $id]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => $e->getMessage()], 500);
        }
    }

    public function eliminarActaFinanciera(Request $request)
    {
        try {
            $actaId = $request->input('id');
            // Con el acta bloqueada: un pago que se registre a la vez espera y luego no la encuentra,
            // o termina antes y aquí se cuenta (fase 8A: un acta con pagos no se elimina).
            $resultado = DB::transaction(function () use ($actaId) {
                $acta = DB::table('avance_financiero')->where('id', $actaId)->lockForUpdate()->first();
                if (!$acta) {
                    return 'no_existe';
                }
                if (DB::table('pagos_contrato')->where('acta_id', $acta->id)->exists()) {
                    return 'con_pagos';
                }
                DB::table('avance_financiero')->where('id', $acta->id)->delete();

                return $acta;
            });

            if ($resultado === 'no_existe') {
                return response()->json(['success' => false, 'mensaje' => 'Acta no encontrada'], 404);
            }
            if ($resultado === 'con_pagos') {
                return response()->json(['success' => false, 'mensaje' => 'El acta tiene pagos registrados: elimínalos primero.'], 422);
            }

            // El archivo, solo cuando la fila ya no está.
            if ($resultado->anexo) {
                $rutaCompleta = public_path($resultado->anexo);
                if (file_exists($rutaCompleta)) {
                    unlink($rutaCompleta);
                }
            }

            return response()->json(['success' => true, 'mensaje' => 'Acta eliminada correctamente']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => 'Error al eliminar el acta: ' . $e->getMessage()], 500);
        }
    }

    public function subirActa(Request $request)
    {
        try {
            if ($request->hasFile('archivo')) {
                $archivo = $request->file('archivo');

                $request->validate([
                    'archivo' => self::REGLA_ARCHIVO,
                ], self::mensajesArchivo());

                $nombreArchivo = time() . '_' . uniqid() . '.' . strtolower($archivo->getClientOriginalExtension());

                $directorio = 'actas_avance';
                $rutaCompleta = public_path($directorio);
                if (!file_exists($rutaCompleta)) {
                    mkdir($rutaCompleta, 0755, true);
                }

                $archivo->move($rutaCompleta, $nombreArchivo);
                $rutaArchivo = $directorio . '/' . $nombreArchivo;

                return response()->json([
                    'success' => true,
                    'ruta' => $rutaArchivo,
                    'nombre_original' => $archivo->getClientOriginalName(),
                    'mensaje' => 'Archivo subido correctamente'
                ]);
            }

            return response()->json(['success' => false, 'mensaje' => 'No se encontró ningún archivo'], 400);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => 'Error al subir el archivo: ' . $e->getMessage()], 500);
        }
    }

    public function guardarActividad(Request $request)
    {
        $data = $request->all();

        try {
            if (isset($data['id']) && $data['id']) {
                DB::table('actividades_contrato')->where('id', $data['id'])->update([
                    'nombre' => $data['nombre'],
                    'peso' => (int) $data['peso'],
                ]);
                $id = $data['id'];
            } else {
                $id = DB::table('actividades_contrato')->insertGetId([
                    'contrato_id' => $data['contrato_id'],
                    'nombre' => $data['nombre'],
                    'peso' => (int) $data['peso'],
                ]);
            }
            // El avance físico del contrato sigue a sus actividades.
            $contratoId = (int) DB::table('actividades_contrato')->where('id', $id)->value('contrato_id');
            $avance = app(ContratosService::class)->recalcularAvanceFisico($contratoId);

            return response()->json(['success' => true, 'id' => $id, 'avance_fisico' => $avance]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => $e->getMessage()], 500);
        }
    }

    public function eliminarActividad(Request $request)
    {
        try {
            $actividadId = $request->input('id');
            $actividad = DB::table('actividades_contrato')->where('id', $actividadId)->first();

            if (!$actividad) {
                return response()->json(['success' => false, 'mensaje' => 'Actividad no encontrada'], 404);
            }

            DB::table('actividades_contrato')->where('id', $actividadId)->delete();
            $avance = app(ContratosService::class)->recalcularAvanceFisico((int) $actividad->contrato_id);

            return response()->json(['success' => true, 'mensaje' => 'Actividad eliminada correctamente', 'avance_fisico' => $avance]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => 'Error al eliminar la actividad: ' . $e->getMessage()], 500);
        }
    }

    public function registrarAvanceActividad(Request $request)
    {
        $data = $request->all();

        try {
            DB::table('actividad_avances')->insert([
                'actividad_id' => $data['actividad_id'],
                'fecha' => $data['fecha'],
                'porcentaje_ejecucion' => (int) $data['porcentaje_ejecucion'],
            ]);
            $contratoId = (int) DB::table('actividades_contrato')->where('id', $data['actividad_id'])->value('contrato_id');
            $avance = app(ContratosService::class)->recalcularAvanceFisico($contratoId);

            return response()->json(['success' => true, 'avance_fisico' => $avance]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'mensaje' => $e->getMessage()], 500);
        }
    }

    /**
     * Registra una modificación (otrosí) y recalcula el valor y la fecha fin
     * vigentes del contrato desde su base inmutable + historial completo.
     * Las suspensiones no se registran aquí (fase 7B): las registra «Suspender».
     */
    public function guardarModificacionContrato(Request $request)
    {
        $data = $request->all();
        $contratoId = $data['contrato_id'];

        if (($data['tipo'] ?? null) === ModificacionContrato::SUSPENSION) {
            throw ValidationException::withMessages(['tipo' => SuspensionContratos::POR_FORMULARIO]);
        }

        $nullableDecimal = fn ($v) => ($v === '' || $v === null) ? null : $v;
        $nullableInt = fn ($v) => ($v === '' || $v === null) ? null : (int) $v;

        DB::beginTransaction();
        try {
            // Con el contrato bloqueado, un reinicio que corre a la vez espera (o termina antes) y
            // el recálculo de aquí no pisa la fecha fin que dejó.
            Contrato::query()->whereKey($contratoId)->lockForUpdate()->firstOrFail();
            DB::table('modificaciones_contrato')->insert([
                'contrato_id' => $contratoId,
                'numero_otrosi' => $data['numero_otrosi'] ?? null,
                'tipo' => $data['tipo'],
                'valor_adicion' => $nullableDecimal($data['valor_adicion'] ?? null),
                'dias_prorroga' => $nullableInt($data['dias_prorroga'] ?? null),
                'fecha_modificacion' => $data['fecha_modificacion'],
                'justificacion' => $data['justificacion'] ?? null,
            ]);

            $resumen = $this->recalcularContrato($contratoId);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json([
            'success' => 'Modificación registrada correctamente',
            'resumen' => $resumen,
        ]);
    }

    /**
     * Elimina una modificación (otrosí) y recalcula el contrato afectado. Una suspensión la
     * elimina SuspensionContratos (con `actualizado`, solo la última, y devuelve el estado si
     * estaba abierta).
     */
    public function eliminarModificacionContrato(Request $request, SuspensionContratos $suspensiones)
    {
        $id = $request->input('id');

        $suspension = DB::table('modificaciones_contrato')->where('id', $id)->where('tipo', ModificacionContrato::SUSPENSION)->first();
        if ($suspension !== null) {
            // Una suspensión cambia el estado y la fecha fin: trae la versión del contrato (409).
            $datos = $request->validate(['actualizado' => ContratoController::VERSION], ContratoController::MENSAJES_VERSION);
            $resumen = $suspensiones->eliminar((int) $suspension->id, (int) $suspension->contrato_id, $datos['actualizado'], $request->user());

            return response()->json([
                'success' => 'Modificación eliminada correctamente',
                'resumen' => $resumen,
            ]);
        }

        DB::beginTransaction();
        try {
            $mod = DB::table('modificaciones_contrato')->where('id', $id)->first();
            if (! $mod) {
                DB::rollBack();
                return response()->json(['error' => 'Modificación no encontrada'], 404);
            }

            $contratoId = $mod->contrato_id;
            // Como al registrar: el contrato bloqueado antes de borrar y recalcular.
            Contrato::query()->whereKey($contratoId)->lockForUpdate()->firstOrFail();
            DB::table('modificaciones_contrato')->where('id', $id)->delete();

            $resumen = $this->recalcularContrato($contratoId);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json([
            'success' => 'Modificación eliminada correctamente',
            'resumen' => $resumen,
        ]);
    }

    /** Recalcula el valor y la fecha fin vigentes del contrato: ContratosService::recalcular(). */
    private function recalcularContrato($contratoId): array
    {
        return app(ContratosService::class)->recalcular(Contrato::findOrFail($contratoId));
    }

    public function listarContratos(Request $request)
    {
        $proyecto = $request->all();
        $contratos = DB::table('contratos')->where('proyecto', $proyecto['proyecto'])->get();
        // Con lo que avisa el proceso de cada contrato y los datos de cierre que faltan, como en el detalle.
        app(ContratosService::class)->agregarProcesos($contratos, true);
        app(ContratosService::class)->agregarAvisoCierre($contratos);
        app(ContratosService::class)->agregarAvisoSuspension($contratos);
        app(ContratosService::class)->agregarAvisoInforme($contratos);
        app(ContratosService::class)->agregarAvisoObligaciones($contratos);
        app(ContratosService::class)->agregarPagado($contratos);
        app(ContratosService::class)->agregarDetalle($contratos);

        return response()->json($contratos);
    }
}
