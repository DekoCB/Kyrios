{{-- Calendario de cumpleaños para los dashboards: equipo (rosa) y clientes (ámbar). Navega por mes con ?cumple=AAAA-MM y se filtra con ?cumple_ver=equipo|clientes. Al abrirse también genera los avisos pendientes. --}}
@php
    $svc = app(\App\Services\CumpleanosService::class);
    try { $svc->avisar(); } catch (\Throwable $e) { report($e); }

    $veClientes = in_array(auth()->user()->role?->nombre, \App\Services\CumpleanosService::ROLES_VEN_CLIENTES, true);
    $ver = request('cumple_ver');
    $ver = $veClientes ? (in_array($ver, ['equipo', 'clientes'], true) ? $ver : 'todos') : 'equipo';
    $tipo = $ver === 'todos' ? null : $ver;

    try { $ref = \Carbon\Carbon::createFromFormat('Y-m', (string) request('cumple', today()->format('Y-m')))->startOfMonth(); } catch (\Throwable $e) { $ref = today()->startOfMonth(); }
    $porDia = $svc->delMes($ref->year, $ref->month, $tipo);
    $proximos = $svc->proximos(7, $tipo);
    $primerDia = (int) $ref->copy()->startOfMonth()->isoWeekday(); // 1 = lunes
    $diasMes = $ref->daysInMonth;
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $enlace = fn ($f) => request()->fullUrlWithQuery(['cumple' => $f->format('Y-m')]);
    $enlaceVer = fn ($v) => request()->fullUrlWithQuery(['cumple_ver' => $v === 'todos' ? null : $v]);
    // Pulsar un día permite añadir una actividad del cronograma (Administración y Logística) o un cumpleaños (Administración)
    $rolActual = auth()->user()->role?->nombre;
    $puedeActividad = in_array($rolActual, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::LOGISTICA], true);
    $puedeCumple = $rolActual === \App\Models\Role::ADMINISTRACION;
    $puedeAgregar = $puedeActividad || $puedeCumple;
    // Las actividades del cronograma del mes (Operaciones solo ve las suyas)
    $eventosPorDia = [];
    if (in_array($rolActual, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::LOGISTICA, \App\Models\Role::OPERACIONES], true)) {
        $eventosPorDia = \App\Models\CronogramaEvento::where('estado', 'programado')
            ->whereBetween('fecha', [$ref->copy()->startOfMonth(), $ref->copy()->endOfMonth()])
            ->when($rolActual === \App\Models\Role::OPERACIONES, fn ($q) => $q->where('responsable_id', auth()->id()))
            ->orderBy('hora')->get(['id', 'tipo', 'titulo', 'fecha', 'hora'])->groupBy(fn ($e) => $e->fecha->day)->all();
    }
    $color = fn ($p) => $p['tipo'] === 'clientes' ? ['text-amber-700', 'bg-amber-100', 'fa-user-tie'] : ['text-pink-700', 'bg-pink-100', 'fa-cake-candles'];
