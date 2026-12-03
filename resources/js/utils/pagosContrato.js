// Lógica de presentación de los pagos reales de un contrato (fase 8A): el dinero en centavos, el
// formulario del diálogo, lo que se envía a POST /contratos/{id}/pagos y /pagos-contrato/{id}, los
// errores locales (los mismos mensajes que PagoContratoController y PagosContrato), las opciones de
// "A qué se paga", el saldo disponible y los textos de la pestaña Avance financiero.
// Lo pagado es una medida aparte (R13): no cambia el avance financiero del contrato.
// Funciones puras, probadas en pagosContrato.test.js.

import { textoFecha } from './contratacion';
import { erroresCierre } from './contratos';
import { formatoMoneda, limpiarMoneda } from './moneda';

/** Los conceptos de PagoContrato::CONCEPTOS (el test lo comprueba). */
export const ACTA = 'acta';
export const ANTICIPO = 'anticipo';

/**
 * Los campos del diálogo, en su orden (para el foco del primer error). `destino` es "A qué se
 * paga": 'acta:{id}' o 'anticipo'; se envía como `concepto` y `acta_id`.
 */
export const CAMPOS_PAGO = ['destino', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion', 'archivo'];

const MAXIMO_COMPROBANTE = 50;
const MAXIMO_OBSERVACION = 2000;
// decimal(15,2): hasta 9.999.999.999.999,99.
const MAXIMO_CENTAVOS = 999999999999999;
// Como los informes de supervisión (7C): estas extensiones y hasta 10 MB.
export const EXTENSIONES_ARCHIVO = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'];
export const ACEPTA_ARCHIVO = EXTENSIONES_ARCHIVO.map((e) => `.${e}`).join(',');
const MAXIMO_BYTES = 10 * 1024 * 1024;

/** Los mensajes de PagoContratoController y PagosContrato (el test los compara). */
export const MENSAJES_PAGO = {
    sinConcepto: 'Elige qué se paga: un acta o el anticipo.',
    sinActa: 'Elige el acta que se paga.',
    sinFecha: 'Escribe la fecha de pago.',
    fechaFutura: 'La fecha de pago no puede ser posterior a hoy.',
    antesDelActa: 'La fecha de pago no puede ser anterior a la del acta.',
    sinValor: 'Escribe el valor del pago.',
    valorNoNumero: 'Escribe el valor del pago como un número.',
    valorCero: 'El valor del pago debe ser mayor que cero.',
    valorDecimales: 'El valor del pago admite hasta dos decimales.',
    valorGrande: 'El valor del pago es demasiado grande.',
    // Con lo que queda por pagar, en el formato de pesosComoServidor.
    excede: 'El pago supera lo que queda por pagar: %s.',
    comprobanteLargo: `El número del comprobante admite hasta ${MAXIMO_COMPROBANTE} caracteres.`,
    observacionLarga: `La observación admite hasta ${MAXIMO_OBSERVACION} caracteres.`,
    archivoTipo: 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.',
    archivoGrande: 'El archivo admite hasta 10 MB.',
};

const vacio = (valor) => valor === null || valor === undefined || String(valor).trim() === '';
const texto = (valor) => (valor === null || valor === undefined ? '' : String(valor));
const recortado = (valor) => texto(valor).trim();
const comoFecha = (valor) => (vacio(valor) ? '' : String(valor).slice(0, 10));

// ---------- Dinero en centavos ----------

// Un monto escrito: dígitos con un punto o una coma decimal opcional (el de la API trae punto; el
// del formulario, coma). `decimales`: cuántos trae.
const analizar = (valor) => {
    if (typeof valor === 'number') {
        return Number.isFinite(valor) ? analizar(valor.toFixed(2)) : null;
    }
    const partes = /^(-?)(\d+)(?:[.,](\d*))?$/.exec(recortado(valor));
    if (!partes) return null;
    return { signo: partes[1] === '-' ? -1 : 1, enteros: partes[2], decimales: partes[3] ?? '' };
};

/**
 * Un monto en centavos (entero, sin coma flotante): "600000000.00" (API), "1487342187,33"
 * (formulario) o un número. null si está vacío, no es un número o trae más de dos decimales.
 * Los montos de decimal(15,2) caben de sobra en un entero exacto de JavaScript.
 */
export const centavos = (valor) => {
    const monto = analizar(valor);
    if (!monto || monto.decimales.length > 2) return null;
    return monto.signo * (Number(monto.enteros) * 100 + Number(monto.decimales.padEnd(2, '0')));
};

const partesDe = (centavosMonto) => {
    const absoluto = Math.abs(centavosMonto);
    return {
        signo: centavosMonto < 0 ? '-' : '',
        enteros: String(Math.floor(absoluto / 100)),
        decimales: String(absoluto % 100).padStart(2, '0'),
    };
};

/** Centavos como texto con 2 decimales, el que espera la API: 60000000050 → "600000000.50". */
export const textoCentavos = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return `${signo}${enteros}.${decimales}`;
};

