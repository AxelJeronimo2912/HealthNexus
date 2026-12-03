<?php

namespace Tests\Feature\Seguridad;

use App\Models\Admision;
use App\Models\Paciente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

/**
 * HAL-225: las búsquedas y filtros resisten inyección SQL.
 *
 * La revisión del código no encontró SQL armado con datos del usuario: las 62 consultas
 * crudas (DB::raw, whereRaw, selectRaw…) usan valores fijos o parámetros enlazados (?),
 * y las búsquedas LIKE pasan el texto como parámetro. Estas pruebas fijan ese comportamiento.
 */
class InyeccionSqlTest extends TestCase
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

    /**
     * @return array<string, array{string}>
     */
    public static function cargasDeInyeccion(): array
    {
        return [
            'comilla con OR' => ["' OR '1'='1' -- "],
            'sentencia apilada' => ['1; DROP TABLE pacientes; --'],
            'UNION' => ["%' UNION SELECT email, password FROM users -- "],
        ];
    }

    #[DataProvider('cargasDeInyeccion')]
    public function test_la_busqueda_de_pacientes_trata_la_carga_como_texto(string $carga): void
    {
        $this->crearPaciente(['nombre' => 'Rosa', 'correo_electronico' => 'rosa@ejemplo.com']);

        $this->actingAs($this->admin)->get(route('pacientes.buscar', ['q' => $carga]))
            ->assertOk()
            ->assertDontSee('Rosa')
            ->assertDontSee($this->admin->email);

        $this->assertSame(1, Paciente::count());
    }

    #[DataProvider('cargasDeInyeccion')]
    public function test_la_busqueda_json_de_pacientes_no_devuelve_registros_con_la_carga(string $carga): void
    {
        $this->crearPaciente(['nombre' => 'Rosa']);
        $laboratorio = $this->crearUsuarioConRol('laboratorio');

        $this->actingAs($laboratorio)->getJson(route('estudios.buscar-pacientes', ['q' => $carga]))
            ->assertOk()
            ->assertExactJson([]);
    }

    #[DataProvider('cargasDeInyeccion')]
    public function test_el_filtro_de_admisiones_no_devuelve_registros_con_la_carga(string $carga): void
    {
        $paciente = $this->crearPaciente(['nombre' => 'Rosa']);
        Admision::create([
            'paciente_id' => $paciente->id,
            'user_id' => $this->admin->id,
            'folio' => 'ADM-PRUEBA-1',
            'fecha_hora_llegada' => now(),
            'tipo' => 'urgencias',
            'motivo' => 'Dolor',
            'estado' => 'en_espera',
        ]);

        $this->actingAs($this->admin)->get(route('admisiones.index', ['buscar' => $carga]))
            ->assertOk()
            ->assertDontSee('ADM-PRUEBA-1');

        $this->actingAs($this->admin)->get(route('admisiones.index', ['buscar' => 'Rosa']))
            ->assertSee('ADM-PRUEBA-1');
    }
}
