<?php

namespace Tests\Feature\Contratacion;

use App\Enums\Rol;
use App\Models\Contrato;
use App\Models\Proyecto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * El avance físico del contrato sigue a sus actividades: al guardar o eliminar una actividad y al
 * registrar un avance (/guardarActividad, /eliminarActividad, /registrarAvanceActividad) se guarda
 * la suma ponderada (peso × último % de ejecución, redondeada), la misma fórmula de la pantalla.
 * No cambia la versión del contrato. Un contrato sin actividades conserva el que tenía.
 */
class AvanceFisicoActividadesApiTest extends TestCase
{
    use RefreshDatabase;

    private Proyecto $proyecto;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-03 10:00:00');
        $this->proyecto = Proyecto::create(['nombre' => 'Placa huella']);
    }

    private function como(Rol $rol = Rol::Gestor): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . auth('api')->login(User::factory()->create(['rol' => $rol])));
    }

    private function contrato(array $mas = []): Contrato
    {
        return Contrato::create([
            'proyecto' => $this->proyecto->id,
            'n_contrato' => 'CO-001-2026',
            'objeto' => 'Construcción de placa huella',
            'valor_inicial' => 1000000,
            'valor' => 1000000,
            'estado' => Contrato::EN_EJECUCION,
            ...$mas,
        ]);
    }

    private function actividad(Contrato $contrato, string $nombre, int $peso): int
    {
        return $this->como()->postJson('/GestPro/guardarActividad', ['contrato_id' => $contrato->id, 'nombre' => $nombre, 'peso' => $peso])
            ->assertOk()->json('id');
    }

    private function avance(int $actividad, string $fecha, int $porcentaje)
    {
        return $this->como()->postJson('/GestPro/registrarAvanceActividad', ['actividad_id' => $actividad, 'fecha' => $fecha, 'porcentaje_ejecucion' => $porcentaje])
            ->assertOk();
    }

    private function fisico(Contrato $contrato): ?int
    {
        $valor = DB::table('contratos')->where('id', $contrato->id)->value('avance_fisico');

        return $valor === null ? null : (int) round((float) $valor);
    }

    public function test_el_avance_fisico_se_guarda_al_registrar_avances_y_cambiar_actividades(): void
    {
        $contrato = $this->contrato();
        $version = DB::table('contratos')->where('id', $contrato->id)->value('updated_at');

        $explanacion = $this->actividad($contrato, 'Explanación', 40);
        $this->assertSame(0, $this->fisico($contrato));
        $placa = $this->actividad($contrato, 'Placa', 60);

        // 40 % × 50 = 20; luego 60 % × 25 = 15: 35.
        $this->avance($explanacion, '2026-11-01', 50)->assertJsonPath('avance_fisico', 20);
        $this->assertSame(20, $this->fisico($contrato));
        $this->avance($placa, '2026-11-15', 25)->assertJsonPath('avance_fisico', 35);

        // Cuenta el avance más reciente por fecha, no el último registrado: 40 % × 50 + 15 = 35.
        $this->avance($explanacion, '2026-10-01', 10)->assertJsonPath('avance_fisico', 35);
        $this->avance($explanacion, '2026-11-20', 100)->assertJsonPath('avance_fisico', 55);

        // Cambiar el peso: 30 % × 100 + 60 % × 25 = 45.
        $this->como()->postJson('/GestPro/guardarActividad', ['id' => $explanacion, 'contrato_id' => $contrato->id, 'nombre' => 'Explanación', 'peso' => 30])
            ->assertOk()->assertJsonPath('avance_fisico', 45);
        $this->assertSame(45, $this->fisico($contrato));

        // Eliminar una actividad: queda la placa, 60 % × 25 = 15.
        $this->como()->postJson('/GestPro/eliminarActividad', ['id' => $explanacion])->assertOk()->assertJsonPath('avance_fisico', 15);
        $this->assertSame(15, $this->fisico($contrato));

        // La versión del contrato no cambia: un formulario abierto puede guardarse sin conflicto.
        $this->assertSame($version, DB::table('contratos')->where('id', $contrato->id)->value('updated_at'));
    }

    public function test_redondea_como_la_pantalla(): void
    {
        $contrato = $this->contrato();
        $a = $this->actividad($contrato, 'A', 33);
        $b = $this->actividad($contrato, 'B', 67);
        // 33 % × 45 = 14,85 y 67 % × 20 = 13,4: 28,25 → 28.
        $this->avance($a, '2026-11-01', 45);
        $this->avance($b, '2026-11-01', 20)->assertJsonPath('avance_fisico', 28);
    }

    public function test_al_quedar_sin_actividades_conserva_el_que_tenia(): void
    {
        $contrato = $this->contrato(['avance_fisico' => 70]);
        $this->assertSame(70, $this->fisico($contrato));

        $id = $this->actividad($contrato, 'Única', 100);
        $this->assertSame(0, $this->fisico($contrato));
        $this->avance($id, '2026-11-01', 80);
        $this->assertSame(80, $this->fisico($contrato));

        // Sin actividades no hay de dónde calcularlo: no se toca.
        $this->como()->postJson('/GestPro/eliminarActividad', ['id' => $id])->assertOk()->assertJsonPath('avance_fisico', 80);
        $this->assertSame(80, $this->fisico($contrato));
    }

    public function test_los_avances_de_otro_contrato_no_cuentan(): void
    {
        $uno = $this->contrato();
        $otro = $this->contrato(['n_contrato' => 'CO-002-2026', 'avance_fisico' => 5]);
        $this->avance($this->actividad($uno, 'Obra', 100), '2026-11-01', 60);

        $this->assertSame(60, $this->fisico($uno));
        $this->assertSame(5, $this->fisico($otro));
    }

    public function test_el_listado_trae_el_avance_fisico_recalculado(): void
    {
        $contrato = $this->contrato();
        $this->avance($this->actividad($contrato, 'Obra', 100), '2026-11-01', 42);

        $this->como(Rol::Consulta)->getJson("/GestPro/contratos/{$contrato->id}/detalle")->assertOk()->assertJsonPath('avance_fisico', 42);
    }
}
