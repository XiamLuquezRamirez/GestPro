import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faCheck, faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada } from '../../utils/contratacion';
import { erroresCierre } from '../../utils/contratos';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import {
    ACEPTA_ARCHIVO, CAMPOS_OBLIGACION, ESTADOS_OBLIGACION, FILTROS_OBLIGACIONES, NOTA_SIN_PESO, TIPOS_OBLIGACION, ayudaFranjaObligaciones,
    cambiarEstadoObligacion, datosObligacion, erroresObligacion, esObligacionInexistente, esVencida, etiquetaAccionObligacion,
    etiquetaEstadoObligacion, etiquetaTipoObligacion, filtrarObligaciones, filtroTrasGuardar, formularioObligacion, textoFechaObligacion,
    textoFiltroObligaciones, textoFranjaObligaciones,
} from '../../utils/obligacionesContrato';
import { resumenRecortado } from '../../utils/informesSupervision';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// La evidencia se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

// El tono del chip de estado de cada obligación (las vencidas, en coral).
const TONO_ESTADO = { pendiente: 'azul', cumplida: 'verde', no_aplica: 'neutro' };

/**
 * Las obligaciones del contrato `contratoId` (GET /contratos/{id}/obligaciones): `obligaciones` y
 * `resumen` son null mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron.
 * `cargar()` las vuelve a pedir y resuelve true si llegaron; `aplicarResumen(resumen)` pone el
 * resumen que trae una respuesta de guardar o eliminar sin esperar la recarga. Al cambiar de
 * contrato, lo del anterior se borra y su respuesta pendiente se descarta. `alCargar(data)`
 * (opcional) recibe cada respuesta que llega, con el `aviso_obligaciones` y las
 * `obligaciones_pendientes` del contrato.
 */
