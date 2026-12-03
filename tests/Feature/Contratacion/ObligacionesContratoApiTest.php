<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\ObligacionContrato;
use App\Models\Proyecto;
use App\Models\User;
use App\Services\Contratacion\ObligacionesContrato;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 8B: obligaciones del contrato (GET/POST /contratos/{id}/obligaciones,
 * POST/DELETE /obligaciones-contrato/{id}), su archivo de evidencia en
 * public/obligaciones_contratos, el historial, el aviso `aviso_obligaciones` y
 * `obligaciones_pendientes` en los listados, y la migración 28. Hoy es el 3 de diciembre de 2026
 * (en Bogotá) salvo que la prueba diga otra cosa. La carpeta pública es una temporal: nada queda
 * en public/.
 */
class ObligacionesContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private const HOY = '2026-12-03';

    private const CARPETA = 'obligaciones_contratos';

    private Proyecto $proyecto;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(self::HOY . ' 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Acueducto veredal']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-obligaciones-' . uniqid();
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
            'tipo' => 'general',
            'descripcion' => 'Afiliar al personal a la seguridad social.',
            'fecha_limite' => '2026-12-20',
            ...$mas,
        ];
    }

    private function crear(Contrato $contrato, array $mas = [], Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato->id}/obligaciones", $this->datos($mas), ['Accept' => 'application/json']);
    }

    private function editar(int $obligacion, array $datos, Rol|User $quien = Rol::Gestor, bool $conVersion = true)
    {
        if ($conVersion) {
            $datos = ['actualizado' => $this->version($obligacion), ...$datos];
        }

        return $this->como($quien)->post("/GestPro/obligaciones-contrato/{$obligacion}", $datos, ['Accept' => 'application/json']);
    }

    private function eliminar(int $obligacion, Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->deleteJson("/GestPro/obligaciones-contrato/{$obligacion}");
    }

    private function version(int $obligacion): ?string
    {
        return ObligacionContrato::find($obligacion)?->updated_at?->format('Y-m-d H:i:s');
    }

    private function pdf(string $nombre = 'evidencia.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, $kb, 'application/pdf');
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . $ruta);
    }

    /** Los archivos de la carpeta (como en InformesSupervisionApiTest: los de borrado pendiente no cuentan). */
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

    /** Lo que las obligaciones no deben tocar del contrato. */
    private function intocable(Contrato $contrato): array
    {
        $c = $contrato->fresh();

        return [
            $c->avance_fisico, $c->avance_financiero, (string) $c->valor, (string) $c->valor_inicial,
            $c->fecha_fin?->format('Y-m-d'), $c->fecha_fin_inicial?->format('Y-m-d'), $c->estado,
            $c->updated_at?->format('Y-m-d H:i:s'),
            DB::table('actividades_contrato')->where('contrato_id', $c->id)->count(),
        ];
    }

    private function resumen(int $total, int $pendientes, int $cumplidas, int $noAplica, int $vencidas): array
    {
        return ['total' => $total, 'pendientes' => $pendientes, 'cumplidas' => $cumplidas, 'no_aplica' => $noAplica, 'vencidas' => $vencidas];
    }

    // ------------------------------------------------------------------ permisos y 404

    public function test_sin_token_responde_401_y_consulta_lee_pero_no_escribe(): void
    {
        $c = $this->contrato();
        // Sin pasar por la API: así el pedido sin token no lleva el de otra prueba.
        $id = ObligacionContrato::create([...$this->datos(), 'contrato_id' => $c->id])->id;

        $this->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertUnauthorized();
        $this->postJson("/GestPro/contratos/{$c->id}/obligaciones", $this->datos())->assertUnauthorized();
        $this->postJson("/GestPro/obligaciones-contrato/{$id}", ['descripcion' => 'x'])->assertUnauthorized();
        $this->deleteJson("/GestPro/obligaciones-contrato/{$id}")->assertUnauthorized();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk()
            ->assertJsonCount(1, 'obligaciones');
        $this->crear($c, [], Rol::Consulta)->assertForbidden();
        $this->editar($id, ['descripcion' => 'Otra'], Rol::Consulta)->assertForbidden();
        $this->eliminar($id, Rol::Consulta)->assertForbidden();

        $this->assertSame(1, ObligacionContrato::count());
        $this->assertSame('Afiliar al personal a la seguridad social.', ObligacionContrato::find($id)->descripcion);

        // El administrador sí escribe.
        $this->crear($c, [], Rol::Administrador)->assertCreated();
    }

    public function test_lo_que_no_existe_responde_404(): void
    {
        $this->como()->getJson('/GestPro/contratos/9999/obligaciones')
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/contratos/9999/obligaciones', $this->datos())
            ->assertNotFound()->assertExactJson(['mensaje' => 'El contrato no existe.']);
        $this->como()->postJson('/GestPro/obligaciones-contrato/9999', ['actualizado' => '2026-12-03 10:00:00'])
            ->assertNotFound()->assertExactJson(['mensaje' => 'La obligación no existe.']);
        $this->como()->deleteJson('/GestPro/obligaciones-contrato/9999')
            ->assertNotFound()->assertExactJson(['mensaje' => 'La obligación no existe.']);
        // Un id de más de 18 cifras tampoco existe (no revienta).
        $this->como()->getJson('/GestPro/contratos/12345678901234567890/obligaciones')->assertNotFound();
        $this->como()->deleteJson('/GestPro/obligaciones-contrato/12345678901234567890')->assertNotFound();
    }

    // ------------------------------------------------------------------ crear

    public function test_crea_una_obligacion_sin_archivo(): void
    {
        $c = $this->contrato();
        $usuario = User::factory()->create(['rol' => Rol::Gestor, 'name' => 'Ana Gestora']);
        $antes = $this->intocable($c);

        $r = $this->crear($c, ['descripcion' => '  Afiliar al personal a la seguridad social.  '], $usuario)->assertCreated();

        $id = $r->json('obligacion.id');
        $r->assertExactJson([
            'success' => true,
            'obligacion' => [
                'id' => $id,
                'tipo' => 'general',
                'descripcion' => 'Afiliar al personal a la seguridad social.',
                'fecha_limite' => '2026-12-20',
                'estado' => 'pendiente',
                'fecha_cumplimiento' => null,
                'observacion' => null,
                'nombre_archivo' => null,
                'ruta_archivo' => null,
                'vencida' => false,
                'usuario_creo' => 'Ana Gestora',
                'created_at' => '2026-12-03 10:00:00',
                'updated_at' => '2026-12-03 10:00:00',
            ],
            'resumen' => $this->resumen(1, 1, 0, 0, 0),
            'aviso_obligaciones' => null,
            'obligaciones_pendientes' => 1,
        ]);
        $fila = ObligacionContrato::find($id);
        $this->assertSame($c->id, (int) $fila->contrato_id);
        $this->assertSame($usuario->id, (int) $fila->usuario_creo_id);
        $this->assertSame([], $this->archivos());
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_crea_una_obligacion_con_archivo_en_su_carpeta(): void
    {
        $c = $this->contrato();

        $r = $this->crear($c, [
            'tipo' => 'especifica', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-01',
            'observacion' => 'Planillas de noviembre.', 'archivo' => $this->pdf('Planillas.PDF'),
        ])->assertCreated();

        $ruta = $r->json('obligacion.ruta_archivo');
        $this->assertMatchesRegularExpression('#^obligaciones_contratos/\d+_[0-9a-f]+\.pdf$#', $ruta);
        $this->assertTrue($this->enDisco($ruta));
        $this->assertSame('Planillas.PDF', $r->json('obligacion.nombre_archivo'));
        $this->assertSame('especifica', $r->json('obligacion.tipo'));
        $this->assertSame('cumplida', $r->json('obligacion.estado'));
        $this->assertSame('2026-12-01', $r->json('obligacion.fecha_cumplimiento'));
        $this->assertSame($this->resumen(1, 0, 1, 0, 0), $r->json('resumen'));
        $this->assertCount(1, $this->archivos());
    }

    public function test_sin_fecha_limite_y_con_fecha_limite_pasada(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_limite' => ''])->assertCreated()
            ->assertJsonPath('obligacion.fecha_limite', null)
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('aviso_obligaciones', null);
        $this->crear($c, ['fecha_limite' => '2026-11-15'])->assertCreated()
            ->assertJsonPath('obligacion.vencida', true)
            ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 1))
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => '2026-11-15'])
            ->assertJsonPath('obligaciones_pendientes', 2);
    }

    public function test_un_contrato_anulado_no_recibe_obligaciones_pero_edita_y_elimina_las_suyas(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $c->update(['estado' => Contrato::ANULADO]);

        $this->crear($c, ['archivo' => $this->pdf()])->assertUnprocessable()
            ->assertExactJson(['mensaje' => 'El contrato está anulado.']);
        $this->assertSame(1, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());

        $this->editar($id, ['descripcion' => 'Corregida.'])->assertOk();
        $this->eliminar($id)->assertOk();
        $this->assertSame(0, ObligacionContrato::count());
    }

    // ------------------------------------------------------------------ validaciones

    public static function invalidos(): array
    {
        return [
            'sin tipo' => [['tipo' => ''], 'tipo', 'Elige el tipo de obligación.'],
            'tipo fuera de la lista' => [['tipo' => 'legal'], 'tipo', 'Elige el tipo de obligación.'],
            'sin descripción' => [['descripcion' => '   '], 'descripcion', 'Escribe la obligación.'],
            'descripción muy larga' => [['descripcion' => str_repeat('a', 5001)], 'descripcion', 'La obligación admite hasta 5000 caracteres.'],
            'fecha límite sin formato' => [['fecha_limite' => '20/12/2026'], 'fecha_limite', 'Escribe la fecha límite como año-mes-día.'],
            'estado fuera de la lista' => [['estado' => 'vencida'], 'estado', 'Elige el estado de la obligación.'],
            'estado vacío' => [['estado' => ''], 'estado', 'Elige el estado de la obligación.'],
            'cumplida sin fecha' => [['estado' => 'cumplida'], 'fecha_cumplimiento', 'Escribe cuándo se cumplió.'],
            'cumplida con fecha futura' => [['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-04'], 'fecha_cumplimiento', 'La fecha de cumplimiento no puede ser posterior a hoy.'],
            'fecha de cumplimiento sin formato' => [['estado' => 'cumplida', 'fecha_cumplimiento' => 'ayer'], 'fecha_cumplimiento', 'Escribe la fecha de cumplimiento como año-mes-día.'],
            'no aplica sin observación' => [['estado' => 'no_aplica', 'observacion' => '  '], 'observacion', 'Explica por qué no aplica.'],
            'observación muy larga' => [['observacion' => str_repeat('a', 2001)], 'observacion', 'La observación admite hasta 2000 caracteres.'],
        ];
    }

    #[DataProvider('invalidos')]
    public function test_valida_cada_campo_con_su_mensaje(array $datos, string $campo, string $mensaje): void
    {
        $c = $this->contrato();

        $this->crear($c, $datos)->assertUnprocessable()->assertJsonPath("errors.{$campo}.0", $mensaje);

        $this->assertSame(0, ObligacionContrato::count());
    }

    public function test_el_archivo_tiene_las_reglas_de_los_informes(): void
    {
        $c = $this->contrato();
        $tipo = 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.';

        $this->crear($c, ['archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', $tipo);
        // Un PDF llamado .html: el contenido pasa `mimes`, el nombre no pasa `extensions`.
        $this->crear($c, ['archivo' => UploadedFile::fake()->create('pagina.html', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', $tipo);
        $this->crear($c, ['archivo' => $this->pdf('grande.pdf', 10241)])
            ->assertUnprocessable()->assertJsonPath('errors.archivo.0', 'El archivo admite hasta 10 MB.');

        $this->assertSame(0, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_una_regla_del_servicio_no_deja_el_archivo_en_disco(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['estado' => 'no_aplica', 'archivo' => $this->pdf()])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');

        $this->assertSame([], $this->archivos());
    }

    public function test_la_fecha_de_cumplimiento_no_es_posterior_a_hoy_en_bogota(): void
    {
        $c = $this->contrato();
        $datos = ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-04'];
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: el 4 todavía es futuro.
        $this->travelTo('2026-12-04 03:00:00');
        $this->crear($c, $datos)->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'La fecha de cumplimiento no puede ser posterior a hoy.');

        $this->travelTo('2026-12-04 05:00:00');
        $this->crear($c, $datos)->assertCreated()->assertJsonPath('obligacion.fecha_cumplimiento', '2026-12-04');
    }

    public function test_la_fecha_de_cumplimiento_se_descarta_si_no_esta_cumplida(): void
    {
        $c = $this->contrato();

        $this->crear($c, ['fecha_cumplimiento' => '2026-12-01'])->assertCreated()
            ->assertJsonPath('obligacion.estado', 'pendiente')
            ->assertJsonPath('obligacion.fecha_cumplimiento', null);
        $this->crear($c, ['estado' => 'no_aplica', 'observacion' => 'El contrato no tiene personal.', 'fecha_cumplimiento' => '2026-12-01'])
            ->assertCreated()
            ->assertJsonPath('obligacion.estado', 'no_aplica')
            ->assertJsonPath('obligacion.fecha_cumplimiento', null)
            ->assertJsonPath('obligacion.observacion', 'El contrato no tiene personal.');

        $this->assertSame(0, ObligacionContrato::query()->whereNotNull('fecha_cumplimiento')->count());
    }

    // ------------------------------------------------------------------ editar

    public function test_edita_solo_lo_que_viene(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['observacion' => 'Con planillas.'])->json('obligacion.id');
        $antes = $this->intocable($c);
        $this->travelTo(self::HOY . ' 11:00:00');

        $r = $this->editar($id, ['descripcion' => 'Afiliar a todo el personal.'])->assertOk();

        $r->assertJsonPath('success', true)
            ->assertJsonPath('obligacion.descripcion', 'Afiliar a todo el personal.')
            ->assertJsonPath('obligacion.tipo', 'general')
            ->assertJsonPath('obligacion.fecha_limite', '2026-12-20')
            ->assertJsonPath('obligacion.observacion', 'Con planillas.')
            ->assertJsonPath('obligacion.updated_at', '2026-12-03 11:00:00')
            ->assertJsonPath('resumen', $this->resumen(1, 1, 0, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null);
        $this->assertSame(['success', 'obligacion', 'resumen', 'aviso_obligaciones', 'obligaciones_pendientes'], array_keys($r->json()));
        $r->assertJsonPath('obligaciones_pendientes', 1);
        $this->assertSame($antes, $this->intocable($c));
    }

    public function test_cambiar_de_estado(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->json('obligacion.id');

        // A cumplida: valida lo que quedaría guardado (sin fecha de cumplimiento, no).
        $this->editar($id, ['estado' => 'cumplida'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'Escribe cuándo se cumplió.');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-05'])->assertUnprocessable()
            ->assertJsonPath('errors.fecha_cumplimiento.0', 'La fecha de cumplimiento no puede ser posterior a hoy.');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk()
            ->assertJsonPath('obligacion.estado', 'cumplida')
            ->assertJsonPath('obligacion.fecha_cumplimiento', self::HOY)
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('resumen', $this->resumen(1, 0, 1, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null);

        // Otra descripción sin tocar el estado: la fecha de cumplimiento sigue.
        $this->editar($id, ['descripcion' => 'Otra.'])->assertOk()->assertJsonPath('obligacion.fecha_cumplimiento', self::HOY);

        // A no aplica: exige observación y suelta la fecha de cumplimiento.
        $this->editar($id, ['estado' => 'no_aplica'])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');
        $this->editar($id, ['estado' => 'no_aplica', 'observacion' => 'Sin personal.'])->assertOk()
            ->assertJsonPath('obligacion.fecha_cumplimiento', null)
            ->assertJsonPath('resumen', $this->resumen(1, 0, 0, 1, 0));
        // No aplica no puede quedar sin observación.
        $this->editar($id, ['observacion' => ''])->assertUnprocessable()
            ->assertJsonPath('errors.observacion.0', 'Explica por qué no aplica.');

        // De vuelta a pendiente: vencida otra vez.
        $this->editar($id, ['estado' => 'pendiente'])->assertOk()
            ->assertJsonPath('obligacion.vencida', true)
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => '2026-11-01']);

        $this->editar($id, ['tipo' => 'otra'])->assertUnprocessable()->assertJsonPath('errors.tipo.0', 'Elige el tipo de obligación.');
        $this->editar($id, ['descripcion' => ''])->assertUnprocessable()->assertJsonPath('errors.descripcion.0', 'Escribe la obligación.');
        // Quitar la fecha límite.
        $this->editar($id, ['fecha_limite' => ''])->assertOk()
            ->assertJsonPath('obligacion.fecha_limite', null)
            ->assertJsonPath('aviso_obligaciones', null);
    }

    public function test_editar_sin_version_o_con_una_vieja(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $vieja = $this->version($id);
        $this->travelTo(self::HOY . ' 10:05:00');
        $this->editar($id, ['descripcion' => 'Primero.'])->assertOk();

        $this->editar($id, ['descripcion' => 'Segundo.', 'actualizado' => $vieja], Rol::Gestor, false)->assertStatus(409)
            ->assertExactJson(['mensaje' => 'Otra persona cambió esta obligación mientras la editabas. Ciérrala y vuelve a abrirla para ver lo último.']);
        $this->editar($id, ['descripcion' => 'Tercero.'], Rol::Gestor, false)->assertUnprocessable()
            ->assertJsonValidationErrors('actualizado');

        $this->assertSame('Primero.', ObligacionContrato::find($id)->descripcion);
    }

    public function test_dos_cambios_en_el_mismo_segundo_cambian_la_version(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $primera = $this->version($id);

        $this->editar($id, ['descripcion' => 'Uno.'])->assertOk();

        $this->assertNotSame($primera, $this->version($id));
        $this->editar($id, ['descripcion' => 'Dos.', 'actualizado' => $primera], Rol::Gestor, false)->assertStatus(409);
    }

    public function test_editar_sin_cambios_no_cambia_la_version_ni_el_historial(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $version = $this->version($id);
        $this->travelTo(self::HOY . ' 12:00:00');

        // La fecha de cumplimiento de una pendiente se descarta: no es un cambio.
        $this->editar($id, ['descripcion' => 'Afiliar al personal a la seguridad social.', 'tipo' => 'general', 'fecha_cumplimiento' => '2026-12-01'])->assertOk();

        $this->assertSame($version, $this->version($id));
        $this->assertSame(['obligacion_registrada'], array_column($this->eventos($c), 0));
    }

    public function test_reemplazar_y_quitar_el_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('obligacion.id');
        $primera = ObligacionContrato::find($id)->ruta_archivo;

        $r = $this->editar($id, ['archivo' => UploadedFile::fake()->create('v2.docx', 5)])->assertOk();
        $segunda = $r->json('obligacion.ruta_archivo');
        $this->assertNotSame($primera, $segunda);
        $this->assertSame('v2.docx', $r->json('obligacion.nombre_archivo'));
        $this->assertFalse($this->enDisco($primera));
        $this->assertTrue($this->enDisco($segunda));
        $this->assertCount(1, $this->archivos());

        $this->editar($id, ['quitar_archivo' => '1'])->assertOk()
            ->assertJsonPath('obligacion.nombre_archivo', null)
            ->assertJsonPath('obligacion.ruta_archivo', null);
        $this->assertFalse($this->enDisco($segunda));
        $this->assertSame([], $this->archivos());

        // Quitar sin archivo no cambia nada.
        $version = $this->version($id);
        $this->editar($id, ['quitar_archivo' => '1'])->assertOk();
        $this->assertSame($version, $this->version($id));
    }

    public function test_un_error_al_editar_conserva_el_archivo_anterior_y_no_deja_el_nuevo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('v1.pdf')])->json('obligacion.id');
        $anterior = ObligacionContrato::find($id)->ruta_archivo;

        $this->editar($id, ['archivo' => $this->pdf('v2.pdf'), 'estado' => 'no_aplica'])->assertUnprocessable();
        $this->editar($id, ['archivo' => $this->pdf('v3.pdf'), 'actualizado' => '2020-01-01 00:00:00'], Rol::Gestor, false)->assertStatus(409);

        $this->assertTrue($this->enDisco($anterior));
        $this->assertSame([basename($anterior)], $this->archivos());
    }

    // ------------------------------------------------------------------ eliminar

    public function test_elimina_la_obligacion_y_su_archivo(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf(), 'fecha_limite' => '2026-11-01'])->json('obligacion.id');
        $otra = $this->crear($c, ['archivo' => $this->pdf()])->json('obligacion.id');
        $ruta = ObligacionContrato::find($id)->ruta_archivo;
        $antes = $this->intocable($c);

        $this->eliminar($id)->assertOk()->assertExactJson([
            'success' => true,
            'mensaje' => 'Obligación eliminada.',
            'resumen' => $this->resumen(1, 1, 0, 0, 0),
            'aviso_obligaciones' => null,
            'obligaciones_pendientes' => 1,
        ]);

        $this->assertNull(ObligacionContrato::find($id));
        $this->assertFalse($this->enDisco($ruta));
        $this->assertTrue($this->enDisco(ObligacionContrato::find($otra)->ruta_archivo));
        $this->assertSame($antes, $this->intocable($c));
    }

    /** Otra persona la eliminó entre la lectura del controlador y el bloqueo: 404 con el mensaje del controlador. */
    public function test_editar_o_eliminar_una_obligacion_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c)->json('obligacion.id');
        $leida = ObligacionContrato::find($id);
        $version = $this->version($id);
        DB::table('obligaciones_contrato')->where('id', $id)->delete();
        $servicio = app(ObligacionesContrato::class);

        foreach ([
            fn () => $servicio->editar($leida, ['descripcion' => 'Otra.'], null, false, $version, null),
            fn () => $servicio->eliminar($leida, null),
        ] as $llamada) {
            try {
                $llamada();
                $this->fail('Debió responder 404.');
            } catch (HttpResponseException $e) {
                $this->assertSame(404, $e->getResponse()->getStatusCode());
                $this->assertSame(['mensaje' => 'La obligación no existe.'], $e->getResponse()->getData(true));
            }
        }
        $this->assertSame(['obligacion_registrada'], array_column($this->eventos($c), 0));
    }

    // ------------------------------------------------------------------ historial

    public function test_el_historial_registra_los_tres_eventos(): void
    {
        $c = $this->contrato();
        $id = $this->crear($c, ['archivo' => $this->pdf('planillas.pdf')])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['descripcion' => 'Corregida.', 'archivo' => $this->pdf('planillas-v2.pdf')])->assertOk();
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02'])->assertOk();
        $this->eliminar($id)->assertOk();

        $eventos = $this->eventos($c);
        $this->assertSame(['obligacion_registrada', 'obligacion_editada', 'obligacion_editada', 'obligacion_eliminada'], array_column($eventos, 0));

        $datos = [
            'obligacion_id' => $id,
            'tipo' => 'general',
            'descripcion' => 'Afiliar al personal a la seguridad social.',
            'fecha_limite' => '2026-12-20',
            'estado' => 'pendiente',
            'fecha_cumplimiento' => null,
            'observacion' => null,
            'archivo' => 'planillas.pdf',
        ];
        $this->assertSame([null, $datos], [$eventos[0][1], $eventos[0][2]]);
        // Solo lo que cambió (el archivo como nombre), con la obligación.
        $this->assertSame(
            [['obligacion_id' => $id, 'descripcion' => $datos['descripcion'], 'archivo' => 'planillas.pdf'], ['obligacion_id' => $id, 'descripcion' => 'Corregida.', 'archivo' => 'planillas-v2.pdf']],
            [$eventos[1][1], $eventos[1][2]],
        );
        // El estado antes y después.
        $this->assertSame(
            [['obligacion_id' => $id, 'estado' => 'pendiente', 'fecha_cumplimiento' => null], ['obligacion_id' => $id, 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02']],
            [$eventos[2][1], $eventos[2][2]],
        );
        $this->assertSame(
            [[...$datos, 'descripcion' => 'Corregida.', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-12-02', 'archivo' => 'planillas-v2.pdf'], null],
            [$eventos[3][1], $eventos[3][2]],
        );
    }

    // ------------------------------------------------------------------ lista y resumen

    public function test_la_lista_va_de_pendientes_por_fecha_limite_a_cerradas_por_actualizacion(): void
    {
        $c = $this->contrato();
        $sinFecha = $this->crear($c, ['fecha_limite' => '', 'descripcion' => 'Sin fecha.'])->json('obligacion.id');
        $tarde = $this->crear($c, ['fecha_limite' => '2026-12-30', 'descripcion' => 'Tarde.'])->json('obligacion.id');
        $vencida = $this->crear($c, ['fecha_limite' => '2026-11-10', 'descripcion' => 'Vencida.'])->json('obligacion.id');
        $hoy = $this->crear($c, ['fecha_limite' => self::HOY, 'descripcion' => 'Hoy.'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 10:10:00');
        $cumplidaAntes = $this->crear($c, ['fecha_limite' => '2026-11-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-11-01', 'descripcion' => 'Cumplida antes.'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 10:20:00');
        $noAplica = $this->crear($c, ['fecha_limite' => '2026-11-01', 'estado' => 'no_aplica', 'observacion' => 'No hay personal.', 'descripcion' => 'No aplica.'])->json('obligacion.id');
        // Otro contrato: no aparece.
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $r = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();

        $this->assertSame(['obligaciones', 'resumen', 'aviso_obligaciones', 'obligaciones_pendientes'], array_keys($r->json()));
        $this->assertSame(['vencidas' => 1, 'proxima_vencida' => '2026-11-10'], $r->json('aviso_obligaciones'));
        $this->assertSame(4, $r->json('obligaciones_pendientes'));
        $this->assertSame([$vencida, $hoy, $tarde, $sinFecha, $noAplica, $cumplidaAntes], array_column($r->json('obligaciones'), 'id'));
        $this->assertSame([true, false, false, false, false, false], array_column($r->json('obligaciones'), 'vencida'));
        $this->assertSame($this->resumen(6, 4, 1, 1, 1), $r->json('resumen'));
        $this->assertSame(
            ['id', 'tipo', 'descripcion', 'fecha_limite', 'estado', 'fecha_cumplimiento', 'observacion', 'nombre_archivo', 'ruta_archivo', 'vencida', 'usuario_creo', 'created_at', 'updated_at'],
            array_keys($r->json('obligaciones.0')),
        );

        // Al marcar cumplida la que vencía hoy, sube al principio de las cerradas.
        $this->travelTo(self::HOY . ' 10:30:00');
        $this->editar($hoy, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk();
        $this->assertSame(
            [$vencida, $tarde, $sinFecha, $hoy, $noAplica, $cumplidaAntes],
            array_column($this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->json('obligaciones'), 'id'),
        );
    }

    public function test_un_contrato_sin_obligaciones(): void
    {
        $c = $this->contrato();

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk()
            ->assertExactJson(['obligaciones' => [], 'resumen' => $this->resumen(0, 0, 0, 0, 0), 'aviso_obligaciones' => null, 'obligaciones_pendientes' => 0]);
    }

    public function test_la_lista_no_hace_consultas_por_obligacion(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        DB::enableQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $una = count(DB::getQueryLog());

        $this->crear($c, [], User::factory()->create(['rol' => Rol::Gestor]));
        $this->crear($c, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY], User::factory()->create(['rol' => Rol::Administrador]));
        DB::flushQueryLog();
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $this->assertSame($una, count(DB::getQueryLog()));
    }

    // ------------------------------------------------------------------ aviso_obligaciones

    public function test_el_aviso_y_las_pendientes_en_todos_los_listados(): void
    {
        $vencidas = $this->contrato(['n_contrato' => 'A']);
        $this->crear($vencidas, ['fecha_limite' => '2026-11-20']);
        $this->crear($vencidas, ['fecha_limite' => '2026-10-05']);
        $this->crear($vencidas, ['fecha_limite' => '2026-12-31']);
        $this->crear($vencidas, ['fecha_limite' => '']);
        // Cerradas y vencidas: no avisan ni cuentan como pendientes.
        $this->crear($vencidas, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-01']);
        $this->crear($vencidas, ['fecha_limite' => '2026-09-01', 'estado' => 'no_aplica', 'observacion' => 'No aplica.']);
        $cerradas = $this->contrato(['n_contrato' => 'B']);
        $this->crear($cerradas, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-02']);
        $this->crear($cerradas, ['fecha_limite' => '2026-09-01', 'estado' => 'no_aplica', 'observacion' => 'No aplica.']);
        $sinFecha = $this->contrato(['n_contrato' => 'C']);
        $this->crear($sinFecha, ['fecha_limite' => '']);
        $venceHoy = $this->contrato(['n_contrato' => 'D']);
        $this->crear($venceHoy, ['fecha_limite' => self::HOY]);
        $liquidado = $this->contrato(['n_contrato' => 'E']);
        $this->crear($liquidado, ['fecha_limite' => '2026-11-01']);
        $liquidado->update(['estado' => Contrato::LIQUIDADO]);
        $anulado = $this->contrato(['n_contrato' => 'F']);
        $this->crear($anulado, ['fecha_limite' => '2026-11-01']);
        $anulado->update(['estado' => Contrato::ANULADO]);
        $suspendido = $this->contrato(['n_contrato' => 'G', 'estado' => Contrato::SUSPENDIDO]);
        $this->crear($suspendido, ['fecha_limite' => '2026-12-02']);
        $ninguna = $this->contrato(['n_contrato' => 'H']);

        $esperado = [
            $vencidas->id => [['vencidas' => 2, 'proxima_vencida' => '2026-10-05'], 4],
            $cerradas->id => [null, 0],
            $sinFecha->id => [null, 1],
            // La fecha límite es hoy: todavía no vence.
            $venceHoy->id => [null, 1],
            $liquidado->id => [null, 1],
            $anulado->id => [null, 1],
            $suspendido->id => [['vencidas' => 1, 'proxima_vencida' => '2026-12-02'], 1],
            $ninguna->id => [null, 0],
        ];

        $busqueda = collect($this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->json())->keyBy('id');
        $listado = collect($this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk()->json())->keyBy('id');
        $proyectos = collect(collect($this->como(Rol::Consulta)->getJson('/GestPro/proyectos')->assertOk()->json())
            ->firstWhere('id', $this->proyecto->id)['contratos'])->keyBy('id');
        $ficha = collect($this->como(Rol::Consulta)->getJson("/GestPro/proyectos/{$this->proyecto->id}/ficha")->assertOk()->json('contratos'))->keyBy('id');

        foreach ($esperado as $id => [$aviso, $pendientes]) {
            foreach (['búsqueda' => $busqueda, 'listado' => $listado, 'proyectos' => $proyectos, 'ficha' => $ficha] as $donde => $filas) {
                $this->assertSame($aviso, $filas[$id]['aviso_obligaciones'], "{$donde} #{$id}");
                $this->assertSame($pendientes, $filas[$id]['obligaciones_pendientes'], "{$donde} #{$id}");
            }
            $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$id}/detalle")->assertOk();
            $this->assertSame($aviso, $detalle->json('aviso_obligaciones'), "detalle #{$id}");
            $this->assertSame($pendientes, $detalle->json('obligaciones_pendientes'), "detalle #{$id}");
        }

        // Y en presentar(): la respuesta de guardar el contrato.
        $c = $vencidas->fresh();
        $this->como()->postJson('/GestPro/guardarContrato', ['formContrato' => [
            'id' => $c->id, 'actualizado' => $c->updated_at->format('Y-m-d H:i:s'), 'n_contrato' => $c->n_contrato,
            'objeto' => $c->objeto, 'valor_inicial' => $c->valor_inicial, 'estado' => $c->estado, 'proyecto' => $c->proyecto,
        ], 'anexos' => null])->assertOk()
            ->assertJsonPath('contrato.aviso_obligaciones', $esperado[$vencidas->id][0])
            ->assertJsonPath('contrato.obligaciones_pendientes', 4);
    }

    public function test_el_aviso_cuenta_los_dias_en_bogota(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['fecha_limite' => self::HOY]);
        // 03:00 del 4 en UTC son las 22:00 del 3 en Bogotá: vence hoy, todavía no está vencida.
        $this->travelTo('2026-12-04 03:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()->assertJsonPath('aviso_obligaciones', null);

        $this->travelTo('2026-12-04 05:00:00');
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk()
            ->assertJsonPath('aviso_obligaciones', ['vencidas' => 1, 'proxima_vencida' => self::HOY]);
    }

    public function test_los_listados_no_hacen_consultas_por_fila(): void
    {
        $obligaciones = fn () => count(array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'obligaciones_contrato')));
        DB::enableQueryLog();
        // Sin contratos: ninguna consulta de obligaciones.
        $this->como(Rol::Consulta)->getJson('/GestPro/contratos/buscar')->assertOk()->assertExactJson([]);
        $this->como(Rol::Consulta)->getJson('/GestPro/listarContratos?proyecto=' . $this->proyecto->id)->assertOk();
        $this->assertSame(0, $obligaciones());

        $a = $this->contrato(['n_contrato' => 'A']);
        $this->crear($a, ['fecha_limite' => '2026-11-01']);
        $medir = function () use ($obligaciones) {
            $cuentas = [];
            foreach (['/GestPro/contratos/buscar', '/GestPro/proyectos', '/GestPro/listarContratos?proyecto=' . $this->proyecto->id] as $url) {
                DB::flushQueryLog();
                $this->como(Rol::Consulta)->getJson($url)->assertOk();
                $cuentas[$url] = [count(DB::getQueryLog()), $obligaciones()];
            }

            return $cuentas;
        };
        $uno = $medir();
        foreach ($uno as $url => [, $deObligaciones]) {
            $this->assertSame(1, $deObligaciones, $url);
        }

        // Dos contratos más, uno con varias obligaciones: las mismas consultas de obligaciones.
        $b = $this->contrato(['n_contrato' => 'B']);
        $this->crear($b, ['fecha_limite' => '2026-11-01']);
        $this->crear($b);
        $this->contrato(['n_contrato' => 'C']);
        $tres = $medir();
        foreach ($tres as $url => [, $deObligaciones]) {
            $this->assertSame(1, $deObligaciones, $url);
        }
        // La búsqueda no crece con las filas; GET /proyectos y listarContratos ya consultaban por
        // contrato (anexos, actas, actividades...): no crecen más que antes de la 8B.
        $this->assertSame($uno['/GestPro/contratos/buscar'][0], $tres['/GestPro/contratos/buscar'][0]);
        $this->assertSame($uno['/GestPro/proyectos'][0] + 2 * 3, $tres['/GestPro/proyectos'][0]);
        $this->assertSame(
            $uno['/GestPro/listarContratos?proyecto=' . $this->proyecto->id][0] + 2 * 4,
            $tres['/GestPro/listarContratos?proyecto=' . $this->proyecto->id][0],
        );
    }

    public function test_las_obligaciones_no_cambian_el_avance_ni_las_actividades(): void
    {
        $c = $this->contrato();
        DB::table('actividades_contrato')->insert([
            'contrato_id' => $c->id, 'nombre' => 'Excavación', 'peso' => 100,
        ]);
        $antes = $this->intocable($c);
        $historialAntes = count($this->eventos($c));

        $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->json('obligacion.id');
        $this->travelTo(self::HOY . ' 11:00:00');
        $this->editar($id, ['estado' => 'cumplida', 'fecha_cumplimiento' => self::HOY])->assertOk();
        $this->travelTo(self::HOY . ' 12:00:00');
        $this->eliminar($id)->assertOk();

        $this->assertSame($antes, $this->intocable($c));
        $this->assertSame($historialAntes + 3, count($this->eventos($c)));
    }

    // ------------------------------------------------------------------ eliminar el contrato

    public function test_no_se_elimina_un_contrato_con_obligaciones(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['archivo' => $this->pdf()]);

        $this->como()->postJson('/GestPro/eliminarContrato', ['id' => $c->id])->assertUnprocessable()
            ->assertJsonPath('mensaje', 'Este contrato tiene actas, actividades, modificaciones, informes, pagos u obligaciones: anúlalo en vez de eliminarlo.');

        $this->assertNotNull(Contrato::find($c->id));
        $this->assertSame(1, ObligacionContrato::count());
        $this->assertCount(1, $this->archivos());
    }

    /**
     * En un contrato anulado o liquidado nada está "vencido": ni las filas, ni el resumen, ni el
     * aviso (como aviso_obligaciones). Las pendientes sí se cuentan.
     */
    public function test_en_un_contrato_anulado_o_liquidado_ninguna_obligacion_esta_vencida(): void
    {
        foreach ([Contrato::LIQUIDADO, Contrato::ANULADO] as $i => $estado) {
            $c = $this->contrato(['n_contrato' => "Cerrado-{$i}"]);
            $id = $this->crear($c, ['fecha_limite' => '2026-11-01'])->assertCreated()
                ->assertJsonPath('obligacion.vencida', true)->json('obligacion.id');
            $otra = $this->crear($c, ['fecha_limite' => '2026-10-01'])->json('obligacion.id');
            $c->update(['estado' => $estado]);

            $r = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
            $this->assertSame([false, false], array_column($r->json('obligaciones'), 'vencida'), $estado);
            $this->assertSame($this->resumen(2, 2, 0, 0, 0), $r->json('resumen'), $estado);
            $this->assertNull($r->json('aviso_obligaciones'), $estado);
            $this->assertSame(2, $r->json('obligaciones_pendientes'), $estado);

            // Al editar y al eliminar, igual.
            $this->editar($id, ['descripcion' => 'Corregida.'])->assertOk()
                ->assertJsonPath('obligacion.vencida', false)
                ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 0))
                ->assertJsonPath('aviso_obligaciones', null)
                ->assertJsonPath('obligaciones_pendientes', 2);
            $this->eliminar($otra)->assertOk()
                ->assertJsonPath('resumen', $this->resumen(1, 1, 0, 0, 0))
                ->assertJsonPath('aviso_obligaciones', null)
                ->assertJsonPath('obligaciones_pendientes', 1);
        }

        // Liquidado: todavía recibe obligaciones, que tampoco quedan vencidas.
        $liquidado = Contrato::where('estado', Contrato::LIQUIDADO)->firstOrFail();
        $this->crear($liquidado, ['fecha_limite' => '2026-09-01'])->assertCreated()
            ->assertJsonPath('obligacion.vencida', false)
            ->assertJsonPath('resumen', $this->resumen(2, 2, 0, 0, 0))
            ->assertJsonPath('aviso_obligaciones', null)
            ->assertJsonPath('obligaciones_pendientes', 2);
    }

    public function test_la_lista_trae_el_aviso_y_las_pendientes_del_contrato(): void
    {
        $c = $this->contrato();
        $this->crear($c, ['fecha_limite' => '2026-11-20']);
        $this->crear($c, ['fecha_limite' => '2026-10-05']);
        $this->crear($c, ['fecha_limite' => '']);
        $this->crear($c, ['fecha_limite' => '2026-09-01', 'estado' => 'cumplida', 'fecha_cumplimiento' => '2026-09-01']);

        $lista = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/obligaciones")->assertOk();
        $detalle = $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$c->id}/detalle")->assertOk();

        $this->assertSame(['vencidas' => 2, 'proxima_vencida' => '2026-10-05'], $lista->json('aviso_obligaciones'));
        $this->assertSame(3, $lista->json('obligaciones_pendientes'));
        // Lo mismo que el detalle del contrato.
        $this->assertSame($detalle->json('aviso_obligaciones'), $lista->json('aviso_obligaciones'));
        $this->assertSame($detalle->json('obligaciones_pendientes'), $lista->json('obligaciones_pendientes'));
    }

    /** El contrato desaparece entre la lectura del controlador y el bloqueo: 404 en español. */
    public function test_crear_en_un_contrato_que_ya_no_existe_responde_404(): void
    {
        $c = $this->contrato();
        DB::table('contratos')->where('id', $c->id)->delete();

        try {
            app(ObligacionesContrato::class)->crear($c, $this->datos(), $this->pdf(), null);
            $this->fail('Debió responder 404.');
        } catch (HttpResponseException $e) {
            $this->assertSame(404, $e->getResponse()->getStatusCode());
            $this->assertSame(['mensaje' => 'El contrato no existe.'], $e->getResponse()->getData(true));
        }
        $this->assertSame(0, ObligacionContrato::count());
        $this->assertSame([], $this->archivos());
    }

    public function test_el_contrato_tiene_sus_obligaciones(): void
    {
        $c = $this->contrato();
        $this->crear($c);
        $this->crear($this->contrato(['n_contrato' => 'Otro']));

        $this->assertSame(1, $c->obligaciones()->count());
        $this->assertSame($c->id, (int) $c->obligaciones()->first()->contrato->id);
    }

    // ------------------------------------------------------------------ migración

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_03_100027_create_obligaciones_contrato_table.php');
    }

    public function test_la_migracion_crea_la_tabla_y_su_rollback_se_detiene_con_obligaciones(): void
    {
        $columnas = collect(Schema::getColumns('obligaciones_contrato'))->keyBy('name');
        foreach (['fecha_limite', 'fecha_cumplimiento', 'observacion', 'nombre_archivo', 'ruta_archivo', 'usuario_creo_id'] as $columna) {
            $this->assertTrue($columnas[$columna]['nullable'], $columna);
        }
        foreach (['contrato_id', 'tipo', 'descripcion', 'estado'] as $columna) {
            $this->assertFalse($columnas[$columna]['nullable'], $columna);
        }
        $indices = collect(Schema::getIndexes('obligaciones_contrato'))->pluck('columns')->all();
        $this->assertContains(['contrato_id', 'estado'], $indices);
        $this->assertContains(['contrato_id', 'fecha_limite'], $indices);
        // El estado nace pendiente.
        $c = $this->contrato();
        $id = DB::table('obligaciones_contrato')->insertGetId(['contrato_id' => $c->id, 'tipo' => 'general', 'descripcion' => 'x']);
        $this->assertSame('pendiente', DB::table('obligaciones_contrato')->where('id', $id)->value('estado'));

        $migracion = $this->migracion();
        $migracion->up(); // ya migrada: no falla

        try {
            $migracion->down();
            $this->fail('El rollback debía detenerse.');
        } catch (RuntimeException $e) {
            $this->assertSame('No se puede revertir: hay obligaciones de contratos registradas, que se perderían. Restaure un respaldo.', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('obligaciones_contrato'));

        DB::table('obligaciones_contrato')->delete();
        $migracion->down();
        $migracion->down();
        $this->assertFalse(Schema::hasTable('obligaciones_contrato'));
        $migracion->up();
        $migracion->up();
        $this->assertTrue(Schema::hasTable('obligaciones_contrato'));
    }

    public function test_las_obligaciones_caen_con_el_contrato_y_el_usuario_queda_en_null(): void
    {
        DB::statement('PRAGMA foreign_keys = ON');
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);
        $c = $this->contrato();
        $id = $this->crear($c, [], $usuario)->json('obligacion.id');

        $usuario->delete();
        $this->assertNull(ObligacionContrato::find($id)->usuario_creo_id);

        DB::table('contratos')->where('id', $c->id)->delete();
        $this->assertSame(0, ObligacionContrato::count());
    }
}
