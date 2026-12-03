// Lógica de presentación de las obligaciones de un contrato (fase 8B): el formulario del diálogo,
// lo que se envía a POST /contratos/{id}/obligaciones y /obligaciones-contrato/{id}, los errores
// locales (los mismos mensajes que ObligacionContratoController y ObligacionesContrato), el orden,
// el resumen, los filtros de la lista y los textos del aviso `aviso_obligaciones`.
// Funciones puras, probadas en obligacionesContrato.test.js. Las obligaciones no tienen peso: nada
// de aquí toca el avance físico ni el financiero.

import { textoFecha } from './contratacion';
import { resumenRecortado } from './informesSupervision';

/** Los tipos de ObligacionContrato::TIPOS con sus etiquetas (el test lo comprueba). */
export const TIPOS_OBLIGACION = [
    ['general', 'General'],
    ['especifica', 'Específica'],
];

/** Los estados de ObligacionContrato::ESTADOS con sus etiquetas (el test lo comprueba). */
export const ESTADOS_OBLIGACION = [
    ['pendiente', 'Pendiente'],
    ['cumplida', 'Cumplida'],
    ['no_aplica', 'No aplica'],
];

const PENDIENTE = 'pendiente';
const CUMPLIDA = 'cumplida';
const NO_APLICA = 'no_aplica';

const etiqueta = (lista, valor) => lista.find(([v]) => v === valor)?.[1] ?? (valor || '—');
export const etiquetaTipoObligacion = (valor) => etiqueta(TIPOS_OBLIGACION, valor);
export const etiquetaEstadoObligacion = (valor) => etiqueta(ESTADOS_OBLIGACION, valor);