/** El formato de los mensajes del servidor (PagosContrato::pesos): "$400.000.000,00". */
export const pesosComoServidor = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return `${signo}$${enteros.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${decimales}`;
};

/** Un monto de la API para mostrar ("$ 1.234,56", con formatoMoneda); sin monto, una raya. */
export const textoPesos = (valor) => {
    const c = centavos(valor);
    return c === null ? '—' : formatoMoneda(Number(textoCentavos(c)));
};

// ---------- El formulario ----------

/** "A qué se paga" de un pago de la API: 'acta:{id}', 'anticipo' o ''. */
export const destinoDePago = (pago) => {
    if (!pago) return '';
    if (pago.concepto === ANTICIPO) return ANTICIPO;
    return vacio(pago.acta_id) ? '' : `${ACTA}:${pago.acta_id}`;
};

const actaDeDestino = (destino) => {
    const partes = /^acta:(\d+)$/.exec(String(destino ?? ''));
    return partes ? Number(partes[1]) : null;
};

/** Centavos como se escriben en el campo de moneda: 60000000000 → "600000000"; 133 → "1,33". */
export const centavosEnFormulario = (centavosMonto) => {
    const { signo, enteros, decimales } = partesDe(centavosMonto);
    return decimales === '00' ? `${signo}${enteros}` : `${signo}${enteros},${decimales}`;
};

/**
 * Lo escrito en el campo del valor, limpio como lo guarda el formulario (cifras y coma decimal,
 * máximo 2 decimales): como limpiarMoneda (los puntos separan miles), salvo un valor pegado o
 * escrito sin formato con un solo punto seguido de 1 o 2 cifras al final y sin coma
 * ("2500000.50", "1.5"): ese punto es la coma decimal. Lo que pinta el campo (monedaEnEdicion)
 * empieza con "$" y sus puntos son de miles aunque se borre una cifra ("$ 1.23" son 123).
 */
export const limpiarValorPago = (valor) => {
    const escrito = String(valor ?? '').trim();
    if (!escrito.startsWith('$')) {
        const partes = /^([^.,]*)\.(\d{1,2})$/.exec(escrito);
        if (partes) return `${partes[1].replace(/\D/g, '') || '0'},${partes[2]}`;
    }
    return limpiarMoneda(escrito);
};

// El valor de la API como se escribe en el campo de moneda.
const valorEnFormulario = (valor) => {
    const c = centavos(valor);
    return c === null ? '' : centavosEnFormulario(c);
};

/**
 * El formulario de un pago nuevo: la fecha empieza en `hoy` (año-mes-día en la zona de
 * contratación). `valor` es lo escrito en el campo de moneda, limpio (dígitos y coma decimal).
 */
export const pagoVacio = (hoy) => ({
    destino: '',
    fecha_pago: comoFecha(hoy),
    valor: '',
    numero_comprobante: '',
    observacion: '',
    archivo: null,
    quitar_archivo: false,
});

/** El formulario del diálogo: el de un pago de la API para editarlo, o uno vacío sin `pago`. */
export const formularioPago = (pago, hoy) => {
    if (!pago) return pagoVacio(hoy);
    return {
        destino: destinoDePago(pago),
        fecha_pago: comoFecha(pago.fecha_pago),
        valor: valorEnFormulario(pago.valor),
        numero_comprobante: texto(pago.numero_comprobante),
        observacion: texto(pago.observacion),
        archivo: null,
        quitar_archivo: false,
    };
};

/**
 * Los campos que se envían, como objeto: `concepto` y, si es un acta, `acta_id`; la fecha; el valor
 * con 2 decimales y punto; el comprobante y la observación recortados; el archivo si se eligió.
 * Al editar, además `quitar_archivo` ('1' solo si se quita sin elegir otro) y `actualizado` (el
 * updated_at del pago).
 */
