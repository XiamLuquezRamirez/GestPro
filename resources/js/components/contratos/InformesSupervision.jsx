import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada, textoFecha } from '../../utils/contratacion';
import { erroresCierre } from '../../utils/contratos';
import {
    ACEPTA_ARCHIVO, CAMPOS_INFORME, NOTA_FECHA_PRESENTACION, PRESENTADORES, datosInforme, erroresInforme, esInformeInexistente,
    etiquetaPresentadoPor, formularioInforme, resumenRecortado, textoFranjaInforme, textoPeriodo,
} from '../../utils/informesSupervision';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// El archivo de un informe se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

/**
 * Los informes de supervisión del contrato `contratoId` (GET /contratos/{id}/informes): `informes`
 * es null mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron. `cargar()`
 * los vuelve a pedir y resuelve true si llegaron. Una respuesta atrasada (de otra carga) se descarta.
 */
export const useInformesSupervision = (contratoId) => {
    const [informes, setInformes] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/informes`);
            if (propio !== turno.current) return false;
            setInformes(Array.isArray(data) ? data : []);
            setError(null);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir los del nuevo, fuera los del anterior y su
    // respuesta pendiente se descarta.
    useEffect(() => {
        ++turno.current;
        setInformes(null);
        setError(null);
        cargar();
    }, [cargar]);

    return { informes, error, cargar };
};

/**
 * La franja de la información del contrato cuando lleva `dias_sin_informe` días o más sin informe
 * de supervisión (`aviso_informe`): "Sin informe de supervisión hace N días (último: …)". Nada sin aviso.
 */
export const FranjaInforme = ({ aviso }) => {
    const texto = textoFranjaInforme(aviso);
    if (!texto) return null;
    return (
        <div className="ct-suspension" role="status">
            <strong>{texto}</strong>
            <small>Registra el informe en la pestaña «Informes de supervisión». Los informes no cambian el avance físico ni el financiero.</small>
        </div>
    );
};

/**
 * El diálogo para registrar (sin `informe`) o editar un informe del contrato: número, quién lo
 * presenta, periodo, fecha de presentación, resumen y un archivo opcional (al editar, el actual se
 * puede quitar o reemplazar). Valida como el servidor (con hoy en Bogotá) y muestra junto a cada
 * campo los errores de un 422. Un cerrojo síncrono (`enviandoRef`) evita un doble envío antes de
 * que `enviando` llegue a pintarse.
 *
 * - `onGuardado(data)`: la respuesta ({ informe, aviso_informe }); quien lo pinta cierra el diálogo.
 * - `onDesactualizado(error)`: un 409 (otra persona cambió el informe) o, al editar, un 404 (otra
 *   persona lo eliminó); quien lo pinta cierra el diálogo, avisa y recarga la lista.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoInforme = ({ contrato, informe = null, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioInforme(informe, hoy));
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
        const campo = CAMPOS_INFORME.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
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
        const locales = erroresInforme(formulario, hoy);
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = informe ? `/informes-supervision/${informe.id}` : `/contratos/${contrato.id}/informes`;
            const { data } = await axios.post(ruta, datosInforme(formulario, informe), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (informe && esInformeInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo o un `mensaje` (p. ej. "El contrato está anulado.").
            const delServidor = erroresCierre(error, CAMPOS_INFORME);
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
        errores[nombre] ? `informe-${nombre}-error` : null, nota ? `informe-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    // Un campo con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`informe-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `informe-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, nota),
            })}
            {nota && <small id={`informe-${nombre}-nota`} className="ct-secop-nota">{nota}</small>}
            {errores[nombre] && <small id={`informe-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>}
        </div>
    );

    const conArchivoActual = Boolean(informe?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';

    return (
        <DialogoSecop
            titulo={informe ? 'Editar el informe de supervisión' : 'Agregar un informe de supervisión'}
            etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`}
            estrecho
            onCerrar={cerrar}
        >
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    Registra el informe del supervisor o de la interventoría por el periodo que cubre. No cambia el avance físico ni el financiero del contrato. El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {campo('numero', 'Número del informe (opcional)', <input type="text" maxLength={50} placeholder="Por ejemplo, Informe No. 3" />)}
                {campo('presentado_por', 'Lo presenta *', (
                    <select>
                        <option value="">Elige…</option>
                        {PRESENTADORES.map(([valor, etiqueta]) => <option key={valor} value={valor}>{etiqueta}</option>)}
                    </select>
                ))}
                {campo('periodo_desde', 'Periodo desde *', <input type="date" max={hoy} />)}
                {campo('periodo_hasta', 'Periodo hasta *', <input type="date" min={formulario.periodo_desde || undefined} />)}
                {campo('fecha_presentacion', 'Fecha de presentación *', <input type="date" min={formulario.periodo_desde || undefined} max={hoy} />, {
                    nota: NOTA_FECHA_PRESENTACION,
                })}
                {campo('resumen', 'Resumen *', (
                    <textarea rows="4" maxLength={5000} placeholder="Qué informa: avance, novedades, recomendaciones" />
                ), { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="informe-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar el archivo (opcional)' : 'Archivo (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{informe.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Archivo actual:{' '}
                                    <a href={urlArchivo(informe.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {informe.nombre_archivo || 'ver archivo'}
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
                        id="informe-archivo"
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
                    <small id="informe-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {errores.archivo && <small id="informe-archivo-error" className="ct-error-campo" role="alert">{errores.archivo}</small>}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (informe ? 'Guardar cambios' : 'Agregar informe')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

// El resumen de una fila: recortado, con "Ver más" / "Ver menos" si no cabe.
const ResumenInforme = ({ resumen }) => {
    const [abierto, setAbierto] = useState(false);
    const corto = resumenRecortado(resumen);
    return (
        <span className="ct-informe-resumen">
            {abierto || !corto.recortado ? String(resumen ?? '').trim() : corto.texto}
            {corto.recortado && (
                <button type="button" className="ct-informe-ver-mas" onClick={() => setAbierto((v) => !v)} aria-expanded={abierto}>
                    {abierto ? 'Ver menos' : 'Ver más'}
                </button>
            )}
        </span>
    );
};

/**
 * La pestaña «Informes de supervisión» de un contrato guardado: la lista (número, periodo, fecha
 * de presentación, quién lo presenta, resumen y archivo) y, con `puedeEditar`, agregar (salvo un
 * contrato anulado), editar y eliminar. Quien la pinta tiene la lista (useInformesSupervision).
 *
 * - `informes`, `error`, `onRecargar()`: la lista, el error de su carga y volver a pedirla.
 * - `onAviso(aviso)`: tras registrar, editar o eliminar, el `aviso_informe` del contrato que trae la
 *   respuesta (quien la pinta lo pone en el contrato abierto y recarga las listas).
 */
const InformesSupervision = ({ contrato, informes, error, puedeEditar, onRecargar, onAviso }) => {
    // El diálogo abierto: null, { informe: null } (agregar) o { informe } (editar).
    const [dialogo, setDialogo] = useState(null);
    // El informe que se está eliminando: el estado deshabilita los botones; el cerrojo síncrono evita
    // un segundo clic antes de que se pinte.
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';

    // Tras guardar o eliminar: el aviso del contrato, la lista recargada y el aviso de éxito.
    const trasCambio = async (aviso, titulo) => {
        onAviso(aviso ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de informes: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const editado = Boolean(dialogo?.informe);
        setDialogo(null);
        await trasCambio(data?.aviso_informe, editado ? 'Informe actualizado' : 'Informe agregado');
    };

    // Otra persona cambió (409) o eliminó (404) el informe: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó el informe', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (informe) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(informe.id);
        try {
            await confirmarYEliminar(informe);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (informe) => {
        const nombre = informe.numero ? `el informe «${informe.numero}»` : 'este informe';
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar el informe?',
            text: `Se eliminará ${nombre} (${textoPeriodo(informe.periodo_desde, informe.periodo_hasta).toLowerCase()})${informe.nombre_archivo ? ' y su archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/informes-supervision/${informe.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó el informe', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data?.aviso_informe, 'Informe eliminado');
    };

    return (
        <div className="contratos-modal-section">
            <p className="contratos-info">
                Los informes del supervisor o de la interventoría, del más reciente al más antiguo. No cambian el avance físico ni el financiero del contrato.
            </p>

            {puedeEditar && (
                <div className="ct-informes-acciones">
                    {anulado ? (
                        <small className="ct-cierre-nota">El contrato está anulado: no recibe informes nuevos.</small>
                    ) : (
                        <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ informe: null })}>
                            <FontAwesomeIcon icon={faPlus} /> Agregar informe
                        </button>
                    )}
                </div>
            )}

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer los informes: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {informes === null && !error && <p className="gp-vacio">Cargando informes…</p>}
            {informes !== null && informes.length === 0 && <p className="gp-vacio">Este contrato aún no tiene informes de supervisión.</p>}
            {informes !== null && informes.length > 0 && (
                <div className="table-content ct-informes">
                    <table>
                        <thead>
                            <tr>
                                <th>Número</th>
                                <th>Periodo</th>
                                <th>Presentado</th>
                                <th>Lo presenta</th>
                                <th>Resumen</th>
                                <th>Archivo</th>
                                {puedeEditar && <th>Acciones</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {informes.map((informe) => (
                                <tr key={informe.id}>
                                    <td data-etiqueta="Número" className={informe.numero ? undefined : 'ct-sin-dato'}>{informe.numero || 'Sin número'}</td>
                                    <td data-etiqueta="Periodo">{textoPeriodo(informe.periodo_desde, informe.periodo_hasta)}</td>
                                    <td data-etiqueta="Presentado">{textoFecha(informe.fecha_presentacion)}</td>
                                    <td data-etiqueta="Lo presenta">{etiquetaPresentadoPor(informe.presentado_por)}</td>
                                    <td data-etiqueta="Resumen"><ResumenInforme resumen={informe.resumen} /></td>
                                    <td data-etiqueta="Archivo">
                                        {informe.ruta_archivo ? (
                                            <a href={urlArchivo(informe.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                {informe.nombre_archivo || 'Ver archivo'}
                                            </a>
                                        ) : <span className="ct-sin-dato">Sin archivo</span>}
                                    </td>
                                    {puedeEditar && (
                                        <td data-etiqueta="Acciones">
                                            <div className="anexo-actions">
                                                <button
                                                    type="button"
                                                    className="btn-view-anexo"
                                                    onClick={() => setDialogo({ informe })}
                                                    disabled={eliminando !== null}
                                                    title="Editar informe"
                                                    aria-label="Editar informe"
                                                >
                                                    <FontAwesomeIcon icon={faEdit} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn-delete-anexo"
                                                    onClick={() => eliminar(informe)}
                                                    disabled={eliminando !== null}
                                                    aria-busy={eliminando === informe.id || undefined}
                                                    title="Eliminar informe"
                                                    aria-label="Eliminar informe"
                                                >
                                                    <FontAwesomeIcon icon={faTrash} />
                                                </button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {dialogo && (
                <DialogoInforme
                    contrato={contrato}
                    informe={dialogo.informe}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default InformesSupervision;
