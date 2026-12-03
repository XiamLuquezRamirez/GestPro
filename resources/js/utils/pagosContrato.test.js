import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    ANTICIPO,
    CAMPOS_PAGO,
    EXTENSIONES_ARCHIVO,
    MENSAJES_PAGO,
    actasTrasPago,
    camposParaEnviar,
    centavos,
    centavosEnFormulario,
    contratoTrasPago,
    datosPago,
    destinoDePago,
    erroresPago,
    erroresServidorPago,
    esPagoInexistente,
    formularioPago,
    limpiarValorPago,
    notaAnticipo,
    opcionesDestino,
    pagoVacio,
    pesosComoServidor,
    saldoDisponible,
    textoActa,
    textoCentavos,
    textoConcepto,
    textoPagadoActa,
    textoPesos,
    textoPorcentajePagado,
    textoSaldoDisponible,
    totalesPago,
} from './pagosContrato';

const HOY = '2026-12-03';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');
// Intl separa el símbolo con un espacio duro: se compara con espacios normales.
const normal = (texto) => texto.replace(/\s/g, ' ');

const ACTAS = [
    { id: 5, descripcion: 'Acta parcial 1', fecha_acta: '2026-10-15', valor_facturado: '2000000000.00', valor_presente_acta: '1000000000.00', pagado: '600000000.00' },
    { id: 6, descripcion: 'Acta parcial 2', fecha_acta: '2026-11-20', valor_facturado: '500000000.00', valor_presente_acta: '250000000.00', pagado: '250000000.00' },
    { id: 7, descripcion: '', fecha_acta: '2026-11-25', valor_facturado: '100000000.00', valor_presente_acta: null, pagado: '0.00' },
];

const RESUMEN = {
    facturado: '2600000000.00',
    por_pagar_actas: '1350000000.00',
    pagado_actas: '850000000.00',
    anticipo_pactado: '2500000000.00',
    pagado_anticipo: '0.00',
    pagado: '850000000.00',
    saldo_por_pagar: '3000000000.00',
    porcentaje_pagado: 17,
    por_acta: {
        5: { tope: '1000000000.00', pagado: '600000000.00', saldo: '400000000.00' },
        6: { tope: '250000000.00', pagado: '250000000.00', saldo: '0.00' },
        7: { tope: '100000000.00', pagado: '0.00', saldo: '100000000.00' },
    },
};

const PAGO_ACTA = {
    id: 31,
    concepto: 'acta',
    acta_id: 5,
    acta: { id: 5, descripcion: 'Acta parcial 1', fecha_acta: '2026-10-15' },
    fecha_pago: '2026-11-02',
    valor: '600000000.00',
    numero_comprobante: 'OP-118',
    observacion: 'Primer giro',
    nombre_archivo: 'op-118.pdf',
    ruta_archivo: 'pagos_contratos/1764_abc.pdf',
    usuario_creo: 'Ana',
    created_at: '2026-11-02 09:00:00',
    updated_at: '2026-11-02 09:00:00',
};

const PAGO_ANTICIPO = { ...PAGO_ACTA, id: 32, concepto: 'anticipo', acta_id: null, acta: null, valor: '1000000000.00' };

const contexto = (cambios = {}) => ({ actas: ACTAS, resumen: RESUMEN, pago: null, ...cambios });
const valido = (cambios = {}) => ({ ...pagoVacio(HOY), destino: 'acta:5', valor: '400000000', ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/PagosContrato.php');
        const controlador = leer('../../../app/Http/Controllers/PagoContratoController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_PAGO.fechaFutura).toBe(constante('FECHA_FUTURA'));
        expect(MENSAJES_PAGO.antesDelActa).toBe(constante('ANTES_DEL_ACTA'));
        expect(MENSAJES_PAGO.sinActa).toBe(constante('SIN_ACTA'));
        expect(MENSAJES_PAGO.excede).toBe(constante('EXCEDE'));
        expect(MENSAJES_PAGO.sinConcepto).toBe(regla('concepto.required'));
        expect(MENSAJES_PAGO.sinFecha).toBe(regla('fecha_pago.required'));
        expect(MENSAJES_PAGO.sinValor).toBe(regla('valor.required'));
        expect(MENSAJES_PAGO.valorNoNumero).toBe(regla('valor.numeric'));
        expect(MENSAJES_PAGO.valorCero).toBe(regla('valor.gt'));
        expect(MENSAJES_PAGO.valorDecimales).toBe(regla('valor.decimal'));
        expect(MENSAJES_PAGO.valorGrande).toBe(regla('valor.max'));
        expect(MENSAJES_PAGO.comprobanteLargo).toBe(regla('numero_comprobante.max'));
        expect(MENSAJES_PAGO.observacionLarga).toBe(regla('observacion.max'));
        expect(MENSAJES_PAGO.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_PAGO.archivoGrande).toBe(regla('archivo.max'));
    });

    it('las extensiones del archivo son las del controlador', () => {
        const controlador = leer('../../../app/Http/Controllers/PagoContratoController.php');
        expect(controlador).toContain(`'extensions:${EXTENSIONES_ARCHIVO.join(',')}'`);
    });

    it('los conceptos son los de PagoContrato', () => {
        const modelo = leer('../../../app/Models/PagoContrato.php');
        expect(modelo).toContain(`const ANTICIPO = '${ANTICIPO}'`);
        expect(modelo).toContain("const ACTA = 'acta'");
    });
});

