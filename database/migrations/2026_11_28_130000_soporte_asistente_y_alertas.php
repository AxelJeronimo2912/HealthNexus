<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Soporte también usa el asistente de IA y las alertas inteligentes. El asistente solo le
 * ofrece las herramientas de sus permisos (personal y estadísticas), no las clínicas.
 */
return new class extends Migration
{
    private const PERMISOS = ['asistente.ver', 'alertas.ver'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISOS as $permiso) {
            Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']);
        }

        Role::where('name', 'soporte')->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISOS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::where('name', 'soporte')->where('guard_name', 'web')->first()?->revokePermissionTo(self::PERMISOS);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
