<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\Navegacion;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

/**
 * Mínimo privilegio / segregación de funciones:
 *  - Soporte administra cuentas, roles y dispositivos, y no opera el hospital.
 *  - El administrador opera el hospital y ya no puede darse accesos a sí mismo.
 *  - Nadie modifica su propio rol ni los permisos del rol que tiene.
 */
class SeparacionRolesSoporteTest extends TestCase
{
    use CreaDatosClinicos, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->prepararRolesYPermisos();
    }

    /* ---------------- Reparto de permisos ---------------- */

    public function test_los_permisos_tecnicos_son_solo_de_soporte(): void
    {
        $administrador = Role::findByName('administrador');
        $soporte = Role::findByName('soporte');

        foreach (RolePermissionSeeder::PERMISOS_TECNICOS as $permiso) {
            $this->assertFalse($administrador->hasPermissionTo($permiso), "El administrador no debe tener {$permiso}");
            $this->assertTrue($soporte->hasPermissionTo($permiso), "Soporte debe tener {$permiso}");
        }

        $this->assertTrue($administrador->hasPermissionTo('auditoria.ver'));
        $this->assertTrue($administrador->hasPermissionTo('turnos.gestionar'));
    }

    public function test_soporte_no_tiene_permisos_clinicos_financieros_ni_de_inventario(): void
    {
        $permisos = Role::findByName('soporte')->permissions->pluck('name')->sort()->values()->all();

        $this->assertSame(
            ['alertas.ver', 'asistente.ver', 'auditoria.ver', 'dispositivos.ver', 'roles.ver', 'usuarios.ver'],
            $permisos
        );
    }

    public function test_soporte_usa_el_asistente_y_las_alertas(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)->get(route('asistente.index'))->assertOk();
        $this->actingAs($soporte)->get(route('alertas.index'))->assertOk();
    }

    /* ---------------- Administrador ---------------- */

    public function test_administrador_ya_no_entra_a_usuarios_ni_a_roles(): void
    {
        $admin = $this->crearUsuarioConRol('administrador');

        $this->actingAs($admin)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.roles.store'), ['name' => 'atajo'])->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'atajo']);
    }

    public function test_administrador_sigue_operando_el_hospital_y_supervisa_la_bitacora(): void
    {
        $admin = $this->crearUsuarioConRol('administrador');

        $this->actingAs($admin)->get(route('admin.turnos.index'))->assertOk();
        $this->actingAs($admin)->get(route('auditoria.index'))->assertOk();
    }

    /* ---------------- Soporte ---------------- */

    public function test_soporte_administra_usuarios_roles_y_bitacora(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($soporte)->get(route('admin.roles.index'))->assertOk();
        $this->actingAs($soporte)->get(route('auditoria.index'))->assertOk();
    }

    public function test_soporte_no_opera_el_hospital(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($soporte)->get(route('admin.turnos.index'))->assertForbidden();
        $this->actingAs($soporte)->get(route('pacientes.index'))->assertForbidden();
        $this->actingAs($soporte)->get(route('cuentas.index'))->assertForbidden();
        $this->actingAs($soporte)->get(route('existencias.index'))->assertForbidden();
    }

    public function test_el_dashboard_de_soporte_son_las_cuentas_del_personal(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)->get(route('dashboard'))->assertRedirect(route('admin.users.index'));
        $this->assertSame(route('admin.users.index'), Navegacion::rutaDashboard($soporte));
    }

    public function test_el_menu_muestra_a_cada_uno_solo_lo_suyo(): void
    {
        $etiquetas = fn (User $user) => collect(Navegacion::secciones($user))
            ->flatMap(fn ($seccion) => collect($seccion['items'])->pluck('label'))
            ->all();

        $menuSoporte = $etiquetas($this->crearUsuarioConRol('soporte'));
        $menuAdmin = $etiquetas($this->crearUsuarioConRol('administrador'));

        $this->assertSame(
            ['Usuarios', 'Roles y permisos', 'Dispositivos', 'Auditoría', 'Asistente IA', 'Alertas inteligentes'],
            $menuSoporte
        );

        $this->assertNotContains('Usuarios', $menuAdmin);
        $this->assertNotContains('Roles y permisos', $menuAdmin);
        $this->assertContains('Turnos', $menuAdmin);
        $this->assertContains('Cuentas por cobrar', $menuAdmin);
        $this->assertContains('Auditoría', $menuAdmin);
    }

    /* ---------------- Nadie se amplía sus propios permisos ---------------- */

    public function test_soporte_no_puede_cambiar_su_propio_rol(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)
            ->put(route('admin.users.update', $soporte), ['role' => 'administrador', 'activo' => '1'])
            ->assertSessionHasErrors('role');

        $this->assertTrue($soporte->fresh()->hasRole('soporte'));
        $this->assertFalse($soporte->fresh()->hasRole('administrador'));
    }

    public function test_soporte_no_puede_desactivar_su_propia_cuenta(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)
            ->put(route('admin.users.update', $soporte), ['role' => 'soporte'])
            ->assertSessionHasErrors('activo');
    }

    public function test_soporte_no_puede_ampliar_los_permisos_de_su_propio_rol(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');
        $rol = Role::findByName('soporte');

        $this->actingAs($soporte)
            ->put(route('admin.roles.update', $rol), [
                'name' => 'soporte',
                'permissions' => ['usuarios.ver', 'roles.ver', 'cuentas.ver', 'pacientes.ver'],
            ])
            ->assertSessionHas('error');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($rol->fresh()->hasPermissionTo('cuentas.ver'));
        $this->assertFalse($rol->fresh()->hasPermissionTo('pacientes.ver'));
    }

    public function test_no_se_puede_renombrar_un_rol_base(): void
    {
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($soporte)
            ->put(route('admin.roles.update', Role::findByName('administrador')), [
                'name' => 'jefe',
                'permissions' => ['cuentas.ver'],
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['name' => 'administrador']);
        $this->assertDatabaseMissing('roles', ['name' => 'jefe']);
    }

    /* ---------------- Dispositivos ---------------- */

    public function test_solo_soporte_puede_confiar_en_un_dispositivo(): void
    {
        $admin = $this->crearUsuarioConRol('administrador');
        $soporte = $this->crearUsuarioConRol('soporte');

        $this->actingAs($admin)->get(route('dispositivos.index'))->assertForbidden();
        $this->actingAs($soporte)->get(route('dispositivos.index'))->assertOk();
    }

    /* ---------------- Producción: comando para el primer Soporte ---------------- */

    public function test_el_comando_asigna_soporte_a_una_cuenta_existente(): void
    {
        $usuario = $this->crearUsuarioConRol('administrador', ['email' => 'ti@healthnexus.test']);

        $this->artisan('usuarios:asignar-soporte', ['correo' => 'ti@healthnexus.test'])
            ->expectsOutputToContain('administrador -> soporte')
            ->assertSuccessful();

        $this->assertSame(['soporte'], $usuario->fresh()->getRoleNames()->all());
    }

    public function test_el_comando_falla_si_el_correo_no_existe(): void
    {
        $this->artisan('usuarios:asignar-soporte', ['correo' => 'nadie@healthnexus.test'])
            ->assertFailed();
    }

    /* ---------------- Producción: la migración sobre una base que ya existía ---------------- */

    public function test_la_migracion_quita_los_permisos_tecnicos_al_administrador_existente(): void
    {
        // Estado de producción antes del cambio: el administrador tenía todos los permisos
        $administrador = Role::findByName('administrador');
        $administrador->syncPermissions(Permission::where('name', '!=', 'turnos.gestionar')->get());
        $usuarioAdmin = $this->crearUsuarioConRol('administrador');

        (require database_path('migrations/2026_11_28_120000_separar_rol_soporte.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $administrador = $administrador->fresh();
        foreach (RolePermissionSeeder::PERMISOS_TECNICOS as $permiso) {
            $this->assertFalse($administrador->hasPermissionTo($permiso));
        }
        $this->assertTrue($administrador->hasPermissionTo('turnos.gestionar'));
        $this->assertTrue($administrador->hasPermissionTo('cuentas.ver'));
        $this->assertTrue($usuarioAdmin->fresh()->hasRole('administrador'), 'La migración no cambia el rol de nadie');
        $this->assertTrue(Role::findByName('soporte')->hasPermissionTo('usuarios.ver'));
    }
}
