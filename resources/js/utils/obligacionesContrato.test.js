import { readFileSync } from 'node:fs';
import { describe, it, expect } from 'vitest';
import {
    CAMPOS_OBLIGACION,
    ESTADOS_OBLIGACION,
    EXTENSIONES_ARCHIVO,
    FILTROS_OBLIGACIONES,
    MENSAJES_OBLIGACION,
    NOTA_SIN_PESO,
    TIPOS_OBLIGACION,
    ayudaFranjaObligaciones,
    cambianObligacionesContrato,
    cambiarEstadoObligacion,
    camposParaEnviar,
    contratoConObligaciones,
    contratoTrasObligacion,
    datosContratoDeObligaciones,
    datosObligacion,
    erroresObligacion,
    esObligacionInexistente,
    esVencida,
    etiquetaAccionObligacion,
    etiquetaEstadoObligacion,
    etiquetaPestanaObligaciones,
    etiquetaTipoObligacion,
    filtrarObligaciones,
    filtroTrasGuardar,
    formularioObligacion,
    obligacionVacia,
    ordenarObligaciones,
    resumenObligaciones,
    textoAvisoObligaciones,
    textoFechaObligacion,
    textoFiltroObligaciones,
    textoFranjaObligaciones,
    textoPestanaObligaciones,
    textoVencidasPestana,
} from './obligacionesContrato';

const HOY = '2026-12-03';
const leer = (ruta) => readFileSync(new URL(ruta, import.meta.url), 'utf8');

const OBLIGACION = {
    id: 4,
    tipo: 'especifica',
    descripcion: 'Entregar el plan de manejo de tráfico.',
    fecha_limite: '2026-11-20',
    estado: 'pendiente',
    fecha_cumplimiento: null,
    observacion: null,
    nombre_archivo: 'pmt.pdf',
    ruta_archivo: 'obligaciones_contratos/1764_abc.pdf',
    vencida: true,
    usuario_creo: 'Ana',
    created_at: '2026-11-01 09:00:00',
    updated_at: '2026-11-02 10:30:00',
};

const valido = (cambios = {}) => ({ ...formularioObligacion(OBLIGACION, HOY), ...cambios });
const archivo = (nombre, tamano = 1000) => ({ name: nombre, size: tamano });

describe('los tipos y los estados', () => {
    it('son los de ObligacionContrato, con sus etiquetas', () => {
        const modelo = leer('../../../app/Models/ObligacionContrato.php');
        const valor = (nombre) => modelo.match(new RegExp(`const ${nombre} = '([a-z_]+)'`))[1];
        expect(TIPOS_OBLIGACION.map(([v]) => v)).toEqual([valor('GENERAL'), valor('ESPECIFICA')]);
        expect(TIPOS_OBLIGACION.map(([, e]) => e)).toEqual(['General', 'Específica']);
        expect(ESTADOS_OBLIGACION.map(([v]) => v)).toEqual([valor('PENDIENTE'), valor('CUMPLIDA'), valor('NO_APLICA')]);
        expect(ESTADOS_OBLIGACION.map(([, e]) => e)).toEqual(['Pendiente', 'Cumplida', 'No aplica']);
    });

    it('dan la etiqueta, o una raya sin valor', () => {
        expect(etiquetaTipoObligacion('general')).toBe('General');
        expect(etiquetaTipoObligacion('especifica')).toBe('Específica');
        expect(etiquetaTipoObligacion(null)).toBe('—');
        expect(etiquetaEstadoObligacion('no_aplica')).toBe('No aplica');
        expect(etiquetaEstadoObligacion('cumplida')).toBe('Cumplida');
        expect(etiquetaEstadoObligacion('otro')).toBe('otro');
    });
});

