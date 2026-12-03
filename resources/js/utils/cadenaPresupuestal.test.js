import { describe, it, expect } from 'vitest';
import { calcularCadenaPresupuestal } from './cadenaPresupuestal';

describe('calcularCadenaPresupuestal', () => {
    // Los valores llegan de la API como strings decimales.
    const proyectos = [
        {
            id: 1,
            presupuesto: '1000000000.00',
            contratos: [
                {
                    id: 10,
                    valor: '600000000.00',
                    avancesFinancieros: [
                        { valor_facturado: '200000000.00' },
                        { valor_facturado: '100000000.00' },
                    ],
                },
                {
                    id: 11,
                    valor: '300000000.00',
                    avancesFinancieros: [],
                },
            ],
        },
        {
            id: 2,
            presupuesto: '500000000.00',
            contratos: [],
        },
    ];

    it('suma el presupuesto planeado de todos los proyectos', () => {
        expect(calcularCadenaPresupuestal(proyectos).planeado).toBe(1500000000);
    });

    it('suma el valor de todos los contratos', () => {
        expect(calcularCadenaPresupuestal(proyectos).contratado).toBe(900000000);
    });

    it('suma lo facturado de todas las actas', () => {
        expect(calcularCadenaPresupuestal(proyectos).ejecutado).toBe(300000000);
    });

    it('un proyecto sin contratos aporta a planeado pero no a contratado ni ejecutado', () => {
        const soloPlaneado = [{ id: 3, presupuesto: '800000000.00', contratos: [] }];
        const r = calcularCadenaPresupuestal(soloPlaneado);
        expect(r.planeado).toBe(800000000);
        expect(r.contratado).toBe(0);
        expect(r.ejecutado).toBe(0);
    });

    it('un contrato sin actas aporta a contratado pero no a ejecutado', () => {
        const sinActas = [{
            id: 4, presupuesto: '100000000.00',
            contratos: [{ id: 40, valor: '90000000.00', avancesFinancieros: [] }],
        }];
        const r = calcularCadenaPresupuestal(sinActas);
        expect(r.contratado).toBe(90000000);
        expect(r.ejecutado).toBe(0);
    });

    it('un contrato anulado no aporta a contratado ni a ejecutado (R16)', () => {
        const conAnulado = [{
            id: 9, presupuesto: '100000000.00',
            contratos: [
                { id: 90, estado: 'en_ejecucion', valor: '60000000.00', avancesFinancieros: [{ valor_facturado: '10000000.00' }] },
                { id: 91, estado: 'anulado', valor: '30000000.00', avancesFinancieros: [{ valor_facturado: '5000000.00' }] },
            ],
        }];
        const r = calcularCadenaPresupuestal(conAnulado);
        expect(r.contratado).toBe(60000000);
        expect(r.ejecutado).toBe(10000000);
    });

    it('calcula el porcentaje contratado sobre lo planeado, redondeado', () => {
        // 900M / 1500M = 60%
        expect(calcularCadenaPresupuestal(proyectos).pctContratado).toBe(60);
    });

    it('calcula el porcentaje ejecutado sobre lo contratado, redondeado', () => {
        // 300M / 900M = 33.33 -> 33
        expect(calcularCadenaPresupuestal(proyectos).pctEjecutado).toBe(33);
    });

    it('pctContratado es null cuando no hay planeado (no divide por cero)', () => {
        const sinPlaneado = [{
            id: 5, presupuesto: '0.00',
            contratos: [{ id: 50, valor: '100000000.00', avancesFinancieros: [] }],
        }];
        expect(calcularCadenaPresupuestal(sinPlaneado).pctContratado).toBeNull();
    });

    it('pctEjecutado es null cuando no hay contratado', () => {
        const sinContratos = [{ id: 6, presupuesto: '100000000.00', contratos: [] }];
        expect(calcularCadenaPresupuestal(sinContratos).pctEjecutado).toBeNull();
    });

    it('excedente es la diferencia cuando lo contratado supera lo planeado', () => {
        const sobreContratado = [{
            id: 7, presupuesto: '100000000.00',
            contratos: [{ id: 70, valor: '150000000.00', avancesFinancieros: [] }],
        }];
        expect(calcularCadenaPresupuestal(sobreContratado).excedente).toBe(50000000);
    });

    it('excedente es 0 cuando lo contratado no supera lo planeado', () => {
        expect(calcularCadenaPresupuestal(proyectos).excedente).toBe(0);
    });

    it('una lista vacía devuelve ceros y porcentajes nulos', () => {
        const r = calcularCadenaPresupuestal([]);
        expect(r.planeado).toBe(0);
        expect(r.contratado).toBe(0);
        expect(r.ejecutado).toBe(0);
        expect(r.pctContratado).toBeNull();
        expect(r.pctEjecutado).toBeNull();
        expect(r.excedente).toBe(0);
        expect(r.pagado).toBe(0);
        expect(r.pctPagado).toBeNull();
    });

    it('tolera entradas nulas o mal formadas sin romperse', () => {
        expect(calcularCadenaPresupuestal(null).planeado).toBe(0);
        expect(calcularCadenaPresupuestal(undefined).planeado).toBe(0);
        const raros = [{ id: 8, presupuesto: null, contratos: null }];
        expect(calcularCadenaPresupuestal(raros).planeado).toBe(0);
    });

    // Fase 8A: lo pagado es un eslabón aparte; no cambia "Ejecutado" (que sigue siendo lo facturado).
    describe('pagado (fase 8A)', () => {
        const conPagos = [{
            id: 20, presupuesto: '6000000000.00',
            contratos: [
                {
                    id: 6, estado: 'en_ejecucion', valor: '5000000000.00', pagado: '3100000000.00',
                    avancesFinancieros: [{ valor_facturado: '2000000000.00', pagado: '600000000.00' }],
                },
                { id: 9, estado: 'en_ejecucion', valor: '1000000000.00', pagado: '0.10', avancesFinancieros: [{ valor_facturado: '1000000000.00' }] },
                { id: 10, estado: 'anulado', valor: '500000000.00', pagado: '200000000.00', avancesFinancieros: [] },
            ],
        }];

        it('suma lo pagado de los contratos no anulados, sin errores de coma flotante', () => {
            expect(calcularCadenaPresupuestal(conPagos).pagado).toBe(3100000000.1);
            expect(calcularCadenaPresupuestal([{ id: 1, presupuesto: '0', contratos: [{ valor: '1', pagado: '0.10' }, { valor: '1', pagado: '0.20' }] }]).pagado).toBe(0.3);
        });

        it('calcula el porcentaje pagado sobre lo contratado, redondeado', () => {
            // 3.100.000.000,10 / 6.000.000.000 = 51,67 % -> 52 (sobre lo ejecutado serían 103)
            expect(calcularCadenaPresupuestal(conPagos).pctPagado).toBe(52);
        });

        it('con un anticipo pagado mayor que lo facturado, lo pagado supera lo ejecutado sin pasar del 100 % de lo contratado', () => {
            // Contrato 6: facturado 2.000.000.000; pagados el anticipo (2.500.000.000) y 600.000.000 del acta.
            const r = calcularCadenaPresupuestal([{
                id: 20, presupuesto: '5000000000.00',
                contratos: [{
                    id: 6, estado: 'en_ejecucion', valor: '5000000000.00', pagado: '3100000000.00',
                    avancesFinancieros: [{ valor_facturado: '2000000000.00' }],
                }],
            }]);
            expect(r.pagado).toBe(3100000000);
            expect(r.ejecutado).toBe(2000000000);
            expect(r.pagado).toBeGreaterThan(r.ejecutado);
            expect(r.pctEjecutado).toBe(40);
            // 3.100.000.000 / 5.000.000.000 = 62 %
            expect(r.pctPagado).toBe(62);
        });

        it('lo pagado no cambia los otros niveles', () => {
            const r = calcularCadenaPresupuestal(conPagos);
            expect(r.contratado).toBe(6000000000);
            expect(r.ejecutado).toBe(3000000000);
            expect(r.pctEjecutado).toBe(50);
        });

        it('sin `pagado` en los contratos es 0; pctPagado es null sin contratado', () => {
            const r = calcularCadenaPresupuestal(proyectos);
            expect(r.pagado).toBe(0);
            expect(r.pctPagado).toBe(0);
            expect(calcularCadenaPresupuestal([]).pagado).toBe(0);
            expect(calcularCadenaPresupuestal([]).pctPagado).toBeNull();
            // Con lo ejecutado en 0 pero algo contratado, sí hay porcentaje.
            const sinActas = calcularCadenaPresupuestal([{ id: 1, presupuesto: '0', contratos: [{ valor: '1000.00', pagado: '250.00', avancesFinancieros: [] }] }]);
            expect(sinActas.ejecutado).toBe(0);
            expect(sinActas.pctPagado).toBe(25);
        });
    });
});