export const useObligacionesContrato = (contratoId, alCargar = null) => {
    const [obligaciones, setObligaciones] = useState(null);
    const [resumen, setResumen] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);
    // La de este render: cargar() no cambia por ella.
    const alCargarRef = useRef(alCargar);
    alCargarRef.current = alCargar;

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/obligaciones`);
            if (propio !== turno.current) return false;
            setObligaciones(Array.isArray(data?.obligaciones) ? data.obligaciones : []);
            setResumen(data?.resumen ?? null);
            setError(null);
            alCargarRef.current?.(data);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir las del nuevo, fuera las del anterior.
    useEffect(() => {
        ++turno.current;
        setObligaciones(null);
        setResumen(null);
        setError(null);
        cargar();
    }, [cargar]);

    const aplicarResumen = useCallback((nuevo) => { if (nuevo) setResumen(nuevo); }, []);

    return { obligaciones, resumen, error, cargar, aplicarResumen };
};

/**
 * La franja de la información del contrato cuando tiene obligaciones vencidas
 * (`aviso_obligaciones`): "2 obligaciones vencidas: la más antigua venció el …". Nada sin aviso.
 */
export const FranjaObligaciones = ({ aviso }) => {
    const texto = textoFranjaObligaciones(aviso);
    if (!texto) return null;
    return (
        <div className="ct-suspension ct-suspension-vencida" role="status">
            <strong>{texto}</strong>
            <small>{ayudaFranjaObligaciones(aviso)} {NOTA_SIN_PESO}</small>
        </div>
    );
};

/**
 * El diálogo para registrar (sin `obligacion`) o editar una obligación: tipo, descripción, fecha
 * límite, estado, fecha de cumplimiento (solo cumplida), observación (obligatoria con no aplica) y
 * la evidencia en archivo (al editar, la actual se puede quitar o reemplazar). Con
 * `marcarCumplida` empieza en cumplida con la fecha de hoy. Valida como el servidor (hoy en
 * Bogotá) y muestra junto a cada campo los errores de un 422. Un cerrojo síncrono
 * (`enviandoRef`) evita un doble envío.
 *
 * - `onGuardado(data)`: la respuesta ({ obligacion, resumen, aviso_obligaciones }).
 * - `onDesactualizado(error)`: un 409 o, al editar, un 404; quien lo pinta cierra, avisa y recarga.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoObligacion = ({ contrato, obligacion = null, marcarCumplida = false, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioObligacion(obligacion, hoy, { marcarCumplida }));
    const [errores, setErrores] = useState({});
    const [general, setGeneral] = useState(null);
    const [enviando, setEnviando] = useState(false);
    const enviandoRef = useRef(false);
    const [foco, setFoco] = useState(0);
    const cuerpo = useRef(null);
    const entradaArchivo = useRef(null);

    // Tras un error, el foco va al primer campo con error.
    useEffect(() => {
        if (!foco) return;
        const campo = CAMPOS_OBLIGACION.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
        if (name === 'estado') {
            // El estado decide qué se pide: la fecha de cumplimiento o la observación.
            limpiarError('fecha_cumplimiento');
            limpiarError('observacion');
            setFormulario((prev) => cambiarEstadoObligacion(prev, value, hoy));
            return;
        }
        setFormulario((prev) => ({ ...prev, [name]: value }));
    };

    const elegirArchivo = (e) => {
        limpiarError('archivo');
        const elegido = e.target.files?.[0] ?? null;
        setFormulario((prev) => ({ ...prev, archivo: elegido }));
    };

    const descartarArchivo = () => {
        limpiarError('archivo');
        if (entradaArchivo.current) entradaArchivo.current.value = '';
        setFormulario((prev) => ({ ...prev, archivo: null }));
    };

    const enviar = async (e) => {
        e.preventDefault();
        if (enviandoRef.current) return;
        const locales = erroresObligacion(formulario, hoy);
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = obligacion ? `/obligaciones-contrato/${obligacion.id}` : `/contratos/${contrato.id}/obligaciones`;
            const { data } = await axios.post(ruta, datosObligacion(formulario, obligacion), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (obligacion && esObligacionInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo o un `mensaje` ("El contrato está anulado.").
            const delServidor = erroresCierre(error, CAMPOS_OBLIGACION);
            if (delServidor) {
                setErrores(delServidor.campos);
                setGeneral(delServidor.general);
                if (Object.keys(delServidor.campos).length) setFoco((n) => n + 1);
                return;
            }
            setGeneral(mensajeApi(error));
        }
    };

    const cerrar = () => { if (!enviandoRef.current) onCerrar(); };

    const describir = (nombre, nota) => [
        errores[nombre] ? `obligacion-${nombre}-error` : null, nota ? `obligacion-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    // Un campo con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`obligacion-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `obligacion-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, nota),
            })}
            {nota && <small id={`obligacion-${nombre}-nota`} className="ct-secop-nota">{nota}</small>}
            {errores[nombre] && <small id={`obligacion-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>}
        </div>
    );

    const cumplida = formulario.estado === 'cumplida';
    const noAplica = formulario.estado === 'no_aplica';
    const conArchivoActual = Boolean(obligacion?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';
    let titulo = 'Agregar una obligación';
    if (obligacion) titulo = marcarCumplida ? 'Marcar la obligación como cumplida' : 'Editar la obligación';

    return (
        <DialogoSecop titulo={titulo} etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`} estrecho onCerrar={cerrar}>
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    {NOTA_SIN_PESO} El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {campo('tipo', 'Tipo *', (
                    <select>
                        <option value="">Elige…</option>
                        {TIPOS_OBLIGACION.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {campo('fecha_limite', 'Fecha límite (opcional)', <input type="date" />, {
                    nota: 'Si pasa y sigue pendiente, el contrato avisa que está vencida.',
                })}
                {campo('descripcion', 'Obligación *', (
                    <textarea rows="3" maxLength={5000} placeholder="Qué debe hacer el contratista" />
                ), { ancho: true })}
                {campo('estado', 'Estado *', (
                    <select>
                        {ESTADOS_OBLIGACION.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {cumplida && campo('fecha_cumplimiento', 'Fecha de cumplimiento *', <input type="date" max={hoy} />)}
                {campo('observacion', noAplica ? 'Por qué no aplica *' : 'Observación (opcional)', (
                    <textarea
                        rows="3"
                        maxLength={2000}
                        placeholder={noAplica ? 'Explica por qué esta obligación no aplica' : 'La evidencia del cumplimiento o una nota'}
                    />
                ), { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="obligacion-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar la evidencia (opcional)' : 'Evidencia en archivo (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{obligacion.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Evidencia actual:{' '}
                                    <a href={urlArchivo(obligacion.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {obligacion.nombre_archivo || 'ver archivo'}
                                    </a>
                                </span>
                            )}
                            <button
                                type="button"
                                className="gp-boton"
                                disabled={enviando}
                                onClick={() => setFormulario((prev) => ({ ...prev, quitar_archivo: !prev.quitar_archivo }))}
                            >
                                {formulario.quitar_archivo ? 'Conservar el archivo' : 'Quitar el archivo'}
                            </button>
                        </div>
                    )}
                    <input
                        ref={entradaArchivo}
                        type="file"
                        id="obligacion-archivo"
                        name="archivo"
                        accept={ACEPTA_ARCHIVO}
                        onChange={elegirArchivo}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.archivo)}
                        aria-describedby={describir('archivo', notaArchivo)}
                    />
                    {formulario.archivo && (
                        <div className="ct-informe-archivo-actual">
                            <span>{conArchivoActual ? 'Reemplaza al actual: ' : 'Se subirá: '}<strong>{formulario.archivo.name}</strong></span>
                            <button type="button" className="gp-boton" onClick={descartarArchivo} disabled={enviando}>No subirlo</button>
                        </div>
                    )}
                    <small id="obligacion-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {errores.archivo && <small id="obligacion-archivo-error" className="ct-error-campo" role="alert">{errores.archivo}</small>}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (obligacion ? 'Guardar cambios' : 'Agregar obligación')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

// La descripción de una fila: recortada, con "Ver más" / "Ver menos" si no cabe.
const TextoLargo = ({ texto }) => {
    const [abierto, setAbierto] = useState(false);
    const corto = resumenRecortado(texto, 180);
    return (
        <span className="ct-informe-resumen">
            {abierto || !corto.recortado ? String(texto ?? '').trim() : corto.texto}
            {corto.recortado && (
                <button type="button" className="ct-informe-ver-mas" onClick={() => setAbierto((v) => !v)} aria-expanded={abierto}>
                    {abierto ? 'Ver menos' : 'Ver más'}
                </button>
            )}
        </span>
    );
};

/**
 * La pestaña «Obligaciones» de un contrato guardado: la nota de que no tienen peso, los filtros por
 * estado (con su cantidad), la lista (pendientes primero; las vencidas resaltadas con "Venció el
 * …") y, con `puedeEditar`, agregar (salvo un contrato anulado), editar, eliminar y "Marcar
 * cumplida" en las pendientes. Quien la pinta tiene la lista (useObligacionesContrato).
 *
 * - `obligaciones`, `resumen`, `error`, `onRecargar()`: la lista, su resumen, el error de su carga
 *   y volver a pedirla.
 * - `onCambio(aviso, resumen)`: tras registrar, editar o eliminar, el `aviso_obligaciones` y el
 *   resumen que trae la respuesta (quien la pinta los pone en el contrato abierto y recarga listas).
 *   Tras un 409, un 404 o un error al eliminar no hay respuesta: la lista se recarga y su GET trae
 *   el aviso y las pendientes del contrato (useObligacionesContrato, `alCargar`).
 */
const ObligacionesContrato = ({ contrato, obligaciones, resumen, error, puedeEditar, onRecargar, onCambio }) => {
    const hoy = fechaHoyBogota();
    const [filtro, setFiltro] = useState('todas');
    // El diálogo abierto: null, { obligacion: null } (agregar), { obligacion } (editar) o
    // { obligacion, marcarCumplida: true }.
    const [dialogo, setDialogo] = useState(null);
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';

    const trasCambio = async (data, titulo) => {
        onCambio(data?.aviso_obligaciones ?? null, data?.resumen ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de obligaciones: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const actual = dialogo;
        setDialogo(null);
        // Si lo guardado no pasa el filtro activo, se vuelve a "Todas" para que se vea.
        setFiltro((prev) => filtroTrasGuardar(prev, data?.obligacion, hoy));
        let titulo = 'Obligación agregada';
        if (actual?.obligacion) titulo = data?.obligacion?.estado === 'cumplida' && actual.marcarCumplida ? 'Obligación cumplida' : 'Obligación actualizada';
        await trasCambio(data, titulo);
    };

    // Otra persona cambió (409) o eliminó (404) la obligación: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó la obligación', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (obligacion) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(obligacion.id);
        try {
            await confirmarYEliminar(obligacion);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (obligacion) => {
        const corta = resumenRecortado(obligacion.descripcion, 80).texto;
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar la obligación?',
            text: `Se eliminará la obligación «${corta}»${obligacion.nombre_archivo ? ' y su evidencia en archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/obligaciones-contrato/${obligacion.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó la obligación', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data, 'Obligación eliminada');
    };

    const visibles = filtrarObligaciones(obligaciones, filtro, hoy);
    const ocupado = eliminando !== null;

    return (
        <div className="contratos-modal-section">
            <p className="contratos-info">
                Las obligaciones generales y específicas del contratista: primero las pendientes, por fecha límite.
            </p>
            <p className="contrato-nota ct-obligaciones-nota">{NOTA_SIN_PESO}</p>

            {puedeEditar && (
                <div className="ct-informes-acciones">
                    {anulado ? (
                        <small className="ct-cierre-nota">El contrato está anulado: no recibe obligaciones nuevas.</small>
                    ) : (
                        <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ obligacion: null })}>
                            <FontAwesomeIcon icon={faPlus} /> Agregar obligación
                        </button>
                    )}
                </div>
            )}

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer las obligaciones: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {obligaciones === null && !error && <p className="gp-vacio">Cargando obligaciones…</p>}
            {obligaciones !== null && obligaciones.length === 0 && <p className="gp-vacio">Este contrato aún no tiene obligaciones registradas.</p>}
            {obligaciones !== null && obligaciones.length > 0 && (
                <>
                    <div className="ct-obligaciones-filtros" role="group" aria-label="Mostrar obligaciones">
                        {FILTROS_OBLIGACIONES.map(([valor]) => (
                            <button
                                key={valor}
                                type="button"
                                className={`ct-obligaciones-filtro${filtro === valor ? ' activo' : ''}${valor === 'vencidas' && resumen?.vencidas ? ' ct-obligaciones-filtro-vencidas' : ''}`}
                                aria-pressed={filtro === valor}
                                onClick={() => setFiltro(valor)}
                            >
                                {textoFiltroObligaciones(valor, resumen)}
                            </button>
                        ))}
                    </div>
                    {visibles.length === 0 ? (
                        <p className="gp-vacio" role="status">No hay obligaciones con este filtro.</p>
                    ) : (
                        <div className="table-content ct-obligaciones">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Obligación</th>
                                        <th>Tipo</th>
                                        <th>Fecha</th>
                                        <th>Estado</th>
                                        <th>Evidencia</th>
                                        {puedeEditar && <th>Acciones</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {visibles.map((o) => {
                                        const vencida = typeof o.vencida === 'boolean' ? o.vencida : esVencida(o, hoy);
                                        return (
                                            <tr key={o.id} className={vencida ? 'ct-obligacion-vencida' : undefined}>
                                                <td data-etiqueta="Obligación"><TextoLargo texto={o.descripcion} /></td>
                                                <td data-etiqueta="Tipo">{etiquetaTipoObligacion(o.tipo)}</td>
                                                <td data-etiqueta="Fecha" className={vencida ? 'ct-obligacion-fecha-vencida' : undefined}>
                                                    {vencida ? <strong>{textoFechaObligacion(o, hoy)}</strong> : textoFechaObligacion(o, hoy)}
                                                </td>
                                                <td data-etiqueta="Estado">
                                                    <span className={`ct-estado ct-estado-${vencida ? 'coral' : TONO_ESTADO[o.estado] ?? 'neutro'}`}>
                                                        {vencida ? 'Vencida' : etiquetaEstadoObligacion(o.estado)}
                                                    </span>
                                                </td>
                                                <td data-etiqueta="Evidencia">
                                                    {o.observacion && <span className="ct-obligacion-observacion"><TextoLargo texto={o.observacion} /></span>}
                                                    {o.ruta_archivo && (
                                                        <a href={urlArchivo(o.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                            {o.nombre_archivo || 'Ver archivo'}
                                                        </a>
                                                    )}
                                                    {!o.observacion && !o.ruta_archivo && <span className="ct-sin-dato">Sin evidencia</span>}
                                                </td>
                                                {puedeEditar && (
                                                    <td data-etiqueta="Acciones">
                                                        <div className="anexo-actions">
                                                            {o.estado === 'pendiente' && (
                                                                <button
                                                                    type="button"
                                                                    className="gp-boton ct-obligacion-cumplida"
                                                                    onClick={() => setDialogo({ obligacion: o, marcarCumplida: true })}
                                                                    disabled={ocupado}
                                                                    aria-label={etiquetaAccionObligacion('Marcar cumplida', o)}
                                                                >
                                                                    <FontAwesomeIcon icon={faCheck} /> Marcar cumplida
                                                                </button>
                                                            )}
                                                            <button
                                                                type="button"
                                                                className="btn-view-anexo"
                                                                onClick={() => setDialogo({ obligacion: o })}
                                                                disabled={ocupado}
                                                                title="Editar obligación"
                                                                aria-label={etiquetaAccionObligacion('Editar obligación', o)}
                                                            >
                                                                <FontAwesomeIcon icon={faEdit} />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className="btn-delete-anexo"
                                                                onClick={() => eliminar(o)}
                                                                disabled={ocupado}
                                                                aria-busy={eliminando === o.id || undefined}
                                                                title="Eliminar obligación"
                                                                aria-label={etiquetaAccionObligacion('Eliminar obligación', o)}
                                                            >
                                                                <FontAwesomeIcon icon={faTrash} />
                                                            </button>
                                                        </div>
                                                    </td>
                                                )}
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </>
            )}

            {dialogo && (
                <DialogoObligacion
                    contrato={contrato}
                    obligacion={dialogo.obligacion}
                    marcarCumplida={Boolean(dialogo.marcarCumplida)}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default ObligacionesContrato;
