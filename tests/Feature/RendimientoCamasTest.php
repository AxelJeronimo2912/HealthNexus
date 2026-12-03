<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Benchmark;
use Tests\Concerns\CreaDatosClinicos;
use Tests\TestCase;

class RendimientoCamasTest extends TestCase
{
    // Base de prueba propia (SQLite en memoria): sin RefreshDatabase la prueba fallaba en CI
    // porque no existían las tablas, y en local podía usar la base real.
    use CreaDatosClinicos, RefreshDatabase;

    public function test_endpoint_camas_responde_en_menos_de_3_segundos(): void
    {
        $this->withoutVite();
        $this->prepararRolesYPermisos();

        // 1. Un usuario con permiso para ver camas.
        $user = $this->crearUsuarioConRol('administrador');

        // 2. Autenticarnos como ese usuario
        $this->actingAs($user);

        // 3. Medir el tiempo de ejecución del endpoint
        $tiempo = Benchmark::measure(function () {
            $this->get('/camas')->assertStatus(200);
        });

        // 4. Imprimir el tiempo en la consola para verlo
        fwrite(STDERR, "\n⏱️ Tiempo de respuesta de /camas: ".round($tiempo)." ms\n");

        // 5. Afirmar que el tiempo sea menor a 3000 milisegundos (3 segundos)
        $this->assertLessThan(3000, $tiempo, 'El endpoint /camas tardó más de 3 segundos.');
    }
}
