<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Usuario de Soporte para desarrollo y pruebas. En producción no se usa este seeder:
 * se crea la cuenta y se le asigna el rol con `php artisan usuarios:asignar-soporte correo`.
 */
class SoporteUserSeeder extends Seeder
{
    public function run(): void
    {
        $rolSoporte = Role::firstOrCreate(['name' => 'soporte', 'guard_name' => 'web']);

        $soporte = User::firstOrCreate(
            ['email' => 'soporte@healthnexus.com'],
            [
                'name' => 'Soporte HealthNexus',
                'password' => bcrypt('Soporte1234'),
                'nombre' => 'Soporte',
                'apellido_paterno' => 'HealthNexus',
                'apellido_materno' => 'Sistema',
                'curp' => 'SOPO000101HDFRRN02',
                'fecha_nacimiento' => '1990-01-01',
                'cedula_profesional' => '87654321',
                'telefono' => '5555555557',
                'telefono_contacto' => '5555555558',
                'tipo_servicio' => 'presencial',
                'activo' => true,
            ]
        );

        $soporte->syncRoles([$rolSoporte->name]);

        $this->command?->info(' Usuario de soporte creado:');
        $this->command?->line('   Correo:     soporte@healthnexus.com');
        $this->command?->line('   Contraseña: Soporte1234');
    }
}
