// Cálculo de la cadena presupuestal: Planeado → Contratado → Ejecutado → Pagado (fase 8A).
// Función pura, probada en cadenaPresupuestal.test.js.

import { centavos } from './pagosContrato';

const numero = (valor) => {
    const n = parseFloat(valor);
    return Number.isFinite(n) ? n : 0;
};

// Porcentaje redondeado de parte sobre total. Devuelve null si el total es 0
// para no dividir por cero ni mostrar Infinity/NaN en la interfaz.
const porcentaje = (parte, total) => (total > 0 ? Math.round((parte / total) * 100) : null);

/**
 * Suma los tres niveles presupuestales de una lista de proyectos.
 *
 * - planeado:   suma de proyectos.presupuesto
 * - contratado: suma de contratos.valor (valor vigente, ya incluye adiciones), sin los anulados
 * - ejecutado:  suma de avancesFinancieros.valor_facturado de esos mismos contratos
 * - pagado:     suma de contratos.pagado (pagos reales, fase 8A) de esos mismos contratos, sumada
 *               en centavos. Es una medida aparte (R13): no cambia "Ejecutado", que sigue siendo
 *               lo facturado. Su porcentaje (pctPagado) es sobre lo contratado.
 *
 * Devuelve además los porcentajes de avance de la cadena y el excedente de
 * contratación sobre lo planeado (0 si no hay excedente).
 */
export const calcularCadenaPresupuestal = (proyectos) => {
    const lista = Array.isArray(proyectos) ? proyectos : [];

    let planeado = 0;
    let contratado = 0;
    let ejecutado = 0;
    let pagadoCentavos = 0;

    for (const proyecto of lista) {
        planeado += numero(proyecto?.presupuesto);

        for (const contrato of (proyecto?.contratos || [])) {
            // R16: un contrato anulado no cuenta, ni su valor ni lo facturado.
            if (contrato?.estado === 'anulado') continue;
            contratado += numero(contrato?.valor);
            pagadoCentavos += centavos(contrato?.pagado) ?? 0;

            for (const acta of (contrato?.avancesFinancieros || [])) {
                ejecutado += numero(acta?.valor_facturado);
            }
        }
    }

    const pagado = pagadoCentavos / 100;

    return {
        planeado,
        contratado,
        ejecutado,
        pagado,
        pctContratado: porcentaje(contratado, planeado),
        pctEjecutado: porcentaje(ejecutado, contratado),
        // Sobre lo contratado: el anticipo se paga antes de facturar, así que lo pagado puede
        // superar lo ejecutado y no es una parte de él.
        pctPagado: porcentaje(pagado, contratado),
        excedente: Math.max(0, contratado - planeado),
    };
};