/** Los campos del diálogo, con los nombres de la API, en su orden (para el foco del primer error). */
export const CAMPOS_OBLIGACION = ['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'archivo'];

const MAXIMO_DESCRIPCION = 5000;
const MAXIMO_OBSERVACION = 2000;
// Como los informes y los pagos (ArchivosEnCarpeta): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de ObligacionContratoController y ObligacionesContrato (el test los compara). */
export const MENSAJES_OBLIGACION = {
    sinTipo: 'Elige el tipo de obligación.',
    sinDescripcion: 'Escribe la obligación.',
    descripcionLarga: `La obligación admite hasta ${MAXIMO_DESCRIPCION} caracteres.`,
    sinEstado: 'Elige el estado de la obligación.',
    sinCumplimiento: 'Escribe cuándo se cumplió.',
    cumplimientoFuturo: 'La fecha de cumplimiento no puede ser posterior a hoy.',
    sinObservacion: 'Explica por qué no aplica.',
    observacionLarga: `La observación admite hasta ${MAXIMO_OBSERVACION} caracteres.`,
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

/** La nota visible de la pestaña. */
export const NOTA_SIN_PESO = 'Las obligaciones no tienen peso: no cambian el avance físico, que se mide con las actividades.';

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
// Las fechas pueden traer la hora: el input date quiere el día.
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

/** El formulario de una obligación nueva: pendiente, sin tipo elegido ni fechas. */
export const obligacionVacia = () => ({
    tipo: '',
    descripcion: '',
    fecha_limite: '',
    estado: PENDIENTE,
    fecha_cumplimiento: '',
    observacion: '',
    archivo: null,
    quitar_archivo: false,
});

/**
 * El formulario del diálogo: el de una obligación de la API para editarla, o uno vacío sin
 * `obligacion`. Con `marcarCumplida` (el botón rápido de la lista) empieza en cumplida y con la
 * fecha de cumplimiento de `hoy`.
 */
export const formularioObligacion = (obligacion, hoy, { marcarCumplida = false } = {}) => {
    if (!obligacion) return obligacionVacia();
    const formulario = {
        tipo: texto(obligacion.tipo),
        descripcion: texto(obligacion.descripcion),
        fecha_limite: comoFecha(obligacion.fecha_limite),
        estado: texto(obligacion.estado) || PENDIENTE,
        fecha_cumplimiento: comoFecha(obligacion.fecha_cumplimiento),
        observacion: texto(obligacion.observacion),
        archivo: null,
        quitar_archivo: false,
    };
    return marcarCumplida ? cambiarEstadoObligacion(formulario, CUMPLIDA, hoy) : formulario;
};

/**
 * Cambia el estado del formulario. Al pasar a cumplida sin fecha de cumplimiento, propone `hoy`;
 * con otro estado la fecha se conserva en el formulario (por si vuelve a cumplida) pero no se envía.
 */
export const cambiarEstadoObligacion = (formulario, estado, hoy) => ({
    ...formulario,
    estado,
    fecha_cumplimiento: estado === CUMPLIDA && vacio(formulario?.fecha_cumplimiento) ? comoFecha(hoy) : formulario?.fecha_cumplimiento ?? '',
});

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación. La fecha límite puede ser pasada o futura. La de
 * cumplimiento solo cuenta con estado cumplida (con otro no se envía).
 */
export const erroresObligacion = (formulario, hoy) => {
    const estado = formulario?.estado;
    const descripcion = recortado(formulario?.descripcion);
    let errorDescripcion = null;
    if (!descripcion) errorDescripcion = MENSAJES_OBLIGACION.sinDescripcion;
    else if (descripcion.length > MAXIMO_DESCRIPCION) errorDescripcion = MENSAJES_OBLIGACION.descripcionLarga;
    let errorCumplimiento = null;
    if (estado === CUMPLIDA) {
        const cumplimiento = comoFecha(formulario?.fecha_cumplimiento);
        if (!cumplimiento) errorCumplimiento = MENSAJES_OBLIGACION.sinCumplimiento;
        else if (cumplimiento > hoy) errorCumplimiento = MENSAJES_OBLIGACION.cumplimientoFuturo;
    }
    const observacion = recortado(formulario?.observacion);
    let errorObservacion = null;
    if (observacion.length > MAXIMO_OBSERVACION) errorObservacion = MENSAJES_OBLIGACION.observacionLarga;
    else if (estado === NO_APLICA && !observacion) errorObservacion = MENSAJES_OBLIGACION.sinObservacion;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_OBLIGACION.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_OBLIGACION.archivoGrande;
    }
    return sinNulos({
        tipo: TIPOS_OBLIGACION.some(([v]) => v === formulario?.tipo) ? null : MENSAJES_OBLIGACION.sinTipo,
        descripcion: errorDescripcion,
        estado: ESTADOS_OBLIGACION.some(([v]) => v === estado) ? null : MENSAJES_OBLIGACION.sinEstado,
        fecha_cumplimiento: errorCumplimiento,
        observacion: errorObservacion,
        archivo: errorArchivo,
    });
};

/**
 * Los campos que se envían, como objeto. La fecha de cumplimiento va solo con estado cumplida (con
 * otro el servidor la guarda null). Al editar (con `obligacion`): además la versión (`actualizado`,
 * su `updated_at`) y `quitar_archivo` ('1' solo si se quita sin elegir otro: uno nuevo ya
 * reemplaza al anterior). El archivo va solo si se eligió uno.
 */
export const camposParaEnviar = (formulario, obligacion = null) => {
    const campos = {
        tipo: texto(formulario?.tipo),
        descripcion: recortado(formulario?.descripcion),
        fecha_limite: comoFecha(formulario?.fecha_limite),
        estado: texto(formulario?.estado),
        observacion: recortado(formulario?.observacion),
    };
    if (campos.estado === CUMPLIDA) campos.fecha_cumplimiento = comoFecha(formulario?.fecha_cumplimiento);
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (obligacion) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = obligacion.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar. */
export const datosObligacion = (formulario, obligacion = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, obligacion)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

/** Pendiente con fecha límite anterior a `hoy` (la de hoy todavía no vence), como ObligacionesContrato::esVencida. */
export const esVencida = (obligacion, hoy) => {
    const limite = comoFecha(obligacion?.fecha_limite);
    return obligacion?.estado === PENDIENTE && limite !== '' && limite < hoy;
};

// La marca de la API si la trae; si no, por la fecha.
const vencida = (obligacion, hoy) => (typeof obligacion?.vencida === 'boolean' ? obligacion.vencida : esVencida(obligacion, hoy));

const comparar = (a, b) => (a < b ? -1 : a > b ? 1 : 0);

/**
 * El orden de la lista, como la API: primero las pendientes por fecha límite (las que no tienen al
 * final; a igual fecha, por id), luego las cumplidas y las que no aplican, de la última actualizada
 * a la primera. No cambia la lista recibida.
 */
export const ordenarObligaciones = (lista) => {
    const todas = Array.isArray(lista) ? lista : [];
    const pendientes = todas.filter((o) => o.estado === PENDIENTE).sort((a, b) => {
        const fa = comoFecha(a.fecha_limite);
        const fb = comoFecha(b.fecha_limite);
        if (!fa !== !fb) return fa ? -1 : 1;
        return comparar(fa, fb) || comparar(a.id, b.id);
    });
    const cerradas = todas.filter((o) => o.estado !== PENDIENTE)
        .sort((a, b) => comparar(texto(b.updated_at), texto(a.updated_at)) || comparar(b.id, a.id));
    return [...pendientes, ...cerradas];
};

/**
 * El resumen de una lista, como el de la API: {total, pendientes, cumplidas, no_aplica, vencidas}.
 * Las vencidas, por la marca de la API si la trae (en un contrato anulado o liquidado, ninguna).
 */
export const resumenObligaciones = (lista, hoy) => {
    const resumen = { total: 0, pendientes: 0, cumplidas: 0, no_aplica: 0, vencidas: 0 };
    (Array.isArray(lista) ? lista : []).forEach((o) => {
        resumen.total += 1;
        if (o.estado === PENDIENTE) resumen.pendientes += 1;
        else if (o.estado === CUMPLIDA) resumen.cumplidas += 1;
        else if (o.estado === NO_APLICA) resumen.no_aplica += 1;
        if (vencida(o, hoy)) resumen.vencidas += 1;
    });
    return resumen;
};

/** Los filtros de la lista: el valor y su etiqueta. 'vencidas' es un subconjunto de las pendientes. */
export const FILTROS_OBLIGACIONES = [
    ['todas', 'Todas'],
    ['pendiente', 'Pendientes'],
    ['vencidas', 'Vencidas'],
    ['cumplida', 'Cumplidas'],
    ['no_aplica', 'No aplica'],
];

const CLAVE_RESUMEN = { todas: 'total', pendiente: 'pendientes', vencidas: 'vencidas', cumplida: 'cumplidas', no_aplica: 'no_aplica' };

/** La etiqueta de un filtro con su cantidad del resumen: "Pendientes (4)"; sin resumen, sin cantidad. */
export const textoFiltroObligaciones = (filtro, resumen) => {
    const nombre = etiqueta(FILTROS_OBLIGACIONES, filtro);
    const cantidad = resumen?.[CLAVE_RESUMEN[filtro]];
    return Number.isFinite(Number(cantidad)) && cantidad !== null && cantidad !== undefined ? `${nombre} (${Number(cantidad)})` : nombre;
};

/** Las obligaciones de la lista que pasan el filtro, en el mismo orden. */
export const filtrarObligaciones = (lista, filtro, hoy) => {
    const todas = Array.isArray(lista) ? lista : [];
    if (filtro === 'vencidas') return todas.filter((o) => vencida(o, hoy));
    if (!filtro || filtro === 'todas') return todas;
    return todas.filter((o) => o.estado === filtro);
};

/**
 * La fecha que se muestra en cada obligación: "Venció el 20/11/2026" (pendiente vencida), "Vence
 * hoy", "Vence el 10/12/2026", "Cumplida el 25/11/2026", "Fecha límite: 20/11/2026" (no aplica, o
 * pendiente con la fecha pasada en un contrato anulado o liquidado, que no la cuenta como vencida) o
 * "Sin fecha límite".
 */
export const textoFechaObligacion = (obligacion, hoy) => {
    const limite = comoFecha(obligacion?.fecha_limite);
    if (obligacion?.estado === CUMPLIDA && !vacio(obligacion.fecha_cumplimiento)) return `Cumplida el ${textoFecha(obligacion.fecha_cumplimiento)}`;
    if (!limite) return 'Sin fecha límite';
    if (obligacion?.estado !== PENDIENTE) return `Fecha límite: ${textoFecha(limite)}`;
    if (vencida(obligacion, hoy)) return `Venció el ${textoFecha(limite)}`;
    if (limite < hoy) return `Fecha límite: ${textoFecha(limite)}`;
    if (limite === hoy) return 'Vence hoy';
    return `Vence el ${textoFecha(limite)}`;
};

const cantidadVencidas = (aviso) => {
    const n = Number(aviso?.vencidas);
    return Number.isFinite(n) && n > 0 ? n : 0;
};
const obligacionesVencidas = (n) => (n === 1 ? '1 obligación vencida' : `${n} obligaciones vencidas`);

/** El chip de las listas (`aviso_obligaciones` de la API): "2 obligaciones vencidas"; null sin aviso. */
export const textoAvisoObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    return n ? obligacionesVencidas(n) : null;
};

/**
 * La franja de la información del contrato: "2 obligaciones vencidas: la más antigua venció el
 * 05/11/2026" ("1 obligación vencida: venció el …" con una sola); null sin aviso.
 */
export const textoFranjaObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    if (!n) return null;
    if (vacio(aviso.proxima_vencida)) return obligacionesVencidas(n);
    const cuando = `venció el ${textoFecha(aviso.proxima_vencida)}`;
    return `${obligacionesVencidas(n)}: ${n === 1 ? cuando : `la más antigua ${cuando}`}`;
};

