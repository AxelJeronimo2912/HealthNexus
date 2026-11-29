<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-bold text-2xl text-slate-800 tracking-tight">
                Citas del {{ $fecha->format('d/m/Y') }}
            </h2>
            <div class="flex items-center gap-3">
                @can('agenda.crear')
                    <a href="{{ route('agenda.create', ['fecha' => $fecha->format('Y-m-d')]) }}"
                        class="bg-gradient-to-r from-accent-600 to-brand-600 hover:from-accent-700 hover:to-brand-700 text-white px-4 py-2 rounded-xl text-sm font-semibold flex items-center shadow-md shadow-accent-500/10 transition-all">
                        <x-heroicon-o-plus class="w-4 h-4 mr-1.5 stroke-2" />
                        Nueva Cita
                    </a>
                @endcan
                <a href="{{ route('citas.reporte-pdf', ['fecha' => $fecha->format('Y-m-d')]) }}"
                    class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-xl text-sm font-semibold flex items-center shadow-sm transition-all">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Exportar PDF
                </a>
                <button type="button" onclick="abrirModalHistorial()"
                    class="bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-4 py-2 rounded-xl text-sm font-semibold flex items-center shadow-sm transition-all">
                    <x-heroicon-o-clock class="w-4 h-4 mr-1.5 stroke-2" />
                    Historial
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-8 max-w-7xl mx-auto sm:px-6 lg:px-8">

        {{-- Navegación de fecha --}}
        <div
            class="flex justify-between items-center mb-6 bg-white p-4 rounded-2xl ring-1 ring-slate-200/70 shadow-card">
            <a href="{{ route('citas.index', ['fecha' => $fecha->copy()->subDay()->format('Y-m-d')]) }}"
                class="px-3.5 py-2 bg-slate-50 hover:bg-accent-50 hover:text-accent-700 rounded-xl text-xs font-semibold text-slate-600 transition-all">
                ← Día anterior
            </a>

            <div class="text-center">
                <p class="text-base font-extrabold text-slate-900">
                    {{ ucfirst($fecha->locale('es')->translatedFormat('l d \d\e F \d\e Y')) }}
                </p>
                <div class="flex gap-3 justify-center mt-1">
                    <a href="{{ route('citas.index', ['fecha' => today()->format('Y-m-d')]) }}"
                        class="text-xs font-semibold text-accent-600 hover:text-accent-800 transition-colors">Hoy</a>
                    <span class="text-slate-300 text-xs">•</span>
                    <a href="{{ route('agenda.index', ['fecha' => $fecha->format('Y-m-d')]) }}"
                        class="text-xs font-semibold text-accent-600 hover:text-accent-800 transition-colors">Ver
                        semana</a>
                </div>
            </div>

            <a href="{{ route('citas.index', ['fecha' => $fecha->copy()->addDay()->format('Y-m-d')]) }}"
                class="px-3.5 py-2 bg-slate-50 hover:bg-accent-50 hover:text-accent-700 rounded-xl text-xs font-semibold text-slate-600 transition-all">
                Día siguiente →
            </a>
        </div>

        {{-- Estadísticas --}}
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-6">
            <div class="bg-slate-900 text-white p-4 rounded-2xl shadow-sm border border-slate-800">
                <p class="text-xs font-bold tracking-widest text-slate-400 uppercase">Total</p>
                <p class="text-2xl font-black text-white mt-1">{{ $stats['total'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl ring-1 ring-slate-200/70 shadow-card">
                <p class="text-xs font-bold tracking-widest text-slate-400 uppercase">Programadas</p>
                <p class="text-2xl font-black text-blue-600 mt-1">{{ $stats['programadas'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl ring-1 ring-slate-200/70 shadow-card">
                <p class="text-xs font-bold tracking-widest text-slate-400 uppercase">Confirmadas</p>
                <p class="text-2xl font-black text-accent-600 mt-1">{{ $stats['confirmadas'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl ring-1 ring-slate-200/70 shadow-card">
                <p class="text-xs font-bold tracking-widest text-slate-400 uppercase">Atendidas</p>
                <p class="text-2xl font-black text-emerald-600 mt-1">{{ $stats['atendidas'] }}</p>
            </div>
            <div class="bg-white p-4 rounded-2xl ring-1 ring-slate-200/70 shadow-card">
                <p class="text-xs font-bold tracking-widest text-slate-400 uppercase">Canceladas</p>
                <p class="text-2xl font-black text-rose-600 mt-1">{{ $stats['canceladas'] }}</p>
            </div>
        </div>

        {{-- Listado de citas --}}
        <div class="bg-white ring-1 ring-slate-200/70 shadow-card rounded-2xl overflow-hidden">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-slate-50/70">
                    <tr>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Hora</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Paciente</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Triage</th>
                        @if (auth()->user()->hasRole('administrador'))
                            <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                                Médico</th>
                        @endif
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Duración</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Estado</th>
                        <th class="px-5 py-3.5 text-right text-xs font-bold text-slate-400 uppercase tracking-wider">
                            Acciones</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-slate-100">
                    @forelse ($citas as $cita)
                        <tr class="hover:bg-slate-50/60 transition-colors">
                            <td class="px-5 py-4 text-sm font-extrabold text-slate-900">
                                {{ $cita->fecha_hora->format('H:i') }}
                            </td>
                            <td class="px-5 py-4 text-sm font-semibold text-slate-800">
                                {{ $cita->paciente->nombre_completo ?? 'Paciente eliminado' }}
                            </td>
                            <td class="px-5 py-4 text-sm">
                                @if ($cita->triage_al_momento)
                                    @php
                                        $color = match ($cita->triage_al_momento) {
                                            'rojo' => 'bg-rose-100 text-rose-800 font-bold',
                                            'naranja' => 'bg-amber-100 text-amber-900 font-bold',
                                            'amarillo' => 'bg-yellow-100 text-yellow-900 font-semibold',
                                            'verde' => 'bg-emerald-100 text-emerald-800 font-semibold',
                                            'azul' => 'bg-sky-100 text-sky-800 font-semibold',
                                            default => 'bg-slate-100 text-slate-700',
                                        };
                                    @endphp
                                    <span class="px-2.5 py-1 rounded-full text-xs {{ $color }}">
                                        {{ ucfirst($cita->triage_al_momento) }}
                                    </span>
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            @if (auth()->user()->hasRole('administrador'))
                                <td class="px-5 py-4 text-sm text-slate-600 font-medium">
                                    {{ $cita->medico->nombre_completo ?? '—' }}
                                </td>
                            @endif
                            <td class="px-5 py-4 text-sm text-slate-500">{{ $cita->duracion_minutos }} min</td>
                            <td class="px-5 py-4 text-sm">
                                <span
                                    class="px-2.5 py-1 rounded-full text-xs font-semibold shadow-sm {{ $cita->estado_color }}">
                                    {{ $cita->estado_label }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right text-sm">
                                <a href="{{ route('citas.show', $cita) }}"
                                    class="inline-flex items-center px-3 py-1.5 bg-accent-50 hover:bg-accent-600 text-accent-700 hover:text-white rounded-lg font-bold text-xs transition-all">
                                    Ver detalle
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->hasRole('administrador') ? 7 : 6 }}"
                                class="px-5 py-10 text-center text-slate-400 text-sm">
                                No hay citas registradas para este día.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Contenedor del modal de historial (se carga por AJAX) --}}
    <div id="modal-historial"
        class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-sm overflow-y-auto overflow-x-hidden">
        <div class="flex min-h-screen items-center justify-center p-4 sm:p-6">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl overflow-hidden relative">
                <div id="modal-historial-content">
                    <div class="p-10 text-center text-slate-400">Cargando historial...</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // ---------- MODAL HISTORIAL: ABRIR / CERRAR ----------
        function abrirModalHistorial() {
            const modal = document.getElementById('modal-historial');
            modal.classList.remove('hidden');

            // Efecto de carga inicial
            document.getElementById('modal-historial-content').innerHTML =
                '<div class="p-10 text-center text-slate-400"><svg class="animate-spin h-6 w-6 mx-auto text-brand-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg></div>';

            // Petición sin cabecera AJAX para obtener el HTML completo del modal (incluyendo filtros)
            fetch('{{ route('citas.historial') }}')
                .then(r => r.text())
                .then(html => {
                    document.getElementById('modal-historial-content').innerHTML = html;
                })
                .catch(() => {
                    document.getElementById('modal-historial-content').innerHTML =
                        '<div class="p-6 text-rose-600 font-bold text-center">Error al cargar el historial.</div>';
                });
        }

        function cerrarModalHistorial() {
            document.getElementById('modal-historial').classList.add('hidden');
        }

        document.getElementById('modal-historial').addEventListener('click', function(e) {
            if (e.target === this || e.target.parentElement === this) cerrarModalHistorial();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModalHistorial();
        });

        // ---------- FILTRADO EN TIEMPO REAL DEL HISTORIAL ----------
        let timeoutHistorial;

        // Escuchamos lo que se escribe en el input de búsqueda
        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === 'filtro-buscar') {
                clearTimeout(timeoutHistorial);
                timeoutHistorial = setTimeout(() => filtrarHistorial(), 300);
            }
        });

        // Escuchamos cambios en los SELECTs (Estado y Médico)
        document.addEventListener('change', function(e) {
            if (e.target && (e.target.id === 'filtro-estado' || e.target.id === 'filtro-medico')) {
                filtrarHistorial();
            }
        });

        function filtrarHistorial() {
            const inputBuscar = document.getElementById('filtro-buscar');
            const selectEstado = document.getElementById('filtro-estado');
            const selectMedico = document.getElementById('filtro-medico');
            const contenedorResultados = document.getElementById('resultados-historial');
            const btnLimpiar = document.getElementById('contenedor-btn-limpiar');

            if (!inputBuscar || !selectEstado || !contenedorResultados) return;

            const buscar = inputBuscar.value;
            const estado = selectEstado.value;
            const medicoId = selectMedico ? selectMedico.value : '';

            const url = new URL('{{ route('citas.historial') }}');

            if (buscar) url.searchParams.set('buscar', buscar);
            if (estado) url.searchParams.set('estado', estado);
            if (medicoId) url.searchParams.set('medico_id', medicoId);

            // Mostrar u ocultar el botón de limpiar
            if (buscar || estado || medicoId) {
                btnLimpiar.classList.remove('hidden');
            } else {
                btnLimpiar.classList.add('hidden');
            }

            contenedorResultados.style.opacity = '0.3';

            fetch(url.toString(), {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(response => response.text())
                .then(html => {
                    contenedorResultados.innerHTML = html;
                    contenedorResultados.style.opacity = '1';
                })
                .catch(error => {
                    console.error('Error al filtrar:', error);
                    contenedorResultados.style.opacity = '1';
                });
        }

        window.limpiarFiltrosHistorial = function() {
            const inputBuscar = document.getElementById('filtro-buscar');
            const selectEstado = document.getElementById('filtro-estado');
            const selectMedico = document.getElementById('filtro-medico'); // 👈 NUEVO

            if (inputBuscar) inputBuscar.value = '';
            if (selectEstado) selectEstado.value = '';
            if (selectMedico) selectMedico.value = ''; // 👈 NUEVO

            filtrarHistorial();
        };
    </script>
</x-app-layout>
