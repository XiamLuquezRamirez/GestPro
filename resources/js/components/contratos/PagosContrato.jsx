import React, { useCallback, useEffect, useRef, useState } from 'react';
import { faEdit, faPlus, faTrash } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import Swal from 'sweetalert2';
import axios from '../../axios';
import { esEdicionDesactualizada, textoFecha } from '../../utils/contratacion';
import { fechaHoyBogota } from '../../utils/expedienteContratacion';
import { monedaEnEdicion } from '../../utils/moneda';
import {
    ACEPTA_ARCHIVO, CAMPOS_PAGO, centavosEnFormulario, datosPago, erroresPago, erroresServidorPago, esPagoInexistente, formularioPago, limpiarValorPago, notaAnticipo,
    opcionesDestino, saldoDisponible, textoConcepto, textoPesos, textoSaldoDisponible, totalesPago,
} from '../../utils/pagosContrato';
import { mensajeApi } from '../../utils/plantillasChecklist';
import { DialogoSecop } from './SecopContrato';
import '../../../css/Plantillas.css';
import '../../../css/Parametros.css';
import '../../../css/Contratacion.css';

// El comprobante se abre como los anexos: su ruta es relativa a public/.
const urlArchivo = (ruta) => `/${ruta}`;

/**
 * Los pagos del contrato `contratoId` (GET /contratos/{id}/pagos): `pagos` y `resumen` son null
 * mientras no cargan (o sin contrato guardado); `error`, el mensaje si fallaron. `cargar()` los
 * vuelve a pedir y resuelve true si llegaron; `aplicarResumen(resumen)` pone el resumen que trae
 * una respuesta de guardar o eliminar, sin esperar la recarga. Una respuesta atrasada se descarta.
 * Al cambiar de contrato, lo del anterior se borra (vuelve a null) y su respuesta pendiente se
 * descarta.
 */
export const usePagosContrato = (contratoId) => {
    const [pagos, setPagos] = useState(null);
    const [resumen, setResumen] = useState(null);
    const [error, setError] = useState(null);
    const turno = useRef(0);

    const cargar = useCallback(async () => {
        if (!contratoId) return false;
        const propio = ++turno.current;
        try {
            const { data } = await axios.get(`/contratos/${contratoId}/pagos`);
            if (propio !== turno.current) return false;
            setPagos(Array.isArray(data?.pagos) ? data.pagos : []);
            setResumen(data?.resumen ?? null);
            setError(null);
            return true;
        } catch (e) {
            if (propio !== turno.current) return false;
            setError(mensajeApi(e));
            return false;
        }
    }, [contratoId]);

    // `cargar` cambia con el contrato: antes de pedir los del nuevo, fuera los del anterior.
    useEffect(() => {
        ++turno.current;
        setPagos(null);
        setResumen(null);
        setError(null);
        cargar();
    }, [cargar]);

    const aplicarResumen = useCallback((nuevo) => { if (nuevo) setResumen(nuevo); }, []);

    return { pagos, resumen, error, cargar, aplicarResumen };
};

/**
 * El diálogo para registrar (sin `pago`) o editar un pago: a qué se paga (un acta con saldo o el
 * anticipo), la fecha, el valor (con lo que queda por pagar a la vista), el comprobante, una
 * observación y el archivo opcional. Valida como el servidor (con hoy en Bogotá y el saldo en
 * centavos) y muestra junto a cada campo los errores de un 422. Un cerrojo síncrono
 * (`enviandoRef`) evita un doble envío.
 *
 * - `actas`, `resumen`: las actas del contrato y el resumen de la API (topes y saldos).
 * - `onGuardado(data)`: la respuesta ({ pago, resumen }); quien lo pinta cierra el diálogo.
 * - `onDesactualizado(error)`: un 409 o, al editar, un 404; quien lo pinta cierra, avisa y recarga.
 * - `onCerrar()`: Cancelar, la "×", Escape o un clic en el fondo (no mientras se guarda).
 */
