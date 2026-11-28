<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\PermissionRegistrar;

/**
 * Da el rol de Soporte a una cuenta existente (reemplaza su rol anterior, porque cada usuario
 * tiene un solo rol). Sirve para el primer Soporte en producción, cuando todavía nadie tiene
 * acceso a la pantalla de usuarios.
 */
class AsignarSoporte extends Command
{
    protected $signature = 'usuarios:asignar-soporte {correo : Correo de una cuenta que ya existe}';

    protected $description = 'Asigna el rol de Soporte (cuentas, roles y dispositivos) a un usuario existente';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('correo'))->first();

        if (! $user) {
            $this->error('No existe un usuario con ese correo.');

            return self::FAILURE;
        }

        $anterior = $user->getRoleNames()->first() ?? 'sin rol';
        $user->syncRoles(['soporte']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->info("{$user->email}: {$anterior} -> soporte");

        return self::SUCCESS;
    }
}