describe('centavos', () => {
    it('lee el dinero de la API y el del formulario sin coma flotante', () => {
        expect(centavos('600000000.00')).toBe(60000000000);
        expect(centavos('1487342187.33')).toBe(148734218733);
        expect(centavos('1487342187,33')).toBe(148734218733);
        expect(centavos('0.1')).toBe(10);
        expect(centavos('5,')).toBe(500);
        expect(centavos('9999999999999.99')).toBe(999999999999999);
        expect(centavos('-12.50')).toBe(-1250);
    });

    it('acepta números', () => {
        expect(centavos(1250.5)).toBe(125050);
        expect(centavos(0)).toBe(0);
    });

    it('null si está vacío, no es un número o trae más de dos decimales', () => {
        expect(centavos('')).toBeNull();
        expect(centavos(null)).toBeNull();
        expect(centavos(undefined)).toBeNull();
        expect(centavos('abc')).toBeNull();
        expect(centavos('1.234.567')).toBeNull();
        expect(centavos('10.123')).toBeNull();
    });

    it('textoCentavos lo devuelve como texto con dos decimales', () => {
        expect(textoCentavos(60000000050)).toBe('600000000.50');
        expect(textoCentavos(7)).toBe('0.07');
        expect(textoCentavos(-1250)).toBe('-12.50');
    });

    it('centavosEnFormulario y textoPesos', () => {
        expect(centavosEnFormulario(60000000000)).toBe('600000000');
        expect(centavosEnFormulario(133)).toBe('1,33');
        expect(normal(textoPesos('1487342187.33'))).toBe('$ 1.487.342.187,33');
        expect(textoPesos(null)).toBe('—');
    });

    it('pesosComoServidor usa el formato de los mensajes del servidor', () => {
        expect(pesosComoServidor(40000000000)).toBe('$400.000.000,00');
        expect(pesosComoServidor(123)).toBe('$1,23');
        expect(pesosComoServidor(0)).toBe('$0,00');
    });
});

