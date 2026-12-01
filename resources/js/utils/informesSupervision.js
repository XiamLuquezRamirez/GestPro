// Lógica de presentación de los informes de supervisión de un contrato (fase 7C): el formulario
// del diálogo, lo que se envía a POST /contratos/{id}/informes y /informes-supervision/{id}, los
// errores locales (los mismos mensajes que InformeSupervisionController e InformesSupervision) y
// los textos de la lista y del aviso `aviso_informe`.
// Funciones puras, probadas en informesSupervision.test.js. Van aparte de contratos.js, que ya
// reúne el formulario del contrato y sus otras pestañas.

import { textoFecha } from './contratacion';

/** Quién presenta el informe: los valores de InformeSupervision::PRESENTADORES (el test lo comprueba). */
export const PRESENTADORES = [
    ['supervisor', 'Supervisor'],
    ['interventoria', 'Interventoría'],
];

export const etiquetaPresentadoPor = (valor) => PRESENTADORES.find(([v]) => v === valor)?.[1] ?? (valor || '—');

/** Los campos del diálogo, con los nombres de la API, en su orden (para el foco del primer error). */
export const CAMPOS_INFORME = ['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen', 'archivo'];

const MAXIMO_NUMERO = 50;
const MAXIMO_RESUMEN = 5000;
// Como los anexos (ProyectoController::subirAnexo): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de InformeSupervisionController e InformesSupervision (el test los compara). */
export const MENSAJES_INFORME = {
    sinDesde: 'Escribe el inicio del periodo.',
    sinHasta: 'Escribe el fin del periodo.',
    sinPresentacion: 'Escribe la fecha de presentación.',
    sinPresentadoPor: 'Elige quién presenta el informe.',
    sinResumen: 'Escribe el resumen del informe.',
    resumenLargo: `El resumen admite hasta ${MAXIMO_RESUMEN} caracteres.`,
    numeroLargo: `El número del informe admite hasta ${MAXIMO_NUMERO} caracteres.`,
    periodoInvertido: 'El periodo debe terminar después de empezar.',
    presentacionFutura: 'La fecha de presentación no puede ser posterior a hoy.',
    presentacionAntesDelPeriodo: 'La fecha de presentación no puede ser anterior al inicio del periodo.',
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
// Las fechas pueden traer la hora: el input date quiere el día.
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

/**
 * El formulario de un informe nuevo: la fecha de presentación empieza en `hoy` (año-mes-día en la
 * zona de contratación). `archivo` es el File elegido (null: ninguno nuevo) y `quitar_archivo`,
 * si se quita el que ya tiene.
 */
export const informeVacio = (hoy) => ({
    numero: '',
    periodo_desde: '',
    periodo_hasta: '',
    fecha_presentacion: comoFecha(hoy),
    presentado_por: '',
    resumen: '',
    archivo: null,
    quitar_archivo: false,
});

/** El formulario del diálogo: el de un informe de la API para editarlo, o uno vacío sin `informe`. */
export const formularioInforme = (informe, hoy) => {
    if (!informe) return informeVacio(hoy);
    return {
        numero: texto(informe.numero),
        periodo_desde: comoFecha(informe.periodo_desde),
        periodo_hasta: comoFecha(informe.periodo_hasta),
        fecha_presentacion: comoFecha(informe.fecha_presentacion),
        presentado_por: texto(informe.presentado_por),
        resumen: texto(informe.resumen),
        archivo: null,
        quitar_archivo: false,
    };
};

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación. El orden de las reglas de la fecha de presentación
 * es el del servidor: primero la futura, luego la anterior al periodo.
 */
export const erroresInforme = (formulario, hoy) => {
    const desde = comoFecha(formulario?.periodo_desde);
    const hasta = comoFecha(formulario?.periodo_hasta);
    const presentacion = comoFecha(formulario?.fecha_presentacion);
    let errorHasta = null;
    if (!hasta) errorHasta = MENSAJES_INFORME.sinHasta;
    else if (desde && hasta < desde) errorHasta = MENSAJES_INFORME.periodoInvertido;
    let errorPresentacion = null;
    if (!presentacion) errorPresentacion = MENSAJES_INFORME.sinPresentacion;
    else if (presentacion > hoy) errorPresentacion = MENSAJES_INFORME.presentacionFutura;
    else if (desde && presentacion < desde) errorPresentacion = MENSAJES_INFORME.presentacionAntesDelPeriodo;
    const resumen = recortado(formulario?.resumen);
    let errorResumen = null;
    if (!resumen) errorResumen = MENSAJES_INFORME.sinResumen;
    else if (resumen.length > MAXIMO_RESUMEN) errorResumen = MENSAJES_INFORME.resumenLargo;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_INFORME.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_INFORME.archivoGrande;
    }
    return sinNulos({
        numero: recortado(formulario?.numero).length > MAXIMO_NUMERO ? MENSAJES_INFORME.numeroLargo : null,
        periodo_desde: desde ? null : MENSAJES_INFORME.sinDesde,
        periodo_hasta: errorHasta,
        fecha_presentacion: errorPresentacion,
        presentado_por: PRESENTADORES.some(([v]) => v === formulario?.presentado_por) ? null : MENSAJES_INFORME.sinPresentadoPor,
        resumen: errorResumen,
        archivo: errorArchivo,
    });
};

