<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

/**
 * HAL-226: hallazgos de las pruebas de seguridad.
 *
 * Al mandar cargas de inyección y entradas inválidas a todos los filtros, ninguna llegó
 * a la base de datos como SQL, pero varias pantallas respondían 500: arreglos en la URL,
 * fechas inválidas, una ruta sin vista y endpoints que devolvían el mensaje interno del error.
 */
class EntradasInvalidasTest extends TestCase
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

    public function test_un_arreglo_en_la_url_responde_400_y_no_500(): void
    {
        $this->actingAs($this->admin)
            ->get(route('signos-vitales.create').'?paciente_id[]=1')
            ->assertBadRequest();

        $this->actingAs($this->admin)
            ->get(route('citas.index').'?buscar[]=x')
            ->assertBadRequest();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pantallasConFiltroDeFecha(): array
    {
        return [
            'admisiones' => ['admisiones.index'],
            'citas' => ['citas.index'],
            'agenda' => ['agenda.index'],
        ];
    }

    #[DataProvider('pantallasConFiltroDeFecha')]
    public function test_una_fecha_invalida_usa_la_de_hoy_en_lugar_de_fallar(string $ruta): void
    {
        foreach (['2026-13-45', '2026-02-31', "' OR 1=1 --", 'mañana'] as $fecha) {
            $this->actingAs($this->admin)->get(route($ruta, ['fecha' => $fecha]))->assertOk();
        }
    }

    public function test_agenda_dia_lleva_a_la_agenda_en_esa_fecha(): void
    {
        $this->actingAs($this->admin)->get(route('agenda.dia', ['fecha' => '2026-12-24']))
            ->assertRedirect(route('agenda.index', ['fecha' => '2026-12-24']));

        $this->actingAs($this->admin)->get(route('agenda.dia', ['fecha' => 'basura']))
            ->assertRedirect(route('agenda.index', ['fecha' => today()->toDateString()]));
    }

    public function test_los_endpoints_de_agenda_responden_422_con_datos_invalidos(): void
    {
        $this->actingAs($this->admin)
            ->getJson(route('agenda.turnos-disponibles', ['medico_id' => "1' OR '1'='1"]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('medico_id');

        $this->actingAs($this->admin)
            ->getJson(route('agenda.medicos-disponibles', ['fecha' => 'basura', 'hora' => '25:99']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha', 'hora']);
    }

    public function test_un_correo_inexistente_tambien_compara_contrasena(): void
    {
        Hash::shouldReceive('make')->andReturn('hash-de-relleno');
        Hash::shouldReceive('check')->once()->andReturn(false);

        $this->post(route('login'), ['email' => 'no-existe@ejemplo.com', 'password' => 'lo-que-sea'])
            ->assertSessionHasErrors('email');
    }
}
