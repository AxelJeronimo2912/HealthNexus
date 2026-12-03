<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Datos ficticios en volumen para medir rendimiento y correr pruebas de carga
 * (HAL-221, HAL-222 y HAL-223). Solo local: nunca en producción.
 *
 *   php artisan db:seed --class=VolumenRendimientoSeeder
 *   VOLUMEN_ESCALA=2 php artisan db:seed --class=VolumenRendimientoSeeder   (el doble)
 *
 * Crea usuarios de carga (contraseña Carga1234; los médicos con PIN 1234),
 * unos 20 000 pacientes y su historia: signos, citas, consultas, admisiones,
 * seguimientos, estudios, cuentas, movimientos, alertas y bitácora.
 * Todo es inventado; los nombres llevan el prefijo «Carga».
 */
class VolumenRendimientoSeeder extends Seeder
{
    private const LOTE = 1000;

    private const TRIAGES = ['rojo', 'naranja', 'amarillo', 'verde', 'verde', 'azul', 'azul'];

    private CarbonImmutable $ahora;

    /** @var array<string, list<int>> */
    private array $usuarios = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('VolumenRendimientoSeeder solo se puede ejecutar en los entornos local o testing.');
        }

        mt_srand(2026);
        $this->ahora = CarbonImmutable::now();
        $escala = max(0.01, (float) env('VOLUMEN_ESCALA', 1));
        $cantidad = fn (int $base): int => max(1, (int) round($base * $escala));

        $this->crearUsuarios();
        $pacientes = $this->crearPacientes($cantidad(20000));
        $this->crearSignos($pacientes, $cantidad(80000));
        $citasAtendidas = $this->crearCitas($pacientes, $cantidad(30000));
        $this->crearConsultas($citasAtendidas, $cantidad(15000));
        $this->crearAdmisiones($pacientes, $cantidad(15000));
        $this->crearSeguimientos($pacientes, $cantidad(30000));
        $this->crearEstudios($pacientes, $cantidad(10000));
        $this->crearCuentas($pacientes, $cantidad(10000));
        $this->crearMovimientos($cantidad(30000));
        $this->crearAlertas($cantidad(5000));
        $this->crearBitacora($cantidad(150000));

        $this->command?->info('Volumen de rendimiento creado. Usuarios: carga.<rol>1@healthnexus.test / Carga1234 (PIN de médicos: 1234).');
    }

    private function crearUsuarios(): void
    {
        $roles = ['medico' => 8, 'enfermeria' => 12, 'farmacia' => 3, 'laboratorio' => 3];
        $password = Hash::make('Carga1234');
        $pin = Hash::make('1234');

        foreach ($roles as $rol => $total) {
            for ($n = 1; $n <= $total; $n++) {
                $usuario = User::updateOrCreate(
                    ['email' => "carga.{$rol}{$n}@healthnexus.test"],
                    [
                        'name' => "Carga {$rol} {$n}",
                        'nombre' => 'Carga',
                        'apellido_paterno' => ucfirst($rol),
                        'apellido_materno' => (string) $n,
                        'password' => $password,
                        'pin' => $rol === 'medico' ? $pin : null,
                        'activo' => true,
                    ]
                );
                $usuario->forceFill(['password' => $password, 'pin' => $rol === 'medico' ? $pin : null])->saveQuietly();
                $usuario->syncRoles([$rol]);
                $this->usuarios[$rol][] = $usuario->id;
            }
        }
    }

    /**
     * @return list<int>
     */
    private function crearPacientes(int $total): array
    {
        $inicio = (int) DB::table('pacientes')->max('id');
        $nombres = ['Ana', 'Luis', 'María', 'José', 'Carmen', 'Juan', 'Sofía', 'Pedro', 'Elena', 'Jorge'];
        $apellidos = ['Hernández', 'García', 'Martínez', 'López', 'González', 'Pérez', 'Sánchez', 'Ramírez', 'Cruz', 'Flores'];
        $estado = DB::table('estados')->value('id');
        $municipio = DB::table('municipios')->where('estado_id', $estado)->value('id');

        $this->insertarEnLotes('pacientes', $total, function (int $i) use ($nombres, $apellidos, $estado, $municipio): array {
            $creado = $this->fechaAleatoria(730, 0);

            return [
                'nombre' => 'Carga '.$nombres[$i % 10],
                'apellido_paterno' => $apellidos[mt_rand(0, 9)],
                'apellido_materno' => $apellidos[mt_rand(0, 9)],
                'fecha_nacimiento' => $this->ahora->subDays(mt_rand(365, 365 * 90))->toDateString(),
                'sexo' => ['hombre', 'mujer'][$i % 2],
                'nacionalidad' => 'MEXICANA',
                'telefono_principal' => '55'.str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
                'estado_id' => $estado,
                'municipio_id' => $municipio,
                'activo' => mt_rand(1, 100) > 3,
                'created_at' => $creado,
                'updated_at' => $creado,
            ];
        });

        return DB::table('pacientes')->where('id', '>', $inicio)->pluck('id')->all();
    }

    /**
     * @param  list<int>  $pacientes
     */
    private function crearSignos(array $pacientes, int $total): void
    {
        $capturistas = array_merge($this->usuarios['enfermeria'], $this->usuarios['medico']);

        $this->insertarEnLotes('signos_vitales', $total, function () use ($pacientes, $capturistas): array {
            $fecha = $this->fechaAleatoria(365, 0);

            return [
                'paciente_id' => $this->elegir($pacientes),
                'user_id' => $this->elegir($capturistas),
                'temperatura' => mt_rand(355, 395) / 10,
                'frecuencia_cardiaca' => mt_rand(55, 130),
                'frecuencia_respiratoria' => mt_rand(12, 28),
                'presion_arterial' => mt_rand(95, 160).'/'.mt_rand(60, 100),
                'saturacion_oxigeno' => mt_rand(86, 100),
                'glucosa' => mt_rand(70, 220),
                'peso' => mt_rand(4500, 11000) / 100,
                'talla' => mt_rand(145, 195) / 100,
                'escala_dolor' => mt_rand(0, 10),
                'triage' => $this->elegir(self::TRIAGES),
                'capturado_en' => $fecha,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    /**
     * @param  list<int>  $pacientes
     * @return list<array{id: int, paciente_id: int, medico_id: int, fecha_hora: string}>
     */
    private function crearCitas(array $pacientes, int $total): array
    {
        $inicio = (int) DB::table('citas')->max('id');
        $servicio = DB::table('servicios')->where('codigo', 'CONS-EXT')->value('id');
        $especialidades = DB::table('especialidades')->pluck('id')->all();

        $this->insertarEnLotes('citas', $total, function () use ($pacientes, $servicio, $especialidades): array {
            $fecha = $this->ahora->startOfDay()->addDays(mt_rand(-300, 30))->setTime(mt_rand(7, 19), [0, 30][mt_rand(0, 1)]);
            $pasada = $fecha->isPast();
            $estado = $pasada
                ? $this->elegir(['atendida', 'atendida', 'atendida', 'cancelada', 'no_asistio'])
                : $this->elegir(['programada', 'programada', 'confirmada']);

            return [
                'paciente_id' => $this->elegir($pacientes),
                'medico_id' => $this->elegir($this->usuarios['medico']),
                'especialidad_id' => $especialidades === [] ? null : $this->elegir($especialidades),
                'servicio_id' => $servicio,
                'fecha_hora' => $fecha,
                'duracion_minutos' => 30,
                'estado' => $estado,
                'triage_al_momento' => $this->elegir(self::TRIAGES),
                'motivo' => 'Consulta de carga',
                'created_at' => $fecha->subDays(mt_rand(1, 20)),
                'updated_at' => $fecha,
            ];
        });

        return DB::table('citas')->where('id', '>', $inicio)->where('estado', 'atendida')
            ->get(['id', 'paciente_id', 'medico_id', 'especialidad_id', 'fecha_hora'])
            ->map(fn (object $cita): array => (array) $cita)
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $citas
     */
    private function crearConsultas(array $citas, int $total): void
    {
        $citas = array_slice($citas, 0, $total);
        $diagnosticos = DB::table('diagnosticos')->pluck('id')->all();
        $cifrado = [
            'subjetivo' => Crypt::encryptString('Paciente de carga refiere molestia leve.'),
            'objetivo' => Crypt::encryptString('Exploración sin datos de alarma.'),
            'analisis' => Crypt::encryptString('Cuadro compatible con diagnóstico de carga.'),
            'plan' => Crypt::encryptString('Tratamiento sintomático y seguimiento.'),
        ];

        $this->insertarEnLotes('consultas', count($citas), function (int $i) use ($citas, $diagnosticos, $cifrado): array {
            $cita = $citas[$i];
            $finalizada = mt_rand(1, 100) > 10;

            return $cifrado + [
                'cita_id' => $cita['id'],
                'paciente_id' => $cita['paciente_id'],
                'medico_id' => $cita['medico_id'],
                'especialidad_id' => $cita['especialidad_id'],
                'diagnostico_principal_id' => $diagnosticos === [] ? null : $this->elegir($diagnosticos),
                'temperatura' => mt_rand(360, 385) / 10,
                'frecuencia_cardiaca' => mt_rand(60, 110),
                'estado' => $finalizada ? 'finalizada' : 'borrador',
                'finalizada_en' => $finalizada ? $cita['fecha_hora'] : null,
                'dispensada' => $finalizada && mt_rand(1, 100) > 40,
                'created_at' => $cita['fecha_hora'],
                'updated_at' => $cita['fecha_hora'],
            ];
        });
    }

    /**
     * @param  list<int>  $pacientes
     */
    private function crearAdmisiones(array $pacientes, int $total): void
    {
        $base = (int) DB::table('admisiones')->max('id');

        $this->insertarEnLotes('admisiones', $total, function (int $i) use ($pacientes, $base): array {
            $hoy = mt_rand(1, 100) <= 2;
            $llegada = $hoy ? $this->ahora->subMinutes(mt_rand(5, 600)) : $this->fechaAleatoria(365, 1);

            return [
                'paciente_id' => $this->elegir($pacientes),
                'user_id' => $this->elegir($this->usuarios['enfermeria']),
                'medico_id' => $this->elegir($this->usuarios['medico']),
                'folio' => 'CARGA-'.str_pad((string) ($base + $i + 1), 7, '0', STR_PAD_LEFT),
                'fecha_hora_llegada' => $llegada,
                'tipo' => $this->elegir(['urgencias', 'urgencias', 'consulta_externa', 'hospitalizacion']),
                'triage' => $this->elegir(self::TRIAGES),
                'motivo' => 'Admisión de carga',
                'estado' => $hoy ? $this->elegir(['en_espera', 'atendido', 'hospitalizado']) : $this->elegir(['alta', 'alta', 'atendido', 'derivado']),
                'created_at' => $llegada,
                'updated_at' => $llegada,
            ];
        });
    }

    /**
     * @param  list<int>  $pacientes
     */
    private function crearSeguimientos(array $pacientes, int $total): void
    {
        $camas = DB::table('camas')->pluck('id')->all();
        $autores = array_merge($this->usuarios['enfermeria'], $this->usuarios['medico']);

        $this->insertarEnLotes('seguimientos', $total, function () use ($pacientes, $camas, $autores): array {
            $fecha = $this->fechaAleatoria(365, 0);

            return [
                'paciente_id' => $this->elegir($pacientes),
                'user_id' => $this->elegir($autores),
                'cama_id' => $camas === [] ? null : $this->elegir($camas),
                'tipo' => $this->elegir(['evolucion', 'nota_enfermeria', 'nota_enfermeria', 'interconsulta']),
                'estado_paciente' => $this->elegir(['estable', 'estable', 'mejorando', 'grave']),
                'contenido' => 'Nota de carga sin datos reales.',
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    /**
     * @param  list<int>  $pacientes
     */
    private function crearEstudios(array $pacientes, int $total): void
    {
        $servicios = DB::table('servicios')->whereIn('codigo', ['LAB', 'IMG'])->pluck('id')->all();
        $base = (int) DB::table('solicitudes_estudio')->max('id');

        $this->insertarEnLotes('solicitudes_estudio', $total, function (int $i) use ($pacientes, $servicios, $base): array {
            $fecha = $this->fechaAleatoria(365, 0);

            return [
                'folio' => 'CARGA-EST-'.($base + $i + 1),
                'paciente_id' => $this->elegir($pacientes),
                'servicio_id' => $this->elegir($servicios),
                'medico_solicita_id' => $this->elegir($this->usuarios['medico']),
                'user_id' => $this->elegir($this->usuarios['laboratorio']),
                'tipo_estudio' => $this->elegir(['Biometría hemática', 'Química sanguínea', 'Radiografía de tórax', 'Examen general de orina']),
                'estado' => $this->elegir(['solicitado', 'en_proceso', 'resultado_listo', 'entregado', 'entregado']),
                'solicitado_en' => $fecha,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    /**
     * @param  list<int>  $pacientes
     */
    private function crearCuentas(array $pacientes, int $total): void
    {
        $base = (int) DB::table('cuentas')->max('id');

        $this->insertarEnLotes('cuentas', $total, function (int $i) use ($pacientes, $base): array {
            $fecha = $this->fechaAleatoria(365, 0);
            $totalCuenta = mt_rand(300, 25000);
            $pagado = mt_rand(0, 1) ? $totalCuenta : mt_rand(0, $totalCuenta);

            return [
                'paciente_id' => $this->elegir($pacientes),
                'folio' => 'CARGA-CTA-'.($base + $i + 1),
                'estado' => $pagado === $totalCuenta ? 'cerrada' : 'abierta',
                'subtotal' => $totalCuenta,
                'total' => $totalCuenta,
                'pagado' => $pagado,
                'saldo' => $totalCuenta - $pagado,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    private function crearMovimientos(int $total): void
    {
        $lotes = DB::table('lotes')->get(['id', 'medicamento_id'])->all();

        if ($lotes === []) {
            return;
        }

        $this->insertarEnLotes('movimientos_inventario', $total, function () use ($lotes): array {
            $lote = $this->elegir($lotes);
            $fecha = $this->fechaAleatoria(365, 0);
            $anterior = mt_rand(20, 500);
            $cantidad = mt_rand(1, 15);
            $tipo = $this->elegir(['salida', 'salida', 'salida', 'entrada', 'ajuste']);

            return [
                'medicamento_id' => $lote->medicamento_id,
                'lote_id' => $lote->id,
                'user_id' => $this->elegir($this->usuarios['farmacia']),
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'stock_anterior' => $anterior,
                'stock_nuevo' => $tipo === 'entrada' ? $anterior + $cantidad : $anterior - $cantidad,
                'motivo' => 'Movimiento de carga',
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    private function crearAlertas(int $total): void
    {
        $this->insertarEnLotes('alertas', $total, function () {
            $fecha = $this->fechaAleatoria(120, 0);
            $estado = $this->elegir(['activa', 'vista', 'resuelta', 'resuelta', 'descartada']);

            return [
                'tipo' => $this->elegir(['stock_bajo', 'caducidad_proxima', 'triage_rojo', 'cama_ocupada']),
                'categoria' => $this->elegir(['farmacia', 'clinica', 'operacion']),
                'nivel' => $this->elegir(['info', 'advertencia', 'critico']),
                'titulo' => 'Alerta de carga',
                'mensaje' => 'Alerta generada para pruebas de rendimiento.',
                'estado' => $estado,
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    private function crearBitacora(int $total): void
    {
        $todos = array_merge(...array_values($this->usuarios));

        $this->insertarEnLotes('audit_logs', $total, function () use ($todos): array {
            $fecha = $this->fechaAleatoria(365, 0);

            return [
                'user_id' => $this->elegir($todos),
                'user_nombre' => 'Usuario de carga',
                'user_rol' => $this->elegir(['medico', 'enfermeria', 'farmacia', 'laboratorio']),
                'evento' => $this->elegir(['login', 'consulta_sensible', 'crear', 'actualizar']),
                'modulo' => $this->elegir(['auth', 'expedientes', 'pacientes', 'citas', 'farmacia']),
                'descripcion' => 'Evento de carga',
                'severidad' => $this->elegir(['info', 'info', 'info', 'warning']),
                'created_at' => $fecha,
                'updated_at' => $fecha,
            ];
        });
    }

    /**
     * @param  callable(int): array<string, mixed>  $fila
     */
    private function insertarEnLotes(string $tabla, int $total, callable $fila): void
    {
        $this->command?->getOutput()->write("  {$tabla}: {$total} filas… ");

        for ($desde = 0; $desde < $total; $desde += self::LOTE) {
            $hasta = min($total, $desde + self::LOTE);
            $filas = [];

            for ($i = $desde; $i < $hasta; $i++) {
                $filas[] = $fila($i);
            }

            DB::table($tabla)->insert($filas);
        }

        $this->command?->getOutput()->writeln('listo');
    }

    private function fechaAleatoria(int $diasAtras, int $diasMinimos): CarbonImmutable
    {
        return $this->ahora->subMinutes(mt_rand($diasMinimos * 1440, $diasAtras * 1440));
    }

    /**
     * @template T
     *
     * @param  list<T>  $opciones
     * @return T
     */
    private function elegir(array $opciones): mixed
    {
        return $opciones[mt_rand(0, count($opciones) - 1)];
    }
}