export const camposParaEnviar = (formulario, pago = null) => {
    const acta = actaDeDestino(formulario?.destino);
    const valor = centavos(formulario?.valor);
    const campos = {
        concepto: formulario?.destino === ANTICIPO ? ANTICIPO : ACTA,
        ...(acta !== null && formulario?.destino !== ANTICIPO ? { acta_id: String(acta) } : {}),
        fecha_pago: comoFecha(formulario?.fecha_pago),
        valor: valor === null ? recortado(formulario?.valor) : textoCentavos(valor),
        numero_comprobante: recortado(formulario?.numero_comprobante),
        observacion: recortado(formulario?.observacion),
    };
    if (formulario?.archivo) campos.archivo = formulario.archivo;
    if (pago) {
        campos.quitar_archivo = formulario?.quitar_archivo && !formulario?.archivo ? '1' : '0';
        campos.actualizado = pago.updated_at ?? '';
    }
    return campos;
};

/** El FormData (multipart) de camposParaEnviar, para POST /contratos/{id}/pagos o /pagos-contrato/{id}. */
export const datosPago = (formulario, pago = null) => {
    const datos = new FormData();
    Object.entries(camposParaEnviar(formulario, pago)).forEach(([campo, valor]) => datos.append(campo, valor));
    return datos;
};

// ---------- A qué se paga y el saldo ----------

/** Un acta como se nombra: "Acta parcial 1 (15/10/2026)"; sin descripción, "Acta sin descripción (…)". */
export const textoActa = (acta) => {
    const nombre = recortado(acta?.descripcion) || 'Acta sin descripción';
    return vacio(acta?.fecha_acta) ? nombre : `${nombre} (${textoFecha(acta.fecha_acta)})`;
};

/** El concepto de un pago en la lista: "Acta: Acta parcial 1 (15/10/2026)" o "Anticipo". */
export const textoConcepto = (pago) => {
    if (pago?.concepto === ANTICIPO) return 'Anticipo';
    return pago?.acta ? `Acta: ${textoActa(pago.acta)}` : 'Acta';
};

// Lo que queda del anticipo en centavos (pactado − pagado); null sin anticipo pactado.
const saldoAnticipo = (resumen) => {
    const pactado = centavos(resumen?.anticipo_pactado);
    if (pactado === null) return null;
    return pactado - (centavos(resumen?.pagado_anticipo) ?? 0);
};

const saldoActa = (resumen, id) => {
    const fila = resumen?.por_acta?.[id];
    return fila ? centavos(fila.saldo) : null;
};

/**
 * Lo que se puede pagar al `destino` elegido, en centavos (nunca negativo): el saldo del acta o
 * del anticipo según `resumen`; al editar `pago`, más su propio valor si es del mismo destino
 * (el servidor descuenta los demás pagos, no el propio). null si no hay destino o no se conoce.
 */
export const saldoDisponible = (destino, resumen, pago = null) => {
    if (!resumen) return null;
    const propio = pago && destinoDePago(pago) === destino ? (centavos(pago.valor) ?? 0) : 0;
    let saldo = null;
    if (destino === ANTICIPO) saldo = saldoAnticipo(resumen);
    else {
        const acta = actaDeDestino(destino);
        if (acta !== null) saldo = saldoActa(resumen, acta);
    }
    return saldo === null ? null : Math.max(0, saldo + propio);
};

/** La línea del diálogo: "Queda por pagar: $ 400.000.000,00"; null sin saldo conocido. */
export const textoSaldoDisponible = (centavosSaldo) => (
    centavosSaldo === null || centavosSaldo === undefined ? null : `Queda por pagar: ${formatoMoneda(Number(textoCentavos(centavosSaldo)))}`
);

/**
 * Las opciones de "A qué se paga": las actas con saldo por pagar (y, al editar, la del pago aunque
 * ya no tenga) y "Anticipo" si el contrato lo tiene pactado y queda por pagar (o se edita un pago
 * del anticipo). `actas` son las del contrato (con descripción y fecha); `resumen`, el de la API.
 */