describe('el formulario', () => {
    it('uno nuevo empieza hoy y sin destino', () => {
        expect(pagoVacio(HOY)).toEqual({
            destino: '', fecha_pago: HOY, valor: '', numero_comprobante: '', observacion: '', archivo: null, quitar_archivo: false,
        });
        expect(formularioPago(null, HOY)).toEqual(pagoVacio(HOY));
    });

    it('desde un pago de un acta y del anticipo', () => {
        expect(formularioPago(PAGO_ACTA, HOY)).toEqual({
            destino: 'acta:5', fecha_pago: '2026-11-02', valor: '600000000', numero_comprobante: 'OP-118', observacion: 'Primer giro',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioPago(PAGO_ANTICIPO, HOY).destino).toBe('anticipo');
        expect(formularioPago({ ...PAGO_ACTA, valor: '1487342187.33', numero_comprobante: null, observacion: null }, HOY))
            .toMatchObject({ valor: '1487342187,33', numero_comprobante: '', observacion: '' });
    });

    it('destinoDePago', () => {
        expect(destinoDePago(PAGO_ACTA)).toBe('acta:5');
        expect(destinoDePago(PAGO_ANTICIPO)).toBe('anticipo');
        expect(destinoDePago(null)).toBe('');
    });
});

describe('lo escrito en el campo del valor', () => {
    it('un solo punto con 1 o 2 cifras al final y sin coma es la coma decimal', () => {
        expect(limpiarValorPago('2500000.50')).toBe('2500000,50');
        expect(limpiarValorPago('1.5')).toBe('1,5');
        expect(limpiarValorPago(' 2500000.5 ')).toBe('2500000,5');
        expect(centavos(limpiarValorPago('2500000.50'))).toBe(250000050);
        expect(centavos(limpiarValorPago('1.5'))).toBe(150);
    });

    it('los demás puntos separan miles y la coma es la decimal', () => {
        expect(limpiarValorPago('2.500.000')).toBe('2500000');
        expect(limpiarValorPago('1.500')).toBe('1500');
        expect(limpiarValorPago('2.500.000,50')).toBe('2500000,50');
        expect(limpiarValorPago('2500000,5')).toBe('2500000,5');
        expect(limpiarValorPago('1.5,2')).toBe('15,2');
        expect(limpiarValorPago('2.500.00')).toBe('250000');
        expect(centavos(limpiarValorPago('2.500.000'))).toBe(250000000);
        expect(centavos(limpiarValorPago('2.500.000,50'))).toBe(250000050);
        expect(centavos(limpiarValorPago('1.500'))).toBe(150000);
    });

    it('lo que muestra el campo ("$ 1.234") se lee con sus puntos de miles, aunque se borre una cifra', () => {
        // Borrar la última cifra de "$ 1.234" deja "$ 1.23": son 123 pesos, no 1,23.
        expect(limpiarValorPago('$ 1.23')).toBe('123');
        expect(limpiarValorPago('$ 12.345')).toBe('12345');
        expect(limpiarValorPago('$ 2.500.000,5')).toBe('2500000,5');
    });

    it('limpia lo que no es cifra y deja máximo 2 decimales', () => {
        expect(limpiarValorPago('')).toBe('');
        expect(limpiarValorPago('abc')).toBe('');
        expect(limpiarValorPago('2.500.000,555')).toBe('2500000,55');
        expect(limpiarValorPago('COP 1.000')).toBe('1000');
    });
});

describe('lo que se envía', () => {
    it('al registrar el pago de un acta', () => {
        expect(camposParaEnviar(valido({ valor: '400000000,5', numero_comprobante: '  OP-9 ', observacion: ' Giro ' }))).toEqual({
            concepto: 'acta', acta_id: '5', fecha_pago: HOY, valor: '400000000.50', numero_comprobante: 'OP-9', observacion: 'Giro',
        });
    });

    it('al registrar el anticipo no va acta', () => {
        const campos = camposParaEnviar(valido({ destino: 'anticipo' }));
        expect(campos.concepto).toBe('anticipo');
        expect(campos).not.toHaveProperty('acta_id');
    });

    it('al editar: la versión, quitar el archivo y el archivo solo si cambia', () => {
        const formulario = formularioPago(PAGO_ACTA, HOY);
        expect(camposParaEnviar(formulario, PAGO_ACTA)).toMatchObject({ quitar_archivo: '0', actualizado: '2026-11-02 09:00:00' });
        expect(camposParaEnviar(formulario, PAGO_ACTA)).not.toHaveProperty('archivo');
        expect(camposParaEnviar({ ...formulario, quitar_archivo: true }, PAGO_ACTA).quitar_archivo).toBe('1');
        const nuevo = archivo('op.pdf');
        const conNuevo = camposParaEnviar({ ...formulario, quitar_archivo: true, archivo: nuevo }, PAGO_ACTA);
        expect(conNuevo.quitar_archivo).toBe('0');
        expect(conNuevo.archivo).toBe(nuevo);
    });

    it('datosPago arma el FormData', () => {
        const datos = datosPago(valido(), null);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('concepto')).toBe('acta');
        expect(datos.get('valor')).toBe('400000000.00');
        expect(datos.has('actualizado')).toBe(false);
        expect(datosPago(formularioPago(PAGO_ACTA, HOY), PAGO_ACTA).get('actualizado')).toBe('2026-11-02 09:00:00');
    });
});

