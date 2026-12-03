<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\AnexoContrato;
use App\Models\Contrato;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Anexos de un contrato guardado (POST /contratos/{id}/anexos, DELETE /anexos-contrato/{id}): se
 * guardan al momento, con historial y sin cambiar la versión del contrato. Antes solo quedaban al
 * pulsar «Actualizar Contrato» y el archivo quedaba huérfano si no. La carpeta pública es una
 * temporal: nada queda en public/.
 */
class AnexosContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private Proyecto $proyecto;
    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        // Las 9 p. m. del 3 de diciembre en Bogotá ya son el 4 en UTC: la fecha es la de Bogotá.
        $this->travelTo('2026-12-04 02:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Placa huella']);
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-anexos-' . uniqid();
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

    private function contrato(): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'CO-001-2026',
            'objeto' => 'Construcción de placa huella',
            'valor_inicial' => 1000000,
            'valor' => 1000000,
            'estado' => Contrato::EN_EJECUCION,
        ]);
    }

    private function pdf(string $nombre = 'poliza.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, 20, 'application/pdf');
    }

    private function agregar(int|string $contrato, array $datos, Rol|User $quien = Rol::Gestor)
    {
        return $this->como($quien)->post("/GestPro/contratos/{$contrato}/anexos", $datos, ['Accept' => 'application/json']);
    }

    private function enDisco(?string $ruta): bool
    {
        return $ruta !== null && is_file($this->publico . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $ruta));
    }

    private function historial(Contrato $contrato): array
    {
        return DB::table('checklist_historial')
            ->where('entidad_tipo', 'contrato')
            ->where('entidad_id', $contrato->id)
            ->orderBy('id')->get()
            ->map(fn ($h) => [$h->evento, json_decode((string) $h->antes, true), json_decode((string) $h->despues, true)])
            ->all();
    }

    public function test_agregar_un_anexo_lo_guarda_al_momento_con_historial_y_sin_cambiar_la_version(): void
    {
        $contrato = $this->contrato();
        $version = DB::table('contratos')->where('id', $contrato->id)->value('updated_at');

        $r = $this->agregar($contrato->id, ['descripcion' => '  Póliza de cumplimiento ', 'archivo' => $this->pdf()])->assertCreated();
        $anexo = $r->json('anexo');
        $this->assertSame('Póliza de cumplimiento', $anexo['descripcion']);
        $this->assertSame('poliza.pdf', $anexo['nombre_archivo']);
        $this->assertSame('2026-12-03', $anexo['fecha']);
        $this->assertMatchesRegularExpression('#^anexos_contratos/\d+_[0-9a-f]+\.pdf$#', $anexo['ruta_archivo']);
        $this->assertTrue($this->enDisco($anexo['ruta_archivo']));

        $this->assertSame(1, AnexoContrato::where('contrato_id', $contrato->id)->count());
        $this->assertSame($version, DB::table('contratos')->where('id', $contrato->id)->value('updated_at'));
        $this->assertSame([['anexo_agregado', null, [
            'descripcion' => 'Póliza de cumplimiento',
            'nombre_archivo' => 'poliza.pdf',
            'ruta_archivo' => $anexo['ruta_archivo'],
            'fecha' => '2026-12-03',
        ]]], $this->historial($contrato));

        // El detalle del contrato ya lo trae, sin pulsar «Actualizar Contrato».
        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$contrato->id}/detalle")->assertOk()
            ->assertJsonPath('anexos.0.id', $anexo['id'])
            ->assertJsonPath('anexos.0.descripcion', 'Póliza de cumplimiento');
    }

    public function test_eliminar_un_anexo_borra_la_fila_el_archivo_y_deja_historial(): void
    {
        $contrato = $this->contrato();
        $anexo = $this->agregar($contrato->id, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->json('anexo');

        $this->como()->deleteJson("/GestPro/anexos-contrato/{$anexo['id']}")->assertOk()->assertJsonPath('success', true);

        $this->assertFalse(AnexoContrato::whereKey($anexo['id'])->exists());
        $this->assertFalse($this->enDisco($anexo['ruta_archivo']));
        $eventos = $this->historial($contrato);
        $this->assertSame('anexo_eliminado', $eventos[1][0]);
        $this->assertSame('Póliza', $eventos[1][1]['descripcion']);

        $this->como()->deleteJson("/GestPro/anexos-contrato/{$anexo['id']}")->assertNotFound()->assertJson(['mensaje' => 'El anexo no existe.']);
    }

    public function test_un_archivo_que_otro_anexo_usa_se_conserva(): void
    {
        $contrato = $this->contrato();
        $anexo = $this->agregar($contrato->id, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->json('anexo');
        AnexoContrato::create(['contrato_id' => $contrato->id, 'descripcion' => 'Copia', 'nombre_archivo' => 'poliza.pdf', 'ruta_archivo' => $anexo['ruta_archivo'], 'fecha' => '2026-12-03']);

        $this->como()->deleteJson("/GestPro/anexos-contrato/{$anexo['id']}")->assertOk();
        $this->assertTrue($this->enDisco($anexo['ruta_archivo']));
    }

    public function test_validaciones(): void
    {
        $contrato = $this->contrato();
        $this->agregar($contrato->id, ['archivo' => $this->pdf()])->assertUnprocessable()
            ->assertJsonValidationErrors(['descripcion' => 'Escribe la descripción del anexo.']);
        $this->agregar($contrato->id, ['descripcion' => 'Póliza'])->assertUnprocessable()
            ->assertJsonValidationErrors(['archivo' => 'Elige el archivo del anexo.']);
        $this->agregar($contrato->id, ['descripcion' => str_repeat('a', 256), 'archivo' => $this->pdf()])->assertUnprocessable()
            ->assertJsonValidationErrors(['descripcion' => 'La descripción admite hasta 255 caracteres.']);
        $this->agregar($contrato->id, ['descripcion' => 'Página', 'archivo' => UploadedFile::fake()->create('x.html', 5, 'text/html')])->assertUnprocessable()
            ->assertJsonValidationErrors(['archivo' => 'El archivo debe ser PDF, Word, Excel o una imagen JPG o PNG.']);
        $this->agregar($contrato->id, ['descripcion' => 'Grande', 'archivo' => UploadedFile::fake()->create('g.pdf', 10241, 'application/pdf')])->assertUnprocessable()
            ->assertJsonValidationErrors(['archivo' => 'El archivo admite hasta 10 MB.']);

        $this->assertSame(0, AnexoContrato::count());
        $this->assertSame([], File::glob($this->publico . '/anexos_contratos/*'));
    }

    public function test_un_contrato_que_no_existe_responde_404(): void
    {
        $this->agregar(999, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->assertNotFound()->assertJson(['mensaje' => 'El contrato no existe.']);
        $this->agregar('9999999999999999999', ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->assertNotFound();
        $this->como()->deleteJson('/GestPro/anexos-contrato/9999999999999999999')->assertNotFound();
    }

    public function test_sin_permiso_de_edicion_no_se_agrega_ni_se_elimina(): void
    {
        $contrato = $this->contrato();
        $this->agregar($contrato->id, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()], Rol::Consulta)->assertForbidden();
        $anexo = $this->agregar($contrato->id, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->json('anexo');
        $this->como(Rol::Consulta)->deleteJson("/GestPro/anexos-contrato/{$anexo['id']}")->assertForbidden();
        $this->assertTrue(AnexoContrato::whereKey($anexo['id'])->exists());
    }

    public function test_guardar_el_formulario_sin_anexos_conserva_los_agregados(): void
    {
        $contrato = $this->contrato();
        $this->agregar($contrato->id, ['descripcion' => 'Póliza', 'archivo' => $this->pdf()])->assertCreated();
        $detalle = $this->como()->getJson("/GestPro/contratos/{$contrato->id}/detalle")->json();

        // La pantalla, para un contrato guardado, envía anexos: null (se conservan).
        $this->como()->postJson('/GestPro/guardarContrato', [
            'formContrato' => [
                'id' => $contrato->id, 'n_contrato' => 'CO-001-2026', 'objeto' => 'Otro objeto', 'valor_inicial' => 1000000,
                'estado' => Contrato::EN_EJECUCION, 'actualizado' => $detalle['updated_at'],
            ],
            'anexos' => null,
        ])->assertOk();

        $this->assertSame(1, AnexoContrato::where('contrato_id', $contrato->id)->count());
    }
}