export const opcionesDestino = (actas, resumen, pago = null) => {
    if (!resumen) return [];
    const propio = destinoDePago(pago);
    const opciones = (Array.isArray(actas) ? actas : [])
        .filter((acta) => {
            const valor = `${ACTA}:${acta.id}`;
            return valor === propio || (saldoActa(resumen, acta.id) ?? 0) > 0;
        })
        .map((acta) => ({ valor: `${ACTA}:${acta.id}`, etiqueta: textoActa(acta) }));
    // Un acta del pago que no está en la lista (no debería pasar): se ofrece con los datos del pago.
    if (propio.startsWith(`${ACTA}:`) && !opciones.some((o) => o.valor === propio)) {
        opciones.push({ valor: propio, etiqueta: pago.acta ? textoActa(pago.acta) : 'Acta del pago' });
    }
    const anticipo = saldoAnticipo(resumen);
    if (propio === ANTICIPO || (anticipo !== null && anticipo > 0)) opciones.push({ valor: ANTICIPO, etiqueta: 'Anticipo' });
    return opciones;
};

const conAnticipo = (valor) => Boolean(valor) && valor !== '0' && valor !== 'false';

/**
 * La nota del diálogo cuando el contrato tiene anticipo pero no su porcentaje (no hay anticipo
 * pactado y el servidor rechazaría su pago); null si no aplica.
 */
export const notaAnticipo = (contrato, resumen) => {
    if (!contrato || !conAnticipo(contrato.anticipo)) return null;
    if (resumen && resumen.anticipo_pactado !== null && resumen.anticipo_pactado !== undefined) return null;
    return vacio(contrato.porcentaje_anticipo) ? 'Anticipo: escribe primero el porcentaje del anticipo del contrato.' : null;
};

// ---------- Errores ----------

const extension = (nombre) => {
    const partes = String(nombre ?? '').toLowerCase().split('.');
    return partes.length > 1 ? partes.pop() : '';
};

const sinNulos = (errores) => Object.fromEntries(Object.entries(errores).filter(([, mensaje]) => mensaje));

const errorValor = (formulario, contexto) => {
    if (vacio(formulario?.valor)) return MENSAJES_PAGO.sinValor;
    const monto = analizar(formulario.valor);
    if (!monto) return MENSAJES_PAGO.valorNoNumero;
    if (monto.decimales.length > 2) return MENSAJES_PAGO.valorDecimales;
    const valor = centavos(formulario.valor);
    if (valor <= 0) return MENSAJES_PAGO.valorCero;
    if (valor > MAXIMO_CENTAVOS) return MENSAJES_PAGO.valorGrande;
    // Como el servidor: al editar, el tope se comprueba solo si cambia el valor o el destino.
    const pago = contexto?.pago ?? null;
    if (pago && centavos(pago.valor) === valor && destinoDePago(pago) === formulario.destino) return null;
    const saldo = saldoDisponible(formulario.destino, contexto?.resumen, pago);
    if (saldo !== null && valor > saldo) return MENSAJES_PAGO.excede.replace('%s', pesosComoServidor(saldo));
    return null;
};

/**
 * Errores del diálogo por campo, con los mensajes del servidor; {} si se puede enviar. `hoy` es el
 * día (año-mes-día) en la zona de contratación; `contexto` = { actas, resumen, pago } (`pago`, el
 * que se edita, o null). El valor se compara en centavos con el saldo disponible del destino.
 */
export const erroresPago = (formulario, hoy, contexto = {}) => {
    const destino = formulario?.destino ?? '';
    const idActa = actaDeDestino(destino);
    const acta = idActa === null ? null : (contexto?.actas ?? []).find((a) => Number(a.id) === idActa) ?? contexto?.pago?.acta ?? null;
    const fecha = comoFecha(formulario?.fecha_pago);
    let errorFecha = null;
    if (!fecha) errorFecha = MENSAJES_PAGO.sinFecha;
    else if (fecha > hoy) errorFecha = MENSAJES_PAGO.fechaFutura;
    else if (acta && !vacio(acta.fecha_acta) && fecha < comoFecha(acta.fecha_acta)) errorFecha = MENSAJES_PAGO.antesDelActa;
    const archivo = formulario?.archivo;
    let errorArchivo = null;
    if (archivo) {
        if (!EXTENSIONES_ARCHIVO.includes(extension(archivo.name))) errorArchivo = MENSAJES_PAGO.archivoTipo;
        else if (Number(archivo.size) > MAXIMO_BYTES) errorArchivo = MENSAJES_PAGO.archivoGrande;
    }
    return sinNulos({
        destino: destino === ANTICIPO || idActa !== null ? null : MENSAJES_PAGO.sinConcepto,
        fecha_pago: errorFecha,
        valor: errorValor(formulario, contexto),
        numero_comprobante: recortado(formulario?.numero_comprobante).length > MAXIMO_COMPROBANTE ? MENSAJES_PAGO.comprobanteLargo : null,
        observacion: recortado(formulario?.observacion).length > MAXIMO_OBSERVACION ? MENSAJES_PAGO.observacionLarga : null,
        archivo: errorArchivo,
    });
};