describe('a qué se paga', () => {
    it('las actas con saldo y el anticipo si queda', () => {
        expect(opcionesDestino(ACTAS, RESUMEN)).toEqual([
            { valor: 'acta:5', etiqueta: 'Acta parcial 1 (15/10/2026)' },
            { valor: 'acta:7', etiqueta: 'Acta sin descripción (25/11/2026)' },
            { valor: 'anticipo', etiqueta: 'Anticipo' },
        ]);
    });

    it('al editar incluye el acta del pago aunque ya no tenga saldo', () => {
        const pago = { ...PAGO_ACTA, acta_id: 6, acta: { id: 6, descripcion: 'Acta parcial 2', fecha_acta: '2026-11-20' } };
        expect(opcionesDestino(ACTAS, RESUMEN, pago).map((o) => o.valor)).toEqual(['acta:5', 'acta:6', 'acta:7', 'anticipo']);
    });

    it('sin anticipo pactado no ofrece el anticipo; pagado del todo, tampoco (salvo al editar uno)', () => {
        expect(opcionesDestino(ACTAS, { ...RESUMEN, anticipo_pactado: null }).map((o) => o.valor)).not.toContain('anticipo');
        const pagado = { ...RESUMEN, pagado_anticipo: '2500000000.00' };
        expect(opcionesDestino(ACTAS, pagado).map((o) => o.valor)).not.toContain('anticipo');
        expect(opcionesDestino(ACTAS, pagado, PAGO_ANTICIPO).map((o) => o.valor)).toContain('anticipo');
    });

    it('notaAnticipo: un contrato con anticipo sin porcentaje no lo puede pagar', () => {
        const sinPactar = { ...RESUMEN, anticipo_pactado: null };
        expect(notaAnticipo({ anticipo: 1, porcentaje_anticipo: null }, sinPactar)).toBe('Anticipo: escribe primero el porcentaje del anticipo del contrato.');
        expect(notaAnticipo({ anticipo: true, porcentaje_anticipo: '' }, sinPactar)).not.toBeNull();
        expect(notaAnticipo({ anticipo: 0, porcentaje_anticipo: null }, sinPactar)).toBeNull();
        expect(notaAnticipo({ anticipo: '0', porcentaje_anticipo: null }, sinPactar)).toBeNull();
        expect(notaAnticipo({ anticipo: 1, porcentaje_anticipo: 50 }, RESUMEN)).toBeNull();
        expect(notaAnticipo(null, null)).toBeNull();
    });

    it('sin resumen no ofrece nada', () => {
        expect(opcionesDestino(ACTAS, null)).toEqual([]);
    });

    it('textoActa y textoConcepto', () => {
        expect(textoActa({ descripcion: 'Acta 1', fecha_acta: '2026-10-15' })).toBe('Acta 1 (15/10/2026)');
        expect(textoActa({ descripcion: '  ', fecha_acta: '2026-10-15' })).toBe('Acta sin descripción (15/10/2026)');
        expect(textoActa({ descripcion: 'Acta 1', fecha_acta: null })).toBe('Acta 1');
        expect(textoConcepto(PAGO_ACTA)).toBe('Acta: Acta parcial 1 (15/10/2026)');
        expect(textoConcepto(PAGO_ANTICIPO)).toBe('Anticipo');
        expect(textoConcepto({ concepto: 'acta', acta: null })).toBe('Acta');
    });
});

describe('el saldo disponible', () => {
    it('de un acta y del anticipo', () => {
        expect(saldoDisponible('acta:5', RESUMEN)).toBe(40000000000);
        expect(saldoDisponible('anticipo', RESUMEN)).toBe(250000000000);
        expect(saldoDisponible('anticipo', { ...RESUMEN, anticipo_pactado: null })).toBeNull();
        expect(saldoDisponible('', RESUMEN)).toBeNull();
        expect(saldoDisponible('acta:99', RESUMEN)).toBeNull();
    });

    it('al editar descuenta el propio pago (si es del mismo destino)', () => {
        expect(saldoDisponible('acta:5', RESUMEN, PAGO_ACTA)).toBe(100000000000);
        expect(saldoDisponible('acta:7', RESUMEN, PAGO_ACTA)).toBe(10000000000);
        const resumen = { ...RESUMEN, pagado_anticipo: '1000000000.00' };
        expect(saldoDisponible('anticipo', resumen, PAGO_ANTICIPO)).toBe(250000000000);
    });

    it('nunca negativo', () => {
        const resumen = { ...RESUMEN, por_acta: { 5: { tope: '100.00', pagado: '200.00', saldo: '-100.00' } } };
        expect(saldoDisponible('acta:5', resumen)).toBe(0);
    });

    it('el texto del diálogo', () => {
        expect(normal(textoSaldoDisponible(40000000000))).toBe('Queda por pagar: $ 400.000.000,00');
        expect(textoSaldoDisponible(null)).toBeNull();
    });
});