export const DialogoPago = ({ contrato, pago = null, actas, resumen, onGuardado, onDesactualizado, onCerrar }) => {
    const hoy = fechaHoyBogota();
    const [formulario, setFormulario] = useState(() => formularioPago(pago, hoy));
    const [errores, setErrores] = useState({});
    const [general, setGeneral] = useState(null);
    const [enviando, setEnviando] = useState(false);
    const enviandoRef = useRef(false);
    const [foco, setFoco] = useState(0);
    const cuerpo = useRef(null);
    const entradaArchivo = useRef(null);

    const opciones = opcionesDestino(actas, resumen, pago);
    const saldo = saldoDisponible(formulario.destino, resumen, pago);
    const nota = notaAnticipo(contrato, resumen);

    useEffect(() => {
        if (!foco) return;
        const campo = CAMPOS_PAGO.find((c) => errores[c]);
        if (campo) cuerpo.current?.querySelector(`[name="${campo}"]`)?.focus();
    }, [foco]);

    const limpiarError = (nombre) => setErrores((prev) => (prev[nombre] ? { ...prev, [nombre]: undefined } : prev));

    const cambiar = (e) => {
        const { name, value } = e.target;
        limpiarError(name);
        // Cambiar de destino cambia el tope: el error del valor ya no aplica.
        if (name === 'destino') limpiarError('valor');
        setFormulario((prev) => ({ ...prev, [name]: value }));
    };

    const cambiarValor = (e) => {
        limpiarError('valor');
        const limpio = limpiarValorPago(e.target.value);
        setFormulario((prev) => ({ ...prev, valor: limpio }));
    };

    const pagarSaldo = () => {
        if (saldo === null || saldo <= 0) return;
        limpiarError('valor');
        setFormulario((prev) => ({ ...prev, valor: centavosEnFormulario(saldo) }));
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
        const locales = erroresPago(formulario, hoy, { actas, resumen, pago });
        setErrores(locales);
        setGeneral(null);
        if (Object.keys(locales).length) {
            setFoco((n) => n + 1);
            return;
        }
        enviandoRef.current = true;
        setEnviando(true);
        try {
            const ruta = pago ? `/pagos-contrato/${pago.id}` : `/contratos/${contrato.id}/pagos`;
            const { data } = await axios.post(ruta, datosPago(formulario, pago), {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            onGuardado(data);
        } catch (error) {
            enviandoRef.current = false;
            setEnviando(false);
            if (esEdicionDesactualizada(error) || (pago && esPagoInexistente(error))) {
                onDesactualizado(error);
                return;
            }
            // Los 422 son por campo (concepto y acta_id van a "A qué se paga") o un `mensaje`.
            const delServidor = erroresServidorPago(error);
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

    const describir = (nombre, conNota) => [
        errores[nombre] ? `pago-${nombre}-error` : null, conNota ? `pago-${nombre}-nota` : null,
    ].filter(Boolean).join(' ') || undefined;

    const error = (nombre) => errores[nombre] && <small id={`pago-${nombre}-error`} className="ct-error-campo" role="alert">{errores[nombre]}</small>;

    // Un campo simple con su etiqueta, su nota y su error.
    const campo = (nombre, etiqueta, control, { nota: notaCampo = null, ancho = false } = {}) => (
        <div className={`pl-campo${ancho ? ' ct-cierre-ancho' : ''}`}>
            <label htmlFor={`pago-${nombre}`}>{etiqueta}</label>
            {React.cloneElement(control, {
                id: `pago-${nombre}`,
                name: nombre,
                value: formulario[nombre] ?? '',
                onChange: cambiar,
                disabled: enviando,
                'aria-invalid': Boolean(errores[nombre]),
                'aria-describedby': describir(nombre, notaCampo),
            })}
            {notaCampo && <small id={`pago-${nombre}-nota`} className="ct-secop-nota">{notaCampo}</small>}
            {error(nombre)}
        </div>
    );

    const textoSaldo = textoSaldoDisponible(saldo);
    const conArchivoActual = Boolean(pago?.ruta_archivo);
    const notaArchivo = 'PDF, Word, Excel o una imagen JPG o PNG, hasta 10 MB.';
    const sinOpciones = opciones.length === 0;

    return (
        <DialogoSecop
            titulo={pago ? 'Editar el pago' : 'Registrar un pago'}
            etiqueta={`Contrato ${contrato?.n_contrato || 'sin número'}`}
            estrecho
            onCerrar={cerrar}
        >
            <form ref={cuerpo} className="ct-cierre-formulario" onSubmit={enviar} noValidate>
                <p className="contrato-nota ct-cierre-explicacion">
                    Registra lo que se pagó de un acta de avance financiero o del anticipo. Un acta se puede pagar en varias partes, sin pasar de lo que tiene por pagar. Lo pagado no cambia el avance financiero del contrato. El cambio queda en el historial del contrato.
                </p>
                {general && <p className="pl-error ct-cierre-explicacion" role="alert">{general}</p>}
                {sinOpciones && (
                    <p className="ct-cierre-nota ct-cierre-explicacion" role="status">
                        No queda nada por pagar: ninguna acta tiene saldo y no hay anticipo pendiente.
                    </p>
                )}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="pago-destino">A qué se paga *</label>
                    <select
                        id="pago-destino"
                        name="destino"
                        value={formulario.destino}
                        onChange={cambiar}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.destino)}
                        aria-describedby={describir('destino', nota)}
                    >
                        <option value="">Elige…</option>
                        {opciones.map((o) => <option key={o.valor} value={o.valor}>{o.etiqueta}</option>)}
                    </select>
                    {nota && <small id="pago-destino-nota" className="ct-secop-nota">{nota}</small>}
                    {error('destino')}
                </div>

                {campo('fecha_pago', 'Fecha de pago *', <input type="date" max={hoy} />)}

                <div className="pl-campo">
                    <label htmlFor="pago-valor">Valor *</label>
                    <input
                        type="text"
                        id="pago-valor"
                        name="valor"
                        inputMode="decimal"
                        placeholder="$ 0"
                        value={formulario.valor ? monedaEnEdicion(formulario.valor) : ''}
                        onChange={cambiarValor}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.valor)}
                        aria-describedby={describir('valor', true)}
                    />
                    {/* La nota describe el campo (aria-describedby); el botón va aparte para no leerse con ella. */}
                    <div className="ct-pago-saldo">
                        <small id="pago-valor-nota" className="ct-secop-nota">
                            {textoSaldo ?? 'Elige a qué se paga para ver cuánto queda.'}
                        </small>
                        {saldo !== null && saldo > 0 && (
                            <button type="button" className="ct-informe-ver-mas" onClick={pagarSaldo} disabled={enviando}>Pagar todo</button>
                        )}
                    </div>
                    {error('valor')}
                </div>

                {campo('numero_comprobante', 'Comprobante u orden de pago (opcional)', <input type="text" maxLength={50} placeholder="Por ejemplo, OP-118" />)}
                {campo('observacion', 'Observación (opcional)', <textarea rows="3" maxLength={2000} />, { ancho: true })}

                <div className="pl-campo ct-cierre-ancho">
                    <label htmlFor="pago-archivo">
                        {conArchivoActual && !formulario.quitar_archivo ? 'Reemplazar el comprobante (opcional)' : 'Comprobante (opcional)'}
                    </label>
                    {conArchivoActual && (
                        <div className="ct-informe-archivo-actual">
                            {formulario.quitar_archivo ? (
                                <span>Se quitará <strong>{pago.nombre_archivo || 'el archivo'}</strong> al guardar.</span>
                            ) : (
                                <span>
                                    Archivo actual:{' '}
                                    <a href={urlArchivo(pago.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                        {pago.nombre_archivo || 'ver archivo'}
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
                        id="pago-archivo"
                        name="archivo"
                        accept={ACEPTA_ARCHIVO}
                        onChange={elegirArchivo}
                        disabled={enviando}
                        aria-invalid={Boolean(errores.archivo)}
                        aria-describedby={describir('archivo', true)}
                    />
                    {formulario.archivo && (
                        <div className="ct-informe-archivo-actual">
                            <span>{conArchivoActual ? 'Reemplaza al actual: ' : 'Se subirá: '}<strong>{formulario.archivo.name}</strong></span>
                            <button type="button" className="gp-boton" onClick={descartarArchivo} disabled={enviando}>No subirlo</button>
                        </div>
                    )}
                    <small id="pago-archivo-nota" className="ct-secop-nota">{notaArchivo}</small>
                    {error('archivo')}
                </div>

                <div className="pl-formulario-acciones ct-cierre-ancho">
                    <button type="button" className="gp-boton" onClick={cerrar} disabled={enviando}>Cancelar</button>
                    <button type="submit" className="gp-boton gp-boton-primario" disabled={enviando}>
                        {enviando ? 'Guardando…' : (pago ? 'Guardar cambios' : 'Registrar pago')}
                    </button>
                </div>
            </form>
        </DialogoSecop>
    );
};

/**
 * Los totales y la sección «Pagos» de la pestaña Avance financiero de un contrato guardado: lo
 * facturado, lo pagado, el saldo, el % pagado del valor vigente y el anticipo; la lista de pagos y,
 * con `puedeEditar`, registrar (salvo un contrato anulado), editar y eliminar. Quien la pinta tiene
 * los pagos (usePagosContrato).
 *
 * - `actas`: las actas del contrato (para "A qué se paga").
 * - `pagos`, `resumen`, `error`, `onRecargar()`: la lista, el resumen, el error de su carga y volver a pedirlos.
 * - `onResumen(resumen)`: tras registrar, editar o eliminar, el resumen que trae la respuesta
 *   (quien la pinta actualiza lo pagado del contrato y de las actas, y recarga las listas).
 */
const PagosContrato = ({ contrato, actas, pagos, resumen, error, puedeEditar, onRecargar, onResumen }) => {
    // El diálogo abierto: null, { pago: null } (registrar) o { pago } (editar).
    const [dialogo, setDialogo] = useState(null);
    const [eliminando, setEliminando] = useState(null);
    const eliminandoRef = useRef(false);
    const anulado = contrato?.estado === 'anulado';
    const totales = totalesPago(resumen);

    const trasCambio = async (nuevoResumen, titulo) => {
        onResumen(nuevoResumen ?? null);
        const recargada = await onRecargar();
        await Swal.fire(recargada
            ? { icon: 'success', title: titulo }
            : { icon: 'warning', titleText: titulo, text: 'No se pudo actualizar la lista de pagos: cierra el contrato y vuelve a abrirlo para ver lo último.' });
    };

    const alGuardar = async (data) => {
        const editado = Boolean(dialogo?.pago);
        setDialogo(null);
        await trasCambio(data?.resumen, editado ? 'Pago actualizado' : 'Pago registrado');
    };

    // Otra persona cambió (409) o eliminó (404) el pago: se recarga la lista y se avisa.
    const alDesactualizado = async (e) => {
        setDialogo(null);
        await Promise.all([
            onRecargar(),
            Swal.fire({ icon: 'warning', titleText: 'No se guardó el pago', text: mensajeApi(e) }),
        ]);
    };

    const eliminar = async (pago) => {
        if (eliminandoRef.current) return;
        eliminandoRef.current = true;
        setEliminando(pago.id);
        try {
            await confirmarYEliminar(pago);
        } finally {
            eliminandoRef.current = false;
            setEliminando(null);
        }
    };

    const confirmarYEliminar = async (pago) => {
        const respuesta = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar el pago?',
            text: `Se eliminará el pago de ${textoPesos(pago.valor)} (${textoConcepto(pago)}) del ${textoFecha(pago.fecha_pago)}${pago.nombre_archivo ? ' y su archivo' : ''}. Queda en el historial del contrato.`,
            showCancelButton: true,
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!respuesta.isConfirmed) return;
        let data;
        try {
            ({ data } = await axios.delete(`/pagos-contrato/${pago.id}`));
        } catch (e) {
            await Swal.fire({ icon: 'error', titleText: 'No se eliminó el pago', text: mensajeApi(e) });
            onRecargar();
            return;
        }
        await trasCambio(data?.resumen, 'Pago eliminado');
    };

    return (
        <div className="anexos-list ct-pagos">
            {totales.length > 0 && (
                <dl className="ct-pagos-totales" aria-label="Totales de pagos">
                    {totales.map(([etiqueta, valor]) => (
                        <div key={etiqueta} className="ct-pagos-total">
                            <dt>{etiqueta}</dt>
                            <dd>{valor}</dd>
                        </div>
                    ))}
                </dl>
            )}

            <div className="ct-pagos-cabecera">
                <h4>Pagos{pagos ? ` (${pagos.length})` : ''}</h4>
                {puedeEditar && (anulado ? (
                    <small className="ct-cierre-nota">El contrato está anulado: no recibe pagos nuevos.</small>
                ) : (
                    <button type="button" className="gp-boton gp-boton-primario" onClick={() => setDialogo({ pago: null })} disabled={!resumen}>
                        <FontAwesomeIcon icon={faPlus} /> Registrar pago
                    </button>
                ))}
            </div>
            <p className="contrato-nota">Lo pagado es una medida aparte: no cambia el avance financiero, que se mide con lo facturado en las actas.</p>

            {error && (
                <p className="pl-error" role="alert">
                    No se pudieron traer los pagos: {error}{' '}
                    <button type="button" className="gp-boton" onClick={() => onRecargar()}>Reintentar</button>
                </p>
            )}
            {pagos === null && !error && <p className="gp-vacio">Cargando pagos…</p>}
            {pagos !== null && pagos.length === 0 && <p className="gp-vacio">Este contrato aún no tiene pagos registrados.</p>}
            {pagos !== null && pagos.length > 0 && (
                <div className="table-content ct-informes ct-pagos-lista">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>A qué se paga</th>
                                <th>Valor</th>
                                <th>Comprobante</th>
                                <th>Observación</th>
                                <th>Archivo</th>
                                {puedeEditar && <th>Acciones</th>}
                            </tr>
                        </thead>
                        <tbody>
                            {pagos.map((pago) => (
                                <tr key={pago.id}>
                                    <td data-etiqueta="Fecha">{textoFecha(pago.fecha_pago)}</td>
                                    <td data-etiqueta="A qué se paga">{textoConcepto(pago)}</td>
                                    <td data-etiqueta="Valor" className="numero">{textoPesos(pago.valor)}</td>
                                    <td data-etiqueta="Comprobante" className={pago.numero_comprobante ? undefined : 'ct-sin-dato'}>{pago.numero_comprobante || 'Sin número'}</td>
                                    <td data-etiqueta="Observación">
                                        {pago.observacion ? <span className="ct-informe-resumen">{pago.observacion}</span> : <span className="ct-sin-dato">—</span>}
                                    </td>
                                    <td data-etiqueta="Archivo">
                                        {pago.ruta_archivo ? (
                                            <a href={urlArchivo(pago.ruta_archivo)} target="_blank" rel="noopener noreferrer" className="ct-enlace">
                                                {pago.nombre_archivo || 'Ver archivo'}
                                            </a>
                                        ) : <span className="ct-sin-dato">Sin archivo</span>}
                                    </td>
                                    {puedeEditar && (
                                        <td data-etiqueta="Acciones">
                                            <div className="anexo-actions">
                                                <button
                                                    type="button"
                                                    className="btn-view-anexo"
                                                    onClick={() => setDialogo({ pago })}
                                                    disabled={eliminando !== null || !resumen}
                                                    title="Editar pago"
                                                    aria-label="Editar pago"
                                                >
                                                    <FontAwesomeIcon icon={faEdit} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="btn-delete-anexo"
                                                    onClick={() => eliminar(pago)}
                                                    disabled={eliminando !== null}
                                                    aria-busy={eliminando === pago.id || undefined}
                                                    title="Eliminar pago"
                                                    aria-label="Eliminar pago"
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
                <DialogoPago
                    contrato={contrato}
                    pago={dialogo.pago}
                    actas={actas}
                    resumen={resumen}
                    onGuardado={alGuardar}
                    onDesactualizado={alDesactualizado}
                    onCerrar={() => setDialogo(null)}
                />
            )}
        </div>
    );
};

export default PagosContrato;
