<?php

namespace Tests\Feature\Rendimiento;

use App\Models\Lote;
use App\Models\Medicamento;
use App\Models\MovimientoInventario;
use App\Models\Paciente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

/**
 * HAL-222: las pantallas optimizadas muestran lo mismo con menos consultas.
 */
class ConsultasOptimizadasTest extends TestCase
{
    use CreaDatosClinicos, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->prepararRolesYPermisos();
        $this->admin = $this->crearUsuarioConRol('administrador');
    }

    public function test_agenda_muestra_el_triage_del_ultimo_signo(): void
    {
        $this->crearPacienteConDosSignos();

        $this->actingAs($this->admin)->get(route('agenda.create'))
            ->assertOk()
            ->assertSee('🔵 Azul')
            ->assertDontSee('🔴 Rojo');
    }

    public function test_agenda_no_hace_una_consulta_por_paciente(): void
    {
        collect(range(1, 3))->each(fn () => $this->crearPacienteConDosSignos());
        $this->actingAs($this->admin)->get(route('agenda.create')); // calienta la caché de permisos
        $consultasCon3 = $this->contarConsultas(fn () => $this->actingAs($this->admin)->get(route('agenda.create'))->assertOk());

        collect(range(1, 3))->each(fn () => $this->crearPacienteConDosSignos());
        $consultasCon6 = $this->contarConsultas(fn () => $this->actingAs($this->admin)->get(route('agenda.create'))->assertOk());

        $this->assertSame($consultasCon3, $consultasCon6);
    }

    public function test_modal_de_admision_muestra_el_ultimo_triage_y_no_el_primero(): void
    {
        $this->crearPacienteConDosSignos();

        $this->actingAs($this->admin)->get(route('admisiones.index'))
            ->assertOk()
            ->assertSee('data-triage="azul"', false)
            ->assertDontSee('data-triage="rojo"', false);
    }

    public function test_stock_calculado_en_la_consulta_coincide_con_el_accesor(): void
    {
        $medicamento = $this->crearMedicamento(10);
        $this->crearLote($medicamento, 5, ['fecha_caducidad' => now()->subDay()]);
        $this->crearLote($medicamento, 3, ['activo' => false]);
        $this->crearLote($medicamento, 0);

        $conSubconsulta = Medicamento::conStockCalculado()->findOrFail($medicamento->id);

        $this->assertSame(10, $conSubconsulta->stock_total_calculado);
        $this->assertSame(10, $medicamento->fresh()->stock_total_calculado);
    }

    public function test_prediccion_calcula_cada_medicamento_una_sola_vez(): void
    {
        $this->crearMedicamentoConSalidas('Paracetamol');
        $this->actingAs($this->admin)->get(route('prediccion.index')); // calienta la caché de permisos
        $consultasCon1 = $this->contarConsultas(fn () => $this->actingAs($this->admin)->get(route('prediccion.index'))->assertOk());

        $this->crearMedicamentoConSalidas('Ibuprofeno');
        $consultasCon2 = $this->contarConsultas(fn () => $this->actingAs($this->admin)->get(route('prediccion.index'))->assertOk());

        // historial, promedios y tendencia: 3 consultas por medicamento (antes eran 13).
        $this->assertLessThanOrEqual(3, $consultasCon2 - $consultasCon1);
    }

    public function test_la_migracion_respeta_los_indices_creados_por_el_script_de_la_api(): void
    {
        $migracion = require database_path('migrations/2026_12_03_120000_agregar_indices_rendimiento.php');
        $migracion->down();
        DB::statement('CREATE INDEX hn_signos_paciente_creado_idx ON signos_vitales (paciente_id, created_at)');

        $migracion->up();

        $this->assertTrue(Schema::hasIndex('signos_vitales', 'hn_signos_paciente_creado_idx'));
        $this->assertTrue(Schema::hasIndex('movimientos_inventario', 'hn_movimientos_med_tipo_creado_idx'));
    }

    private function crearPacienteConDosSignos(): Paciente
    {
        $paciente = $this->crearPaciente(['nombre' => 'Paciente '.Str::random(5)]);
        $this->crearSignoVital($paciente, now()->subDays(2))->update(['triage' => 'rojo']);
        $this->crearSignoVital($paciente)->update(['triage' => 'azul']);

        return $paciente;
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearLote(Medicamento $medicamento, int $cantidad, array $atributos = []): void
    {
        Lote::create(array_merge([
            'medicamento_id' => $medicamento->id,
            'codigo_lote' => 'L-'.Str::upper(Str::random(6)),
            'fecha_caducidad' => now()->addYear(),
            'fecha_ingreso' => now()->subMonth(),
            'cantidad_inicial' => max(1, $cantidad),
            'cantidad_disponible' => $cantidad,
        ], $atributos));
    }

    private function crearMedicamentoConSalidas(string $nombre): void
    {
        $medicamento = $this->crearMedicamento(50, ['nombre' => $nombre]);

        foreach ([1, 5, 20, 45] as $diasAtras) {
            $movimiento = MovimientoInventario::create([
                'medicamento_id' => $medicamento->id,
                'tipo' => 'salida',
                'cantidad' => 2,
                'stock_anterior' => 50,
                'stock_nuevo' => 48,
            ]);
            $movimiento->forceFill(['created_at' => now()->subDays($diasAtras)])->save();
        }
    }

    private function contarConsultas(callable $accion): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $accion();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