@endphp
<section class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 mb-6" data-cumpleanos
    @if($puedeAgregar) x-data="{ abierto: false, fecha: '', etiqueta: '', tab: '{{ $puedeActividad ? 'actividad' : 'cumple' }}', abrir(f, e) { this.fecha = f; this.etiqueta = e; this.abierto = true; } }" @keydown.escape.window="abierto = false" @endif>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="font-semibold text-gray-900"><i class="fas fa-cake-candles text-pink-500 mr-2"></i>Cumpleaños</h2>
        @if($veClientes)
            <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm" role="group" aria-label="Qué cumpleaños mostrar">
                @foreach(['todos' => 'Todos', 'equipo' => 'Equipo', 'clientes' => 'Clientes'] as $clave => $texto)
                    <a href="{{ $enlaceVer($clave) }}" class="px-3 py-1.5 {{ $ver === $clave ? 'bg-blue-700 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}">{{ $texto }}</a>
                @endforeach
            </div>
        @endif
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ $enlace($ref->copy()->subMonth()) }}" class="px-2 py-1 rounded border border-gray-300 hover:bg-gray-50" title="Mes anterior"><i class="fas fa-chevron-left"></i></a>
            <span class="font-medium text-gray-800 w-36 text-center capitalize">{{ $meses[$ref->month] }} {{ $ref->year }}</span>
            <a href="{{ $enlace($ref->copy()->addMonth()) }}" class="px-2 py-1 rounded border border-gray-300 hover:bg-gray-50" title="Mes siguiente"><i class="fas fa-chevron-right"></i></a>
            @if(!$ref->isSameMonth(today()))<a href="{{ $enlace(today()) }}" class="text-blue-700 hover:underline ml-1">Hoy</a>@endif
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2">
            <div class="grid grid-cols-7 text-center text-xs text-gray-400 uppercase mb-1">
                @foreach(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d)<div>{{ $d }}</div>@endforeach
            </div>
            <div class="grid grid-cols-7 gap-1">
                @for($i = 1; $i < $primerDia; $i++)<div></div>@endfor
                @for($dia = 1; $dia <= $diasMes; $dia++)
                    @php
                        $hay = $porDia[$dia] ?? [];
                        $esHoy = $ref->copy()->day($dia)->isToday();
                        $hayCli = collect($hay)->contains('tipo', 'clientes');
                        $hayEq = collect($hay)->contains('tipo', 'equipo');
                        $fechaDia = $ref->copy()->day($dia)->toDateString();
                        $evDia = $eventosPorDia[$dia] ?? [];
                        $fondo = $esHoy ? 'border-blue-500 bg-blue-50' : ($hayCli && $hayEq ? 'border-orange-200 bg-orange-50' : ($hayCli ? 'border-amber-200 bg-amber-50' : ($hayEq ? 'border-pink-200 bg-pink-50' : 'border-gray-100')));
                    @endphp
                    <div class="min-h-[3.25rem] rounded-lg border p-1 text-xs {{ $fondo }} {{ $puedeAgregar ? 'cursor-pointer hover:ring-2 hover:ring-blue-300' : '' }}"
                         @if($hay) title="{{ collect($hay)->map(fn ($p) => $p['nombre'] . ($p['tipo'] === 'clientes' ? ' (cliente)' : ''))->implode(', ') }}" @endif
                         @if($puedeAgregar) role="button" tabindex="0" aria-label="Añadir en el {{ $dia }} de {{ $meses[$ref->month] }}" @click="abrir('{{ $fechaDia }}', '{{ $dia }} de {{ $meses[$ref->month] }} de {{ $ref->year }}')" @keydown.enter="abrir('{{ $fechaDia }}', '{{ $dia }} de {{ $meses[$ref->month] }} de {{ $ref->year }}')" @endif>
                        <div class="{{ $esHoy ? 'font-bold text-blue-700' : 'text-gray-500' }}">{{ $dia }}</div>
                        @foreach($hay as $p)
                            @php [$txt, , $ico] = $color($p); @endphp
                            <div class="truncate {{ $txt }} font-medium leading-tight"><i class="fas {{ $ico }} text-[10px] mr-0.5"></i>{{ \Illuminate\Support\Str::before($p['nombre'], ' ') }}</div>
                        @endforeach
                        @foreach($evDia as $ev)
                            <a href="{{ route('cronograma.index', ['mes' => $ref->format('Y-m')]) }}" @click.stop class="block truncate text-violet-700 font-medium leading-tight hover:underline" title="{{ \App\Models\CronogramaEvento::TIPOS[$ev->tipo] ?? $ev->tipo }}: {{ $ev->titulo }}{{ $ev->hora ? ' · ' . substr($ev->hora, 0, 5) : '' }}"><i class="fas fa-screwdriver-wrench text-[10px] mr-0.5"></i>{{ $ev->titulo }}</a>
                        @endforeach
                    </div>
                @endfor
            </div>
            @if($veClientes)
                <p class="flex gap-4 text-xs text-gray-500 mt-3">
                    <span><i class="fas fa-cake-candles text-pink-600 mr-1"></i>Equipo</span>
                    <span><i class="fas fa-user-tie text-amber-600 mr-1"></i>Clientes</span>
                    @if($eventosPorDia)<span><i class="fas fa-screwdriver-wrench text-violet-600 mr-1"></i>Actividades</span>@endif
                </p>
            @elseif($eventosPorDia)
                <p class="flex gap-4 text-xs text-gray-500 mt-3"><span><i class="fas fa-screwdriver-wrench text-violet-600 mr-1"></i>Actividades programadas</span></p>
            @endif
            @if($puedeAgregar)<p class="text-xs text-gray-400 mt-2"><i class="fas fa-hand-pointer mr-1"></i>Pulse un día para añadir {{ $puedeActividad && $puedeCumple ? 'una actividad o un cumpleaños' : ($puedeActividad ? 'una actividad' : 'un cumpleaños') }}.</p>@endif
        </div>

        <div>
            <p class="text-xs uppercase text-gray-400 font-medium mb-2">Próximos 7 días</p>
            <ul class="space-y-2">
                @forelse($proximos as $c)
                    @php [$txt, $bg, $ico] = $color($c); @endphp
                    <li class="flex items-center gap-3 text-sm">
                        <span class="inline-flex w-9 h-9 rounded-full {{ $bg }} {{ $txt }} items-center justify-center shrink-0"><i class="fas {{ $ico }}"></i></span>
                        <span class="flex-1 min-w-0">
                            @if($c['tipo'] === 'clientes')
                                <a href="{{ route('clientes.show', $c['cliente_id']) }}" class="block font-medium text-gray-800 truncate hover:underline">{{ $c['nombre'] }}</a>
                            @else
                                <span class="block font-medium text-gray-800 truncate">{{ $c['nombre'] }}</span>
                            @endif
                            <span class="block text-xs text-gray-500">{{ $c['tipo'] === 'clientes' ? 'Cliente' : 'Equipo' }} · {{ $c['fecha']->format('d/m') }} · {{ $c['faltan'] === 0 ? 'hoy' : ($c['faltan'] === 1 ? 'mañana' : 'en ' . $c['faltan'] . ' días') }}</span>
                        </span>
                    </li>
                @empty
                    <li class="text-sm text-gray-400">Ningún cumpleaños en los próximos días.</li>
                @endforelse
            </ul>
            <p class="text-xs text-gray-400 mt-4">Equipo: fecha de nacimiento del usuario o de la ficha del colaborador. @if($veClientes)Clientes: fecha de cumpleaños de su ficha. @endif Se avisa {{ \App\Services\CumpleanosService::DIAS_ANTES }} días antes.</p>
        </div>
    </div>

    @if($puedeAgregar)
        <div x-show="abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Añadir desde el calendario">
            <div class="absolute inset-0 bg-black/50" @click="abierto = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[92vh] overflow-y-auto p-6">
                <div class="flex items-start justify-between mb-3">
                    <div><h3 class="text-lg font-bold text-gray-900">Añadir el <span x-text="etiqueta"></span></h3>
                        <p class="text-xs text-gray-500">Elija qué quiere registrar en este día.</p></div>
                    <button type="button" @click="abierto = false" class="text-gray-400 hover:text-gray-700" aria-label="Cerrar"><i class="fas fa-xmark"></i></button>
                </div>
                @if($puedeActividad && $puedeCumple)
                    <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm mb-4" role="tablist">
                        <button type="button" @click="tab = 'actividad'" :class="tab === 'actividad' ? 'bg-blue-700 text-white' : 'bg-white text-gray-700'" class="px-4 py-1.5"><i class="fas fa-screwdriver-wrench mr-1"></i>Actividad</button>
                        <button type="button" @click="tab = 'cumple'" :class="tab === 'cumple' ? 'bg-blue-700 text-white' : 'bg-white text-gray-700'" class="px-4 py-1.5"><i class="fas fa-cake-candles mr-1"></i>Cumpleaños</button>
                    </div>
                @endif

                @if($puedeActividad)
                    <form x-show="tab === 'actividad'" method="POST" action="{{ route('cronograma.store') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="volver" value="{{ request()->getRequestUri() }}">
                        <input type="hidden" name="fecha" :value="fecha">
                        <label class="block text-xs text-gray-500">Tipo
                            <select name="tipo" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white mt-1">@foreach(\App\Models\CronogramaEvento::TIPOS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
                        <label class="block text-xs text-gray-500">Qué se hace
                            <input name="titulo" required minlength="3" maxlength="150" placeholder="Ej. Instalación casa Miraflores" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                        <div class="grid grid-cols-2 gap-3">
                            <label class="block text-xs text-gray-500">Hora (opcional)
                                <input type="time" name="hora" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                            <label class="block text-xs text-gray-500">Responsable
                                <select name="responsable_id" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white mt-1"><option value="">Sin asignar</option>
                                    @foreach(\App\Models\User::where('estado', 'activo')->whereHas('role', fn ($q) => $q->whereIn('nombre', [\App\Models\Role::ADMINISTRACION, \App\Models\Role::LOGISTICA, \App\Models\Role::OPERACIONES]))->orderBy('name')->get(['id', 'name']) as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></label>
                        </div>
                        <label class="block text-xs text-gray-500">Dirección (opcional)
                            <input name="direccion" maxlength="255" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                        <button class="w-full bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2.5 rounded-xl text-sm"><i class="fas fa-calendar-plus mr-1"></i>Programar actividad</button>
                        <p class="text-xs text-gray-400">Para vincular un cliente, una venta o una orden, use «Programar» en el cronograma.</p>
                    </form>
                @endif

                @if($puedeCumple)
                    <form x-show="tab === 'cumple'" x-cloak method="POST" action="{{ route('cumpleanos.store') }}" class="space-y-3" x-effect="abierto && tab === 'cumple' && cargarEquipo()"
                          x-data="{ tipo: 'equipo', q: '', resultados: [], persona: '', nombre: '', equipo: [], cargado: false,
                                    async cargarEquipo() { if (this.cargado) { return; } this.cargado = true; const r = await fetch('{{ route('cumpleanos.equipo') }}', { headers: { 'Accept': 'application/json' } }); this.equipo = await r.json(); },
                                    async buscar() { if (!this.q.trim()) { this.resultados = []; return; } const r = await fetch('{{ route('cumpleanos.clientes') }}?q=' + encodeURIComponent(this.q), { headers: { 'Accept': 'application/json' } }); this.resultados = await r.json(); },
                                    elegir(c) { this.persona = String(c.id); this.nombre = c.nombre; this.resultados = []; this.q = ''; } }">
                        @csrf
                        <input type="hidden" name="fecha" :value="fecha">
                        <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-xs">
                            <button type="button" @click="tipo = 'equipo'; persona = ''; nombre = ''" :class="tipo === 'equipo' ? 'bg-pink-600 text-white' : 'bg-white text-gray-700'" class="px-3 py-1.5"><i class="fas fa-cake-candles mr-1"></i>Equipo</button>
                            <button type="button" @click="tipo = 'cliente'; persona = ''; nombre = ''" :class="tipo === 'cliente' ? 'bg-amber-500 text-white' : 'bg-white text-gray-700'" class="px-3 py-1.5"><i class="fas fa-user-tie mr-1"></i>Cliente</button>
                        </div>
                        <input type="hidden" name="tipo" :value="tipo">
                        <div x-show="tipo === 'equipo'">
                            <label class="block text-xs text-gray-500">Persona del equipo
                                <select :name="tipo === 'equipo' ? 'persona' : ''" x-model="persona" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white mt-1"><option value="">Elija…</option>
                                    <template x-for="pe in equipo" :key="pe.id"><option :value="pe.id" x-text="pe.nombre + (pe.tiene ? ' (ya tiene fecha)' : '')"></option></template></select></label>
                        </div>
                        <div x-show="tipo === 'cliente'" x-cloak class="relative">
                            <label class="block text-xs text-gray-500">Cliente
                                <input type="text" x-model="q" @input.debounce.250ms="buscar()" :placeholder="nombre || 'Buscar por nombre, empresa o documento'" autocomplete="off" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                            <input type="hidden" :name="tipo === 'cliente' ? 'persona' : ''" :value="persona">
                            <p x-show="nombre" class="text-xs text-emerald-700 mt-1"><i class="fas fa-check mr-1"></i><span x-text="nombre"></span></p>
                            <div x-show="resultados.length" class="absolute z-10 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto">
                                <template x-for="c in resultados" :key="c.id"><button type="button" @click="elegir(c)" class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50"><span x-text="c.nombre"></span><span x-show="c.empresa" class="text-xs text-gray-400"> · <span x-text="c.empresa"></span></span><span x-show="c.tiene" class="text-xs text-amber-600"> (ya tiene fecha)</span></button></template>
                            </div>
                        </div>
                        <label class="block text-xs text-gray-500">Año de nacimiento
                            <input type="number" name="anio" required min="1900" max="{{ now()->year - 1 }}" placeholder="Ej. 1990" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                        @error('anio')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        <button class="w-full bg-pink-600 hover:bg-pink-700 text-white font-semibold py-2.5 rounded-xl text-sm" :disabled="!persona"><i class="fas fa-cake-candles mr-1"></i>Registrar cumpleaños</button>
                        <p class="text-xs text-gray-400">El día y el mes son los de la casilla pulsada. Si la persona ya tenía fecha, se reemplaza.</p>
                    </form>
                @endif
            </div>
        </div>
    @endif
</section>