describe('los mensajes', () => {
    it('son los del servicio y del controlador', () => {
        const servicio = leer('../../../app/Services/Contratacion/ObligacionesContrato.php');
        const controlador = leer('../../../app/Http/Controllers/ObligacionContratoController.php');
        const constante = (nombre) => servicio.match(new RegExp(`const ${nombre} = '([^']+)'`))[1];
        const regla = (clave) => controlador.match(new RegExp(`'${clave.replace('.', '\\.')}' => '([^']+)'`))[1];
        expect(MENSAJES_OBLIGACION.sinCumplimiento).toBe(constante('SIN_CUMPLIMIENTO'));
        expect(MENSAJES_OBLIGACION.cumplimientoFuturo).toBe(constante('CUMPLIMIENTO_FUTURO'));
        expect(MENSAJES_OBLIGACION.sinObservacion).toBe(constante('SIN_OBSERVACION'));
        expect(MENSAJES_OBLIGACION.sinTipo).toBe(regla('tipo.required'));
        expect(MENSAJES_OBLIGACION.sinTipo).toBe(regla('tipo.in'));
        expect(MENSAJES_OBLIGACION.sinDescripcion).toBe(regla('descripcion.required'));
        expect(MENSAJES_OBLIGACION.descripcionLarga).toBe(regla('descripcion.max'));
        expect(MENSAJES_OBLIGACION.sinEstado).toBe(regla('estado.in'));
        expect(MENSAJES_OBLIGACION.observacionLarga).toBe(regla('observacion.max'));
        expect(MENSAJES_OBLIGACION.archivoTipo).toBe(regla('archivo.mimes'));
        expect(MENSAJES_OBLIGACION.archivoGrande).toBe(regla('archivo.max'));
    });

    it('las extensiones del archivo son las del controlador', () => {
        const controlador = leer('../../../app/Http/Controllers/ObligacionContratoController.php');
        expect(controlador).toContain(`'extensions:${EXTENSIONES_ARCHIVO.join(',')}'`);
    });
});