const total = (resumen) => (resumen && Number.isFinite(Number(resumen.total)) ? Number(resumen.total) : null);
const cuantasPendientes = (pendientes) => {
    const n = Number(pendientes);
    return pendientes !== null && pendientes !== undefined && Number.isFinite(n) && n > 0 ? n : 0;
};
const pendientesTexto = (n) => (n === 1 ? '1 pendiente' : `${n} pendientes`);
const vencidasTexto = (n) => (n === 1 ? '1 vencida' : `${n} vencidas`);

/**
 * La etiqueta de la pestaña: "Obligaciones (5)" con el total del resumen; mientras la lista no
 * carga, "Obligaciones (2 pendientes)" con las `obligaciones_pendientes` del contrato; sin nada,
 * "Obligaciones".
 */
export const textoPestanaObligaciones = (resumen, pendientes = null) => {
    const n = total(resumen);
    if (n !== null) return `Obligaciones (${n})`;
    const p = cuantasPendientes(pendientes);
    return p ? `Obligaciones (${pendientesTexto(p)})` : 'Obligaciones';
};

/**
 * El indicador de vencidas junto a la pestaña: "2 vencidas" según el resumen de la lista o, si aún
 * no cargó, según el aviso del contrato; null sin vencidas.
 */
export const textoVencidasPestana = (resumen, aviso = null) => {
    const n = resumen ? cantidadVencidas(resumen) : cantidadVencidas(aviso);
    return n ? vencidasTexto(n) : null;
};

