<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cronograma - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />

    @php
        \Carbon\Carbon::setLocale('es');
        $anterior = $mes->copy()->subMonth()->format('Y-m');
        $siguiente = $mes->copy()->addMonth()->format('Y-m');
        $filtros = request()->only(['tipo', 'estado', 'vista']);
        $estilos = ['programado' => 'bg-yellow-100 text-yellow-800', 'realizado' => 'bg-green-100 text-green-800', 'cancelado' => 'bg-gray-100 text-gray-500'];

        // Todo lo que necesita la ventana de detalle de cada programa
        $fichas = $porDia->flatten(1)->mapWithKeys(fn ($ev) => [$ev->id => [
            'id' => $ev->id, 'titulo' => $ev->titulo, 'tipo' => $ev->tipo_nombre, 'color' => $ev->color, 'icono' => $ev->icono,
            'fecha' => ucfirst($ev->fecha->translatedFormat('l j \d\e F Y')), 'fecha_iso' => $ev->fecha->toDateString(),
            'horario' => $ev->horario, 'hora' => $ev->hora_corta, 'hora_fin' => $ev->hora_fin_corta,
            'cliente' => $ev->cliente?->nombre, 'direccion' => $ev->ubicacion, 'responsable' => $ev->responsable?->name, 'comercial' => $ev->responsableComercial?->name, 'equipo' => $ev->equipo->pluck('name')->merge(collect($ev->equipo_otros ?? [])->map(fn ($n) => $n . ' (externo)'))->values(),
            'origen' => $ev->origen_nombre, 'venta' => $ev->venta?->codigo, 'orden' => $ev->pedido?->codigo, 'notas' => $ev->notas,
            'estado' => $ev->estado, 'atrasado' => $ev->estado === 'programado' && $ev->dias_restantes < 0,
            'reagendaciones' => $ev->reagendaciones, 'fecha_original' => $ev->fecha_original?->format('d/m/Y'), 'motivo' => $ev->motivo_reagenda,
            'tareas' => $ev->tareas->map(fn ($t) => ['titulo' => $t->titulo, 'asignado' => $t->asignado?->name, 'hecha' => $t->estado === 'hecha'])->values(),
            'url_realizar' => route('cronograma.realizar', $ev), 'url_reagendar' => route('cronograma.reagendar', $ev),
            'url_editar' => route('cronograma.edit', $ev), 'url_cancelar' => route('cronograma.cancelar', $ev),
        ]]);
    @endphp

    <div class="md:ml-64 p-4 md:p-8" x-data="programas(@js($fichas), @js(today()->toDateString()))" @keydown.escape.window="cerrar()">
        <x-header title="Programas: instalaciones, entregas y servicios" :subtitle="$programa ? 'Programa y sigue las visitas a clientes' : 'Lo que tienes asignado'" />

        @if(session('success'))
            <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-lg"><i class="fas fa-check-circle mr-2"></i>{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-lg"><i class="fas fa-exclamation-circle mr-2"></i>{{ session('error') }}</div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 max-w-3xl">
            <div class="bg-white rounded-xl shadow-sm border-l-4 border-red-500 p-5">
                <p class="text-sm text-gray-500">Atrasados (pasó la fecha y siguen programados)</p><p class="text-3xl font-bold text-gray-800">{{ $atrasados }}</p>
            </div>
            <div class="bg-white rounded-xl shadow-sm border-l-4 border-blue-500 p-5">
                <p class="text-sm text-gray-500">Próximos 7 días</p><p class="text-3xl font-bold text-gray-800">{{ $estaSemana }}</p>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm p-4 mb-6 flex flex-wrap items-center gap-3">
            <a href="{{ route('cronograma.index', ['mes' => $anterior] + $filtros) }}" class="px-3 py-1.5 border border-gray-300 rounded-lg hover:bg-gray-50" aria-label="Mes anterior"><i class="fas fa-chevron-left"></i></a>
            <h2 class="text-lg font-bold text-gray-800 capitalize min-w-[9rem] text-center">{{ $mes->translatedFormat('F Y') }}</h2>
            <a href="{{ route('cronograma.index', ['mes' => $siguiente] + $filtros) }}" class="px-3 py-1.5 border border-gray-300 rounded-lg hover:bg-gray-50" aria-label="Mes siguiente"><i class="fas fa-chevron-right"></i></a>
            <a href="{{ route('cronograma.index', ['vista' => $vista]) }}" class="text-sm text-blue-700 hover:underline">Hoy</a>
            <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm" role="group" aria-label="Vista">
                <a href="{{ route('cronograma.index', array_merge($filtros, ['mes' => $mes->format('Y-m'), 'vista' => 'lista'])) }}" class="px-3 py-1.5 {{ $vista === 'lista' ? 'bg-blue-900 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}"><i class="fas fa-list mr-1"></i>Lista</a>
                <a href="{{ route('cronograma.index', array_merge($filtros, ['mes' => $mes->format('Y-m'), 'vista' => 'calendario'])) }}" class="px-3 py-1.5 border-l border-gray-300 {{ $vista === 'calendario' ? 'bg-blue-900 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}"><i class="fas fa-calendar-days mr-1"></i>Calendario</a>
            </div>

            <form method="GET" class="flex flex-wrap items-center gap-2 ml-auto">
                <input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}">
                <input type="hidden" name="vista" value="{{ $vista }}">
                <select name="tipo" aria-label="Tipo" class="py-1.5 px-2 text-sm border border-gray-300 rounded-lg bg-white">
                    <option value="">Todos los tipos</option>
                    @foreach($tipos as $t)<option value="{{ $t->clave }}" {{ request('tipo') === $t->clave ? 'selected' : '' }}>{{ $t->nombre }}</option>@endforeach
                </select>
                <select name="estado" aria-label="Estado" class="py-1.5 px-2 text-sm border border-gray-300 rounded-lg bg-white">
                    <option value="">Todos los estados</option>
                    @foreach(['programado' => 'Programado', 'realizado' => 'Realizado', 'cancelado' => 'Cancelado'] as $k => $v)<option value="{{ $k }}" {{ request('estado') === $k ? 'selected' : '' }}>{{ $v }}</option>@endforeach
                </select>
                <button type="submit" class="text-sm font-semibold text-blue-700 border border-blue-300 hover:bg-blue-50 rounded-lg px-3 py-1.5">Filtrar</button>
            </form>
            @if($programa)
                <a href="{{ route('cronograma.create') }}" class="bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 px-4 rounded-lg text-sm"><i class="fas fa-plus mr-2"></i>Programar</a>
                @if(in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true))
                    <a href="{{ route('cronograma.opciones') }}" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-semibold py-2 px-3 rounded-lg text-sm" title="Añadir o quitar tipos de programa, colores y relaciones"><i class="fas fa-sliders mr-1"></i>Tipos y relaciones</a>
                @endif
            @endif
        </div>

        {{-- Leyenda de colores --}}
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mb-4 text-xs text-gray-700" data-leyenda>
            @foreach($tipos->where('activo', true) as $t)
                <span class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded" style="background: {{ $t->color }}"></span>{{ $t->nombre }}</span>
            @endforeach
            <span class="inline-flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded" style="background: {{ \App\Models\CronogramaOpcion::COLOR_FERIADO }}"></span>Feriado</span>
        </div>

        @if($programa && $ventasPorProgramar->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm mb-6 max-w-4xl" x-data="{ abierto: true }" data-ventas-por-programar>
                <button type="button" @click="abierto = !abierto" class="w-full px-5 py-3 flex items-center justify-between text-left">
                    <span class="text-sm font-bold text-gray-800"><i class="fas fa-cart-shopping mr-2 text-blue-700"></i>Ventas por programar <span class="ml-1 text-xs font-semibold bg-yellow-100 text-yellow-800 px-2 py-0.5 rounded-full">{{ $ventasPorProgramar->count() }}</span></span>
                    <i class="fas fa-chevron-down text-gray-400 text-xs" :class="abierto ? 'rotate-180' : ''"></i>
                </button>
                <div x-show="abierto" class="divide-y divide-gray-100 border-t border-gray-100 max-h-72 overflow-y-auto">
                    @foreach($ventasPorProgramar as $vt)
                        <div class="px-5 py-2.5 flex items-center justify-between gap-3">
                            <div class="min-w-0 text-sm">
                                <a href="{{ route('ventas.show', $vt->id) }}" class="font-semibold text-blue-700 hover:underline">{{ $vt->codigo }}</a>
                                <span class="text-gray-600">· {{ $vt->cliente?->nombre ?? 'Sin cliente' }}</span>
                                <span class="text-xs text-gray-400">· {{ \Carbon\Carbon::parse($vt->fecha)->format('d/m/Y') }}</span>
                            </div>
                            <a href="{{ route('cronograma.create', ['venta_id' => $vt->id]) }}" class="shrink-0 text-xs font-semibold text-blue-700 border border-blue-300 hover:bg-blue-50 rounded-lg px-2.5 py-1"><i class="fas fa-calendar-plus mr-1"></i>Programar instalación</a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($vista === 'calendario')
            @php
                $primero = $mes->copy()->startOfMonth();
                $desfase = $primero->dayOfWeekIso - 1;
                $diasMes = $mes->daysInMonth;
                $celdas = (int) (ceil(($desfase + $diasMes) / 7) * 7);
            @endphp
            <div class="bg-white rounded-xl shadow-sm overflow-x-auto" data-calendario>
                <div class="min-w-[64rem]">
                    <div class="grid grid-cols-7 bg-gray-50 border-b border-gray-200 text-sm font-bold text-gray-700 text-center">
                        @foreach(['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'] as $dn)<div class="py-2.5">{{ $dn }}</div>@endforeach
                    </div>
                    <div class="grid grid-cols-7">
                        @for($i = 0; $i < $celdas; $i++)
                            @php
                                $n = $i - $desfase + 1;
                                $dentro = $n >= 1 && $n <= $diasMes;
                                $dia = $dentro ? $primero->copy()->addDays($n - 1) : null;
                                $delDia = $dia ? ($porDia[$dia->format('Y-m-d')] ?? collect()) : collect();
                                $feriadoDia = $dia ? ($feriados[$dia->format('Y-m-d')] ?? collect())->first() : null;
                            @endphp
                            <div class="group min-h-[11rem] border-b border-r border-gray-200 p-1.5 {{ $dentro ? '' : 'bg-gray-50' }}" @if($feriadoDia) style="background: {{ \App\Models\CronogramaOpcion::COLOR_FERIADO }}33" @endif>
                                @if($dentro)
                                    <div class="flex items-start justify-between gap-1 mb-1.5">
                                        <span class="text-sm {{ $dia->isToday() ? 'inline-flex items-center justify-center w-6 h-6 rounded-full bg-blue-900 text-white font-bold' : 'font-semibold text-gray-600' }}">{{ $n }}</span>
                                        @if($feriadoDia)<span class="text-[10px] leading-tight font-semibold text-red-800 text-right truncate" title="Feriado: {{ $feriadoDia->nombre }}">{{ $feriadoDia->nombre }}</span>@endif
                                        @if($programa && !$feriadoDia)<a href="{{ route('cronograma.create', ['fecha' => $dia->toDateString()]) }}" class="opacity-0 group-hover:opacity-100 text-xs text-blue-700 hover:bg-blue-50 rounded px-1.5" title="Programar este día"><i class="fas fa-plus"></i></a>@endif
                                    </div>
                                    @foreach($delDia as $ev)
                                        @php $atras = $ev->estado === 'programado' && $ev->dias_restantes < 0; @endphp
                                        <button type="button" @click="abrir({{ $ev->id }})" data-programa="{{ $ev->id }}"
                                                class="block w-full text-left text-[11px] leading-snug rounded-md px-2 py-1.5 mb-1.5 shadow-sm border-l-4 hover:brightness-95 {{ $ev->estado !== 'programado' ? 'opacity-60' : '' }}"
                                                style="background: {{ $ev->color }}55; border-color: {{ $ev->color }}">
                                            <span class="block font-bold text-gray-900 {{ $ev->estado !== 'programado' ? 'line-through' : '' }}">
                                                <i class="fas {{ $ev->icono }} mr-0.5"></i>@if($ev->horario){{ $ev->horario }} · @endif{{ $ev->titulo }}
                                            </span>
                                            @if($ev->cliente)<span class="block text-gray-700 truncate"><i class="fas fa-user mr-0.5 text-gray-500"></i>{{ $ev->cliente->nombre }}</span>@endif
                                            <span class="block text-gray-600 truncate"><i class="fas fa-user-gear mr-0.5 text-gray-500"></i>{{ $ev->responsables()->pluck('name')->implode(' · ') ?: 'sin asignar' }}</span>
                                            @if($ev->ubicacion)<span class="block text-gray-500 truncate"><i class="fas fa-location-dot mr-0.5"></i>{{ $ev->ubicacion }}</span>@endif
                                            @if($atras)<span class="inline-block mt-0.5 text-[10px] font-bold text-red-700">ATRASADO</span>@endif
                                            @if($ev->reagendaciones)<span class="inline-block mt-0.5 text-[10px] font-semibold text-amber-800"><i class="fas fa-rotate"></i> reagendado</span>@endif
                                        </button>
                                    @endforeach
                                @endif
                            </div>
                        @endfor
                    </div>
                </div>
            </div>
            @if($porDia->isEmpty())<p class="text-center text-gray-500 mt-4 text-sm">No hay programas en {{ $mes->translatedFormat('F Y') }}.</p>@endif
        @else
        <div class="max-w-5xl space-y-4">
            @forelse($porDia as $dia => $eventos)
                @php $fecha = \Carbon\Carbon::parse($dia); @endphp
                <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                    <div class="px-5 py-2.5 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                        <h3 class="text-sm font-bold text-gray-700">{{ ucfirst($fecha->translatedFormat('l j \d\e F')) }}</h3>
                        @if($fecha->isToday())<span class="text-xs font-semibold bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full">Hoy</span>@endif
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach($eventos as $ev)
                            @php $atras = $ev->estado === 'programado' && $ev->dias_restantes < 0; @endphp
                            <div class="px-5 py-4 flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-800">
                                        <span class="inline-block w-3 h-3 rounded mr-1 align-middle" style="background: {{ $ev->color }}"></span><i class="fas {{ $ev->icono }} mr-1 text-gray-600"></i>
                                        {{ $ev->titulo }}
                                        @if($ev->horario)<span class="font-normal text-gray-500">· {{ $ev->horario }}</span>@endif
                                    </p>
                                    <p class="text-xs text-gray-500 mt-0.5">
                                        {{ $ev->tipo_nombre }}@if($ev->origen_nombre) · {{ $ev->origen_nombre }}@endif
                                        @if($ev->cliente) · {{ $ev->cliente->nombre }}@endif
                                        @if($ev->ubicacion) · {{ $ev->ubicacion }}@endif
                                    </p>
                                    <p class="text-xs text-gray-500">
                                        Área Operativa: {{ $ev->responsable?->name ?? 'sin asignar' }} · Proyectos Comerciales: {{ $ev->responsableComercial?->name ?? 'sin asignar' }}
                                        @if($ev->pedido) · Orden <a href="{{ route('pedidos.show', $ev->pedido) }}" class="text-blue-600 hover:underline">{{ $ev->pedido->codigo }}</a>@endif
                                        @if($ev->venta && $programa) · Venta <a href="{{ route('ventas.show', $ev->venta->id) }}" class="text-blue-600 hover:underline">{{ $ev->venta->codigo }}</a>@elseif($ev->venta) · Venta {{ $ev->venta->codigo }}@endif
                                    </p>
                                    @if($ev->notas)<p class="text-xs text-gray-600 mt-1">{{ $ev->notas }}</p>@endif
                                    @if($ev->reagendaciones)<p class="text-xs text-amber-700 mt-1"><i class="fas fa-rotate mr-1"></i>Reagendado {{ $ev->reagendaciones }} vez/veces (fecha original {{ $ev->fecha_original?->format('d/m/Y') }})@if($ev->motivo_reagenda) · {{ $ev->motivo_reagenda }}@endif</p>@endif
                                    @if($ev->tareas->isNotEmpty())
                                        <ul class="mt-1.5 space-y-0.5">
                                            @foreach($ev->tareas as $tarea)
                                                <li class="text-xs text-violet-700"><i class="fas {{ $tarea->estado === 'hecha' ? 'fa-circle-check' : 'fa-list-check' }} mr-1"></i><a href="{{ route('tareas.index', ['fecha' => $tarea->fecha->toDateString()]) }}" class="hover:underline {{ $tarea->estado === 'hecha' ? 'line-through text-gray-400' : '' }}">{{ $tarea->titulo }}</a> <span class="text-gray-400">· {{ $tarea->asignado?->name }}</span></li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                                <div class="flex flex-col items-end gap-2">
                                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full {{ $estilos[$ev->estado] }}">{{ ucfirst($ev->estado) }}@if($atras) · atrasado @endif</span>
                                    @if($ev->estado === 'programado')
                                        <div class="flex items-center gap-2">
                                            <button type="button" @click="abrir({{ $ev->id }}, true)" class="text-xs font-semibold text-amber-700 border border-amber-300 hover:bg-amber-50 rounded-lg px-2.5 py-1"><i class="fas fa-rotate mr-1"></i>Reagendar</button>
                                            <form method="POST" action="{{ route('cronograma.realizar', $ev) }}" data-confirm="¿Marcar como realizado «{{ $ev->titulo }}»?">
                                                @csrf
                                                <button type="submit" class="text-xs font-semibold text-green-700 border border-green-300 hover:bg-green-50 rounded-lg px-2.5 py-1"><i class="fas fa-check mr-1"></i>Realizado</button>
                                            </form>
                                            @if($programa)
                                                <a href="{{ route('cronograma.edit', $ev) }}" class="text-xs text-blue-700 hover:underline">Editar</a>
                                                <form method="POST" action="{{ route('cronograma.cancelar', $ev) }}" data-confirm="¿Cancelar «{{ $ev->titulo }}»?">
                                                    @csrf
                                                    <button type="submit" class="text-xs text-red-600 hover:underline">Cancelar</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl shadow-sm px-6 py-12 text-center text-gray-500">No hay programas en {{ $mes->translatedFormat('F Y') }}.</div>
            @endforelse
        </div>
        @endif

        {{-- Detalle del programa --}}
        <div x-show="ficha" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50" @click.self="cerrar()" data-detalle-programa>
            <div class="bg-white rounded-xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto" x-show="ficha">
                <template x-if="ficha">
                    <div>
                        <div class="px-5 py-3 rounded-t-xl flex items-start justify-between gap-3" :style="`background: ${ficha.color}66; border-bottom: 3px solid ${ficha.color}`">
                            <div>
                                <p class="text-xs font-semibold text-gray-700"><i class="fas" :class="ficha.icono"></i> <span x-text="ficha.tipo"></span><span x-show="ficha.origen" x-text="' · ' + ficha.origen"></span></p>
                                <h3 class="text-lg font-bold text-gray-900" x-text="ficha.titulo"></h3>
                            </div>
                            <button type="button" @click="cerrar()" class="text-gray-600 hover:text-gray-900 text-xl leading-none" aria-label="Cerrar">&times;</button>
                        </div>
                        <dl class="px-5 py-4 text-sm space-y-1.5">
                            <div><dt class="inline font-semibold text-gray-600">Fecha: </dt><dd class="inline" x-text="ficha.fecha"></dd></div>
                            <div x-show="ficha.horario"><dt class="inline font-semibold text-gray-600">Horario: </dt><dd class="inline" x-text="ficha.horario"></dd></div>
                            <div x-show="ficha.cliente"><dt class="inline font-semibold text-gray-600">Cliente: </dt><dd class="inline" x-text="ficha.cliente"></dd></div>
                            <div x-show="ficha.direccion"><dt class="inline font-semibold text-gray-600">Dirección: </dt><dd class="inline" x-text="ficha.direccion"></dd></div>
                            <div><dt class="inline font-semibold text-gray-600">Área Operativa: </dt><dd class="inline" x-text="ficha.responsable || 'sin asignar'"></dd></div>
                            <div><dt class="inline font-semibold text-gray-600">Proyectos Comerciales: </dt><dd class="inline" x-text="ficha.comercial || 'sin asignar'"></dd></div>
                            <div x-show="ficha.equipo && ficha.equipo.length"><dt class="inline font-semibold text-gray-600">A su cargo: </dt><dd class="inline" x-text="(ficha.equipo || []).join(', ')"></dd></div>
                            <div x-show="ficha.venta || ficha.orden"><dt class="inline font-semibold text-gray-600">Relacionado: </dt><dd class="inline" x-text="[ficha.venta ? 'Venta ' + ficha.venta : '', ficha.orden ? 'Orden ' + ficha.orden : ''].filter(Boolean).join(' · ')"></dd></div>
                            <div x-show="ficha.notas"><dt class="inline font-semibold text-gray-600">Notas: </dt><dd class="inline whitespace-pre-line" x-text="ficha.notas"></dd></div>
                            <div><dt class="inline font-semibold text-gray-600">Estado: </dt><dd class="inline capitalize" x-text="ficha.estado"></dd><span x-show="ficha.atrasado" class="ml-1 text-xs font-bold text-red-700">· ATRASADO</span></div>
                            <p x-show="ficha.reagendaciones > 0" class="text-xs text-amber-700"><i class="fas fa-rotate"></i> Reagendado <span x-text="ficha.reagendaciones"></span> vez/veces; fecha original <span x-text="ficha.fecha_original"></span><span x-show="ficha.motivo" x-text="' · ' + ficha.motivo"></span></p>
                            <ul x-show="ficha.tareas.length" class="pt-1 space-y-0.5">
                                <template x-for="t in ficha.tareas" :key="t.titulo"><li class="text-xs text-violet-700"><i class="fas fa-list-check mr-1"></i><span :class="t.hecha ? 'line-through text-gray-400' : ''" x-text="t.titulo"></span> <span class="text-gray-400" x-text="t.asignado ? '· ' + t.asignado : ''"></span></li></template>
                            </ul>
                        </dl>

                        <div x-show="ficha.estado === 'programado'" class="px-5 pb-5 space-y-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" :action="ficha.url_realizar" data-confirm="¿Marcar este programa como realizado?">
                                    @csrf
                                    <button type="submit" class="text-sm font-semibold text-green-700 border border-green-300 hover:bg-green-50 rounded-lg px-3 py-1.5"><i class="fas fa-check mr-1"></i>Realizado</button>
                                </form>
                                <button type="button" @click="reagendando = !reagendando" class="text-sm font-semibold text-amber-700 border border-amber-300 hover:bg-amber-50 rounded-lg px-3 py-1.5"><i class="fas fa-rotate mr-1"></i>Reagendar</button>
                                @if($programa)
                                    <a :href="ficha.url_editar" class="text-sm text-blue-700 hover:underline px-2">Editar</a>
                                    <form method="POST" :action="ficha.url_cancelar" data-confirm="¿Cancelar este programa?" class="ml-auto">
                                        @csrf
                                        <button type="submit" class="text-sm text-red-600 hover:underline">Cancelar programa</button>
                                    </form>
                                @endif
                            </div>
                            <form x-show="reagendando" x-cloak method="POST" :action="ficha.url_reagendar" class="grid grid-cols-3 gap-2 p-3 rounded-lg bg-amber-50 border border-amber-200" data-form-reagendar>
                                @csrf
                                <p class="col-span-3 text-xs text-amber-900">¿No se pudo terminar? Elija el nuevo día; los responsables reciben un aviso.</p>
                                <label class="col-span-3 text-xs font-medium text-gray-700">Nuevo día
                                    <input type="date" name="fecha" required :min="hoy" :value="ficha.fecha_iso" class="mt-1 w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white"></label>
                                <label class="col-span-3 sm:col-span-1 text-xs font-medium text-gray-700">Inicio
                                    <input type="time" name="hora" :value="ficha.hora" class="mt-1 w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white"></label>
                                <label class="col-span-3 sm:col-span-1 text-xs font-medium text-gray-700">Fin
                                    <input type="time" name="hora_fin" :value="ficha.hora_fin" class="mt-1 w-full px-2 py-1.5 border border-gray-300 rounded-lg text-sm bg-white"></label>
                                <div class="hidden sm:block"></div>
                                <label class="col-span-3 text-xs font-medium text-gray-700">Motivo (opcional)
                                    <input type="text" name="motivo" maxlength="255" placeholder="Ej.: lluvia, falta de material…" class="mt-1 w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm bg-white"></label>
                                <div class="col-span-3 flex justify-end"><button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg px-4 py-1.5">Reagendar</button></div>
                            </form>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <script>
        function programas(fichas, hoy) {
            return {
                fichas, hoy, ficha: null, reagendando: false,
                abrir(id, reagendar = false) { this.ficha = this.fichas[id] || null; this.reagendando = reagendar; },
                cerrar() { this.ficha = null; this.reagendando = false; },
            };
        }
    </script>
</body>
</html>
