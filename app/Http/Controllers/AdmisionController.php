<?php

namespace App\Http\Controllers;

use App\Models\Admision;
use App\Models\Cama;
use App\Models\Hospital;
use App\Models\Paciente;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use App\Enums\AuditEvent;
use App\Services\AuditoriaService;
use App\Support\FechaDeFiltro;

class AdmisionController extends Controller
{

    public function index(Request $request): View
    {
        $fecha = FechaDeFiltro::leer($request->input('fecha'), today())->format('Y-m-d');
        $filtroEstado = $request->input('estado');
        $buscar = $request->input('buscar');

        // Rango del día en lugar de whereDate(): DATE(columna) impide usar el índice de fecha_hora_llegada.
        $diaInicio = Carbon::parse($fecha)->startOfDay();
        $diaFin = $diaInicio->copy()->endOfDay();

        $query = Admision::with(['paciente', 'medico', 'cama', 'hospitalDerivado'])
            ->whereBetween('fecha_hora_llegada', [$diaInicio, $diaFin])
            ->orderByDesc('fecha_hora_llegada');

        if ($filtroEstado) {
            $query->where('estado', $filtroEstado);
        }

        if ($buscar) {
            $query->where(function ($q) use ($buscar) {
                $q->where('folio', 'like', "%{$buscar}%")
                  ->orWhereHas('paciente', function ($sub) use ($buscar) {
                      $sub->where('nombre', 'like', "%{$buscar}%")
                          ->orWhere('apellido_paterno', 'like', "%{$buscar}%")
                          ->orWhere('curp', 'like', "%{$buscar}%");
                  });
            });
        }

        $admisiones = $query->paginate(20)->withQueryString();

        $disponibilidad = [
            'camas_libres' => Cama::where('estado', 'disponible')->where('activo', true)->count(),
            'camas_ocupadas' => Cama::where('estado', 'ocupada')->count(),
            'medicos_activos' => User::whereHas('roles', fn($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%medic%']))
                ->where('activo', true)->count(),
            'en_espera' => Admision::where('estado', 'en_espera')->whereBetween('fecha_hora_llegada', [$diaInicio, $diaFin])->count(),
        ];

        // Para el modal de nueva admisión: solo el último signo de cada paciente, no todo su historial.
        $pacientesModal = Paciente::with('ultimoSignoVital')->get();

        return view('admisiones.index', compact('admisiones', 'fecha', 'filtroEstado', 'buscar', 'disponibilidad', 'pacientesModal'));
    }

    public function create(): View
{
    $pacientes = Paciente::query()
        ->with(['signosVitales' => function ($q) {
            $q->latest('created_at')->limit(1);
        }])
        ->orderByDesc('id')
        ->limit(200)
        ->get();

    return view('admisiones.create', compact('pacientes'));
}
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'paciente_id' => ['required', 'exists:pacientes,id'],
            'tipo' => ['required', 'in:urgencias,consulta_externa,hospitalizacion,traslado'],
            'triage' => ['nullable', 'in:rojo,naranja,amarillo,verde,azul'],
            'motivo' => ['required', 'string'],
            'diagnostico_presuntivo' => ['nullable', 'string'],
            'notas' => ['nullable', 'string'],
        ]);

        $folio = 'ADM-' . now()->format('Ymd') . '-' . str_pad(
            Admision::whereDate('created_at', today())->count() + 1,
            3, '0', STR_PAD_LEFT
        );

        $admision = Admision::create([
            'paciente_id' => $data['paciente_id'],
            'user_id' => auth()->id(),
            'folio' => $folio,
            'fecha_hora_llegada' => now(),
            'tipo' => $data['tipo'],
            'triage' => $data['triage'] ?? null,
            'motivo' => $data['motivo'],
            'diagnostico_presuntivo' => $data['diagnostico_presuntivo'] ?? null,
            'estado' => 'en_espera',
            'notas' => $data['notas'] ?? null,
        ]);

