<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Mínimo privilegio: separa la administración técnica (cuentas, roles y dispositivos) del
 * administrador del hospital. Crea el rol `soporte` con esos permisos y se los quita a
 * `administrador`. No borra usuarios ni datos. Después de migrar hay que asignar el rol
 * a una cuenta: php artisan usuarios:asignar-soporte correo@dominio
 */
return new class extends Migration
{
    private const TECNICOS = ['usuarios.ver', 'roles.ver', 'dispositivos.ver'];

    private const SOPORTE = ['usuarios.ver', 'roles.ver', 'dispositivos.ver', 'auditoria.ver'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([...self::SOPORTE, 'turnos.gestionar'] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }

        Role::firstOrCreate(['name' => 'soporte', 'guard_name' => 'web'])
            ->syncPermissions(self::SOPORTE);

        $administrador = Role::where('name', 'administrador')->where('guard_name', 'web')->first();
        if ($administrador) {
            $administrador->revokePermissionTo(self::TECNICOS);
            $administrador->givePermissionTo('turnos.gestionar');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $administrador = Role::where('name', 'administrador')->where('guard_name', 'web')->first();
        $administrador?->givePermissionTo(self::TECNICOS);

        $soporte = Role::where('name', 'soporte')->where('guard_name', 'web')->first();
        if ($soporte && $soporte->users()->count() === 0) {
            $soporte->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
