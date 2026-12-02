<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Cama;
use App\Models\CamaPaciente;

class LimpiarAsignacionesHuerfanas extends Command
{
    protected $signature = 'camas:limpiar-huerfanas';
    protected $description = 'Cierra asignaciones activas en camas que ya están disponibles';

    public function handle()
    {
        $camasDisponibles = Cama::where('estado', 'disponible')->pluck('id');

        if ($camasDisponibles->isEmpty()) {
            $this->info('No hay camas disponibles. Nada que limpiar.');
            return;
        }

        $afectadas = CamaPaciente::whereIn('cama_id', $camasDisponibles)
            ->where('activa', true)
            ->update([
                'activa'       => false,
                'fecha_egreso' => now(),
                'motivo'       => \DB::raw("CONCAT(COALESCE(motivo, ''), ' | Cierre automático: cama marcada como disponible')"),
            ]);

        $this->info("Se limpiaron {$afectadas} asignaciones huérfanas.");
    }
}