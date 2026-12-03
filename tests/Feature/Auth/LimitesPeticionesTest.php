<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

/**
 * HAL-224: límites de peticiones de la plataforma web.
 */
class LimitesPeticionesTest extends TestCase
{
    use CreaDatosClinicos, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->prepararRolesYPermisos();
    }

    public function test_un_usuario_que_excede_el_limite_recibe_429(): void
    {
        config(['limites.web_por_usuario' => 3]);
        $usuario = $this->crearUsuarioConRol('enfermeria');

        foreach (range(1, 3) as $intento) {
            $this->actingAs($usuario)->get(route('profile.edit'))->assertOk();
        }

        $this->actingAs($usuario)->get(route('profile.edit'))->assertTooManyRequests();
    }

    public function test_el_limite_es_por_usuario_aunque_compartan_la_ip_del_hospital(): void
    {
        config(['limites.web_por_usuario' => 2]);
        $primera = $this->crearUsuarioConRol('enfermeria');
        $segunda = $this->crearUsuarioConRol('enfermeria');

        $this->actingAs($primera)->get(route('profile.edit'));
        $this->actingAs($primera)->get(route('profile.edit'));
        $this->actingAs($primera)->get(route('profile.edit'))->assertTooManyRequests();

        $this->actingAs($segunda)->get(route('profile.edit'))->assertOk();
    }

    public function test_sin_sesion_el_limite_es_por_ip(): void
    {
        config(['limites.web_por_ip' => 2]);

        $this->get(route('login'))->assertOk();
        $this->get(route('login'))->assertOk();
        $this->get(route('login'))->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->get(route('login'))->assertOk();
    }

    public function test_los_reportes_pdf_tienen_su_propio_limite(): void
    {
        config(['limites.reportes_por_usuario' => 1]);
        $admin = $this->crearUsuarioConRol('administrador');

        $this->actingAs($admin)->get(route('camas.reporte-pdf'))->assertOk();
        $this->actingAs($admin)->get(route('camas.reporte-pdf'))->assertTooManyRequests();
    }

    public function test_muchos_intentos_fallidos_desde_una_ip_bloquean_aunque_sean_cuentas_distintas(): void
    {
        config(['limites.login_fallidos_por_ip' => 3]);
        $usuario = $this->crearUsuarioConRol('enfermeria', ['password' => bcrypt('Correcta123')]);

        foreach (['a@x.com', 'b@x.com', 'c@x.com'] as $correo) {
            $this->post(route('login'), ['email' => $correo, 'password' => 'mala'])->assertSessionHasErrors('email');
        }

        $this->post(route('login'), ['email' => $usuario->email, 'password' => 'Correcta123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_recuperar_contrasena_tiene_limite_por_ip(): void
    {
        config(['limites.recuperacion_por_ip' => 1]);

        $this->post(route('password.email'), ['email' => 'nadie@x.com']);
        $this->post(route('password.email'), ['email' => 'nadie@x.com'])->assertTooManyRequests();
    }
}
