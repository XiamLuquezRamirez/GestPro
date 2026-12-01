import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    CAMPOS_INFORME,
    EXTENSIONES_ARCHIVO,
    MENSAJES_INFORME,
    NOTA_FECHA_PRESENTACION,
    PRESENTADORES,
    camposParaEnviar,
    contratoTrasInforme,
    datosInforme,
    erroresInforme,
    esInformeInexistente,
    etiquetaPresentadoPor,
    formularioInforme,
    informeVacio,
    resumenRecortado,
    textoAvisoInforme,
    textoFranjaInforme,
    textoPeriodo,
} from './informesSupervision';

const HOY = '2026-11-19';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');

const INFORME = {
    id: 7,
    numero: 'Informe No. 3',
    periodo_desde: '2026-10-01',
    periodo_hasta: '2026-10-31',
    fecha_presentacion: '2026-11-05',
    presentado_por: 'interventoria',
    resumen: 'Avance según cronograma.',
    nombre_archivo: 'informe-octubre.pdf',
    ruta_archivo: 'informes_supervision/1763_abc.pdf',
    usuario_creo: 'Ana',
    created_at: '2026-11-05 10:00:00',
    updated_at: '2026-11-06 08:30:00',
};

const valido = (cambios = {}) => ({ ...formularioInforme(INFORME, HOY), ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('quién presenta el informe', () => {
    it('ofrece los valores de InformeSupervision::PRESENTADORES con sus etiquetas', () => {
        const modelo = leer('../../../app/Models/InformeSupervision.php');
        const valor = (nombre) => modelo.match(new RegExp(`const ${nombre} = '([a-z_]+)'`))[1];
        expect(PRESENTADORES.map(([v]) => v)).toEqual([valor('SUPERVISOR'), valor('INTERVENTORIA')]);
        expect(PRESENTADORES.map(([, e]) => e)).toEqual(['Supervisor', 'Interventoría']);
    });

    it('da la etiqueta, o una raya sin valor', () => {
        expect(etiquetaPresentadoPor('supervisor')).toBe('Supervisor');
        expect(etiquetaPresentadoPor('interventoria')).toBe('Interventoría');
        expect(etiquetaPresentadoPor(null)).toBe('—');
        expect(etiquetaPresentadoPor('otro')).toBe('otro');
    });
});

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const controlador = leer('../../../app/Http/Controllers/InformeSupervisionController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_INFORME.periodoInvertido).toBe(constante('PERIODO_INVERTIDO'));
        expect(MENSAJES_INFORME.presentacionFutura).toBe(constante('PRESENTACION_FUTURA'));
        expect(MENSAJES_INFORME.presentacionAntesDelPeriodo).toBe(constante('PRESENTACION_ANTES_DEL_PERIODO'));
        expect(MENSAJES_INFORME.sinDesde).toBe(regla('periodo_desde.required'));
        expect(MENSAJES_INFORME.sinHasta).toBe(regla('periodo_hasta.required'));
        expect(MENSAJES_INFORME.sinPresentacion).toBe(regla('fecha_presentacion.required'));
        expect(MENSAJES_INFORME.sinPresentadoPor).toBe(regla('presentado_por.required'));
        expect(MENSAJES_INFORME.sinResumen).toBe(regla('resumen.required'));
        expect(MENSAJES_INFORME.resumenLargo).toBe(regla('resumen.max'));
        expect(MENSAJES_INFORME.numeroLargo).toBe(regla('numero.max'));
        expect(MENSAJES_INFORME.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_INFORME.archivoGrande).toBe(regla('archivo.max'));
    });
});

