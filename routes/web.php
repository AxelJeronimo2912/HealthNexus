<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\PhenotypingController;
use App\Http\Controllers\Admin\IaMedicaController;

use App\Http\Controllers\Medico\DashboardController as MedicoDashboardController;
use App\Http\Controllers\Enfermeria\DashboardController as EnfermeriaDashboardController;
use App\Http\Controllers\Farmacia\DashboardController as FarmaciaDashboardController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\MedicamentoController;
use App\Http\Controllers\CamaController;
use App\Http\Controllers\SignoVitalController;
use App\Http\Controllers\TurnoController;
use App\Http\Controllers\AsignacionTurnoController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\SolicitudEstudioController;
use App\Http\Controllers\ArchivoEstudioController;
use App\Http\Controllers\ConsultaController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\ExistenciaController;
use App\Http\Controllers\DispensacionController;
use App\Http\Controllers\SeguimientoController;
use App\Http\Controllers\MovimientoController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\EspecialidadController;
use App\Http\Controllers\NotaEnfermeriaController;
use App\Http\Controllers\AdministracionMedicamentoController;
use App\Http\Controllers\PrediccionController;
use App\Http\Controllers\DispositivoController;
use App\Http\Controllers\AdmisionController;
use App\Http\Controllers\AsistenteController;
use App\Http\Controllers\AlertaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\OfflinePacientesController;
use App\Http\Controllers\OfflineSignosController;
use App\Http\Controllers\ReporteDescargaController;
use App\Http\Controllers\Laboratorio\DashboardController as LaboratorioDashboardController;



/*
|--------------------------------------------------------------------------
| Raíz
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }
    return view('landing');
})->name('inicio');

Route::view('/privacidad', 'legal.privacidad')->name('privacidad');
Route::view('/terminos', 'legal.terminos')->name('terminos');


/*
|--------------------------------------------------------------------------
| Dashboard genérico: redirige según el rol (por PREFIJO)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->get('/dashboard', function () {
    $user = auth()->user();
    $rol = strtolower(trim($user->getRoleNames()->first() ?? ''));

    if (str_starts_with($rol, 'admin')) {
        return redirect()->route('admin.dashboard');
    }
    if ($rol === 'm' || str_starts_with($rol, 'medic')) {
        return redirect()->route('medico.dashboard');
    }
    if (str_starts_with($rol, 'enferm')) {
        return redirect()->route('enfermeria.dashboard');
    }
    if (str_starts_with($rol, 'farmac')) {
        return redirect()->route('farmacia.dashboard');
    }
    if ($rol === 'soporte') {
        return redirect()->route('admin.users.index');
    }

    return view('dashboard');
})->name('dashboard');

/*
| Reportes PDF del asistente: archivos privados, enlace firmado de 30 min y solo para quien lo generó.
*/
Route::middleware(['auth', 'signed'])->get('/reportes/{archivo}', ReporteDescargaController::class)
    ->where('archivo', '[A-Za-z0-9._-]+\.pdf')
    ->name('reportes.descargar');
/*
| HAL-199: datos mínimos de SUS pacientes para consultarlos sin conexión (médico y enfermería).
| El navegador los guarda cifrados y los borra al cerrar sesión o al caducar (config/offline.php).
*/
Route::middleware(['auth', 'throttle:20,1'])->get('/offline/pacientes', OfflinePacientesController::class)
    ->name('offline.pacientes');

/*
| Modo sin conexión, fase 1: signos vitales capturados sin conexión que el navegador envía al reconectar
| (public/js/hn-offline.js). Idempotente por client_uuid.
*/
Route::middleware(['auth', 'permission:signos-vitales.ver', 'throttle:60,1'])->post('/offline/signos', OfflineSignosController::class)
    ->name('offline.signos');

