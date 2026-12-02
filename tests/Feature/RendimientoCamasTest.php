<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Benchmark;
use Illuminate\Foundation\Testing\RefreshDatabase;

class RendimientoCamasTest extends TestCase
{
    // use RefreshDatabase; // Descomenta esto si quieres que use una BD de prueba limpia.
    // Si lo dejas comentado, usará tu BD actual (útil si tienes datos de prueba reales).

    public function test_endpoint_camas_responde_en_menos_de_3_segundos()
    {
        // 1. Buscar un usuario que tenga permisos para ver camas.
        // Intentamos buscar un admin, o simplemente el primer usuario.
        $user = User::first(); 
        
        // Verificamos que el usuario exista
        $this->assertNotNull($user, 'No hay usuarios en la base de datos para hacer la prueba.');

        // 2. Autenticarnos como ese usuario
        $this->actingAs($user);

        // 3. Medir el tiempo de ejecución del endpoint
        $tiempo = Benchmark::measure(function () {
            // Hacemos la petición GET al endpoint de camas
            $response = $this->get('/camas');
            
            // Verificamos que la respuesta sea exitosa (Status 200)
            $response->assertStatus(200);
        });

        // 4. Imprimir el tiempo en la consola para verlo
        fwrite(STDERR, "\n⏱️ Tiempo de respuesta de /camas: " . round($tiempo) . " ms\n");

        // 5. Afirmar que el tiempo sea menor a 3000 milisegundos (3 segundos)
        $this->assertLessThan(3000, $tiempo, 'El endpoint /camas tardó más de 3 segundos.');
    }
}