describe('el formulario', () => {
    it('vacío: pendiente, sin tipo ni fechas', () => {
        expect(obligacionVacia()).toEqual({
            tipo: '', descripcion: '', fecha_limite: '', estado: 'pendiente', fecha_cumplimiento: '', observacion: '',
            archivo: null, quitar_archivo: false,
        });
        expect(formularioObligacion(null, HOY)).toEqual(obligacionVacia());
    });

    it('desde una obligación toma sus datos (fechas sin hora, nulos como texto vacío)', () => {
        expect(formularioObligacion({ ...OBLIGACION, fecha_limite: '2026-11-20 00:00:00' }, HOY)).toEqual({
            tipo: 'especifica', descripcion: 'Entregar el plan de manejo de tráfico.', fecha_limite: '2026-11-20', estado: 'pendiente',
            fecha_cumplimiento: '', observacion: '', archivo: null, quitar_archivo: false,
        });
    });

    it('"Marcar cumplida" abre con estado cumplida y la fecha de hoy', () => {
        expect(formularioObligacion(OBLIGACION, HOY, { marcarCumplida: true })).toMatchObject({ estado: 'cumplida', fecha_cumplimiento: HOY });
    });

    it('al pasar a cumplida propone hoy si no hay fecha; al salir la conserva (no se envía)', () => {
        const pendiente = valido();
        expect(cambiarEstadoObligacion(pendiente, 'cumplida', HOY)).toMatchObject({ estado: 'cumplida', fecha_cumplimiento: HOY });
        expect(cambiarEstadoObligacion({ ...pendiente, fecha_cumplimiento: '2026-11-30' }, 'cumplida', HOY).fecha_cumplimiento).toBe('2026-11-30');
        expect(cambiarEstadoObligacion({ ...pendiente, estado: 'cumplida', fecha_cumplimiento: HOY }, 'no_aplica', HOY))
            .toMatchObject({ estado: 'no_aplica', fecha_cumplimiento: HOY });
    });

    it('nombra los campos como la API', () => {
        expect(CAMPOS_OBLIGACION).toEqual(['tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'archivo']);
    });
});

describe('los errores locales', () => {
    it('sin errores con un formulario válido (la fecha límite puede ser pasada o futura)', () => {
        expect(erroresObligacion(valido(), HOY)).toEqual({});
        expect(erroresObligacion(valido({ fecha_limite: '2027-06-30' }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ fecha_limite: '' }), HOY)).toEqual({});
    });

    it('pide el tipo y la descripción', () => {
        expect(erroresObligacion({ ...obligacionVacia(), descripcion: '   ' }, HOY)).toEqual({
            tipo: MENSAJES_OBLIGACION.sinTipo,
            descripcion: MENSAJES_OBLIGACION.sinDescripcion,
        });
        expect(erroresObligacion(valido({ tipo: 'otro' }), HOY)).toEqual({ tipo: MENSAJES_OBLIGACION.sinTipo });
        expect(erroresObligacion(valido({ estado: 'otro' }), HOY)).toEqual({ estado: MENSAJES_OBLIGACION.sinEstado });
    });

    it('cumplida: pide la fecha de cumplimiento, no posterior a hoy', () => {
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: '' }), HOY)).toEqual({ fecha_cumplimiento: MENSAJES_OBLIGACION.sinCumplimiento });
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: '2026-12-04' }), HOY)).toEqual({ fecha_cumplimiento: MENSAJES_OBLIGACION.cumplimientoFuturo });
        expect(erroresObligacion(valido({ estado: 'cumplida', fecha_cumplimiento: HOY }), HOY)).toEqual({});
    });

    it('con otro estado no mira la fecha de cumplimiento (no se envía)', () => {
        expect(erroresObligacion(valido({ estado: 'pendiente', fecha_cumplimiento: '2027-01-01' }), HOY)).toEqual({});
    });

    it('no aplica: pide la observación', () => {
        expect(erroresObligacion(valido({ estado: 'no_aplica', observacion: '  ' }), HOY)).toEqual({ observacion: MENSAJES_OBLIGACION.sinObservacion });
        expect(erroresObligacion(valido({ estado: 'no_aplica', observacion: 'El contrato no incluye esa actividad.' }), HOY)).toEqual({});
    });

    it('limita la descripción y la observación (sin contar los espacios de los extremos)', () => {
        expect(erroresObligacion(valido({ descripcion: 'x'.repeat(5001) }), HOY)).toEqual({ descripcion: MENSAJES_OBLIGACION.descripcionLarga });
        expect(erroresObligacion(valido({ descripcion: ` ${'x'.repeat(5000)} ` }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ observacion: 'x'.repeat(2001) }), HOY)).toEqual({ observacion: MENSAJES_OBLIGACION.observacionLarga });
        expect(erroresObligacion(valido({ observacion: 'x'.repeat(2000) }), HOY)).toEqual({});
    });

    it('revisa el tipo y el tamaño del archivo nuevo', () => {
        expect(erroresObligacion(valido({ archivo: archivo('acta.PDF') }), HOY)).toEqual({});
        expect(erroresObligacion(valido({ archivo: archivo('programa.exe') }), HOY)).toEqual({ archivo: MENSAJES_OBLIGACION.archivoTipo });
        expect(erroresObligacion(valido({ archivo: archivo('grande.pdf', 10 * 1024 * 1024 + 1) }), HOY)).toEqual({ archivo: MENSAJES_OBLIGACION.archivoGrande });
        expect(erroresObligacion(valido({ archivo: archivo('justo.pdf', 10 * 1024 * 1024) }), HOY)).toEqual({});
    });
});