/*
|--------------------------------------------------------------------------
| Módulo de Pacientes (compartido por permisos)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:pacientes.ver'])
    ->group(function () {
        Route::get('pacientes/buscar', [PacienteController::class, 'buscar'])
            ->name('pacientes.buscar');
        Route::get('estados/{estado}/municipios', [PacienteController::class, 'municipiosPorEstado'])
            ->name('estados.municipios');

        Route::resource('pacientes', PacienteController::class);
    });

/*
|--------------------------------------------------------------------------
| Rutas del ADMINISTRADOR (acepta admin, administrador, admin general...)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rol.prefijo:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Dashboard del admin
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/sla-data', [DashboardController::class, 'slaData'])->name('sla-data');
        Route::get('/dwh-data', [DashboardController::class, 'dwhData'])->name('dwh-data');

        // Endpoints de modales
        Route::get('/fenotipado-data', [PhenotypingController::class, 'data'])
            ->name('fenotipado-data');
        Route::get('/ia-medica-data', [IaMedicaController::class, 'data'])
            ->name('ia-medica-data');
        Route::post('/ia-medica-predecir', [IaMedicaController::class, 'predecir'])
            ->name('ia-medica-predecir');

        // Turnos
        Route::resource('turnos', TurnoController::class);

Route::get('/prediccion-costos', [\App\Http\Controllers\PrediccionCostosController::class, 'index'])->name('prediccion-costos');
  
Route::get('/series-historicas', [\App\Http\Controllers\Api\SeriesHistoricasController::class, 'index'])->name('series-historicas');

});


/*
|--------------------------------------------------------------------------
| Cuentas del personal: SOPORTE (mínimo privilegio)
|--------------------------------------------------------------------------
| Alta de usuarios, rol, PIN, especialidades y turnos asignados. Se separó del
| administrador del hospital para que quien opera finanzas e inventario no pueda
| darse accesos a sí mismo. Los nombres de ruta (admin.users.*) no cambian.
*/
Route::middleware(['auth', 'permission:usuarios.ver'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Usuarios
        Route::get('users/reporte-pdf', [UserController::class, 'reportePdf'])
         ->middleware('throttle:reportes')
         ->name('users.reporte-pdf');

        Route::resource('users', UserController::class);

         Route::post('users/{user}/regenerar-pin', [UserController::class, 'regenerarPin'])
          ->name('users.regenerar-pin');

        // Asignaciones de turnos por usuario
        Route::get('users/{user}/turnos', [AsignacionTurnoController::class, 'index'])
            ->name('users.turnos.index');
        Route::get('users/{user}/turnos/crear', [AsignacionTurnoController::class, 'create'])
            ->name('users.turnos.create');
        Route::post('users/{user}/turnos', [AsignacionTurnoController::class, 'store'])
            ->name('users.turnos.store');
        Route::delete('users/{user}/turnos/{pivotId}', [AsignacionTurnoController::class, 'destroy'])
            ->name('users.turnos.destroy');
        Route::post('users/{user}/turnos/{pivotId}/toggle', [AsignacionTurnoController::class, 'toggle'])
            ->name('users.turnos.toggle');

        // Especialidades por usuario
        Route::get('users/{user}/especialidades', [UserController::class, 'especialidades'])
            ->name('users.especialidades');
        Route::post('users/{user}/especialidades', [UserController::class, 'asignarEspecialidad'])
            ->name('users.especialidades.asignar');
        Route::delete('users/{user}/especialidades/{pivotId}', [UserController::class, 'quitarEspecialidad'])
            ->name('users.especialidades.quitar');
        Route::post('users/{user}/especialidades/{pivotId}/principal', [UserController::class, 'marcarPrincipal'])
            ->name('users.especialidades.principal');
    });

Route::middleware(['auth', 'permission:roles.ver'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::resource('roles', RoleController::class);
    });