describe('errores locales', () => {
    it('un pago válido no tiene errores', () => {
        expect(erroresPago(valido(), HOY, contexto())).toEqual({});
    });

    it('obligatorios', () => {
        expect(erroresPago({ ...pagoVacio(''), valor: '' }, HOY, contexto())).toEqual({
            destino: MENSAJES_PAGO.sinConcepto, fecha_pago: MENSAJES_PAGO.sinFecha, valor: MENSAJES_PAGO.sinValor,
        });
    });

    it('la fecha: no posterior a hoy ni anterior al acta', () => {
        expect(erroresPago(valido({ fecha_pago: '2026-12-04' }), HOY, contexto()).fecha_pago).toBe(MENSAJES_PAGO.fechaFutura);
        expect(erroresPago(valido({ fecha_pago: '2026-10-14' }), HOY, contexto()).fecha_pago).toBe(MENSAJES_PAGO.antesDelActa);
        expect(erroresPago(valido({ fecha_pago: '2026-10-15' }), HOY, contexto()).fecha_pago).toBeUndefined();
        // El anticipo no tiene acta.
        expect(erroresPago(valido({ destino: 'anticipo', fecha_pago: '2020-01-01' }), HOY, contexto()).fecha_pago).toBeUndefined();
    });

    it('el valor: número, mayor que cero, dos decimales, no demasiado grande', () => {
        expect(erroresPago(valido({ valor: 'x' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorNoNumero);
        expect(erroresPago(valido({ valor: '0' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorCero);
        expect(erroresPago(valido({ valor: '0,00' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorCero);
        expect(erroresPago(valido({ valor: '10,123' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorDecimales);
        expect(erroresPago(valido({ valor: '10000000000000' }), HOY, contexto()).valor).toBe(MENSAJES_PAGO.valorGrande);
    });

    it('el valor no supera el saldo del destino, comparado en centavos', () => {
        expect(erroresPago(valido({ valor: '400000000,00' }), HOY, contexto()).valor).toBeUndefined();
        expect(erroresPago(valido({ valor: '400000000,01' }), HOY, contexto()).valor)
            .toBe('El pago supera lo que queda por pagar: $400.000.000,00.');
        expect(erroresPago(valido({ destino: 'anticipo', valor: '2500000000,01' }), HOY, contexto()).valor)
            .toBe('El pago supera lo que queda por pagar: $2.500.000.000,00.');
    });

    it('al editar cuenta el propio pago y no compara si no cambian ni el valor ni el destino', () => {
        const formulario = { ...formularioPago(PAGO_ACTA, HOY), valor: '1000000000' };
        expect(erroresPago(formulario, HOY, contexto({ pago: PAGO_ACTA }))).toEqual({});
        expect(erroresPago({ ...formulario, valor: '1000000000,01' }, HOY, contexto({ pago: PAGO_ACTA })).valor)
            .toBe('El pago supera lo que queda por pagar: $1.000.000.000,00.');
        // Sin cambios de valor ni de destino, aunque el resumen diga otra cosa.
        const agotado = { ...RESUMEN, por_acta: { ...RESUMEN.por_acta, 5: { tope: '1.00', pagado: '600000000.00', saldo: '-599999999.00' } } };
        expect(erroresPago(formularioPago(PAGO_ACTA, HOY), HOY, contexto({ pago: PAGO_ACTA, resumen: agotado }))).toEqual({});
    });

    it('textos largos y archivo', () => {
        const errores = erroresPago(valido({ numero_comprobante: 'x'.repeat(51), observacion: 'y'.repeat(2001), archivo: archivo('op.exe') }), HOY, contexto());
        expect(errores).toEqual({
            numero_comprobante: MENSAJES_PAGO.comprobanteLargo, observacion: MENSAJES_PAGO.observacionLarga, archivo: MENSAJES_PAGO.archivoTipo,
        });
        expect(erroresPago(valido({ archivo: archivo('OP.PDF', 11 * 1024 * 1024) }), HOY, contexto()).archivo).toBe(MENSAJES_PAGO.archivoGrande);
        expect(erroresPago(valido({ archivo: archivo('op.jpeg') }), HOY, contexto())).toEqual({});
    });

    it('los campos del diálogo, en orden', () => {
        expect(CAMPOS_PAGO).toEqual(['destino', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion', 'archivo']);
    });
});

describe('errores del servidor', () => {
    const conError = (status, data) => ({ response: { status, data } });

    it('concepto y acta_id van a «A qué se paga»', () => {
        expect(erroresServidorPago(conError(422, { message: 'x', errors: { concepto: ['El contrato no tiene anticipo.'] } }))).toEqual({
            campos: { destino: 'El contrato no tiene anticipo.' }, general: null,
        });
        expect(erroresServidorPago(conError(422, { errors: { acta_id: ['Elige un acta de este contrato.'], valor: ['El pago supera…'] } }))).toEqual({
            campos: { destino: 'Elige un acta de este contrato.', valor: 'El pago supera…' }, general: null,
        });
    });

    it('un `mensaje` es general; otros estados, null', () => {
        expect(erroresServidorPago(conError(422, { mensaje: 'El contrato está anulado.' }))).toEqual({ campos: {}, general: 'El contrato está anulado.' });
        expect(erroresServidorPago(conError(500, {}))).toBeNull();
    });

    it('esPagoInexistente', () => {
        expect(esPagoInexistente(conError(404, { mensaje: 'El pago no existe.' }))).toBe(true);
        expect(esPagoInexistente(conError(409, {}))).toBe(false);
    });
});

describe('totales y porcentajes', () => {
    it('textoPorcentajePagado', () => {
        expect(textoPorcentajePagado(62)).toBe('62%');
        expect(textoPorcentajePagado(33.33)).toBe('33,33%');
        expect(textoPorcentajePagado(0)).toBe('0%');
        expect(textoPorcentajePagado(null)).toBe('—');
        expect(textoPorcentajePagado(undefined)).toBe('—');
    });

    it('totalesPago con anticipo', () => {
        const totales = totalesPago(RESUMEN).map(([etiqueta, valor]) => [etiqueta, normal(valor)]);
        expect(totales).toEqual([
            ['Facturado', '$ 2.600.000.000,00'],
            ['Pagado', '$ 850.000.000,00'],
            ['Saldo por pagar', '$ 3.000.000.000,00'],
            ['% pagado del valor vigente', '17%'],
            ['Anticipo pactado', '$ 2.500.000.000,00'],
            ['Anticipo pagado', '$ 0,00'],
        ]);
    });

    it('totalesPago sin anticipo y sin resumen', () => {
        expect(totalesPago({ ...RESUMEN, anticipo_pactado: null }).map(([e]) => e)).toEqual(['Facturado', 'Pagado', 'Saldo por pagar', '% pagado del valor vigente']);
        expect(totalesPago(null)).toEqual([]);
    });

    it('textoPagadoActa: lo pagado de lo que hay por pagar', () => {
        expect(normal(textoPagadoActa(ACTAS[0], RESUMEN))).toBe('$ 600.000.000,00 de $ 1.000.000.000,00');
        // Sin resumen (o un acta recién agregada): lo pagado del acta, o una raya.
        expect(normal(textoPagadoActa(ACTAS[0], null))).toBe('$ 600.000.000,00');
        expect(textoPagadoActa({ id: 99 }, RESUMEN)).toBe('—');
    });
});

describe('tras un cambio', () => {
    it('el contrato abierto toma lo pagado y el porcentaje, y nada más', () => {
        const abierto = { id: 6, valor: '5000000000.00', pagado: '0.00', porcentaje_pagado: 0, updated_at: 'v1' };
        expect(contratoTrasPago(abierto, { ...RESUMEN, pagado: '3100000000.00', porcentaje_pagado: 62 })).toEqual({
            ...abierto, pagado: '3100000000.00', porcentaje_pagado: 62,
        });
        expect(contratoTrasPago(abierto, null)).toBe(abierto);
    });

    it('las actas toman su pagado del resumen', () => {
        const resumen = { ...RESUMEN, por_acta: { 5: { tope: '1000000000.00', pagado: '1000000000.00', saldo: '0.00' } } };
        const actas = actasTrasPago(ACTAS, resumen);
        expect(actas[0].pagado).toBe('1000000000.00');
        expect(actas[1]).toBe(ACTAS[1]);
        expect(actasTrasPago(ACTAS, null)).toBe(ACTAS);
    });
});
