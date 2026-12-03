<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\PagoContrato;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\ArchivosEnCarpeta;
use App\Services\Contratacion\InformesSupervision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 8A: pagos reales del contrato (GET/POST /contratos/{id}/pagos, POST/DELETE
 * /pagos-contrato/{id}): los topes por acta y del anticipo, el archivo del comprobante en
 * public/pagos_contratos, el historial, `pagado` y `porcentaje_pagado` en los listados, `pagado` por
 * acta y la migración 27. Hoy es el 3 de diciembre de 2026 (en Bogotá) salvo que la prueba diga
 * otra cosa. Los números son los del contrato 6 de gest_pro: valor 5.000.000.000, anticipo del
 * 50 % y un acta con valor presente 1.000.000.000. La carpeta pública es una temporal: nada queda
 * en public/.
 */
class PagosContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-12-03';

    private const CARPETA = 'pagos_contratos';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Vía terciaria']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-pagos-' . uniqid();
        File::ensureDirectoryExists($this->publico);
        $this->app->usePublicPath($this->publico);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    private function como(Rol|User $quien = Rol::Gestor): static
    {
        $usuario = $quien instanceof User ? $quien : User::factory()->create(['rol' => $quien]);

        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($usuario));
    }

    /** Como el contrato 6: 5.000.000.000 con anticipo del 50 %. */
    private function contrato(array $mas = []): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'C-006-2026',
            'objeto' => 'Mejoramiento de la vía terciaria',
            'valor_inicial' => 5000000000,
            'valor' => 5000000000,
            'fecha_inicio' => '2026-06-01',
            'fecha_fin_inicial' => '2027-05-31',
            'fecha_fin' => '2027-05-31',
            'avance_fisico' => 45,
            'avance_financiero' => 40,
            'anticipo' => true,
            'porcentaje_anticipo' => 50,
            'estado' => Contrato::EN_EJECUCION,
            ...$mas,
        ]);
    }

    /** Como el acta del contrato 6: facturado 2.000.000.000, amortización 1.000.000.000, presente 1.000.000.000. */
    private function acta(Contrato $contrato, array $mas = []): int
    {
        return DB::table('avance_financiero')->insertGetId([
            'contrato_id' => $contrato->id,
            'descripcion' => 'Acta parcial 1',
            'fecha_acta' => '2026-11-15',
            'valor_facturado' => 2000000000,
            'amortizacion_50' => 1000000000,
            'valor_presente_acta' => 1000000000,
            'porcentaje_ejecutado' => 40,
            ...$mas,
        ]);
    }

    private function datos(array $mas = []): array
    {
        return [
            'concepto' => 'acta',
            'fecha_pago' => '2026-11-20',
            'valor' => '600000000',
            'numero_comprobante' => 'OP-123',
            'observacion' => 'Primer pago del acta.',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/pagos", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $pago, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($pago), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/pagos-contrato/{$pago}", $datos, ['Accept' => 'application/json']);
    }

    private function eliminar(int $pago, Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->deleteJson("/GestPro/pagos-contrato/{$pago}");
    }

    private function version(int $pago): ?string
    {
        return PagoContrato::find($pago)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'comprobante.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /** Los archivos de la carpeta de pagos (ver InformesSupervisionApiTest::archivos()). */
    private function archivos(): array
    {
        $carpeta = $this->publico . DIRECTORY_SEPARATOR . self::CARPETA;
        if (! is_dir($carpeta)) {
            return [];
        }

        return array_values(array_filter(
            array_diff(scandir($carpeta), ['.', '..']),
            fn (string $nombre) => is_file($carpeta . DIRECTORY_SEPARATOR . $nombre),
        ));
    }

    /** @return list<array{0: string, 1: ?array, 2: ?array}> */
    private function eventos(Contrato $contrato): array
    {
        return DB::table('checklist_historial')
            ->where('entidad_tipo', 'contrato')
            ->where('entidad_id', $contrato->id)
            ->orderBy('id')->get()
            ->map(fn ($h) => [$h->evento, json_decode((string) $h->antes, true), json_decode((string) $h->despues, true)])
            ->all();
    }

    /** Lo que los pagos no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->estado, $c->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function resumen(Contrato $contrato): array
    {
        return $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$contrato->id}/pagos")->assertOk()->json('resumen');
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = PagoContrato::create([
            'contrato_id' => $c->id, 'acta_id' => $acta, 'concepto' => 'acta', 'fecha_pago' => '2026-11-20', 'valor' => 100,
        ])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/pagos")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/pagos", $this->datos(['acta_id' => $acta]))->assertUnauthorized();
        $this->postJson("/GestPro/pagos-contrato/{$id}", ['valor' => '5'])->assertUnauthorized();
        $this->deleteJson("/GestPro/pagos-contrato/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/pagos")->assertOk()->assertJsonCount(1, 'pagos');
        $this->crear($c, ['acta_id' => $acta], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['valor' => '5'], Rol::Consulta)->assertForbidden();
        $this->eliminar($id, Rol::Consulta)->assertForbidden();

        $this->assertSame(1, PagoContrato::count());
        $this->assertSame('100.00', PagoContrato::find($id)->valor);

        $this->crear($c, ['acta_id' => $acta], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/pagos')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/pagos', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/pagos-contrato/9999', ['actualizado' => '2026-12-03 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'El pago no existe.']);
        $this->como()->deleteJson('/GestPro/pagos-contrato/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El pago no existe.']);
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/pagos')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_un_pago_de_acta_sin_archivo(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['acta_id' => $acta, 'numero_comprobante' => '  OP-123  '], $usuario)->assertCreated();

        $id = $r->json('pago.id');
        $r->assertExactJson([
            'success' => true,
            'pago' => [
                'id' => $id,
                'concepto' => 'acta',
                'acta_id' => $acta,
                'acta' => ['id' => $acta, 'descripcion' => 'Acta parcial 1', 'fecha_acta' => '2026-11-15'],
                'fecha_pago' => '2026-11-20',
                'valor' => '600000000.00',
                'numero_comprobante' => 'OP-123',
                'observacion' => 'Primer pago del acta.',
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-12-03 10:00:00',
                'updated_at' => '2026-12-03 10:00:00',
            ],
            'resumen' => [
                'facturado' => '2000000000.00',
                'por_pagar_actas' => '1000000000.00',
                'pagado_actas' => '600000000.00',
                'anticipo_pactado' => '2500000000.00',
                'pagado_anticipo' => '0.00',
                'pagado' => '600000000.00',
                'saldo_por_pagar' => '2900000000.00',
                'porcentaje_pagado' => 12,
                'por_acta' => [
                    (string) $acta => ['tope' => '1000000000.00', 'pagado' => '600000000.00', 'saldo' => '400000000.00'],
                ],
            ],
        ]);
        $fila = PagoContrato::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_el_pago_del_anticipo_con_archivo(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, [
            'concepto' => 'anticipo', 'valor' => '2500000000', 'numero_comprobante' => '', 'observacion' => '',
            'archivo' => $this->pdf('Comprobante anticipo.PDF'),
        ])->assertCreated();

        $r->assertJsonPath('pago.concepto', 'anticipo')
            ->assertJsonPath('pago.acta_id', null)
            ->assertJsonPath('pago.acta', null)
            ->assertJsonPath('pago.numero_comprobante', null)
            ->assertJsonPath('pago.observacion', null)
            ->assertJsonPath('pago.nombre_archivo', 'Comprobante anticipo.PDF')
            ->assertJsonPath('resumen.pagado_anticipo', '2500000000.00')
            ->assertJsonPath('resumen.pagado', '2500000000.00')
            ->assertJsonPath('resumen.porcentaje_pagado', 50);
        $this->assertMatchesRegularExpression('#^pagos_contratos/\d+_[0-9a-f]+\.pdf$#', $r->json('pago.ruta_archivo'));
        $this->assertTrue($this->enDisco($r->json('pago.ruta_archivo')));
        $this->assertCount(1, $this->archivos());
    }

    public function test_el_anticipo_ignora_el_acta_que_venga(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['concepto' => 'anticipo', 'acta_id' => $acta, 'valor' => '100'])->assertCreated()
            ->assertJsonPath('pago.acta_id', null);
    }

    // ------------------------------------------------------------------ topes

    public function test_el_pago_exacto_al_tope_se_acepta_y_un_centavo_mas_no(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '1000000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.000.000.000,00.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '1000000000.00'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '0.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');

        $this->assertSame(1, PagoContrato::count());
    }

    public function test_varios_pagos_parciales_de_un_acta(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '500000000'])->assertUnprocessable()
            ->assertJsonPath('message', 'El pago supera lo que queda por pagar: $400.000.000,00.')
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $400.000.000,00.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '150000000.25'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '249999999.76'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $249.999.999,75.');
        $this->crear($c, ['acta_id' => $acta, 'valor' => '249999999.75'])->assertCreated()
            ->assertJsonPath("resumen.por_acta.{$acta}", ['tope' => '1000000000.00', 'pagado' => '1000000000.00', 'saldo' => '0.00']);
    }

    public function test_el_tope_del_acta_sin_valor_presente_es_lo_facturado_y_sin_nada_es_cero(): void
    {
        $c = $this->contrato();
        $sinPresente = $this->acta($c, ['valor_presente_acta' => null, 'valor_facturado' => 300.5]);
        $vacia = $this->acta($c, ['descripcion' => 'Vacía', 'valor_presente_acta' => null, 'valor_facturado' => null]);

        $this->crear($c, ['acta_id' => $sinPresente, 'valor' => '300.51'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $300,50.');
        $this->crear($c, ['acta_id' => $sinPresente, 'valor' => '300.50'])->assertCreated();
        $this->crear($c, ['acta_id' => $vacia, 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');
    }

    public function test_el_tope_del_anticipo(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $2.500.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1000000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.500.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();
    }

    public function test_el_anticipo_se_redondea_a_dos_decimales(): void
    {
        // 1.000.000,01 × 33 % = 330.000,0033 → 330.000,00
        $c = $this->contrato(['valor_inicial' => '1000000.01', 'valor' => '1000000.01', 'porcentaje_anticipo' => 33]);

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '330000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $330.000,00.');
        $this->assertSame('330000.00', $this->resumen($c)['anticipo_pactado']);
    }

    public function test_sin_anticipo_o_sin_porcentaje_no_se_paga_anticipo(): void
    {
        $sin = $this->contrato(['n_contrato' => 'SIN', 'anticipo' => false, 'porcentaje_anticipo' => null]);
        $sinPorcentaje = $this->contrato(['n_contrato' => 'C-001', 'anticipo' => true, 'porcentaje_anticipo' => null]);

        $this->crear($sin, ['concepto' => 'anticipo', 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('message', 'El contrato no tiene anticipo.')
            ->assertJsonPath('errors.concepto.0', 'El contrato no tiene anticipo.');
        $this->crear($sinPorcentaje, ['concepto' => 'anticipo', 'valor' => '1'])->assertUnprocessable()
            ->assertJsonPath('errors.concepto.0', 'Escribe primero el porcentaje del anticipo del contrato.');

        $this->assertSame(0, PagoContrato::count());
        $this->assertNull($this->resumen($sin)['anticipo_pactado']);
        $this->assertNull($this->resumen($sinPorcentaje)['anticipo_pactado']);
    }

    public function test_editar_descuenta_el_propio_pago(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->json('pago.id');

        $this->editar($id, ['valor' => '1000000000.01'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $1.000.000.000,00.');
        $this->editar($id, ['valor' => '1000000000'])->assertOk()
            ->assertJsonPath('pago.valor', '1000000000.00')
            ->assertJsonPath('resumen.pagado_actas', '1000000000.00');
    }

    public function test_cambiar_de_acta_o_de_concepto_usa_el_tope_del_destino(): void
    {
        $c = $this->contrato();
        $acta1 = $this->acta($c);
        $acta2 = $this->acta($c, ['descripcion' => 'Acta parcial 2', 'fecha_acta' => '2026-11-25']);
        $this->crear($c, ['acta_id' => $acta1, 'valor' => '1000000000'])->assertCreated();
        $id = $this->crear($c, ['acta_id' => $acta2, 'valor' => '500000000', 'fecha_pago' => '2026-11-26'])->json('pago.id');

        $this->editar($id, ['acta_id' => $acta1])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $0,00.');
        $this->editar($id, ['concepto' => 'anticipo'])->assertOk()
            ->assertJsonPath('pago.concepto', 'anticipo')
            ->assertJsonPath('pago.acta_id', null)
            ->assertJsonPath("resumen.por_acta.{$acta2}.pagado", '0.00')
            ->assertJsonPath('resumen.pagado_anticipo', '500000000.00');
        // Volver a un acta exige elegirla.
        $this->editar($id, ['concepto' => 'acta'])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige el acta que se paga.');
        $this->editar($id, ['concepto' => 'acta', 'acta_id' => $acta2])->assertOk()
            ->assertJsonPath('pago.acta_id', $acta2);
    }

    public function test_el_acta_debe_ser_del_contrato(): void
    {
        $c = $this->contrato();
        $otro = $this->contrato(['n_contrato' => 'OTRO']);
        $ajena = $this->acta($otro);

        $this->crear($c, ['acta_id' => $ajena])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->crear($c, ['acta_id' => 99999])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->crear($c, ['acta_id' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige el acta que se paga.');

        $propia = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $propia])->json('pago.id');
        $this->editar($id, ['acta_id' => $ajena])->assertUnprocessable()
            ->assertJsonPath('errors.acta_id.0', 'Elige un acta de este contrato.');
        $this->assertSame(1, PagoContrato::count());
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin concepto' => [['concepto' => ''], 'concepto', 'Elige qué se paga: un acta o el anticipo.'],
            'concepto fuera de la lista' => [['concepto' => 'otro'], 'concepto', 'Elige qué se paga: un acta o el anticipo.'],
            'sin fecha' => [['fecha_pago' => ''], 'fecha_pago', 'Escribe la fecha de pago.'],
            'fecha sin formato' => [['fecha_pago' => '20/11/2026'], 'fecha_pago', 'Escribe la fecha de pago como año-mes-día.'],
            'fecha futura' => [['fecha_pago' => '2026-12-04'], 'fecha_pago', 'La fecha de pago no puede ser posterior a hoy.'],
            'fecha anterior al acta' => [['fecha_pago' => '2026-11-14'], 'fecha_pago', 'La fecha de pago no puede ser anterior a la del acta.'],
            'sin valor' => [['valor' => ''], 'valor', 'Escribe el valor del pago.'],
            'valor no numérico' => [['valor' => 'mil'], 'valor', 'Escribe el valor del pago como un número.'],
            'valor cero' => [['valor' => '0'], 'valor', 'El valor del pago debe ser mayor que cero.'],
            'valor negativo' => [['valor' => '-5'], 'valor', 'El valor del pago debe ser mayor que cero.'],
            'valor con tres decimales' => [['valor' => '100.005'], 'valor', 'El valor del pago admite hasta dos decimales.'],
            'valor enorme' => [['valor' => '10000000000000'], 'valor', 'El valor del pago es demasiado grande.'],
            'comprobante muy largo' => [['numero_comprobante' => str_repeat('1', 51)], 'numero_comprobante', 'El número del comprobante admite hasta 50 caracteres.'],
            'observación muy larga' => [['observacion' => str_repeat('a', 2001)], 'observacion', 'La observación admite hasta 2000 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);

        $this->crear($c, ['acta_id' => $acta, ...$datos])->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, PagoContrato::count());
    }

    public function test_la_fecha_de_pago_no_es_posterior_a_hoy_en_bogota(): void
    {
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: hoy es el 3.
        $this->travelTo('2026-12-04 03:00:00');
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-04'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser posterior a hoy.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-03'])->assertCreated();

        // 05:00 del 4 en UTC ya es el 4 en Bogotá.
        $this->travelTo('2026-12-04 05:00:00');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1', 'fecha_pago' => '2026-12-04'])->assertCreated();
    }

    public function test_el_pago_el_mismo_dia_del_acta_se_acepta_y_editar_valida_las_fechas(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'fecha_pago' => '2026-11-15'])->assertCreated()->json('pago.id');

        $this->editar($id, ['fecha_pago' => '2026-11-14'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser anterior a la del acta.');
        $this->editar($id, ['fecha_pago' => '2026-12-31'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser posterior a hoy.');
        // Pasar a un acta posterior a la fecha guardada.
        $tarde = $this->acta($c, ['descripcion' => 'Acta 2', 'fecha_acta' => '2026-11-30']);
        $this->editar($id, ['acta_id' => $tarde])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_pago.0', 'La fecha de pago no puede ser anterior a la del acta.');
        $this->editar($id, ['valor' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'Escribe el valor del pago.');

        $this->assertSame('2026-11-15', PagoContrato::find($id)->fecha_pago->format('Y-m-d'));
    }

    public function test_el_archivo_tiene_las_reglas_de_los_informes(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => $this->pdf('x.html')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['concepto' => 'anticipo', 'archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');
        // Un pago que excede no deja su archivo.
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000.01', 'archivo' => $this->pdf()])->assertUnprocessable();

        $this->assertSame(0, PagoContrato::count());
        $this->assertSame([], $this->archivos());
        // La lista blanca es la misma de los informes de supervisión.
        $this->assertSame(InformesSupervision::EXTENSIONES, ArchivosEnCarpeta::EXTENSIONES);
        $this->assertSame(InformesSupervision::TIPO_DE_ARCHIVO, ArchivosEnCarpeta::TIPO_DE_ARCHIVO);
    }

    public function test_si_la_transaccion_falla_despues_de_mover_el_archivo_lo_borra(): void
    {
        $c = $this->contrato();
        DB::listen(function ($consulta) {
            if (str_contains($consulta->sql, 'insert into "checklist_historial"')) {
                throw new RuntimeException('Falla simulada del historial.');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10', 'archivo' => $this->pdf()]);
            $this->fail('Debía fallar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Falla simulada del historial.', $e->getMessage());
        }

        $this->assertSame(0, PagoContrato::count());
        $this->assertSame([], $this->archivos());
    }

    // ------------------------------------------------------------------ estado del contrato

    public function test_un_contrato_anulado_no_recibe_pagos_pero_se_editan_y_eliminan_los_suyos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        DB::table('contratos')->where('id', $c->id)->update(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['acta_id' => $acta, 'valor' => '1', 'archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['valor' => '500000000'])->assertOk();
        $this->eliminar($id)->assertOk();
        $this->assertSame(0, PagoContrato::count());
    }

    // ------------------------------------------------------------------ lista y resumen

    public function test_la_lista_va_de_la_fecha_de_pago_mas_reciente_a_la_mas_antigua(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $viejo = $this->crear($c, ['acta_id' => $acta, 'valor' => '1', 'fecha_pago' => '2026-11-16'])->json('pago.id');
        $mismoDia1 = $this->crear($c, ['acta_id' => $acta, 'valor' => '2'])->json('pago.id');
        $mismoDia2 = $this->crear($c, ['concepto' => 'anticipo', 'valor' => '3'])->json('pago.id');
        $this->crear($this->contrato(['n_contrato' => 'OTRO']), ['concepto' => 'anticipo', 'valor' => '4']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/pagos")->assertOk()->json();

        $this->assertSame(['pagos', 'resumen'], array_keys($lista));
        $this->assertSame([$mismoDia2, $mismoDia1, $viejo], array_column($lista['pagos'], 'id'));
        $this->assertSame(
            ['id', 'concepto', 'acta_id', 'acta', 'fecha_pago', 'valor', 'numero_comprobante', 'observacion',
                'nombre_archivo', 'ruta_archivo', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($lista['pagos'][0]),
        );
        $this->assertSame('6.00', $lista['resumen']['pagado']);

        $vacio = $this->contrato(['n_contrato' => 'V', 'valor' => 0, 'valor_inicial' => 0]);
        $this->assertSame([
            'pagos' => [],
            'resumen' => [
                'facturado' => '0.00', 'por_pagar_actas' => '0.00', 'pagado_actas' => '0.00', 'anticipo_pactado' => '0.00',
                'pagado_anticipo' => '0.00', 'pagado' => '0.00', 'saldo_por_pagar' => '0.00', 'porcentaje_pagado' => null, 'por_acta' => [],
            ],
        ], $this->como()->getJson("/GestPro/contratos/{$vacio->id}/pagos")->assertOk()->json());
    }

    public function test_el_resumen_con_los_numeros_del_contrato_6(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['acta_id' => $acta, 'valor' => '500000000'])->assertUnprocessable()
            ->assertJsonPath('errors.valor.0', 'El pago supera lo que queda por pagar: $400.000.000,00.');
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000', 'fecha_pago' => '2026-06-15'])->assertCreated();

        $this->assertSame([
            'facturado' => '2000000000.00',
            'por_pagar_actas' => '1000000000.00',
            'pagado_actas' => '600000000.00',
            'anticipo_pactado' => '2500000000.00',
            'pagado_anticipo' => '2500000000.00',
            'pagado' => '3100000000.00',
            'saldo_por_pagar' => '400000000.00',
            'porcentaje_pagado' => 62, // en JSON, un número sin decimales
            'por_acta' => [$acta => ['tope' => '1000000000.00', 'pagado' => '600000000.00', 'saldo' => '400000000.00']],
        ], $this->resumen($c));
    }

    public function test_el_porcentaje_pagado_es_sobre_el_valor_vigente_con_dos_decimales(): void
    {
        $c = $this->contrato(['valor' => 3000000000]);
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1000000000'])->assertCreated();

        $this->assertSame(33.33, $this->resumen($c)['porcentaje_pagado']);
    }

    // ------------------------------------------------------------------ editar y eliminar

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['observacion' => 'Primero.'])->assertOk();

        $this->editar($id, ['observacion' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió este pago mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.']);
        $this->editar($id, ['observacion' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', PagoContrato::find($id)->observacion);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        $this->editar($id, ['valor' => '600000000.00', 'numero_comprobante' => 'OP-123'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['pago_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_y_quitar_el_archivo_y_eliminar_el_pago_lo_borran(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10', 'archivo' => $this->pdf('v1.pdf')])->json('pago.id');
        $v1 = PagoContrato::find($id)->ruta_archivo;

        $v2 = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk()->json('pago.ruta_archivo');
        $this->assertFalse($this->enDisco($v1));
        $this->assertTrue($this->enDisco($v2));

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()->assertJsonPath('pago.ruta_archivo', null);
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['archivo' => $this->pdf('v3.pdf')])->assertOk();
        $this->assertCount(1, $this->archivos());
        $antes = $this->intocable($c);
        $this->eliminar($id)->assertOk()->assertJsonPath('success', true)->assertJsonPath('mensaje', 'Pago eliminado.')
            ->assertJsonPath('resumen.pagado', '0.00');
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta, 'archivo' => $this->pdf('op.pdf')])->json('pago.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['valor' => '700000000', 'numero_comprobante' => 'OP-123'])->assertOk();
        $this->eliminar($id)->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['pago_registrado', 'pago_editado', 'pago_eliminado'], array_column($eventos, 0));
        $datos = [
            'pago_id' => $id,
            'concepto' => 'acta',
            'acta_id' => $acta,
            'fecha_pago' => '2026-11-20',
            'valor' => '600000000.00',
            'numero_comprobante' => 'OP-123',
            'observacion' => 'Primer pago del acta.',
            'archivo' => 'op.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        $this->assertSame(
            [['pago_id' => $id, 'valor' => '600000000.00'], ['pago_id' => $id, 'valor' => '700000000.00']],
            [$eventos[1][1], $eventos[1][2]],
        );
        $this->assertSame([[...$datos, 'valor' => '700000000.00'], null], [$eventos[2][1], $eventos[2][2]]);
    }

    public function test_los_pagos_no_tocan_el_contrato(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $id = $this->crear($c, ['acta_id' => $acta])->json('pago.id');
        $this->editar($id, ['valor' => '1000000000'])->assertOk();
        $this->eliminar($id)->assertOk();

        $this->assertSame($antes, $this->intocable($c));
    }

    // ------------------------------------------------------------------ actas y contratos con pagos

    public function test_no_se_elimina_un_acta_con_pagos(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c, ['anexo' => 'actas_avance/acta.pdf']);
        File::ensureDirectoryExists($this->publico . '/actas_avance');
        file_put_contents($this->publico . '/actas_avance/acta.pdf', 'x');
        $this->crear($c, ['acta_id' => $acta])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarActaFinanciera', ['id' => $acta])->assertUnprocessable()
            ->assertExactJson(['success' => false, 'mensaje' => 'El acta tiene pagos registrados: elimínalos primero.']);

        $this->assertTrue(DB::table('avance_financiero')->where('id', $acta)->exists());
        $this->assertFileExists($this->publico . '/actas_avance/acta.pdf');

        // Sin pagos, sí.
        $this->eliminar(PagoContrato::first()->id)->assertOk();
        $this->como()->postJson('/GestPro/eliminarActaFinanciera', ['id' => $acta])->assertOk()->assertJsonPath('success', true);
        $this->assertFalse(DB::table('avance_financiero')->where('id', $acta)->exists());
    }

    // ------------------------------------------------------------------ editar el contrato con el anticipo pagado

    /** Edita el contrato por /guardarContrato con solo los obligatorios y `$mas`. */
    private function editarContrato(Contrato $contrato, array $mas)
    {
        $contrato = $contrato->fresh();
        $form = [
            'id' => $contrato->id,
            'actualizado' => $contrato->updated_at?->format('Y-m-d H:i:s'),
            'n_contrato' => $contrato->n_contrato,
            'objeto' => $contrato->objeto,
            'valor_inicial' => $contrato->valor_inicial,
            'estado' => $contrato->estado,
            ...$mas,
        ];

        return $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => $form]);
    }

    /** Las columnas del anticipo, tal como quedaron. */
    private function anticipoDe(Contrato $contrato): array
    {
        $fila = DB::table('contratos')->where('id', $contrato->id)->first(['anticipo', 'porcentaje_anticipo', 'valor_inicial']);

        return [(bool) $fila->anticipo, $fila->porcentaje_anticipo === null ? null : (int) $fila->porcentaje_anticipo, sprintf('%.2f', $fila->valor_inicial)];
    }

    private const POR_DEBAJO = 'Ya se pagaron $2.000.000.000,00 del anticipo: el anticipo pactado no puede quedar por debajo.';

    public function test_no_se_baja_el_porcentaje_del_anticipo_por_debajo_de_lo_pagado(): void
    {
        // 50 % de 5.000.000.000 = 2.500.000.000; se pagan 2.000.000.000.
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '500000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        // 30 % = 1.500.000.000 < 2.000.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 30])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'valor_inicial']);
        // Sin porcentaje, el anticipo pactado queda en nada.
        $this->editarContrato($c, ['porcentaje_anticipo' => null])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO);

        $this->assertSame($antes, $this->anticipoDe($c));
        $this->assertSame('2000000000.00', $this->resumen($c)['pagado_anticipo']);
    }

    public function test_no_se_baja_el_valor_inicial_por_debajo_de_lo_pagado_del_anticipo(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        // 50 % de 3.999.999.998 = 1.999.999.999 < 2.000.000.000.
        $this->editarContrato($c, ['valor_inicial' => '3999999998'])->assertUnprocessable()
            ->assertJsonPath('errors.valor_inicial.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'porcentaje_anticipo']);

        $this->assertSame($antes, $this->anticipoDe($c));
    }

    public function test_no_se_quita_el_anticipo_con_pagos_del_anticipo(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();
        $antes = $this->anticipoDe($c);

        $this->editarContrato($c, ['anticipo' => false])->assertUnprocessable()
            ->assertJsonPath('errors.anticipo.0', 'Ya se pagaron $2.000.000.000,00 del anticipo: elimina esos pagos antes de quitar el anticipo.')
            ->assertJsonMissingValidationErrors(['porcentaje_anticipo', 'valor_inicial']);
        // Con los tres cambios, el error es el del primero: el anticipo.
        $this->editarContrato($c, ['anticipo' => false, 'porcentaje_anticipo' => 10, 'valor_inicial' => '1000'])->assertUnprocessable()
            ->assertJsonPath('errors.anticipo.0', 'Ya se pagaron $2.000.000.000,00 del anticipo: elimina esos pagos antes de quitar el anticipo.')
            ->assertJsonMissingValidationErrors(['porcentaje_anticipo', 'valor_inicial']);

        $this->assertSame($antes, $this->anticipoDe($c));

        // Sin los pagos del anticipo, sí.
        $this->eliminar(PagoContrato::first()->id)->assertOk();
        $this->editarContrato($c, ['anticipo' => false])->assertOk();
        $this->assertSame([false, 50, '5000000000.00'], $this->anticipoDe($c));
    }

    public function test_si_cambian_el_porcentaje_y_el_valor_el_error_va_en_el_porcentaje(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2000000000'])->assertCreated();

        $this->editarContrato($c, ['porcentaje_anticipo' => 30, 'valor_inicial' => '3000000000'])->assertUnprocessable()
            ->assertJsonPath('errors.porcentaje_anticipo.0', self::POR_DEBAJO)
            ->assertJsonMissingValidationErrors(['anticipo', 'valor_inicial']);
    }

    public function test_se_permite_subir_el_anticipo_o_bajarlo_sin_quedar_por_debajo_de_lo_pagado(): void
    {
        $c = $this->contrato(['porcentaje_anticipo' => 30]);
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '1500000000'])->assertCreated();

        // Subir el porcentaje: 50 % = 2.500.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 50])->assertOk();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '500000000'])->assertCreated();
        // Bajarlo justo a lo pagado: 40 % = 2.000.000.000.
        $this->editarContrato($c, ['porcentaje_anticipo' => 40])->assertOk();
        // Bajar el valor inicial sin quedar por debajo: 40 % de 5.000.000.000 sigue = 2.000.000.000; subirlo también.
        $this->editarContrato($c, ['valor_inicial' => '6000000000'])->assertOk();
        $this->editarContrato($c, ['valor_inicial' => '5000000000', 'porcentaje_anticipo' => 40])->assertOk();
        // Cambiar otros campos no mira el anticipo.
        $this->editarContrato($c, ['objeto' => 'Otro objeto'])->assertOk();

        $this->assertSame([true, 40, '5000000000.00'], $this->anticipoDe($c));
        $r = $this->resumen($c);
        $this->assertSame(['2000000000.00', '2000000000.00'], [$r['anticipo_pactado'], $r['pagado_anticipo']]);
    }

    public function test_sin_pagos_del_anticipo_editar_el_anticipo_sigue_igual(): void
    {
        // Pagos de actas no cuentan.
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta])->assertCreated();

        $this->editarContrato($c, ['porcentaje_anticipo' => 0])->assertOk();
        $this->editarContrato($c, ['porcentaje_anticipo' => null, 'valor_inicial' => '1000'])->assertOk();
        $this->editarContrato($c, ['anticipo' => false])->assertOk();

        $this->assertSame([false, null, '1000.00'], $this->anticipoDe($c));
    }

    public function test_no_se_elimina_un_contrato_con_pagos(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '10'])->assertCreated();

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, PagoContrato::count());
    }

    public function test_las_relaciones(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $this->crear($c, ['acta_id' => $acta])->assertCreated();
        $this->crear($this->contrato(['n_contrato' => 'Otro']), ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();

        $this->assertSame(1, $c->pagos()->count());
        $this->assertSame(1, \App\Models\AvanceFinanciero::find($acta)->pagos()->count());
        $this->assertSame($acta, PagoContrato::first()->acta->id);
        $this->assertSame($c->id, PagoContrato::first()->contrato->id);
    }

    // ------------------------------------------------------------------ listados

    public function test_pagado_y_porcentaje_pagado_en_los_listados_y_pagado_por_acta(): void
    {
        $c = $this->contrato();
        $acta = $this->acta($c);
        $otraActa = $this->acta($c, ['descripcion' => 'Acta parcial 2']);
        $this->crear($c, ['acta_id' => $acta, 'valor' => '600000000'])->assertCreated();
        $this->crear($c, ['concepto' => 'anticipo', 'valor' => '2500000000'])->assertCreated();
        $sinPagos = $this->contrato(['n_contrato' => 'SIN']);
        $sinValor = $this->contrato(['n_contrato' => 'CERO', 'valor' => null]);

        $esperado = [
            $c->id => ['3100000000.00', 62],
            $sinPagos->id => ['0.00', 0],
            $sinValor->id => ['0.00', null],
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => [$pagado, $porcentaje]) {
            foreach (['búsqueda' => $busqueda, 'listado' => $listado, 'proyectos' => $proyectos, 'ficha' => $ficha] as $donde => $filas) {
                $this->assertSame($pagado, $filas[$id]['pagado'], "{$donde} #{$id}");
                $this->assertSame($porcentaje, $filas[$id]['porcentaje_pagado'], "{$donde} #{$id}");
            }
            $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk()->json();
            $this->assertSame($pagado, $detalle['pagado'], "detalle #{$id}");
            $this->assertSame($porcentaje, $detalle['porcentaje_pagado'], "detalle #{$id}");
        }

        // `pagado` por acta en las actas que viajan al front.
        $porActa = [$acta => '600000000.00', $otraActa => '0.00'];
        $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->json('avancesFinancieros');
        foreach (['detalle' => $detalle, 'listado' => $listado[$c->id]['avancesFinancieros'], 'proyectos' => $proyectos[$c->id]['avancesFinancieros']] as $donde => $actas) {
            $this->assertSame($porActa, collect($actas)->mapWithKeys(fn ($a) => [$a['id'] => $a['pagado']])->all(), $donde);
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $fresco = $c->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $fresco->id, 'actualizado' => $fresco->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $fresco->n_contrato,
            'objeto' => $fresco->objeto, 'valor_inicial' => $fresco->valor_inicial, 'estado' => $fresco->estado, 'proyecto' => $fresco->proyecto,
        ], 'anexos' => null])->assertOk()
            ->assertJsonPath('contrato.pagado', '3100000000.00')
            ->assertJsonPath('contrato.porcentaje_pagado', 62);
    }

    /** @return list<string> las consultas registradas que leen pagos_contrato */
    private function consultasDePagos(): array
    {
        return array_values(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'pagos_contrato')));
    }

    public function test_los_listados_no_hacen_consultas_de_pagos_por_fila(): void
    {
        $rutas = [
            'búsqueda' => '/GestPro/contratos/buscar',
            'proyectos' => '/GestPro/proyectos',
            'listado' => '/GestPro/listarContratos?proyecto=' . $this->proyecto->id,
        ];
        // Sin contratos: ninguna consulta de pagos.
        DB::enableQueryLog();
        foreach ($rutas as $ruta) {
            $this->como(Rol::Consulta)->getJson($ruta)->assertOk();
        }
        $this->assertSame([], $this->consultasDePagos());

        // Contratos sin actas: una consulta (la de los contratos).
        $a = $this->contrato(['n_contrato' => 'A']);
        $b = $this->contrato(['n_contrato' => 'B']);
        $this->crear($a, ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();
        foreach ($rutas as $donde => $ruta) {
            DB::flushQueryLog();
            $this->como(Rol::Consulta)->getJson($ruta)->assertOk();
            $this->assertCount(1, $this->consultasDePagos(), $donde);
        }

        // Muchas actas y pagos: la de los contratos y una de las actas (en las rutas que traen actas).
        foreach ([$a, $b] as $c) {
            foreach ([1, 2] as $n) {
                $acta = $this->acta($c, ['descripcion' => "Acta {$n}"]);
                $this->crear($c, ['acta_id' => $acta, 'valor' => '5'])->assertCreated();
            }
        }
        $this->contrato(['n_contrato' => 'C']);
        foreach (['búsqueda' => 1, 'proyectos' => 2, 'listado' => 2] as $donde => $consultas) {
            DB::flushQueryLog();
            $this->como(Rol::Consulta)->getJson($rutas[$donde])->assertOk();
            $this->assertCount($consultas, $this->consultasDePagos(), $donde);
        }
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$a->id}/detalle")->assertOk();
        $this->assertCount(2, $this->consultasDePagos(), 'detalle');
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_03_100026_create_pagos_contrato_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_pagos(): void
    {
        $columnas = collect(Schema::getColumns('pagos_contrato'))->keyBy('name');
        foreach (['acta_id', 'numero_comprobante', 'observacion', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'concepto', 'fecha_pago', 'valor'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $indices = collect(Schema::getIndexes('pagos_contrato'));
        $this->assertNotNull($indices->first(fn ($i) => $i['columns'] === ['contrato_id', 'fecha_pago']));
        $this->assertNotNull($indices->first(fn ($i) => $i['columns'] === ['acta_id']));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla
        $this->crear($this->contrato(), ['concepto' => 'anticipo', 'valor' => '1'])->assertCreated();

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay pagos de contratos registrados, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('pagos_contrato'));

        DB::table('pagos_contrato')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('pagos_contrato'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('pagos_contrato'));
    }

    public function test_las_claves_foraneas(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $acta = $this->acta($c);
        $id = $this->crear($c, ['acta_id' => $acta], $usuario)->json('pago.id');

        $usuario->delete();
        $this->assertNull(PagoContrato::find($id)->usuario_creo_id);

        // El acta con pagos no se borra (restrict).
        try {
            DB::table('avance_financiero')->where('id', $acta)->delete();
            $this->fail('Debió impedirlo la clave foránea.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertTrue(DB::table('avance_financiero')->where('id', $acta)->exists());
        }

        DB::table('pagos_contrato')->where('id', $id)->update(['acta_id' => null, 'concepto' => 'anticipo']);
        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, PagoContrato::count());
    }
}