/**
 * Los errores de un 422 del servidor para el diálogo: { campos, general }. `concepto` y `acta_id`
 * van a `destino` ("A qué se paga"); un `mensaje` (p. ej. "El contrato está anulado.") es general.
 * null si no es un 422.
 */
export const erroresServidorPago = (error) => {
    const resultado = erroresCierre(error, ['concepto', 'acta_id', ...CAMPOS_PAGO]);
    if (!resultado) return null;
    const { concepto, acta_id: acta, ...campos } = resultado.campos;
    const destino = concepto ?? acta;
    return { campos: destino ? { destino, ...campos } : campos, general: resultado.general };
};

/**
 * Editar o eliminar un pago que otra persona eliminó entretanto responde 404 ("El pago no existe."):
 * el diálogo lo trata como el 409, se cierra, avisa y recarga la lista.
 */
export const esPagoInexistente = (error) => error?.response?.status === 404;

// ---------- Totales y porcentajes ----------

const PORCENTAJE = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 });

/** El % pagado de la API (número con hasta 2 decimales o null): "62%", "33,33%" o una raya. */
export const textoPorcentajePagado = (porcentaje) => {
    if (porcentaje === null || porcentaje === undefined || porcentaje === '') return '—';
    const numero = Number(porcentaje);
    return Number.isFinite(numero) ? `${PORCENTAJE.format(numero)}%` : '—';
};

/**
 * El bloque de totales de la pestaña, como pares [etiqueta, texto]: facturado, pagado, saldo por
 * pagar, % pagado del valor vigente y, si hay anticipo pactado, el anticipo pactado y el pagado.
 */
export const totalesPago = (resumen) => {
    if (!resumen) return [];
    const totales = [
        ['Facturado', textoPesos(resumen.facturado)],
        ['Pagado', textoPesos(resumen.pagado)],
        ['Saldo por pagar', textoPesos(resumen.saldo_por_pagar)],
        ['% pagado del valor vigente', textoPorcentajePagado(resumen.porcentaje_pagado)],
    ];
    if (resumen.anticipo_pactado !== null && resumen.anticipo_pactado !== undefined) {
        totales.push(['Anticipo pactado', textoPesos(resumen.anticipo_pactado)], ['Anticipo pagado', textoPesos(resumen.pagado_anticipo)]);
    }
    return totales;
};

/**
 * La columna "Pagado" de la tabla de actas: "$ 600.000.000,00 de $ 1.000.000.000,00" (lo pagado
 * de lo que el acta tiene por pagar, según el resumen); sin resumen del acta, lo pagado que trae
 * el acta, o una raya.
 */
export const textoPagadoActa = (acta, resumen) => {
    const fila = resumen?.por_acta?.[acta?.id];
    if (fila) return `${textoPesos(fila.pagado)} de ${textoPesos(fila.tope)}`;
    return vacio(acta?.pagado) ? '—' : textoPesos(acta.pagado);
};

// ---------- Tras un cambio ----------

/** El contrato abierto tras registrar, editar o eliminar un pago: toma `pagado` y `porcentaje_pagado` del resumen (la versión no cambia). */
export const contratoTrasPago = (abierto, resumen) => (
    resumen ? { ...abierto, pagado: resumen.pagado, porcentaje_pagado: resumen.porcentaje_pagado ?? null } : abierto
);

/** Las actas mostradas tras un cambio: cada una toma su `pagado` del resumen (las demás no cambian). */
export const actasTrasPago = (actas, resumen) => {
    if (!resumen?.por_acta) return actas;
    return actas.map((acta) => {
        const fila = resumen.por_acta[acta.id];
        return fila && fila.pagado !== acta.pagado ? { ...acta, pagado: fila.pagado } : acta;
    });
};