describe('lo que se envía', () => {
    it('al registrar: los campos (textos recortados) y el archivo si hay uno; sin fecha de cumplimiento si no está cumplida', () => {
        const formulario = { ...obligacionVacia(), tipo: 'general', descripcion: '  Afiliar al personal. ', fecha_limite: '2026-12-15', fecha_cumplimiento: HOY };
        expect(camposParaEnviar(formulario)).toEqual({
            tipo: 'general', descripcion: 'Afiliar al personal.', fecha_limite: '2026-12-15', estado: 'pendiente', observacion: '',
        });
        const conArchivo = archivo('a.pdf');
        expect(camposParaEnviar({ ...formulario, archivo: conArchivo }).archivo).toBe(conArchivo);
    });

    it('con cumplida va la fecha de cumplimiento', () => {
        expect(camposParaEnviar(valido({ estado: 'cumplida', fecha_cumplimiento: HOY })).fecha_cumplimiento).toBe(HOY);
    });

    it('al editar: la versión y quitar_archivo; un archivo nuevo reemplaza sin pedir quitar', () => {
        expect(camposParaEnviar(valido(), OBLIGACION)).toEqual({
            tipo: 'especifica', descripcion: 'Entregar el plan de manejo de tráfico.', fecha_limite: '2026-11-20', estado: 'pendiente', observacion: '',
            quitar_archivo: '0', actualizado: '2026-11-02 10:30:00',
        });
        expect(camposParaEnviar(valido({ quitar_archivo: true }), OBLIGACION).quitar_archivo).toBe('1');
        const nuevo = archivo('nuevo.pdf');
        const datos = camposParaEnviar(valido({ archivo: nuevo, quitar_archivo: true }), OBLIGACION);
        expect(datos.archivo).toBe(nuevo);
        expect(datos.quitar_archivo).toBe('0');
    });

    it('datosObligacion arma el FormData con los mismos campos', () => {
        const nuevo = new Blob(['%PDF'], { type: 'application/pdf' });
        const datos = datosObligacion(valido({ archivo: nuevo, estado: 'cumplida', fecha_cumplimiento: HOY }), OBLIGACION);
        expect(datos).toBeInstanceOf(FormData);
        expect(datos.get('estado')).toBe('cumplida');
        expect(datos.get('fecha_cumplimiento')).toBe(HOY);
        expect(datos.get('actualizado')).toBe('2026-11-02 10:30:00');
        expect(datos.get('archivo')).toBeInstanceOf(Blob);
        expect(datosObligacion(valido(), OBLIGACION).has('archivo')).toBe(false);
        expect(datosObligacion(valido(), OBLIGACION).has('fecha_cumplimiento')).toBe(false);
    });
});

describe('vencidas, orden y resumen', () => {
    const lista = [
        { id: 1, estado: 'cumplida', fecha_limite: '2026-11-01', updated_at: '2026-11-10 08:00:00' },
        { id: 2, estado: 'pendiente', fecha_limite: null, updated_at: '2026-11-01 08:00:00' },
        { id: 3, estado: 'pendiente', fecha_limite: '2026-12-10', updated_at: '2026-11-01 08:00:00' },
        { id: 4, estado: 'pendiente', fecha_limite: '2026-11-20', updated_at: '2026-11-01 08:00:00' },
        { id: 5, estado: 'no_aplica', fecha_limite: '2026-10-01', updated_at: '2026-11-20 08:00:00' },
        { id: 6, estado: 'pendiente', fecha_limite: HOY, updated_at: '2026-11-01 08:00:00' },
    ];

    it('vencida: pendiente con fecha límite anterior a hoy (la de hoy todavía no)', () => {
        expect(esVencida({ estado: 'pendiente', fecha_limite: '2026-12-02' }, HOY)).toBe(true);
        expect(esVencida({ estado: 'pendiente', fecha_limite: HOY }, HOY)).toBe(false);
        expect(esVencida({ estado: 'pendiente', fecha_limite: null }, HOY)).toBe(false);
        expect(esVencida({ estado: 'cumplida', fecha_limite: '2026-01-01' }, HOY)).toBe(false);
        expect(esVencida({ estado: 'pendiente', fecha_limite: '2026-12-02 00:00:00' }, HOY)).toBe(true);
    });

    it('ordena como la API: pendientes por fecha límite (sin fecha al final), luego las cerradas de la última actualizada a la primera', () => {
        expect(ordenarObligaciones(lista).map((o) => o.id)).toEqual([4, 6, 3, 2, 5, 1]);
        expect(lista.map((o) => o.id)).toEqual([1, 2, 3, 4, 5, 6]);
    });

    it('resume como la API', () => {
        expect(resumenObligaciones(lista, HOY)).toEqual({ total: 6, pendientes: 4, cumplidas: 1, no_aplica: 1, vencidas: 1 });
        expect(resumenObligaciones([], HOY)).toEqual({ total: 0, pendientes: 0, cumplidas: 0, no_aplica: 0, vencidas: 0 });
    });

    it('en un contrato anulado o liquidado la API marca vencida: false: ni el resumen, ni el filtro, ni la fecha la cuentan', () => {
        const delLiquidado = lista.map((o) => ({ ...o, vencida: false }));
        expect(resumenObligaciones(delLiquidado, HOY).vencidas).toBe(0);
        expect(filtrarObligaciones(delLiquidado, 'vencidas', HOY)).toEqual([]);
        // Sin aviso de vencida, pero la fecha ya pasó: ni "Venció" ni "Vence el" (que suena a futuro).
        expect(textoFechaObligacion(delLiquidado.find((o) => o.id === 4), HOY)).toBe('Fecha límite: 20/11/2026');
        // El resumen de la API (vencidas 0) y el aviso (null): sin indicador en la pestaña.
        expect(textoVencidasPestana({ total: 6, pendientes: 4, vencidas: 0 }, null)).toBeNull();
    });

    it('filtra por estado (las vencidas por la marca de la API o por la fecha)', () => {
        const conMarca = lista.map((o) => ({ ...o, vencida: esVencida(o, HOY) }));
        expect(filtrarObligaciones(conMarca, 'todas', HOY).map((o) => o.id)).toEqual([1, 2, 3, 4, 5, 6]);
        expect(filtrarObligaciones(conMarca, 'pendiente', HOY).map((o) => o.id)).toEqual([2, 3, 4, 6]);
        expect(filtrarObligaciones(conMarca, 'vencidas', HOY).map((o) => o.id)).toEqual([4]);
        expect(filtrarObligaciones(lista, 'vencidas', HOY).map((o) => o.id)).toEqual([4]);
        expect(filtrarObligaciones(conMarca, 'cumplida', HOY).map((o) => o.id)).toEqual([1]);
        expect(filtrarObligaciones(conMarca, 'no_aplica', HOY).map((o) => o.id)).toEqual([5]);
        expect(filtrarObligaciones(null, 'todas', HOY)).toEqual([]);
    });

    it('los filtros con su cantidad, desde el resumen', () => {
        expect(FILTROS_OBLIGACIONES.map(([v]) => v)).toEqual(['todas', 'pendiente', 'vencidas', 'cumplida', 'no_aplica']);
        const resumen = { total: 6, pendientes: 4, cumplidas: 1, no_aplica: 1, vencidas: 1 };
        expect(FILTROS_OBLIGACIONES.map(([v]) => textoFiltroObligaciones(v, resumen))).toEqual([
            'Todas (6)', 'Pendientes (4)', 'Vencidas (1)', 'Cumplidas (1)', 'No aplica (1)',
        ]);
        expect(textoFiltroObligaciones('todas', null)).toBe('Todas');
    });
});

