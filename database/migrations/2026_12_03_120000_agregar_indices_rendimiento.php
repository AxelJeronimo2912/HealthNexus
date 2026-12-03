<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HAL-222: índices para las consultas más lentas, medidas en local con datos de volumen.
 *
 * Los nombres hn_* son los mismos del script database/indices_rendimiento.sql de la API,
 * que creaba algunos de estos índices a mano. Si ya existen en la base (porque se corrió
 * ese script), la migración los respeta y no los duplica.
 */
return new class extends Migration
{
    /**
     * @var array<string, array<string, list<string>>>
     */
    private array $indices = [
        // Último signo por paciente (agenda, admisiones, expediente) y triage reciente.
        'signos_vitales' => ['hn_signos_paciente_creado_idx' => ['paciente_id', 'created_at']],
        // Predicción de demanda y tendencias: suma de salidas por medicamento y fecha (índice que cubre la consulta).
        'movimientos_inventario' => ['hn_movimientos_med_tipo_creado_idx' => ['medicamento_id', 'tipo', 'created_at', 'cantidad']],
        // Stock vigente por medicamento (stock_total_calculado y conStockCalculado).
        'lotes' => ['hn_lotes_med_activo_cad_idx' => ['medicamento_id', 'activo', 'fecha_caducidad']],
        // Admisiones abiertas de un paciente.
        'admisiones' => ['hn_admisiones_paciente_estado_idx' => ['paciente_id', 'estado']],
        // Cama activa de un paciente (seguimientos, expediente).
        'cama_paciente' => ['hn_cama_paciente_activa_idx' => ['paciente_id', 'activa']],
        // Listas de pacientes activos.
        'pacientes' => ['hn_pacientes_activo_idx' => ['activo', 'id']],
    ];

    public function up(): void
    {
        foreach ($this->indices as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                if (Schema::hasIndex($tabla, $nombre)) {
                    continue;
                }

                Schema::table($tabla, fn (Blueprint $table) => $table->index($columnas, $nombre));
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indices as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                if (! Schema::hasIndex($tabla, $nombre)) {
                    continue;
                }

                $this->conservarIndiceDeLlaveForanea($tabla, $nombre, $columnas[0]);
                Schema::table($tabla, fn (Blueprint $table) => $table->dropIndex($nombre));
            }
        }
    }

    /**
     * MySQL borra el índice que creó solo para una llave foránea cuando otro índice empieza
     * con la misma columna. Antes de quitar el nuestro, se repone uno simple para que la
     * llave foránea no se quede sin índice (si no, MySQL rechaza el DROP INDEX).
     */
    private function conservarIndiceDeLlaveForanea(string $tabla, string $nombre, string $columna): void
    {
        $esLlaveForanea = collect(Schema::getForeignKeys($tabla))
            ->contains(fn (array $llave): bool => $llave['columns'] === [$columna]);
        $otroIndiceLaCubre = collect(Schema::getIndexes($tabla))
            ->contains(fn (array $indice): bool => $indice['name'] !== $nombre && $indice['columns'][0] === $columna);

        if ($esLlaveForanea && ! $otroIndiceLaCubre) {
            Schema::table($tabla, fn (Blueprint $table) => $table->index([$columna]));
        }
    }
};