/**
 * El nombre accesible de la pestaña, con el número y el indicador separados: "Obligaciones, 3 en
 * total, 2 vencidas"; mientras la lista no carga, "Obligaciones, 2 pendientes, 1 vencida" (con las
 * pendientes y el aviso del contrato).
 */
export const etiquetaPestanaObligaciones = (resumen, pendientes = null, aviso = null) => {
    const partes = ['Obligaciones'];
    const n = total(resumen);
    if (n !== null) partes.push(`${n} en total`);
    else if (cuantasPendientes(pendientes)) partes.push(pendientesTexto(cuantasPendientes(pendientes)));
    const vencidas = textoVencidasPestana(resumen, aviso);
    if (vencidas) partes.push(vencidas);
    return partes.join(', ');
};

/** La ayuda de la franja, en singular con una sola vencida; null sin aviso. */
export const ayudaFranjaObligaciones = (aviso) => {
    const n = cantidadVencidas(aviso);
    if (!n) return null;
    return n === 1
        ? 'Revísala en la pestaña «Obligaciones»: márcala cumplida o explica por qué no aplica.'
        : 'Revísalas en la pestaña «Obligaciones»: márcalas cumplidas o explica por qué no aplican.';
};

/** El nombre accesible de una acción de la fila: "Editar obligación: «Afiliar al personal…»". */
export const etiquetaAccionObligacion = (accion, obligacion) => {
    const corta = resumenRecortado(obligacion?.descripcion ?? '', 60).texto;
    return corta ? `${accion}: «${corta}»` : accion;
};