describe('los textos', () => {
    it('la fecha de cada obligación: venció, vence, cumplida o sin fecha', () => {
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-11-20', vencida: true }, HOY)).toBe('Venció el 20/11/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-11-20' }, HOY)).toBe('Venció el 20/11/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: HOY }, HOY)).toBe('Vence hoy');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: '2026-12-10' }, HOY)).toBe('Vence el 10/12/2026');
        expect(textoFechaObligacion({ estado: 'pendiente', fecha_limite: null }, HOY)).toBe('Sin fecha límite');
        expect(textoFechaObligacion({ estado: 'cumplida', fecha_limite: '2026-11-20', fecha_cumplimiento: '2026-11-25' }, HOY)).toBe('Cumplida el 25/11/2026');
        expect(textoFechaObligacion({ estado: 'no_aplica', fecha_limite: '2026-11-20' }, HOY)).toBe('Fecha límite: 20/11/2026');
        expect(textoFechaObligacion({ estado: 'no_aplica', fecha_limite: null }, HOY)).toBe('Sin fecha límite');
    });

    it('el chip de las listas: "N obligaciones vencidas"', () => {
        expect(textoAvisoObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' })).toBe('2 obligaciones vencidas');
        expect(textoAvisoObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('1 obligación vencida');
        expect(textoAvisoObligaciones({ vencidas: 0 })).toBeNull();
        expect(textoAvisoObligaciones(null)).toBeNull();
        expect(textoAvisoObligaciones({})).toBeNull();
    });

    it('la franja del contrato, con la más antigua', () => {
        expect(textoFranjaObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' })).toBe('2 obligaciones vencidas: la más antigua venció el 05/11/2026');
        expect(textoFranjaObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('1 obligación vencida: venció el 05/11/2026');
        expect(textoFranjaObligaciones({ vencidas: 3, proxima_vencida: null })).toBe('3 obligaciones vencidas');
        expect(textoFranjaObligaciones(null)).toBeNull();
    });

    it('la ayuda de la franja, en singular con una sola vencida', () => {
        expect(ayudaFranjaObligaciones({ vencidas: 1, proxima_vencida: '2026-11-05' }))
            .toBe('Revísala en la pestaña «Obligaciones»: márcala cumplida o explica por qué no aplica.');
        expect(ayudaFranjaObligaciones({ vencidas: 2, proxima_vencida: '2026-11-05' }))
            .toBe('Revísalas en la pestaña «Obligaciones»: márcalas cumplidas o explica por qué no aplican.');
        expect(ayudaFranjaObligaciones(null)).toBeNull();
        expect(ayudaFranjaObligaciones({ vencidas: 0 })).toBeNull();
    });

    it('la pestaña: el total y las vencidas', () => {
        expect(textoPestanaObligaciones({ total: 5, vencidas: 2 })).toBe('Obligaciones (5)');
        expect(textoPestanaObligaciones(null)).toBe('Obligaciones');
        // Mientras la lista no carga, las pendientes del contrato.
        expect(textoPestanaObligaciones(null, 3)).toBe('Obligaciones (3 pendientes)');
        expect(textoPestanaObligaciones(null, 1)).toBe('Obligaciones (1 pendiente)');
        expect(textoPestanaObligaciones(null, 0)).toBe('Obligaciones');
        expect(textoPestanaObligaciones(null, undefined)).toBe('Obligaciones');
        // Con la lista, el total (aunque el contrato traiga pendientes).
        expect(textoPestanaObligaciones({ total: 5, vencidas: 2 }, 3)).toBe('Obligaciones (5)');
        expect(textoVencidasPestana({ total: 5, vencidas: 2 })).toBe('2 vencidas');
        expect(textoVencidasPestana({ total: 5, vencidas: 1 })).toBe('1 vencida');
        expect(textoVencidasPestana({ total: 5, vencidas: 0 })).toBeNull();
        // Sin la lista todavía, por el aviso del contrato.
        expect(textoVencidasPestana(null, { vencidas: 3, proxima_vencida: '2026-11-01' })).toBe('3 vencidas');
        expect(textoVencidasPestana(null, null)).toBeNull();
    });

    it('el nombre accesible de la pestaña, con el número y el indicador separados', () => {
        expect(etiquetaPestanaObligaciones({ total: 3, vencidas: 2 })).toBe('Obligaciones, 3 en total, 2 vencidas');
        expect(etiquetaPestanaObligaciones({ total: 1, vencidas: 1 })).toBe('Obligaciones, 1 en total, 1 vencida');
        expect(etiquetaPestanaObligaciones({ total: 4, vencidas: 0 })).toBe('Obligaciones, 4 en total');
        expect(etiquetaPestanaObligaciones(null, 2, { vencidas: 1, proxima_vencida: '2026-11-05' })).toBe('Obligaciones, 2 pendientes, 1 vencida');
        expect(etiquetaPestanaObligaciones(null, 1, null)).toBe('Obligaciones, 1 pendiente');
        expect(etiquetaPestanaObligaciones(null, 0, null)).toBe('Obligaciones');
        // Con la lista, el aviso no cuenta: manda el resumen.
        expect(etiquetaPestanaObligaciones({ total: 2, vencidas: 0 }, 2, { vencidas: 1 })).toBe('Obligaciones, 2 en total');
    });

    it('el nombre accesible de las acciones de cada fila lleva la descripción recortada', () => {
        expect(etiquetaAccionObligacion('Marcar cumplida', OBLIGACION)).toBe('Marcar cumplida: «Entregar el plan de manejo de tráfico.»');
        expect(etiquetaAccionObligacion('Editar obligación', { descripcion: '  Afiliar  ' })).toBe('Editar obligación: «Afiliar»');
        const larga = { descripcion: `${'palabra '.repeat(20)}final` };
        const etiqueta = etiquetaAccionObligacion('Eliminar obligación', larga);
        expect(etiqueta.startsWith('Eliminar obligación: «palabra')).toBe(true);
        expect(etiqueta.endsWith('…»')).toBe(true);
        expect(etiqueta.length).toBeLessThan(90);
        expect(etiquetaAccionObligacion('Eliminar obligación', { descripcion: '' })).toBe('Eliminar obligación');
        expect(etiquetaAccionObligacion('Eliminar obligación', null)).toBe('Eliminar obligación');
    });

    it('la nota de que no tienen peso', () => {
        expect(NOTA_SIN_PESO).toBe('Las obligaciones no tienen peso: no cambian el avance físico, que se mide con las actividades.');
    });
});

describe('el contrato abierto tras un cambio', () => {
    it('toma el aviso y las pendientes de la respuesta; la versión no cambia', () => {
        const abierto = { id: 3, updated_at: 'v1', aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 };
        expect(contratoTrasObligacion(abierto, null, { total: 2, pendientes: 1, cumplidas: 1, no_aplica: 0, vencidas: 0 })).toEqual({
            id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 1,
        });
        expect(contratoTrasObligacion(abierto, undefined, undefined)).toEqual({
            id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 2,
        });
    });
});

describe('el contrato abierto tras recargar la lista', () => {
    const abierto = { id: 3, updated_at: 'v1', aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 };

    it('toma de la respuesta del GET el aviso y las pendientes', () => {
        expect(datosContratoDeObligaciones({ obligaciones: [], resumen: {}, aviso_obligaciones: null, obligaciones_pendientes: 0 }))
            .toEqual({ aviso_obligaciones: null, obligaciones_pendientes: 0 });
        expect(datosContratoDeObligaciones({ aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-10-01' }, obligaciones_pendientes: '3' }))
            .toEqual({ aviso_obligaciones: { vencidas: 2, proxima_vencida: '2026-10-01' }, obligaciones_pendientes: 3 });
        // Una respuesta sin esos campos no cambia nada.
        expect(datosContratoDeObligaciones({ obligaciones: [], resumen: {} })).toBeNull();
        expect(datosContratoDeObligaciones(null)).toBeNull();
    });

    it('los aplica sin tocar la versión, y dice si cambian', () => {
        const datos = { aviso_obligaciones: null, obligaciones_pendientes: 1 };
        expect(contratoConObligaciones(abierto, datos)).toEqual({ id: 3, updated_at: 'v1', aviso_obligaciones: null, obligaciones_pendientes: 1 });
        expect(contratoConObligaciones(abierto, null)).toBe(abierto);
        expect(cambianObligacionesContrato(abierto, datos)).toBe(true);
        expect(cambianObligacionesContrato(abierto, { aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-05' }, obligaciones_pendientes: 2 })).toBe(false);
        expect(cambianObligacionesContrato(abierto, { aviso_obligaciones: { vencidas: 1, proxima_vencida: '2026-11-04' }, obligaciones_pendientes: 2 })).toBe(true);
        expect(cambianObligacionesContrato({ id: 3 }, { aviso_obligaciones: null, obligaciones_pendientes: 0 })).toBe(false);
        expect(cambianObligacionesContrato(abierto, null)).toBe(false);
        expect(cambianObligacionesContrato(null, datos)).toBe(false);
    });
});

describe('el filtro tras guardar', () => {
    it('vuelve a "Todas" si la obligación guardada no pasa el filtro activo', () => {
        const cumplida = { ...OBLIGACION, estado: 'cumplida', fecha_cumplimiento: HOY, vencida: false };
        expect(filtroTrasGuardar('pendiente', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('vencidas', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('cumplida', cumplida, HOY)).toBe('cumplida');
        expect(filtroTrasGuardar('todas', cumplida, HOY)).toBe('todas');
        expect(filtroTrasGuardar('vencidas', OBLIGACION, HOY)).toBe('vencidas');
        expect(filtroTrasGuardar('pendiente', OBLIGACION, HOY)).toBe('pendiente');
        // Sin la obligación en la respuesta, el filtro no cambia.
        expect(filtroTrasGuardar('pendiente', null, HOY)).toBe('pendiente');
    });
});

describe('la obligación que ya no existe', () => {
    it('es un 404 (otra persona la eliminó): se trata como el 409', () => {
        expect(esObligacionInexistente({ response: { status: 404, data: { mensaje: 'La obligación no existe.' } } })).toBe(true);
        expect(esObligacionInexistente({ response: { status: 409 } })).toBe(false);
        expect(esObligacionInexistente(new Error('red'))).toBe(false);
        expect(esObligacionInexistente(undefined)).toBe(false);
    });
});
