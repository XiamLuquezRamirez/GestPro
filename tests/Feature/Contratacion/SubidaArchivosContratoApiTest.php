<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Subidas de archivos del contrato (POST /subirAnexo y /subirActa): la extensión con que se guarda
 * el archivo en public/ sale de una lista blanca, no de lo que diga el cliente. Un archivo con
 * contenido de PDF llamado x.html no puede quedar servido como página. La carpeta pública es una
 * temporal: nada queda en public/.
 */
class SubidaArchivosContratoApiTest extends TestCase
{
    use RefreshDatabase;

    private string $publico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publico = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gestpro-subidas-' . uniqid();
        File::ensureDirectoryExists($this->publico);
        $this->app->usePublicPath($this->publico);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publico);
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>}> */
    public static function subidas(): array
    {
        return [
            'anexo' => ['/GestPro/subirAnexo', 'anexos_contratos', ['descripcion' => 'Minuta']],
            'acta' => ['/GestPro/subirActa', 'actas_avance', []],
        ];
    }

    private function subir(string $url, array $extra, UploadedFile $archivo)
    {
        $usuario = User::factory()->create(['rol' => Rol::Gestor]);

        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login($usuario))
            ->post($url, [...$extra, 'archivo' => $archivo], ['Accept' => 'application/json']);
    }

    /** @return list<string> */
    private function archivos(string $carpeta): array
    {
        $ruta = $this->publico . DIRECTORY_SEPARATOR . $carpeta;
        if (! is_dir($ruta)) {
            return [];
        }

        return array_values(array_filter(
            array_diff(scandir($ruta), ['.', '..']),
            fn (string $nombre) => is_file($ruta . DIRECTORY_SEPARATOR . $nombre),
        ));
    }

    #[DataProvider('subidas')]
    public function test_un_archivo_valido_se_sube_como_hasta_ahora(string $url, string $carpeta, array $extra): void
    {
        $r = $this->subir($url, $extra, UploadedFile::fake()->create('minuta.pdf', 20, 'application/pdf'))->assertOk();

        $this->assertSame(['success', 'ruta', 'nombre_original', 'mensaje'], array_keys($r->json()));
        $this->assertTrue($r->json('success'));
        $this->assertSame('minuta.pdf', $r->json('nombre_original'));
        $this->assertSame('Archivo subido correctamente', $r->json('mensaje'));
        $this->assertMatchesRegularExpression('#^' . $carpeta . '/\d+_[0-9a-f]+\.pdf$#', $r->json('ruta'));
        $this->assertTrue(is_file($this->publico . DIRECTORY_SEPARATOR . $r->json('ruta')));
    }

    #[DataProvider('subidas')]
    public function test_la_extension_en_mayusculas_se_guarda_en_minusculas(string $url, string $carpeta, array $extra): void
    {
        $r = $this->subir($url, $extra, UploadedFile::fake()->create('ACTA.PDF', 20, 'application/pdf'))->assertOk();

        $this->assertSame('ACTA.PDF', $r->json('nombre_original'));
        $this->assertMatchesRegularExpression('#^' . $carpeta . '/\d+_[0-9a-f]+\.pdf$#', $r->json('ruta'));
    }

    /** Hoy, un tipo inválido responde 500 con el mensaje de la validación. */
    #[DataProvider('subidas')]
    public function test_un_tipo_invalido_se_rechaza(string $url, string $carpeta, array $extra): void
    {
        $this->subir($url, $extra, UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))
            ->assertStatus(500)
            ->assertExactJson([
                'success' => false,
                'mensaje' => 'Error al subir el archivo: The archivo field must be a file of type: pdf, doc, docx, xls, xlsx, jpg, jpeg, png.',
            ]);
        $this->assertSame([], $this->archivos($carpeta));
    }

    /** @return list<array{0: string}> */
    public static function nombresPeligrosos(): array
    {
        return [['x.html'], ['x.htm'], ['x.svg'], ['x'], ['x.php'], ['x.pdf.html']];
    }

    /** Con contenido de PDF pero una extensión no permitida: igual que un tipo inválido. */
    public function test_una_extension_no_permitida_se_rechaza_como_un_tipo_invalido(): void
    {
        foreach (self::subidas() as [$url, $carpeta, $extra]) {
            foreach (self::nombresPeligrosos() as [$nombre]) {
                $this->subir($url, $extra, UploadedFile::fake()->create($nombre, 10, 'application/pdf'))
                    ->assertStatus(500)
                    ->assertExactJson([
                        'success' => false,
                        'mensaje' => 'Error al subir el archivo: The archivo field must be a file of type: pdf, doc, docx, xls, xlsx, jpg, jpeg, png.',
                    ]);
            }
            $this->assertSame([], $this->archivos($carpeta), $url);
        }
    }
}