/*
|--------------------------------------------------------------------------
| Rutas del MÉDICO (acepta medico, medico a, m...)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rol.prefijo:medic,m'])
    ->prefix('medico')
    ->name('medico.')
    ->group(function () {
        Route::get('/dashboard', [MedicoDashboardController::class, 'index'])
            ->name('dashboard');
    });

/*
|--------------------------------------------------------------------------
| Rutas de ENFERMERÍA (acepta enfermeria, enfermeria pediatria...)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rol.prefijo:enferm'])
    ->prefix('enfermeria')
    ->name('enfermeria.')
    ->group(function () {
        Route::get('/dashboard', [EnfermeriaDashboardController::class, 'index'])
            ->name('dashboard');
    });

/*
|--------------------------------------------------------------------------
| Rutas de FARMACIA (acepta farmacia, farmacia central...)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rol.prefijo:farmac'])
    ->prefix('farmacia')
    ->name('farmacia.')
    ->group(function () {
        Route::get('/dashboard', [FarmaciaDashboardController::class, 'index'])
            ->name('dashboard');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Medicamentos
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:medicamentos.ver'])
    ->group(function () {

        // Reporte PDF de medicamentos con stock bajo
        Route::get('/medicamentos/reporte-stock-bajo', [MedicamentoController::class, 'reporteStockBajo'])
            ->middleware('throttle:reportes')
            ->name('medicamentos.reporte-stock-bajo');

        Route::resource('medicamentos', MedicamentoController::class);
    });

/*
|--------------------------------------------------------------------------
| Módulo de Expedientes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:expediente.ver'])
    ->prefix('expedientes')
    ->name('expedientes.')
    ->group(function () {
        Route::get('/', [ExpedienteController::class, 'index'])->name('index');
        Route::get('/{paciente}', [ExpedienteController::class, 'show'])->name('show');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Camas
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:camas.ver'])
    ->group(function () {

        // Reporte PDF de camas
        Route::get('/camas/reporte-pdf', [CamaController::class, 'reporteCamas'])
            ->middleware('throttle:reportes')
            ->name('camas.reporte-pdf');

        Route::resource('camas', CamaController::class);

        Route::patch('/camas/{cama}/estado', [CamaController::class, 'cambiarEstado'])
            ->name('camas.cambiarEstado');
    });
/*
|--------------------------------------------------------------------------
| Módulo de Signos Vitales
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:signos-vitales.ver'])
    ->group(function () {
        Route::resource('signos-vitales', SignoVitalController::class)->parameters([
            'signos-vitales' => 'signoVital'
        ]);
        
        // NUEVA RUTA AQUÍ:
        Route::post('signos-vitales/verificar-password', [SignoVitalController::class, 'verificarPassword'])
            ->name('signos-vitales.verificar-password');

        Route::post('signos-vitales/{signoVital}/asignar-cama', [SignoVitalController::class, 'asignarCama'])
            ->name('signos-vitales.asignar-cama');
        Route::post('signos-vitales/{signoVital}/liberar-cama', [SignoVitalController::class, 'liberarCama'])
            ->name('signos-vitales.liberar-cama');
    });
/*
|--------------------------------------------------------------------------
| Módulo de Agenda
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'permission:agenda.ver'])
        ->prefix('agenda')
        ->name('agenda.')
        ->group(function () {
            Route::get('/', [AgendaController::class, 'index'])->name('index');
            Route::get('/dia', [AgendaController::class, 'dia'])->name('dia');
            Route::get('/crear', [AgendaController::class, 'create'])->name('create');
            Route::post('/', [AgendaController::class, 'store'])->name('store');
            Route::get('/eventos', [AgendaController::class, 'eventos'])->name('eventos');
            Route::get('/api/medicos-disponibles', [AgendaController::class, 'medicosDisponibles'])->name('medicos-disponibles');
            Route::get('/api/pacientes-disponibles', [AgendaController::class, 'pacientesDisponibles'])->name('pacientes-disponibles');
            Route::get('/api/turnos-disponibles', [AgendaController::class, 'turnosDisponibles'])->name('turnos-disponibles');
        });

/*
|--------------------------------------------------------------------------
| Módulo de Citas
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:citas.ver'])
    ->prefix('citas')
    ->name('citas.')
    ->group(function () {
        Route::get('/', [CitaController::class, 'index'])->name('index');

        // Reporte PDF de citas
        Route::get('/reporte-pdf', [CitaController::class, 'reportePdf'])
            ->middleware('throttle:reportes')
            ->name('reporte-pdf');

        Route::get('/historial', [CitaController::class, 'historial'])->name('historial');

        Route::get('/{cita}', [CitaController::class, 'show'])->name('show');
        Route::post('/{cita}/estado', [CitaController::class, 'cambiarEstado'])->name('cambiar-estado');
        Route::delete('/{cita}', [CitaController::class, 'destroy'])->name('destroy');
    });
/*
|--------------------------------------------------------------------------
| Módulo de Consultas
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:consultas.ver'])
    ->prefix('consultas')
    ->name('consultas.')
    ->group(function () {
        Route::get('/cita/{cita}/iniciar', [ConsultaController::class, 'iniciar'])->name('iniciar');
        Route::post('/cita/{cita}', [ConsultaController::class, 'store'])->name('store');
        Route::get('/{consulta}', [ConsultaController::class, 'show'])->name('show');
        Route::get('/{consulta}/editar', [ConsultaController::class, 'edit'])->name('edit');
        Route::put('/{consulta}', [ConsultaController::class, 'update'])->name('update');
        Route::get('/{consulta}/pdf', [ConsultaController::class, 'pdf'])->middleware('throttle:reportes')->name('pdf');
        Route::get('/{consulta}/receta/pdf', [ConsultaController::class, 'pdfReceta'])->middleware('throttle:reportes')->name('receta.pdf');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Existencias
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:existencias.ver'])
    ->prefix('existencias')
    ->name('existencias.')
    ->group(function () {
        Route::get('/', [ExistenciaController::class, 'index'])->name('index');
        Route::get('/lotes', [ExistenciaController::class, 'lotes'])->name('lotes');
        Route::post('/movimientos', [ExistenciaController::class, 'storeMovimiento'])->name('movimientos.store');
        Route::get('/{medicamento}', [ExistenciaController::class, 'show'])->name('show');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Dispensaciones
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:dispensaciones.ver'])
    ->prefix('dispensaciones')
    ->name('dispensaciones.')
    ->group(function () {
        Route::get('/', [DispensacionController::class, 'index'])->name('index');
        Route::get('/historial', [DispensacionController::class, 'historial'])->name('historial');
        Route::get('/{consulta}', [DispensacionController::class, 'show'])->name('show');
        Route::post('/{consulta}/dispensar', [DispensacionController::class, 'dispensar'])->name('dispensar');
        Route::post('/{consulta}/revertir', [DispensacionController::class, 'revertir'])->name('revertir');
    });
/*
|--------------------------------------------------------------------------
| Módulo de Seguimientos
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:seguimiento.ver'])
    ->prefix('seguimientos')
    ->name('seguimientos.')
    ->group(function () {
        Route::get('/', [SeguimientoController::class, 'index'])->name('index');
        Route::get('/{paciente}/timeline', [SeguimientoController::class, 'timeline'])->name('timeline');
        Route::get('/{paciente}/crear', [SeguimientoController::class, 'create'])->name('create');
        Route::post('/{paciente}', [SeguimientoController::class, 'store'])->name('store');
        Route::post('/{paciente}/alta', [SeguimientoController::class, 'darDeAlta'])->name('alta');
        Route::get('/{paciente}', [SeguimientoController::class, 'show'])->name('show');
        Route::delete('/{seguimiento}', [SeguimientoController::class, 'destroy'])->name('destroy');
    });
/*
|--------------------------------------------------------------------------
| Módulo de Movimientos
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:movimientos.ver'])
    ->prefix('movimientos')
    ->name('movimientos.')
    ->group(function () {
        Route::get('/', [MovimientoController::class, 'index'])->name('index');
        Route::get('/{movimiento}', [MovimientoController::class, 'show'])->name('show');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Servicios
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:servicios.ver'])
    ->prefix('servicios')
    ->name('servicios.')
    ->group(function () {
        Route::get('/', [ServicioController::class, 'index'])->name('index');
        Route::get('/crear', [ServicioController::class, 'create'])->name('create');
        Route::post('/', [ServicioController::class, 'store'])->name('store');
        Route::get('/{servicio}', [ServicioController::class, 'show'])->name('show');
        Route::get('/{servicio}/editar', [ServicioController::class, 'edit'])->name('edit');
        Route::put('/{servicio}', [ServicioController::class, 'update'])->name('update');
        Route::delete('/{servicio}', [ServicioController::class, 'destroy'])->name('destroy');

        // Personal
        Route::get('/{servicio}/personal', [ServicioController::class, 'personal'])->name('personal');
        Route::post('/{servicio}/personal', [ServicioController::class, 'asignarPersonal'])->name('personal.asignar');
        Route::delete('/{servicio}/personal/{pivotId}', [ServicioController::class, 'quitarPersonal'])->name('personal.quitar');
    });



    /*
|--------------------------------------------------------------------------
| Módulo de Cuentas (cargos por paciente)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:cuentas.ver'])
    ->group(function () {
        Route::get('cuentas', [CuentaController::class, 'index'])->name('cuentas.index');
        Route::get('pacientes/{paciente}/cuenta', [CuentaController::class, 'delPaciente'])->name('cuentas.paciente');

        Route::post('cuentas/{cuenta}/items', [CuentaController::class, 'agregarItem'])->name('cuentas.items.store');
        Route::delete('cuenta-items/{item}', [CuentaController::class, 'destroyItem'])->name('cuentas.items.destroy');

        Route::post('cuentas/{cuenta}/pagos', [CuentaController::class, 'registrarPago'])->name('cuentas.pagos.store');
        Route::post('pagos/{pago}/cancelar', [CuentaController::class, 'cancelarPago'])->name('cuentas.pagos.cancelar');
        Route::get('pagos/{pago}/recibo', [CuentaController::class, 'recibo'])->name('cuentas.pagos.recibo');

        Route::post('cuentas/{cuenta}/descuento', [CuentaController::class, 'aplicarDescuento'])->name('cuentas.descuento');

        Route::post('cuentas/{cuenta}/cerrar', [CuentaController::class, 'cerrar'])->name('cuentas.cerrar');
        Route::get('cuentas/{cuenta}/pdf', [CuentaController::class, 'pdf'])->middleware('throttle:reportes')->name('cuentas.pdf');

    });
/*

|--------------------------------------------------------------------------
| Módulo de Especialidades
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:especialidades.ver'])
    ->prefix('especialidades')
    ->name('especialidades.')
    ->group(function () {
        Route::get('/', [EspecialidadController::class, 'index'])->name('index');
        Route::get('/crear', [EspecialidadController::class, 'create'])->name('create');
        Route::post('/', [EspecialidadController::class, 'store'])->name('store');
        Route::get('/{especialidad}', [EspecialidadController::class, 'show'])->name('show');
        Route::get('/{especialidad}/editar', [EspecialidadController::class, 'edit'])->name('edit');
        Route::put('/{especialidad}', [EspecialidadController::class, 'update'])->name('update');
        Route::delete('/{especialidad}', [EspecialidadController::class, 'destroy'])->name('destroy');

        // Médicos
        Route::get('/{especialidad}/medicos', [EspecialidadController::class, 'medicos'])->name('medicos');
        Route::post('/{especialidad}/medicos', [EspecialidadController::class, 'asignarMedico'])->name('medicos.asignar');
        Route::delete('/{especialidad}/medicos/{pivotId}', [EspecialidadController::class, 'quitarMedico'])->name('medicos.quitar');

        // Servicios
        Route::get('/{especialidad}/servicios', [EspecialidadController::class, 'servicios'])->name('servicios');
        Route::post('/{especialidad}/servicios', [EspecialidadController::class, 'asignarServicio'])->name('servicios.asignar');
        Route::delete('/{especialidad}/servicios/{pivotId}', [EspecialidadController::class, 'quitarServicio'])->name('servicios.quitar');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Notas de Enfermería
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:enfermeria.ver'])
    ->prefix('enfermeria/notas')
    ->name('enfermeria.notas.')
    ->group(function () {
        Route::get('/', [NotaEnfermeriaController::class, 'index'])->name('index');
        Route::get('/crear', [NotaEnfermeriaController::class, 'create'])->name('create');
        Route::post('/', [NotaEnfermeriaController::class, 'store'])->name('store');
        Route::post('/enfermeria/administraciones', [NotaEnfermeriaController::class, 'administrarMedicamento'])->name('enfermeria.administraciones.store');
       Route::get('/enfermeria/notas/api/medicamentos', [NotaEnfermeriaController::class, 'getMedicamentos'])->name('enfermeria.notas.api.medicamentos');
       Route::get('/{nota}', [NotaEnfermeriaController::class, 'show'])->name('show');
        Route::delete('/{nota}', [NotaEnfermeriaController::class, 'destroy'])->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Administración de Medicamentos (enfermería)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:enfermeria.ver'])
    ->prefix('enfermeria/administraciones')
    ->name('enfermeria.administraciones.')
    ->group(function () {
        Route::get('/', [AdministracionMedicamentoController::class, 'index'])->name('index');
        Route::get('/crear', [AdministracionMedicamentoController::class, 'create'])->name('create');
        Route::post('/', [AdministracionMedicamentoController::class, 'store'])->name('store');
        Route::get('/{administracion}', [AdministracionMedicamentoController::class, 'show'])->name('show');
        Route::delete('/{administracion}', [AdministracionMedicamentoController::class, 'destroy'])->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Predicción
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:prediccion.ver'])
    ->prefix('prediccion')
    ->name('prediccion.')
    ->group(function () {
        Route::get('/', [PrediccionController::class, 'index'])->name('index');
        Route::get('/{medicamento}', [PrediccionController::class, 'show'])->name('show');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Dispositivos
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:dispositivos.ver'])
    ->prefix('dispositivos')
    ->name('dispositivos.')
    ->group(function () {
        Route::get('/', [DispositivoController::class, 'index'])->name('index');
        Route::get('/{dispositivo}', [DispositivoController::class, 'show'])->name('show');

        // Solo Soporte gestiona la confianza de los dispositivos
        Route::middleware('role:soporte')->group(function () {
            Route::post('/{dispositivo}/confiar', [DispositivoController::class, 'confiar'])->name('confiar');
            Route::post('/{dispositivo}/reactivar', [DispositivoController::class, 'reactivar'])->name('reactivar');
            Route::delete('/{dispositivo}', [DispositivoController::class, 'destroy'])->name('destroy');
        });

        // Cualquier usuario puede bloquear sus propios dispositivos
        Route::post('/{dispositivo}/bloquear', [DispositivoController::class, 'bloquear'])->name('bloquear');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Admisiones
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:admision.ver'])
    ->prefix('admisiones')
    ->name('admisiones.')
    ->group(function () {
        Route::get('/', [AdmisionController::class, 'index'])->name('index');
        Route::get('/crear', [AdmisionController::class, 'create'])->name('create');
        Route::post('/', [AdmisionController::class, 'store'])->name('store');
        Route::post('/paciente-rapido', [AdmisionController::class, 'storePacienteRapido'])
            ->name('paciente-rapido');
        Route::get('/{admision}', [AdmisionController::class, 'show'])->name('show');
        Route::post('/{admision}/asignar', [AdmisionController::class, 'asignar'])->name('asignar');
        Route::post('/{admision}/derivar', [AdmisionController::class, 'derivar'])->name('derivar');
        Route::get('/{admision}/pase-salida', [AdmisionController::class, 'paseSalida'])->middleware('throttle:reportes')->name('pase-salida');
        Route::delete('/{admision}', [AdmisionController::class, 'destroy'])->name('destroy');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Asistente IA (solo roles con el permiso asistente.ver)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:asistente.ver', 'throttle:30,1'])->group(function () {
    Route::get('/asistente',                  [AsistenteController::class, 'index'])            ->name('asistente.index');
    Route::get('/asistente-lista',            [AsistenteController::class, 'lista'])            ->name('asistente.lista');
    Route::get('/asistente/{conversacion}',   [AsistenteController::class, 'ver'])              ->name('asistente.ver');
    Route::post('/asistente/nueva',           [AsistenteController::class, 'nuevaConversacion'])->name('asistente.nueva');
    Route::post('/asistente/enviar',          [AsistenteController::class, 'enviar'])           ->name('asistente.enviar');
    Route::delete('/asistente/{conversacion}',[AsistenteController::class, 'destruir'])        ->name('asistente.destruir');
});

/*
|--------------------------------------------------------------------------
| Módulo de Alertas
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:alertas.ver'])
    ->prefix('alertas')
    ->name('alertas.')
    ->group(function () {
        Route::get('/', [AlertaController::class, 'index'])->name('index');
        Route::post('/generar', [AlertaController::class, 'generar'])->name('generar');
        Route::post('/{alerta}/vista', [AlertaController::class, 'marcarVista'])->name('vista');
        Route::post('/{alerta}/resolver', [AlertaController::class, 'resolver'])->name('resolver');
        Route::post('/{alerta}/descartar', [AlertaController::class, 'descartar'])->name('descartar');
        Route::get('/contar', [AlertaController::class, 'contar'])->name('contar');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Auditoría: administrador (supervisa, incluso a Soporte) y soporte
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:auditoria.ver'])
    ->prefix('auditoria')
    ->name('auditoria.')
    ->group(function () {
        Route::get('/', [AuditoriaController::class, 'index'])->name('index');
        Route::get('/{log}', [AuditoriaController::class, 'show'])->name('show');
    });

/*

pp\Http\Controllers\ArchivoEstudioController;

/*
|--------------------------------------------------------------------------
| Rutas del LABORATORIO (acepta laboratorio, quimico...)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'rol.prefijo:laborator,quimic'])
    ->prefix('laboratorio')
    ->name('laboratorio.')
    ->group(function () {
        Route::get('/dashboard', [LaboratorioDashboardController::class, 'index'])
            ->name('dashboard');
    });

/*
|--------------------------------------------------------------------------
| Módulo de Estudios (Laboratorio e Imagenología)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'permission:estudios.ver'])
    ->prefix('estudios')
    ->name('estudios.')
    ->group(function () {

        Route::get('/pacientes/buscar-json', function (\Illuminate\Http\Request $request) {
            $q = trim($request->input('q', ''));
            if (strlen($q) < 2) {
                return response()->json([]);
            }

            $pacientes = \App\Models\Paciente::query()
                ->where(function ($sub) use ($q) {
                    $sub->where('nombre', 'like', "%{$q}%")
                        ->orWhere('apellido_paterno', 'like', "%{$q}%")
                        ->orWhere('apellido_materno', 'like', "%{$q}%")
                        ->orWhere('curp', 'like', "%{$q}%")
                        ->orWhere('id', $q);
                })
                ->orderBy('nombre')
                ->limit(15)
                ->get(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'curp']);

            return response()->json($pacientes->map(fn ($p) => [
                'id'     => $p->id,
                'nombre' => trim("{$p->nombre} {$p->apellido_paterno} {$p->apellido_materno}"),
                'curp'   => $p->curp,
            ]));
        })->name('buscar-pacientes');

        // Listado y creación
        Route::get('/', [SolicitudEstudioController::class, 'index'])->name('index');
        Route::get('/crear', [SolicitudEstudioController::class, 'create'])
            ->middleware('permission:estudios.crear')->name('create');
        Route::post('/', [SolicitudEstudioController::class, 'store'])
            ->middleware('permission:estudios.crear')->name('store');

        // Archivos
        Route::get('/archivos/{archivo}/ver', [ArchivoEstudioController::class, 'ver'])->name('archivos.ver');
        Route::get('/archivos/{archivo}/descargar', [ArchivoEstudioController::class, 'descargar'])->name('archivos.descargar');
        Route::delete('/archivos/{archivo}', [ArchivoEstudioController::class, 'destroy'])
            ->middleware('permission:estudios.editar')->name('archivos.destroy');

        // Contador para el badge del sidebar (debe ir ANTES de /{solicitud}; si no, esa ruta lo captura y da 404)
        Route::get('/contador-pendientes', function () {
            return response()->json([
                'total' => \App\Models\SolicitudEstudio::whereIn('estado', ['solicitado', 'en_proceso'])->count(),
            ]);
        })->name('contador');

        // Detalle
        Route::get('/{solicitud}', [SolicitudEstudioController::class, 'show'])->name('show');
        Route::patch('/{solicitud}/estado', [SolicitudEstudioController::class, 'updateEstado'])
            ->middleware('permission:estudios.editar')->name('estado');
        Route::post('/{solicitud}/cancelar', [SolicitudEstudioController::class, 'cancelar'])
            ->middleware('permission:estudios.editar')->name('cancelar');
        Route::post('/{solicitud}/archivos', [ArchivoEstudioController::class, 'store'])
            ->middleware('permission:estudios.editar')->name('archivos.store');

    });
    /*
|--------------------------------------------------------------------------
| Rutas de autenticación
|--------------------------------------------------------------------------
*/
require __DIR__.'/auth.php';