/**
 * El filtro de la lista tras agregar o editar: el activo si la obligación guardada lo pasa; si no,
 * "todas", para que se vea lo que se acaba de guardar.
 */
export const filtroTrasGuardar = (filtro, obligacion, hoy) => {
    if (!obligacion || !filtro || filtro === 'todas') return filtro || 'todas';
    return filtrarObligaciones([obligacion], filtro, hoy).length ? filtro : 'todas';
};

/**
 * El contrato abierto tras registrar, editar o eliminar una obligación: toma el
 * `aviso_obligaciones` de la respuesta y las pendientes de su resumen. La versión no cambia (una
 * obligación no toca el `updated_at` del contrato).
 */
export const contratoTrasObligacion = (abierto, aviso, resumen) => ({
    ...abierto,
    aviso_obligaciones: aviso ?? null,
    obligaciones_pendientes: resumen && Number.isFinite(Number(resumen.pendientes)) ? Number(resumen.pendientes) : abierto?.obligaciones_pendientes,
});

/**
 * Lo que trae GET /contratos/{id}/obligaciones para el contrato abierto: `aviso_obligaciones` y
 * `obligaciones_pendientes`; null si la respuesta no los trae.
 */
export const datosContratoDeObligaciones = (data) => {
    if (!data || typeof data !== 'object' || !('aviso_obligaciones' in data || 'obligaciones_pendientes' in data)) return null;
    return {
        aviso_obligaciones: data.aviso_obligaciones ?? null,
        obligaciones_pendientes: Number(data.obligaciones_pendientes) || 0,
    };
};

const avisoComparable = (aviso) => (aviso ? `${cantidadVencidas(aviso)}|${aviso.proxima_vencida ?? ''}` : '');

/** Si `datos` (de datosContratoDeObligaciones) cambia el aviso o las pendientes del contrato abierto. */
export const cambianObligacionesContrato = (abierto, datos) => {
    if (!abierto || !datos) return false;
    return avisoComparable(abierto.aviso_obligaciones) !== avisoComparable(datos.aviso_obligaciones)
        || (Number(abierto.obligaciones_pendientes) || 0) !== datos.obligaciones_pendientes;
};

/** El contrato abierto con `datos` (de datosContratoDeObligaciones); la versión no cambia. */
export const contratoConObligaciones = (abierto, datos) => (datos ? { ...abierto, ...datos } : abierto);

/**
 * Editar una obligación que otra persona eliminó entretanto responde 404 ("La obligación no
 * existe."): el diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esObligacionInexistente = (error) => error?.response?.status === 404;