        return redirect()->route('admisiones.show', $admision)
            ->with('success', 'Paciente admitido. Folio: ' . $folio);
    }

    public function show(Admision $admision): View
    {
        $admision->load(['paciente', 'medico', 'cama', 'hospitalDerivado', 'user']);

        $camasDisponibles = Cama::where('estado', 'disponible')->where('activo', true)->get();

        $medicosDisponibles = User::whereHas('roles', fn($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%medic%']))
            ->where('activo', true)->get();

        $hospitalActual = [
            'lat' => 19.4326,
            'lng' => -99.1332,
            'nombre' => config('app.name', 'HealthNexus'),
        ];

        $hospitales = Hospital::where('activo', true)->get()
            ->map(function ($h) use ($hospitalActual) {
                $h->distancia = $h->distanciaDesde($hospitalActual['lat'], $hospitalActual['lng']);
                return $h;
            })
            ->sortBy('distancia')
            ->values();

        return view('admisiones.show', compact(
            'admision', 'camasDisponibles', 'medicosDisponibles',
            'hospitales', 'hospitalActual'
        ));
    }

    public function asignar(Request $request, Admision $admision): RedirectResponse
{
    $data = $request->validate([
        'cama_id'   => ['required', 'exists:camas,id'],
        'medico_id' => ['required', 'exists:users,id'],
    ]);

    $admision->update([
        'cama_id'   => $data['cama_id'],
        'medico_id' => $data['medico_id'],
        'estado'    => 'hospitalizado',
    ]);

    Cama::find($data['cama_id'])->update(['estado' => 'ocupada']);

    AuditoriaService::registrar(
        AuditEvent::ASIGNACION_CAMA,
        'admisiones',
        "Asignación de cama {$admision->cama->codigo} y médico {$admision->medico->nombre_completo} al folio {$admision->folio}",
        $admision,
        [],
        [
            'cama_id'   => $admision->cama_id,
            'medico_id' => $admision->medico_id,
            'estado'    => $admision->estado,
        ]
    );

    return back()->with('success', 'Paciente hospitalizado correctamente.');
}

   
public function derivar(Request $request, Admision $admision): RedirectResponse|JsonResponse
{
    $data = $request->validate([
        'hospital_derivado_id' => ['required', 'exists:hospitales,id'],
        'motivo_derivacion'    => ['required', 'string'],
    ]);

    $admision->update([
        'hospital_derivado_id' => $data['hospital_derivado_id'],
        'fecha_derivacion'     => now(),
        'motivo_derivacion'    => $data['motivo_derivacion'],
        'estado'               => 'derivado',
    ]);

    AuditoriaService::registrar(
        AuditEvent::DERIVACION,
        'admisiones',
        "Derivación del folio {$admision->folio} al hospital {$admision->hospitalDerivado->nombre}",
        $admision,
        [],
        [
            'hospital_derivado_id' => $admision->hospital_derivado_id,
            'motivo_derivacion'    => $admision->motivo_derivacion,
        ]
    );

    if ($request->wantsJson() || $request->ajax()) {
        return response()->json([
            'ok'       => true,
            'mensaje'  => 'Paciente derivado.',
            'pase_url' => route('admisiones.pase-salida', $admision),
        ]);
    }

    return redirect()->route('admisiones.pase-salida', $admision)
        ->with('success', 'Paciente derivado. Generando pase de salida...');
}

  public function paseSalida(Admision $admision)
{
    $admision->load(['paciente', 'medico', 'hospitalDerivado', 'user']);

    if ($admision->estado !== 'derivado') {
        return back()->with('error', 'El paciente debe estar derivado para generar el pase.');
    }

    $pdf = Pdf::loadView('admisiones.pdf.pase-salida', compact('admision'));
    $pdf->setOption('isRemoteEnabled', true);
    $pdf->setOption('defaultFont', 'DejaVu Sans');
    $pdf->setOption('isHtml5ParserEnabled', true);

    $output = $pdf->output();

    $nombreArchivo = 'pases-salida/pase-' . $admision->folio . '.pdf';
    // Disco privado: el pase solo se descarga por esta ruta, con sesión y permiso (nunca por /storage).
    \Storage::disk('local')->put($nombreArchivo, $output);
    $admision->update(['pase_salida_pdf' => $nombreArchivo]);

    AuditoriaService::registrar(
        AuditEvent::EXPORTACION,
        'admisiones',
        "Generación de pase de salida PDF para el folio {$admision->folio}",
        $admision,
        [],
        [],
        [
            'archivo'      => $nombreArchivo,
            'tamano_bytes' => strlen($output),
            'tipo'         => 'pase_salida_pdf',
        ]
    );

    return response($output, 200, [
        'Content-Type'        => 'application/pdf',
        'Content-Disposition' => 'inline; filename="pase-' . $admision->folio . '.pdf"',
    ]);
}

    public function destroy(Admision $admision): RedirectResponse
    {
        $admision->delete();

        return redirect()->route('admisiones.index')
            ->with('success', 'Admisión eliminada.');
    }

    public function storePacienteRapido(Request $request)
{
    $data = $request->validate([
        'nombre'                => ['required', 'string', 'min:2', 'max:100'],
        'apellido_paterno'      => ['required', 'string', 'min:2', 'max:100'],
        'apellido_materno'      => ['nullable', 'string', 'max:100'],
        'fecha_nacimiento'      => ['required', 'date', 'before:today', 'after:1900-01-01'],
        'sexo'                  => ['required', 'in:hombre,mujer,otro'],
        'telefono_principal'    => ['nullable', 'string', 'max:20'],
        'tipo_sanguineo'        => ['nullable', 'in:A+,A-,B+,B-,AB+,AB-,O+,O-'],
        'alergias'              => ['nullable', 'string', 'max:1000'],
        'enfermedades_cronicas' => ['nullable', 'string', 'max:2000'],
    ]);

    $data = array_merge([
        'apellido_materno'      => 'S/A',
        'alergias'              => 'Se desconoce',
        'enfermedades_cronicas' => 'Se desconoce',
        'nacionalidad'          => 'MEXICANA',
        'estado_civil'          => 'Soltero',
        'ocupacion'             => 'No especificada',
        'responsable_nombre'    => 'No especificado',
        'correo_electronico'    => 'pendiente_' . uniqid() . '@urgencias.local',
        'activo'                => true,
    ], $data);

    try {
        $paciente = Paciente::create($data);
    } catch (\Throwable $e) {
        report($e);
        return response()->json([
            'ok'      => false,
            'message' => 'No se pudo registrar el paciente.',
        ], 500);
    }

    return response()->json([
        'ok'       => true,
        'mensaje'  => 'Paciente registrado.',
        'paciente' => [
            'id'              => $paciente->id,
            'nombre_completo' => $paciente->nombre_completo,
            'triage'          => null,
        ],
    ], 201);
}
}