/**
 * Los campos que se envían, como objeto. Al registrar (sin `informe`): los datos y el archivo si
 * se eligió uno. Al editar: además la versión del informe (`actualizado`, su `updated_at`) y
 * `quitar_archivo` ('1' solo si se quita sin elegir otro: un archivo nuevo ya reemplaza al
 * anterior). El archivo va solo si cambia.
 */
export const camposParaEnviar = (formulario, informe = null) => {
    const campos = {
        numero: recortado(formulario?.numero),
        periodo_desde: comoFecha(formulario?.periodo_desde),
        periodo_hasta: comoFecha(formulario?.periodo_hasta),
        fecha_presentacion: comoFecha(formulario?.fecha_presentacion),
        presentado_por: texto(formulario?.presentado_por),
        resumen: recortado(formulario?.resumen),
    };
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (informe) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = informe.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar, para POST /contratos/{id}/informes o /informes-supervision/{id}. */
export const datosInforme = (formulario, informe = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, informe)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

const diasTexto = (dias) => `${dias} ${Number(dias) === 1 ? 'día' : 'días'}`;
const conDias = (aviso) => aviso && !vacio(aviso.dias) && Number.isFinite(Number(aviso.dias));

/** El chip de las listas (`aviso_informe` de la API): "Sin informe hace 34 días"; null sin aviso. */
export const textoAvisoInforme = (aviso) => (conDias(aviso) ? `Sin informe hace ${diasTexto(Number(aviso.dias))}` : null);

/**
 * La franja de la información del contrato, según `referencia` (la fecha desde la que cuenta):
 * "Sin informe de supervisión hace 34 días (último: 16/10/2026)" ('informe'), "(desde el acta de
 * inicio, el 05/10/2026)" ('acta_inicio') o "(desde el inicio del contrato, el 05/10/2026)"
 * ('fecha_inicio'). Sin `referencia` (una respuesta anterior), por `ultimo_informe`. null sin aviso.
 */
export const textoFranjaInforme = (aviso) => {
    if (!conDias(aviso)) return null;
    const conDesde = (texto) => `${texto}${vacio(aviso.desde) ? '' : `, el ${textoFecha(aviso.desde)}`}`;
    const referencia = aviso.referencia ?? (vacio(aviso.ultimo_informe) ? 'fecha_inicio' : 'informe');
    let texto;
    if (referencia === 'informe') texto = `último: ${textoFecha(vacio(aviso.ultimo_informe) ? aviso.desde : aviso.ultimo_informe)}`;
    else if (referencia === 'acta_inicio') texto = conDesde('desde el acta de inicio');
    else texto = conDesde('desde el inicio del contrato');
    return `Sin informe de supervisión hace ${diasTexto(Number(aviso.dias))} (${texto})`;
};

/**
 * Editar un informe que otra persona eliminó entretanto responde 404 ("El informe no existe."): el
 * diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esInformeInexistente = (error) => error?.response?.status === 404;

/** La nota junto a la fecha de presentación en el diálogo. */
export const NOTA_FECHA_PRESENTACION = 'El aviso «Sin informe» cuenta desde la fecha de presentación del último informe.';

/** El contrato abierto tras registrar, editar o eliminar un informe: toma el `aviso_informe` de la respuesta (la versión no cambia). */
export const contratoTrasInforme = (abierto, aviso) => ({ ...abierto, aviso_informe: aviso ?? null });

/** "Del 01/10/2026 al 31/10/2026"; una raya si falta alguna fecha. */
export const textoPeriodo = (desde, hasta) => (vacio(desde) || vacio(hasta) ? '—' : `Del ${textoFecha(desde)} al ${textoFecha(hasta)}`);

/**
 * El resumen para la lista: hasta `maximo` caracteres, cortado en la última palabra completa y con
 * "…"; `recortado` dice si se cortó (para ofrecer "ver más").
 */
export const resumenRecortado = (resumen, maximo = 140) => {
    const completo = recortado(resumen);
    if (completo.length <= maximo) return { texto: completo, recortado: false };
    const trozo = completo.slice(0, maximo + 1);
    const corte = trozo.lastIndexOf(' ');
    const base = corte > 0 ? trozo.slice(0, corte) : completo.slice(0, maximo);
    return { texto: `${base.trimEnd()}…`, recortado: true };
};