describe('el formulario', () => {
    it('vacío empieza con la fecha de presentación de hoy', () => {
        expect(informeVacio(HOY)).toEqual({
            numero: '', periodo_desde: '', periodo_hasta: '', fecha_presentacion: HOY, presentado_por: '', resumen: '',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioInforme(null, HOY)).toEqual(informeVacio(HOY));
    });

    it('desde un informe toma sus datos (las fechas sin hora y los nulos como texto vacío)', () => {
        expect(formularioInforme({ ...INFORME, numero: null, periodo_desde: '2026-10-01 00:00:00' }, HOY)).toEqual({
            numero: '', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Avance según cronograma.', archivo: null, quitar_archivo: false,
        });
    });

    it('nombra los campos como la API', () => {
        expect(CAMPOS_INFORME).toEqual(['numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen', 'archivo']);
    });
});

describe('los errores locales', () => {
    it('sin errores con un formulario válido', () => {
        expect(erroresInforme(valido(), HOY)).toEqual({});
    });

    it('pide los obligatorios', () => {
        expect(erroresInforme({ ...informeVacio(HOY), fecha_presentacion: '', resumen: '   ' }, HOY)).toEqual({
            periodo_desde: MENSAJES_INFORME.sinDesde,
            periodo_hasta: MENSAJES_INFORME.sinHasta,
            fecha_presentacion: MENSAJES_INFORME.sinPresentacion,
            presentado_por: MENSAJES_INFORME.sinPresentadoPor,
            resumen: MENSAJES_INFORME.sinResumen,
        });
    });

    it('rechaza quién presenta fuera de la lista', () => {
        expect(erroresInforme(valido({ presentado_por: 'contratista' }), HOY)).toEqual({ presentado_por: MENSAJES_INFORME.sinPresentadoPor });
    });

    it('el periodo no termina antes de empezar (el mismo día sí)', () => {
        expect(erroresInforme(valido({ periodo_hasta: '2026-09-30' }), HOY)).toEqual({ periodo_hasta: MENSAJES_INFORME.periodoInvertido });
        expect(erroresInforme(valido({ periodo_hasta: '2026-10-01' }), HOY)).toEqual({});
    });

    it('la fecha de presentación no es posterior a hoy ni anterior al inicio del periodo', () => {
        expect(erroresInforme(valido({ fecha_presentacion: '2026-11-20' }), HOY)).toEqual({ fecha_presentacion: MENSAJES_INFORME.presentacionFutura });
        expect(erroresInforme(valido({ fecha_presentacion: HOY }), HOY)).toEqual({});
        expect(erroresInforme(valido({ fecha_presentacion: '2026-09-30' }), HOY)).toEqual({ fecha_presentacion: MENSAJES_INFORME.presentacionAntesDelPeriodo });
        // Dentro del periodo vale: un informe parcial.
        expect(erroresInforme(valido({ fecha_presentacion: '2026-10-15' }), HOY)).toEqual({});
    });

    it('limita el número y el resumen (sin contar los espacios de los extremos)', () => {
        expect(erroresInforme(valido({ numero: 'x'.repeat(51) }), HOY)).toEqual({ numero: MENSAJES_INFORME.numeroLargo });
        expect(erroresInforme(valido({ numero: ` ${'x'.repeat(50)} ` }), HOY)).toEqual({});
        expect(erroresInforme(valido({ resumen: 'x'.repeat(5001) }), HOY)).toEqual({ resumen: MENSAJES_INFORME.resumenLargo });
        expect(erroresInforme(valido({ resumen: 'x'.repeat(5000) }), HOY)).toEqual({});
    });

    it('revisa el tipo y el tamaño del archivo nuevo, como los anexos', () => {
        expect(erroresInforme(valido({ archivo: archivo('informe.PDF') }), HOY)).toEqual({});
        expect(erroresInforme(valido({ archivo: archivo('foto.jpeg') }), HOY)).toEqual({});
        expect(erroresInforme(valido({ archivo: archivo('programa.exe') }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoTipo });
        expect(erroresInforme(valido({ archivo: archivo('sin-extension') }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoTipo });
        expect(erroresInforme(valido({ archivo: archivo('grande.pdf', 10 * 1024 * 1024 + 1) }), HOY)).toEqual({ archivo: MENSAJES_INFORME.archivoGrande });
        expect(erroresInforme(valido({ archivo: archivo('justo.pdf', 10 * 1024 * 1024) }), HOY)).toEqual({});
    });
});

describe('lo que se envía', () => {
    it('al registrar: los campos y el archivo si hay uno', () => {
        const formulario = { ...valido({ numero: '  No. 4 ', resumen: ' Bien. ' }) };
        expect(camposParaEnviar(formulario)).toEqual({
            numero: 'No. 4', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Bien.',
        });
        const conArchivo = archivo('a.pdf');
        expect(camposParaEnviar({ ...formulario, archivo: conArchivo }).archivo).toBe(conArchivo);
    });

    it('al editar: la versión del informe y quitar_archivo; sin el archivo si no cambia', () => {
        expect(camposParaEnviar(valido(), INFORME)).toEqual({
            numero: 'Informe No. 3', periodo_desde: '2026-10-01', periodo_hasta: '2026-10-31', fecha_presentacion: '2026-11-05',
            presentado_por: 'interventoria', resumen: 'Avance según cronograma.', quitar_archivo: '0', actualizado: '2026-11-06 08:30:00',
        });
        expect(camposParaEnviar(valido({ quitar_archivo: true }), INFORME).quitar_archivo).toBe('1');
    });

    it('al editar con un archivo nuevo lo reemplaza: no se pide quitar el anterior', () => {
        const nuevo = archivo('nuevo.pdf');
        const datos = camposParaEnviar(valido({ archivo: nuevo, quitar_archivo: true }), INFORME);
        expect(datos.archivo).toBe(nuevo);
        expect(datos.quitar_archivo).toBe('0');
    });

    it('el número vacío va vacío (el servidor lo guarda como nulo)', () => {
        expect(camposParaEnviar(valido({ numero: '  ' })).numero).toBe('');
    });

    it('datosInforme arma el FormData con los mismos campos', () => {
        const nuevo = new Blob(['%PDF'], { type: 'application/pdf' });
        const datos = datosInforme(valido({ archivo: nuevo }), INFORME);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('resumen')).toBe('Avance según cronograma.');
        expect(datos.get('actualizado')).toBe('2026-11-06 08:30:00');
        expect(datos.get('quitar_archivo')).toBe('0');
        expect(datos.get('archivo')).toBeInstanceOf(Blob);
        expect(datosInforme(valido(), INFORME).has('archivo')).toBe(false);
    });
});

describe('el aviso', () => {
    it('el chip: "Sin informe hace N días"', () => {
        expect(textoAvisoInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16' })).toBe('Sin informe hace 34 días');
        expect(textoAvisoInforme({ dias: 1, desde: '2026-11-18', ultimo_informe: null })).toBe('Sin informe hace 1 día');
        expect(textoAvisoInforme(null)).toBeNull();
        expect(textoAvisoInforme({})).toBeNull();
    });

    it('la franja: según la referencia, el último informe, el acta de inicio o el inicio del contrato', () => {
        expect(textoFranjaInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16', referencia: 'informe' }))
            .toBe('Sin informe de supervisión hace 34 días (último: 16/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: '2026-10-05', ultimo_informe: null, referencia: 'acta_inicio' }))
            .toBe('Sin informe de supervisión hace 45 días (desde el acta de inicio, el 05/10/2026)');
        expect(textoFranjaInforme({ dias: 1, desde: '2026-11-18', ultimo_informe: null, referencia: 'fecha_inicio' }))
            .toBe('Sin informe de supervisión hace 1 día (desde el inicio del contrato, el 18/11/2026)');
        expect(textoFranjaInforme(null)).toBeNull();
    });

    it('la franja sin referencia (una respuesta anterior): por el último informe o desde el inicio', () => {
        expect(textoFranjaInforme({ dias: 34, desde: '2026-10-16', ultimo_informe: '2026-10-16' }))
            .toBe('Sin informe de supervisión hace 34 días (último: 16/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: '2026-10-05', ultimo_informe: null }))
            .toBe('Sin informe de supervisión hace 45 días (desde el inicio del contrato, el 05/10/2026)');
        expect(textoFranjaInforme({ dias: 45, desde: null, ultimo_informe: null, referencia: 'acta_inicio' }))
            .toBe('Sin informe de supervisión hace 45 días (desde el acta de inicio)');
    });

    it('las referencias son las de InformesSupervision::aviso()', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const usadas = [...servicio.matchAll(/=> \[\$[^\]]+, '([a-z_]+)'\]/g)].map((m) => m[1]);
        expect(usadas).toEqual(['informe', 'acta_inicio', 'fecha_inicio']);
    });

    it('el contrato abierto toma el aviso de la respuesta (null si no avisa)', () => {
        const abierto = { id: 3, updated_at: 'v1', aviso_informe: { dias: 40 } };
        expect(contratoTrasInforme(abierto, null)).toEqual({ id: 3, updated_at: 'v1', aviso_informe: null });
        expect(contratoTrasInforme(abierto, undefined)).toEqual({ id: 3, updated_at: 'v1', aviso_informe: null });
        expect(contratoTrasInforme(abierto, { dias: 31 }).aviso_informe).toEqual({ dias: 31 });
    });
});

describe('el informe que ya no existe', () => {
    it('es un 404 (otra persona lo eliminó): se trata como el 409', () => {
        expect(esInformeInexistente({ response: { status: 404, data: { mensaje: 'El informe no existe.' } } })).toBe(true);
        expect(esInformeInexistente({ response: { status: 409 } })).toBe(false);
        expect(esInformeInexistente({ response: { status: 422 } })).toBe(false);
        expect(esInformeInexistente(new Error('red'))).toBe(false);
        expect(esInformeInexistente(undefined)).toBe(false);
    });
});

describe('el diálogo', () => {
    it('explica desde cuándo cuenta el aviso', () => {
        expect(NOTA_FECHA_PRESENTACION).toBe('El aviso «Sin informe» cuenta desde la fecha de presentación del último informe.');
    });

    it('acepta las extensiones del servicio', () => {
        const servicio = leer('../../../app/Services/Contratacion/InformesSupervision.php');
        const lista = servicio.match(/const EXTENSIONES = \[([^\]]+)\]/)[1].match(/[a-z]+/g);
        expect(EXTENSIONES_ARCHIVO).toEqual(lista);
    });
});

describe('los textos de la lista', () => {
    it('el periodo', () => {
        expect(textoPeriodo('2026-10-01', '2026-10-31')).toBe('Del 01/10/2026 al 31/10/2026');
        expect(textoPeriodo('2026-10-01', null)).toBe('—');
    });

    it('el resumen recortado por palabras, con "…" si se recortó', () => {
        expect(resumenRecortado('Corto.', 20)).toEqual({ texto: 'Corto.', recortado: false });
        expect(resumenRecortado('Uno dos tres cuatro cinco', 12)).toEqual({ texto: 'Uno dos tres…', recortado: true });
        expect(resumenRecortado('Palabralarguisima', 5)).toEqual({ texto: 'Palab…', recortado: true });
        expect(resumenRecortado(null)).toEqual({ texto: '', recortado: false });
        expect(resumenRecortado('a'.repeat(160)).recortado).toBe(true);
    });
});
