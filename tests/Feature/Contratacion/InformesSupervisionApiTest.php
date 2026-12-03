<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\InformeSupervision;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\InformesSupervision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 7C: informes de supervisión del contrato (GET/POST /contratos/{id}/informes,
 * POST/DELETE /informes-supervision/{id}), su archivo en public/informes_supervision, el historial,
 * el aviso `aviso_informe` en los listados y la migración 26. Hoy es el 19 de noviembre de 2026 (en
 * Bogotá) salvo que la prueba diga otra cosa. La carpeta pública es una temporal: nada queda en
 * public/.
 */
class InformesSupervisionApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-11-19';

    private const CARPETA = 'informes_supervision';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Acueducto veredal']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-informes-' . uniqid();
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

    private function contrato(array $mas = []): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'C-001-2026',
            'objeto' => 'Construcción del acueducto veredal',
            'valor_inicial' => 1000000,
            'valor' => 1000000,
            'fecha_inicio' => '2026-02-01',
            'fecha_fin_inicial' => '2026-12-31',
            'fecha_fin' => '2026-12-31',
            'avance_fisico' => 80,
            'avance_financiero' => 60,
            'estado' => Contrato::EN_EJECUCION,
            ...$mas,
        ]);
    }

    private function datos(array $mas = []): array
    {
        return [
            'numero' => 'INF-01',
            'periodo_desde' => '2026-10-01',
            'periodo_hasta' => '2026-10-31',
            'fecha_presentacion' => '2026-11-05',
            'presentado_por' => 'supervisor',
            'resumen' => 'Avance de excavaciones y redes según lo programado.',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/informes", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $informe, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($informe), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/informes-supervision/{$informe}", $datos, ['Accept' => 'application/json']);
    }

    private function version(int $informe): ?string
    {
        return InformeSupervision::find($informe)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'informe.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /**
     * Los archivos de la carpeta de informes. En Windows, un archivo borrado mientras el
     * UploadedFile::fake() de la prueba todavía tiene abierto su temporal sigue en el listado
     * (borrado pendiente) aunque is_file() ya diga que no existe: no cuenta.
     */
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

    /** Lo que los informes no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->fecha_fin_inicial?->format('Y-m-d'), $c->estado,
            $c->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        // Sin pasar por la API: así el pedido sin token no lleva el de otra prueba.
        $id = InformeSupervision::create([...$this->datos(), 'contrato_id' => $c->id])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/informes", $this->datos())->assertUnauthorized();
        $this->postJson("/GestPro/informes-supervision/{$id}", ['resumen' => 'x'])->assertUnauthorized();
        $this->deleteJson("/GestPro/informes-supervision/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->assertJsonCount(1);
        $this->crear($c, [], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['resumen' => 'Otro'], Rol::Consulta)->assertForbidden();
        $this->como(Rol::Consulta)->deleteJson("/GestPro/informes-supervision/{$id}")->assertForbidden();

        $this->assertSame(1, InformeSupervision::count());
        $this->assertSame('Avance de excavaciones y redes según lo programado.', InformeSupervision::find($id)->resumen);

        // El administrador sí escribe.
        $this->crear($c, [], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/informes')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/informes', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/informes-supervision/9999', ['actualizado' => '2026-11-19 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'El informe no existe.']);
        $this->como()->deleteJson('/GestPro/informes-supervision/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El informe no existe.']);
        // Un id de más de 18 cifras tampoco existe (no revienta).
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/informes')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_un_informe_sin_archivo(): void
    {
        $c = $this->contrato();
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['numero' => '  INF-01  '], $usuario)->assertCreated();

        $id = $r->json('informe.id');
        $r->assertExactJson([
            'success' => true,
            'informe' => [
                'id' => $id,
                'numero' => 'INF-01',
                'periodo_desde' => '2026-10-01',
                'periodo_hasta' => '2026-10-31',
                'fecha_presentacion' => '2026-11-05',
                'presentado_por' => 'supervisor',
                'resumen' => 'Avance de excavaciones y redes según lo programado.',
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-11-19 10:00:00',
                'updated_at' => '2026-11-19 10:00:00',
            ],
            // El 5 de noviembre fue hace 14 días: no avisa.
            'aviso_informe' => null,
        ]);
        $fila = InformeSupervision::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_un_informe_con_archivo_en_su_carpeta(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, ['archivo' => $this->pdf('Informe octubre.pdf'), 'numero' => ''])->assertCreated();

        $this->assertNull($r->json('informe.numero'));
        $this->assertSame('Informe octubre.pdf', $r->json('informe.nombre_archivo'));
        $ruta = $r->json('informe.ruta_archivo');
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.pdf$#', $ruta);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertCount(1, $this->archivos());
    }

    #[DataProvider('estadosQueRecibenInformes')]
    public function test_los_estados_distintos_de_anulado_reciben_informes(string $estado): void
    {
        $this->crear($this->contrato(['estado' => $estado]))->assertCreated();
    }

    public static function estadosQueRecibenInformes(): array
    {
        return [
            'celebrado' => [Contrato::CELEBRADO],
            'en ejecución' => [Contrato::EN_EJECUCION],
            'suspendido' => [Contrato::SUSPENDIDO],
            'terminado' => [Contrato::TERMINADO],
            'liquidado' => [Contrato::LIQUIDADO],
        ];
    }

    public function test_un_contrato_anulado_no_recibe_informes_ni_queda_su_archivo(): void
    {
        $c = $this->contrato(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
        $this->assertSame([], $this->eventos($c));
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin periodo desde' => [['periodo_desde' => ''], 'periodo_desde', 'Escribe el inicio del periodo.'],
            'periodo desde sin formato' => [['periodo_desde' => '01/10/2026'], 'periodo_desde', 'Escribe el inicio del periodo como año-mes-día.'],
            'sin periodo hasta' => [['periodo_hasta' => ''], 'periodo_hasta', 'Escribe el fin del periodo.'],
            'periodo hasta sin formato' => [['periodo_hasta' => '2026-13-01'], 'periodo_hasta', 'Escribe el fin del periodo como año-mes-día.'],
            'sin fecha de presentación' => [['fecha_presentacion' => ''], 'fecha_presentacion', 'Escribe la fecha de presentación.'],
            'fecha de presentación sin formato' => [['fecha_presentacion' => 'ayer'], 'fecha_presentacion', 'Escribe la fecha de presentación como año-mes-día.'],
            'periodo invertido' => [['periodo_desde' => '2026-10-31', 'periodo_hasta' => '2026-10-01'], 'periodo_hasta', 'El periodo debe terminar después de empezar.'],
            'presentación futura' => [['fecha_presentacion' => '2026-11-20'], 'fecha_presentacion', 'La fecha de presentación no puede ser posterior a hoy.'],
            'presentación antes del periodo' => [['fecha_presentacion' => '2026-09-30'], 'fecha_presentacion', 'La fecha de presentación no puede ser anterior al inicio del periodo.'],
            'sin quién presenta' => [['presentado_por' => ''], 'presentado_por', 'Elige quién presenta el informe.'],
            'quién presenta fuera de la lista' => [['presentado_por' => 'contratista'], 'presentado_por', 'Elige quién presenta el informe.'],
            'sin resumen' => [['resumen' => '   '], 'resumen', 'Escribe el resumen del informe.'],
            'resumen muy largo' => [['resumen' => str_repeat('a', 5001)], 'resumen', 'El resumen admite hasta 5000 caracteres.'],
            'número muy largo' => [['numero' => str_repeat('1', 51)], 'numero', 'El número del informe admite hasta 50 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();

        $this->crear($c, $datos)->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, InformeSupervision::count());
    }

    public function test_el_archivo_tiene_las_reglas_de_los_anexos(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');
        $this->crear($c, ['archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');
        $this->crear($c, ['archivo' => 'no-es-un-archivo'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.');

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());

        // Los demás tipos de los anexos, y 10 MB justos, sí.
        foreach (['a.docx', 'b.xlsx', 'c.png'] as $nombre) {
            $this->crear($c, ['archivo' => UploadedFile::fake()->create($nombre, 5)])->assertCreated();
        }
        $this->crear($c, ['archivo' => $this->pdf('justo.pdf', 10240)])->assertCreated();
        $this->assertCount(4, $this->archivos());
    }

    /**
     * La extensión con que se guarda sale de la lista blanca, no del cliente: un archivo con
     * contenido de PDF llamado x.html quedaría servido como página desde public/.
     */
    public function test_una_extension_no_permitida_se_rechaza_aunque_el_contenido_sea_pdf(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');

        foreach (['x.html', 'x.htm', 'x.svg', 'x', 'x.pdf.html'] as $nombre) {
            $this->crear($c, ['archivo' => $this->pdf($nombre)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.archivo', ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']);
            $this->editar($id, ['archivo' => $this->pdf($nombre)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.archivo', ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']);
        }

        $this->assertSame(1, InformeSupervision::count());
        $this->assertNull(InformeSupervision::find($id)->ruta_archivo);
        $this->assertSame([], $this->archivos());
    }

    public function test_la_extension_en_mayusculas_se_guarda_en_minusculas(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, ['archivo' => $this->pdf('INFORME.PDF')])->assertCreated();

        $this->assertSame('INFORME.PDF', $r->json('informe.nombre_archivo'));
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.pdf$#', $r->json('informe.ruta_archivo'));
        $this->assertTrue($this->enDisco($r->json('informe.ruta_archivo')));

        $editado = $this->editar($r->json('informe.id'), ['archivo' => UploadedFile::fake()->create('Foto.JPG', 5)])->assertOk();
        $this->assertMatchesRegularExpression('#^informes_supervision/\d+_[0-9a-f]+\.jpg$#', $editado->json('informe.ruta_archivo'));
    }

    /** El servicio tampoco guarda una extensión fuera de la lista, aunque lo llamen sin validar. */
    public function test_el_servicio_rechaza_una_extension_no_permitida(): void
    {
        $c = $this->contrato();

        try {
            app(InformesSupervision::class)->crear($c, $this->datos(), $this->pdf('x.html'), null);
            $this->fail('Debió rechazar el archivo.');
        } catch (ValidationException $e) {
            $this->assertSame(['archivo' => ['El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']], $e->errors());
        }
        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
    }

    /** nombre_archivo es varchar(255): un nombre más largo se recorta (en MariaDB estricto daría 500). */
    public function test_un_nombre_de_archivo_largo_se_recorta_a_255_caracteres(): void
    {
        $c = $this->contrato();
        $largo = str_repeat('á', 296) . '.pdf';
        $this->assertSame(300, mb_strlen($largo));

        $r = $this->crear($c, ['archivo' => $this->pdf($largo)])->assertCreated();

        $esperado = mb_substr($largo, 0, 255);
        $this->assertSame($esperado, $r->json('informe.nombre_archivo'));
        $this->assertSame($esperado, InformeSupervision::find($r->json('informe.id'))->nombre_archivo);
        $this->assertMatchesRegularExpression('#\.pdf$#', $r->json('informe.ruta_archivo'));

        $otro = str_repeat('b', 296) . '.png';
        $this->editar($r->json('informe.id'), ['archivo' => UploadedFile::fake()->create($otro, 5)])->assertOk()
            ->assertJsonPath('informe.nombre_archivo', mb_substr($otro, 0, 255));
    }

    public function test_un_error_de_fechas_no_deja_el_archivo_en_disco(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_presentacion' => '2026-11-25', 'archivo' => $this->pdf()])->assertUnprocessable();

        $this->assertSame([], $this->archivos());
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
            $this->crear($c, ['archivo' => $this->pdf()]);
            $this->fail('Debía fallar.');
        } catch (RuntimeException $e) {
            $this->assertSame('Falla simulada del historial.', $e->getMessage());
        }

        $this->assertSame(0, InformeSupervision::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_la_fecha_de_presentacion_no_es_posterior_a_hoy_en_bogota(): void
    {
        // 03:00 del 20 en UTC son las 22:00 del 19 en Bogotá: hoy es el 19.
        $this->travelTo('2026-11-20 03:00:00');
        $c = $this->contrato();

        $this->crear($c, ['fecha_presentacion' => '2026-11-20'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser posterior a hoy.');
        $this->crear($c, ['fecha_presentacion' => '2026-11-19'])->assertCreated();

        // 05:00 del 20 en UTC ya es el 20 en Bogotá.
        $this->travelTo('2026-11-20 05:00:00');
        $this->crear($c, ['fecha_presentacion' => '2026-11-20'])->assertCreated();
    }

    public function test_el_periodo_de_un_solo_dia_y_la_presentacion_el_mismo_dia_se_aceptan(): void
    {
        $this->crear($this->contrato(), [
            'periodo_desde' => '2026-11-19', 'periodo_hasta' => '2026-11-19', 'fecha_presentacion' => '2026-11-19',
        ])->assertCreated();
    }

    // ------------------------------------------------------------------ lista

    public function test_la_lista_va_de_la_presentacion_mas_reciente_a_la_mas_antigua(): void
    {
        $c = $this->contrato();
        $otro = $this->contrato(['n_contrato' => 'OTRO']);
        $viejo = $this->crear($c, ['numero' => 'A', 'fecha_presentacion' => '2026-10-01', 'periodo_desde' => '2026-09-01', 'periodo_hasta' => '2026-09-30'])->json('informe.id');
        $mismoDia1 = $this->crear($c, ['numero' => 'B'])->json('informe.id');
        $mismoDia2 = $this->crear($c, ['numero' => 'C', 'presentado_por' => 'interventoria'])->json('informe.id');
        $this->crear($otro, ['numero' => 'D']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->json();

        $this->assertSame([$mismoDia2, $mismoDia1, $viejo], array_column($lista, 'id'));
        $this->assertSame(
            ['id', 'numero', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen',
                'nombre_archivo', 'ruta_archivo', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($lista[0]),
        );
        $this->assertSame('interventoria', $lista[0]['presentado_por']);
        $this->assertSame([], $this->como()->getJson("/GestPro/contratos/{$this->contrato(['n_contrato' => 'V'])->id}/informes")->assertOk()->json());
    }

    public function test_la_lista_no_hace_consultas_por_informe(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->como(Rol::Consulta);
        DB::enableQueryLog();
        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk();
        $una = count(DB::getQueryLog());

        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->como(Rol::Consulta);
        DB::flushQueryLog();
        $this->getJson("/GestPro/contratos/{$c->id}/informes")->assertOk()->assertJsonCount(3);
        $this->assertSame($una, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ editar

    public function test_edita_solo_lo_que_viene(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('octubre.pdf')])->json('informe.id');
        $ruta = InformeSupervision::find($id)->ruta_archivo;
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $r = $this->editar($id, ['resumen' => 'Resumen corregido.', 'presentado_por' => 'interventoria'])->assertOk();

        $r->assertJsonPath('informe.resumen', 'Resumen corregido.')
            ->assertJsonPath('informe.presentado_por', 'interventoria')
            ->assertJsonPath('informe.numero', 'INF-01')
            ->assertJsonPath('informe.periodo_desde', '2026-10-01')
            ->assertJsonPath('informe.periodo_hasta', '2026-10-31')
            ->assertJsonPath('informe.fecha_presentacion', '2026-11-05')
            ->assertJsonPath('informe.nombre_archivo', 'octubre.pdf')
            ->assertJsonPath('informe.ruta_archivo', $ruta)
            ->assertJsonPath('informe.updated_at', '2026-11-19 11:00:00')
            ->assertJsonPath('aviso_informe', null);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_editar_valida_con_lo_que_quedaria_guardado(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');

        // Solo el fin del periodo, antes del inicio guardado.
        $this->editar($id, ['periodo_hasta' => '2026-09-30'])->assertUnprocessable()
            ->assertJsonPath('errors.periodo_hasta.0', 'El periodo debe terminar después de empezar.');
        // Solo el inicio, después de la presentación guardada.
        $this->editar($id, ['periodo_desde' => '2026-11-10', 'periodo_hasta' => '2026-11-15'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser anterior al inicio del periodo.');
        // Un campo obligatorio que viene vacío.
        $this->editar($id, ['resumen' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.resumen.0', 'Escribe el resumen del informe.');
        $this->editar($id, ['fecha_presentacion' => '2026-12-01'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_presentacion.0', 'La fecha de presentación no puede ser posterior a hoy.');

        $this->assertSame('2026-10-31', InformeSupervision::find($id)->periodo_hasta->format('Y-m-d'));
    }

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['resumen' => 'Primero.'])->assertOk();

        $this->editar($id, ['resumen' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió este informe mientras lo editabas. Ciérralo y vuelve a abrirlo para ver lo último.']);
        $this->editar($id, ['resumen' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', InformeSupervision::find($id)->resumen);
    }

    public function test_dos_cambios_en_el_mismo_segundo_cambian_la_version(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $primera = $this->version($id);

        $this->editar($id, ['resumen' => 'Uno.'])->assertOk();

        $this->assertNotSame($primera, $this->version($id));
        $this->editar($id, ['resumen' => 'Dos.', 'actualizado' => $primera], Rol::Gestor, false)->assertStatus(409);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        $this->editar($id, ['resumen' => 'Avance de excavaciones y redes según lo programado.', 'numero' => 'INF-01'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['informe_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_el_archivo_borra_el_anterior(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $r = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk();

        $nueva = $r->json('informe.ruta_archivo');
        $this->assertNotSame($anterior, $nueva);
        $this->assertSame('v2.docx', $r->json('informe.nombre_archivo'));
        $this->assertFalse($this->enDisco($anterior));
        $this->assertTrue($this->enDisco($nueva));
        $this->assertCount(1, $this->archivos());
    }

    public function test_quitar_el_archivo_lo_borra_del_disco(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()
            ->assertJsonPath('informe.nombre_archivo', null)
            ->assertJsonPath('informe.ruta_archivo', null);

        $this->assertFalse($this->enDisco($anterior));
        $this->assertSame([], $this->archivos());
        // Quitar sin archivo no cambia nada.
        $version = $this->version($id);
        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertSame($version, $this->version($id));
    }

    public function test_un_error_al_editar_conserva_el_archivo_anterior_y_no_deja_el_nuevo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('informe.id');
        $anterior = InformeSupervision::find($id)->ruta_archivo;

        $this->editar($id, ['archivo' => $this->pdf('v2.pdf'), 'periodo_hasta' => '2026-01-01'])->assertUnprocessable();
        $this->editar($id, ['archivo' => $this->pdf('v3.pdf'), 'actualizado' => '2020-01-01 00:00:00'], Rol::Gestor, false)->assertStatus(409);

        $this->assertTrue($this->enDisco($anterior));
        $this->assertSame([basename($anterior)], $this->archivos());
    }

    public function test_no_borra_archivos_fuera_de_su_carpeta(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        File::ensureDirectoryExists($this->publico . '/anexos_contratos');
        file_put_contents($this->publico . '/anexos_contratos/ajeno.pdf', 'x');
        // Una ruta guardada a mano que apunta a otra carpeta.
        DB::table('informes_supervision')->where('id', $id)->update(['ruta_archivo' => 'informes_supervision/../anexos_contratos/ajeno.pdf', 'nombre_archivo' => 'ajeno.pdf']);

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertFileExists($this->publico . '/anexos_contratos/ajeno.pdf');
    }

    // ------------------------------------------------------------------ eliminar

    public function test_elimina_el_informe_y_su_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf()])->json('informe.id');
        $otro = $this->crear($c, ['archivo' => $this->pdf()])->json('informe.id');
        $ruta = InformeSupervision::find($id)->ruta_archivo;
        $antes = $this->intocable($c);

        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk()
            ->assertExactJson(['success' => true, 'mensaje' => 'Informe eliminado.', 'aviso_informe' => null]);

        $this->assertNull(InformeSupervision::find($id));
        $this->assertNotNull(InformeSupervision::find($otro));
        $this->assertFalse($this->enDisco($ruta));
        $this->assertTrue($this->enDisco(InformeSupervision::find($otro)->ruta_archivo));
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_eliminar_el_ultimo_informe_vuelve_a_avisar(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-08-01']);
        $id = $this->crear($c)->json('informe.id');

        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 110, 'desde' => '2026-08-01', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    // ------------------------------------------------------------------ historial

    /** Otro lo eliminó entre la lectura del controlador y el bloqueo: 404 con el mensaje del controlador. */
    public function test_editar_o_eliminar_un_informe_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('informe.id');
        $leido = InformeSupervision::find($id);
        $version = $this->version($id);
        DB::table('informes_supervision')->where('id', $id)->delete();
        $servicio = app(InformesSupervision::class);

        foreach ([
            fn () => $servicio->editar($leido, ['resumen' => 'Otro.'], null, false, $version, null),
            fn () => $servicio->eliminar($leido, null),
        ] as $llamada) {
            try {
                $llamada();
                $this->fail('Debió responder 404.');
            } catch (HttpResponseException $e) {
                $this->assertSame(404, $e->getResponse()->getStatusCode());
                $this->assertSame(['mensaje' => 'El informe no existe.'], $e->getResponse()->getData(true));
            }
        }
        $this->assertSame(['informe_registrado'], array_column($this->eventos($c), 0));
    }

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('octubre.pdf')])->json('informe.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['resumen' => 'Corregido.', 'archivo' => $this->pdf('octubre-v2.pdf')])->assertOk();
        $this->editar($id, ['numero' => 'INF-01', 'fecha_presentacion' => '2026-11-06'])->assertOk();
        $this->como()->deleteJson("/GestPro/informes-supervision/{$id}")->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['informe_registrado', 'informe_editado', 'informe_editado', 'informe_eliminado'], array_column($eventos, 0));

        $datos = [
            'informe_id' => $id,
            'numero' => 'INF-01',
            'periodo_desde' => '2026-10-01',
            'periodo_hasta' => '2026-10-31',
            'fecha_presentacion' => '2026-11-05',
            'presentado_por' => 'supervisor',
            'resumen' => 'Avance de excavaciones y redes según lo programado.',
            'archivo' => 'octubre.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        // Solo lo que cambió (el archivo como nombre), con el informe.
        $this->assertSame(
            [['informe_id' => $id, 'resumen' => $datos['resumen'], 'archivo' => 'octubre.pdf'], ['informe_id' => $id, 'resumen' => 'Corregido.', 'archivo' => 'octubre-v2.pdf']],
            [$eventos[1][1], $eventos[1][2]],
        );
        $this->assertSame(
            [['informe_id' => $id, 'fecha_presentacion' => '2026-11-05'], ['informe_id' => $id, 'fecha_presentacion' => '2026-11-06']],
            [$eventos[2][1], $eventos[2][2]],
        );
        $this->assertSame(
            [[...$datos, 'resumen' => 'Corregido.', 'fecha_presentacion' => '2026-11-06', 'archivo' => 'octubre-v2.pdf'], null],
            [$eventos[3][1], $eventos[3][2]],
        );
    }

    // ------------------------------------------------------------------ aviso_informe

    public function test_el_aviso_desde_el_acta_de_inicio_la_fecha_de_inicio_o_el_ultimo_informe(): void
    {
        $desdeActa = $this->contrato(['n_contrato' => 'A', 'fecha_acta_inicio' => '2026-10-16', 'fecha_inicio' => '2026-01-01']);
        $desdeInicio = $this->contrato(['n_contrato' => 'B', 'fecha_acta_inicio' => null, 'fecha_inicio' => '2026-09-01']);
        $sinFechas = $this->contrato(['n_contrato' => 'C', 'fecha_acta_inicio' => null, 'fecha_inicio' => null]);
        $reciente = $this->contrato(['n_contrato' => 'D', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($reciente, ['fecha_presentacion' => '2026-10-21', 'periodo_desde' => '2026-10-01', 'periodo_hasta' => '2026-10-20']);
        $viejo = $this->contrato(['n_contrato' => 'E', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($viejo, ['fecha_presentacion' => '2026-08-01', 'periodo_desde' => '2026-07-01', 'periodo_hasta' => '2026-07-31']);
        $this->crear($viejo, ['fecha_presentacion' => '2026-10-20', 'periodo_desde' => '2026-09-01', 'periodo_hasta' => '2026-09-30']);
        $justoAntes = $this->contrato(['n_contrato' => 'F', 'fecha_acta_inicio' => '2026-10-21']);
        $suspendido = $this->contrato(['n_contrato' => 'G', 'estado' => Contrato::SUSPENDIDO, 'fecha_acta_inicio' => '2026-01-01']);
        $terminado = $this->contrato(['n_contrato' => 'H', 'estado' => Contrato::TERMINADO, 'fecha_acta_inicio' => '2026-01-01']);

        $esperado = [
            // 34 días desde el acta (no desde la fecha de inicio).
            $desdeActa->id => ['dias' => 34, 'desde' => '2026-10-16', 'ultimo_informe' => null, 'referencia' => 'acta_inicio'],
            $desdeInicio->id => ['dias' => 79, 'desde' => '2026-09-01', 'ultimo_informe' => null, 'referencia' => 'fecha_inicio'],
            $sinFechas->id => null,
            // 29 días: todavía no.
            $reciente->id => null,
            // Cuenta el más reciente, aunque se haya registrado antes otro más viejo.
            $viejo->id => ['dias' => 30, 'desde' => '2026-10-20', 'ultimo_informe' => '2026-10-20', 'referencia' => 'informe'],
            $justoAntes->id => null,
            $suspendido->id => null,
            $terminado->id => null,
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => $aviso) {
            $this->assertSame($aviso, $busqueda[$id]['aviso_informe'], "búsqueda #{$id}");
            $this->assertSame($aviso, $listado[$id]['aviso_informe'], "listado #{$id}");
            $this->assertSame($aviso, $proyectos[$id]['aviso_informe'], "proyectos #{$id}");
            $this->assertSame($aviso, $ficha[$id]['aviso_informe'], "ficha #{$id}");
            $this->assertSame($aviso, $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk()->json('aviso_informe'), "detalle #{$id}");
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $c = $desdeActa->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $c->id, 'actualizado' => $c->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $c->n_contrato,
            'objeto' => $c->objeto, 'valor_inicial' => $c->valor_inicial, 'estado' => $c->estado, 'proyecto' => $c->proyecto,
        ], 'anexos' => null])->assertOk()->assertJsonPath('contrato.aviso_informe', $esperado[$desdeActa->id]);
    }

    public function test_el_aviso_cuenta_los_dias_en_bogota(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-10-20']);
        // 03:00 del 19 en UTC son las 22:00 del 18 en Bogotá: 29 días.
        $this->travelTo('2026-11-19 03:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);

        $this->travelTo('2026-11-19 05:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 30, 'desde' => '2026-10-20', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    public function test_el_umbral_es_configurable(): void
    {
        $this->assertSame(30, config('contratacion.dias_sin_informe'));
        $c = $this->contrato(['fecha_acta_inicio' => '2026-11-09']);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);

        config(['contratacion.dias_sin_informe' => 10]);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe', ['dias' => 10, 'desde' => '2026-11-09', 'ultimo_informe' => null, 'referencia' => 'acta_inicio']);
    }

    public function test_crear_un_informe_quita_el_aviso(): void
    {
        $c = $this->contrato(['fecha_acta_inicio' => '2026-08-01']);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_informe.dias', 110);

        $this->crear($c)->assertCreated()->assertJsonPath('aviso_informe', null);
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_informe', null);
    }

    public function test_el_aviso_no_hace_consultas_por_fila_y_ninguna_sin_contratos_en_ejecucion(): void
    {
        $this->contrato(['n_contrato' => 'T', 'estado' => Contrato::TERMINADO]);
        $this->contrato(['n_contrato' => 'L', 'estado' => Contrato::LIQUIDADO]);
        DB::enableQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'informes_supervision')));

        $a = $this->contrato(['n_contrato' => 'A', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($a);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $busqueda = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk();
        $proyectos = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        $listado = count(DB::getQueryLog());

        // Dos contratos más en ejecución, uno con informes: las mismas consultas de informes.
        $b = $this->contrato(['n_contrato' => 'B', 'fecha_acta_inicio' => '2026-01-01']);
        $this->crear($b);
        $this->crear($b);
        $this->contrato(['n_contrato' => 'C', 'fecha_acta_inicio' => '2026-01-01']);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk();
        $this->assertSame($busqueda, count(DB::getQueryLog()));
        $informes = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'informes_supervision'));
        $this->assertCount(1, $informes);
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk();
        // GET /proyectos consulta los anexos, actas y actividades de cada contrato (ya era así).
        $this->assertSame($proyectos + 2 * 3, count(DB::getQueryLog()));
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        // listarContratos consulta anexos, actas, modificaciones y actividades de cada contrato (ya era así).
        $this->assertSame($listado + 2 * 4, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ eliminar el contrato

    public function test_no_se_elimina_un_contrato_con_informes(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, InformeSupervision::count());
        $this->assertCount(1, $this->archivos());
    }

    public function test_el_contrato_tiene_sus_informes(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $this->assertSame(1, $c->informesSupervision()->count());
        $this->assertSame($c->id, (int) $c->informesSupervision()->first()->contrato->id);
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_11_19_100025_create_informes_supervision_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_informes(): void
    {
        $columnas = collect(Schema::getColumns('informes_supervision'))->keyBy('name');
        foreach (['numero', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'periodo_desde', 'periodo_hasta', 'fecha_presentacion', 'presentado_por', 'resumen'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $this->assertNotNull(collect(Schema::getIndexes('informes_supervision'))
            ->first(fn ($i) => $i['columns'] === ['contrato_id', 'fecha_presentacion']));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla
        $c = $this->contrato();
        $this->crear($c)->assertCreated();

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay informes de supervisión registrados, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('informes_supervision'));

        DB::table('informes_supervision')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('informes_supervision'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('informes_supervision'));
    }

    public function test_los_informes_caen_con_el_contrato_y_el_usuario_queda_en_null(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $id = $this->crear($c, [], $usuario)->json('informe.id');

        $usuario->delete();
        $this->assertNull(InformeSupervision::find($id)->usuario_creo_id);

        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, InformeSupervision::count());
    }
}
