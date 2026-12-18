{{-- Calendario para los dashboards: cumpleaños del equipo (rosa) y de clientes (ámbar), feriados del Perú (rojo), eventos de la empresa (verde) y actividades del cronograma (violeta).
     Navega por mes con ?cumple=AAAA-MM y se filtra con ?cumple_ver=equipo|clientes. Al abrirse también genera los avisos de cumpleaños pendientes. --}}
@php
    $svc = app(\App\Services\CumpleanosService::class);
    try { $svc->avisar(); } catch (\Throwable $e) { report($e); }

    $veClientes = in_array(auth()->user()->role?->nombre, \App\Services\CumpleanosService::ROLES_VEN_CLIENTES, true);
    $ver = request('cumple_ver');
    $ver = $veClientes ? (in_array($ver, ['equipo', 'clientes'], true) ? $ver : 'todos') : 'equipo';
    $tipo = $ver === 'todos' ? null : $ver;

    try { $ref = \Carbon\Carbon::createFromFormat('Y-m', (string) request('cumple', today()->format('Y-m')))->startOfMonth(); } catch (\Throwable $e) { $ref = today()->startOfMonth(); }
    $porDia = $svc->delMes($ref->year, $ref->month, $tipo);
    $feriados = $svc->feriadosDelMes($ref->year, $ref->month);
    $eventosEmpresa = $svc->eventosDelMes($ref->year, $ref->month);
    $proximos = $svc->proximos(7, $tipo);
    $proximasFechas = $svc->proximasFechas(14);
    $primerDia = (int) $ref->copy()->startOfMonth()->isoWeekday(); // 1 = lunes
    $diasMes = $ref->daysInMonth;
    $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $enlace = fn ($f) => request()->fullUrlWithQuery(['cumple' => $f->format('Y-m')]);
    $enlaceVer = fn ($v) => request()->fullUrlWithQuery(['cumple_ver' => $v === 'todos' ? null : $v]);
    // Pulsar un día permite anotar un cumpleaños o un evento de la empresa (solo Administración)
    $rolActual = auth()->user()->role?->nombre;
    $puedeAgregar = $rolActual === \App\Models\Role::ADMINISTRACION;
    // Lo que se puede quitar desde la ventana de cada día: los cumpleaños que se ven (anotados o de una ficha), eventos y feriados añadidos
    $anotadosPorDia = [];
    if ($puedeAgregar) {
        foreach ($porDia as $dia => $personas) {
            foreach ($personas as $p) {
                $esFicha = empty($p['registro_id']);
                $anotadosPorDia[$dia][] = [
                    'id' => $p['id'], 'nombre' => $p['nombre'], 'hora' => null,
                    'tipo' => $p['tipo'] === 'clientes' ? 'cumple_cliente' : 'cumple_equipo',
                    'url' => $esFicha ? route('cumpleanos.ficha.destroy', $p['id']) : route('cumpleanos.destroy', $p['registro_id']),
                    'detalle' => $esFicha ? ($p['tipo'] === 'clientes' ? 'ficha del cliente' : ($p['id'][0] === 'u' ? 'ficha de usuario' : 'ficha de colaborador')) : '',
                    'confirmar' => $esFicha ? "¿Quitar el cumpleaños de {$p['nombre']}? Se borrará la fecha de nacimiento de su ficha." : '¿Quitar del calendario?',
                ];
            }
        }
        $anotados = \App\Models\CalendarioRegistro::whereIn('tipo', [\App\Models\CalendarioRegistro::EVENTO, \App\Models\CalendarioRegistro::FERIADO])
            ->whereMonth('fecha', $ref->month)->orderBy('hora')->orderBy('nombre')->get()
            ->filter(fn ($a) => $a->anual || $a->fecha->year === $ref->year);
        foreach ($anotados as $a) {
            $anotadosPorDia[$a->fecha->day][] = ['id' => 'x' . $a->id, 'nombre' => $a->nombre, 'tipo' => $a->tipo, 'hora' => $a->hora_corta, 'url' => route('cumpleanos.destroy', $a->id),
                'detalle' => $a->anual ? 'cada año' : '', 'confirmar' => '¿Quitar del calendario?'];
        }
    }
    // Las actividades del cronograma del mes (Operaciones solo ve las suyas)
    $eventosPorDia = [];
    if (in_array($rolActual, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::LOGISTICA, \App\Models\Role::OPERACIONES, \App\Models\Role::PROYECTOS], true)) {
        $eventosPorDia = \App\Models\CronogramaEvento::where('estado', 'programado')
            ->whereBetween('fecha', [$ref->copy()->startOfMonth(), $ref->copy()->endOfMonth()])
            ->when(in_array($rolActual, [\App\Models\Role::OPERACIONES, \App\Models\Role::PROYECTOS], true), fn ($q) => $q->where(fn ($w) => $w->where('responsable_id', auth()->id())->orWhere('responsable_comercial_id', auth()->id())->orWhereHas('equipo', fn ($e) => $e->where('users.id', auth()->id()))))
            ->orderBy('hora')->get(['id', 'tipo', 'titulo', 'fecha', 'hora'])->groupBy(fn ($e) => $e->fecha->day)->all();
    }
    $color = fn ($p) => $p['tipo'] === 'clientes' ? ['text-amber-700', 'bg-amber-100', 'fa-user-tie'] : ['text-pink-700', 'bg-pink-100', 'fa-cake-candles'];
@endphp
<section class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 mb-6" data-cumpleanos
    @if($puedeAgregar) x-data="{ abierto: false, fecha: '', dia: 0, etiqueta: '', tab: 'cumple', anotados: @js($anotadosPorDia), abrir(f, d, e) { this.fecha = f; this.dia = d; this.etiqueta = e; this.tab = 'cumple'; this.abierto = true; } }" @keydown.escape.window="abierto = false" @endif>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="font-semibold text-gray-900"><i class="fas fa-calendar-days text-pink-500 mr-2"></i>Calendario</h2>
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
        <div class="lg:col-span-2 flex flex-col">
            <div class="grid grid-cols-7 text-center text-xs text-gray-400 uppercase mb-1">
                @foreach(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d)<div>{{ $d }}</div>@endforeach
            </div>
            {{-- Las filas se reparten el alto disponible: si la lista de la derecha crece, el calendario crece con ella --}}
            <div class="grid grid-cols-7 gap-1 flex-1" style="grid-auto-rows: minmax(3.25rem, 1fr)">
                @for($i = 1; $i < $primerDia; $i++)<div></div>@endfor
                @for($dia = 1; $dia <= $diasMes; $dia++)
                    @php
                        $hay = $porDia[$dia] ?? [];
                        $esHoy = $ref->copy()->day($dia)->isToday();
                        $hayCli = collect($hay)->contains('tipo', 'clientes');
                        $hayEq = collect($hay)->contains('tipo', 'equipo');
                        $fechaDia = $ref->copy()->day($dia)->toDateString();
                        $evDia = $eventosPorDia[$dia] ?? [];
                        $empDia = $eventosEmpresa[$dia] ?? [];
                        $feriado = $feriados[$dia] ?? null;
                        $etiquetaDia = $dia . ' de ' . $meses[$ref->month] . ' de ' . $ref->year;
                        $fondo = $esHoy ? 'border-blue-500 bg-blue-50' : ($feriado ? 'border-red-200 bg-red-50' : ($empDia ? 'border-emerald-200 bg-emerald-50' : ($hayCli && $hayEq ? 'border-orange-200 bg-orange-50' : ($hayCli ? 'border-amber-200 bg-amber-50' : ($hayEq ? 'border-pink-200 bg-pink-50' : 'border-gray-100')))));
                        $titulo = collect($hay)->map(fn ($p) => $p['nombre'] . ($p['tipo'] === 'clientes' ? ' (cliente)' : ''))->when($feriado, fn ($c) => $c->prepend('Feriado: ' . $feriado))->merge(collect($empDia)->map(fn ($e) => 'Evento: ' . $e->nombre . ($e->hora_corta ? ' · ' . $e->hora_corta : '')))->implode(', ');
                    @endphp
                    <div class="min-h-[3.25rem] rounded-lg border p-1 text-xs {{ $fondo }} {{ $puedeAgregar ? 'cursor-pointer hover:ring-2 hover:ring-blue-300' : '' }}" data-dia="{{ $fechaDia }}"
                         @if($titulo !== '') title="{{ $titulo }}" @endif
                         @if($puedeAgregar) role="button" tabindex="0" aria-label="Añadir en el {{ $etiquetaDia }}" @click="abrir('{{ $fechaDia }}', {{ $dia }}, '{{ $etiquetaDia }}')" @keydown.enter="abrir('{{ $fechaDia }}', {{ $dia }}, '{{ $etiquetaDia }}')" @endif>
                        <div class="{{ $esHoy ? 'font-bold text-blue-700' : ($feriado ? 'font-semibold text-red-600' : 'text-gray-500') }}">{{ $dia }}</div>
                        @if($feriado)<div class="truncate text-red-600 font-medium leading-tight" data-feriado><i class="fas fa-flag text-[10px] mr-0.5"></i>{{ $feriado }}</div>@endif
                        @foreach($hay as $p)
                            @php [$txt, , $ico] = $color($p); @endphp
                            <div class="truncate {{ $txt }} font-medium leading-tight"><i class="fas {{ $ico }} text-[10px] mr-0.5"></i>{{ \Illuminate\Support\Str::before($p['nombre'], ' ') }}</div>
                        @endforeach
                        @foreach($empDia as $e)
                            <div class="truncate text-emerald-700 font-medium leading-tight" data-evento-empresa><i class="fas fa-champagne-glasses text-[10px] mr-0.5"></i>{{ $e->nombre }}</div>
                        @endforeach
                        @foreach($evDia as $ev)
                            <a href="{{ route('cronograma.index', ['mes' => $ref->format('Y-m')]) }}" @if($puedeAgregar) @click.stop @endif class="block truncate text-violet-700 font-medium leading-tight hover:underline" title="{{ $ev->tipo_nombre }}: {{ $ev->titulo }}{{ $ev->hora ? ' · ' . substr($ev->hora, 0, 5) : '' }}"><i class="fas fa-screwdriver-wrench text-[10px] mr-0.5"></i>{{ $ev->titulo }}</a>
                        @endforeach
                    </div>
                @endfor
            </div>
            <p class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500 mt-3">
                <span><i class="fas fa-flag text-red-500 mr-1"></i>Feriados</span>
                <span><i class="fas fa-cake-candles text-pink-600 mr-1"></i>Equipo</span>
                @if($veClientes)<span><i class="fas fa-user-tie text-amber-600 mr-1"></i>Clientes</span>@endif
                <span><i class="fas fa-champagne-glasses text-emerald-600 mr-1"></i>Eventos de la empresa</span>
                @if($eventosPorDia)<span><i class="fas fa-screwdriver-wrench text-violet-600 mr-1"></i>Actividades</span>@endif
            </p>
            @if($puedeAgregar)<p class="text-xs text-gray-400 mt-2"><i class="fas fa-hand-pointer mr-1"></i>Pulse un día para anotar un cumpleaños, un evento o un feriado, o para quitar lo que ya está.</p>@endif
        </div>

        <div>
            <p class="text-xs uppercase text-gray-400 font-medium mb-2">Próximos 7 días</p>
            <ul class="space-y-2">
                @forelse($proximos as $c)
                    @php [$txt, $bg, $ico] = $color($c); @endphp
                    <li class="flex items-center gap-3 text-sm">
                        <span class="inline-flex w-9 h-9 rounded-full {{ $bg }} {{ $txt }} items-center justify-center shrink-0"><i class="fas {{ $ico }}"></i></span>
                        <span class="flex-1 min-w-0">
                            @if($c['tipo'] === 'clientes' && !empty($c['cliente_id']))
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

            @if($proximasFechas)
                <p class="text-xs uppercase text-gray-400 font-medium mt-5 mb-2">Feriados y eventos · próximos 14 días</p>
                <ul class="space-y-2" data-proximas-fechas>
                    @foreach($proximasFechas as $f)
                        <li class="flex items-center gap-3 text-sm">
                            <span class="inline-flex w-9 h-9 rounded-full {{ $f['tipo'] === 'feriado' ? 'bg-red-100 text-red-600' : 'bg-emerald-100 text-emerald-700' }} items-center justify-center shrink-0"><i class="fas {{ $f['tipo'] === 'feriado' ? 'fa-flag' : 'fa-champagne-glasses' }}"></i></span>
                            <span class="flex-1 min-w-0">
                                <span class="block font-medium text-gray-800 truncate">{{ $f['nombre'] }}</span>
                                <span class="block text-xs text-gray-500">{{ $f['tipo'] === 'feriado' ? 'Feriado' : 'Evento' }} · {{ $f['fecha']->format('d/m') }}{{ $f['hora'] ? ' · ' . $f['hora'] : '' }} · {{ $f['faltan'] === 0 ? 'hoy' : ($f['faltan'] === 1 ? 'mañana' : 'en ' . $f['faltan'] . ' días') }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="text-xs text-gray-400 mt-4">Cumpleaños: fecha de la ficha del colaborador o del cliente, o los anotados aquí. @if(!$puedeAgregar)Los eventos los anota Administración. @endif Se avisa {{ \App\Services\CumpleanosService::DIAS_ANTES }} días antes.</p>
        </div>
    </div>

    @if($puedeAgregar)
        <div x-show="abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Anotar en el calendario">
            <div class="absolute inset-0 bg-black/50" @click="abierto = false"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[92vh] overflow-y-auto p-6">
                <div class="flex items-start justify-between mb-3">
                    <h3 class="text-lg font-bold text-gray-900">Anotar el <span x-text="etiqueta"></span></h3>
                    <button type="button" @click="abierto = false" class="text-gray-400 hover:text-gray-700" aria-label="Cerrar"><i class="fas fa-xmark"></i></button>
                </div>

                <template x-if="(anotados[dia] || []).length">
                    <ul class="mb-4 divide-y divide-gray-100 border border-gray-100 rounded-lg" data-anotados>
                        <template x-for="a in anotados[dia]" :key="a.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2 text-sm">
                                <span class="min-w-0 truncate">
                                    <i class="fas mr-1" :class="a.tipo === 'feriado' ? 'fa-flag text-red-600' : (a.tipo === 'evento' ? 'fa-champagne-glasses text-emerald-600' : (a.tipo === 'cumple_cliente' ? 'fa-user-tie text-amber-600' : 'fa-cake-candles text-pink-600'))"></i>
                                    <span x-text="a.nombre"></span><span x-show="a.hora" class="text-xs text-gray-400"> · <span x-text="a.hora"></span></span><span x-show="a.detalle" class="text-xs text-gray-400"> · <span x-text="a.detalle"></span></span>
                                </span>
                                <form method="POST" :action="a.url" :data-confirm="a.confirmar">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-red-600 hover:underline">Quitar</button>
                                </form>
                            </li>
                        </template>
                    </ul>
                </template>

                <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm mb-4" role="tablist">
                    <button type="button" @click="tab = 'cumple'" :class="tab === 'cumple' ? 'bg-blue-700 text-white' : 'bg-white text-gray-700'" class="px-4 py-1.5"><i class="fas fa-cake-candles mr-1"></i>Cumpleaños</button>
                    <button type="button" @click="tab = 'evento'" :class="tab === 'evento' ? 'bg-blue-700 text-white' : 'bg-white text-gray-700'" class="px-4 py-1.5"><i class="fas fa-champagne-glasses mr-1"></i>Evento</button>
                    <button type="button" @click="tab = 'feriado'" :class="tab === 'feriado' ? 'bg-red-600 text-white' : 'bg-white text-gray-700'" class="px-4 py-1.5"><i class="fas fa-flag mr-1"></i>Feriado</button>
                </div>

                {{-- Cumpleaños: se escribe el nombre; al empezar a escribir se sugieren personas del equipo o clientes, pero vale cualquier nombre --}}
                <form x-show="tab === 'cumple'" method="POST" action="{{ route('cumpleanos.store') }}" class="space-y-3" data-form-cumple
                      x-data="{ tipo: 'equipo', nombre: '', sugerencias: [], equipo: null,
                                async sugerir() {
                                    const q = this.nombre.trim().toLowerCase();
                                    if (!q) { this.sugerencias = []; return; }
                                    if (this.tipo === 'equipo') {
                                        if (this.equipo === null) { try { this.equipo = await (await fetch('{{ route('cumpleanos.equipo') }}', { headers: { 'Accept': 'application/json' } })).json(); } catch (e) { this.equipo = []; } }
                                        this.sugerencias = this.equipo.filter(p => p.nombre.toLowerCase().includes(q)).slice(0, 6);
                                    } else {
                                        try { this.sugerencias = await (await fetch('{{ route('cumpleanos.clientes') }}?q=' + encodeURIComponent(this.nombre), { headers: { 'Accept': 'application/json' } })).json(); } catch (e) { this.sugerencias = []; }
                                    }
                                },
                                elegir(s) { this.nombre = s.nombre; this.sugerencias = []; } }">
                    @csrf
                    <input type="hidden" name="fecha" :value="fecha">
                    <input type="hidden" name="tipo" :value="tipo">
                    <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-xs">
                        <button type="button" @click="tipo = 'equipo'; sugerir()" :class="tipo === 'equipo' ? 'bg-pink-600 text-white' : 'bg-white text-gray-700'" class="px-3 py-1.5"><i class="fas fa-cake-candles mr-1"></i>Del equipo</button>
                        <button type="button" @click="tipo = 'cliente'; sugerir()" :class="tipo === 'cliente' ? 'bg-amber-500 text-white' : 'bg-white text-gray-700'" class="px-3 py-1.5"><i class="fas fa-user-tie mr-1"></i>De un cliente</button>
                    </div>
                    <div class="relative">
                        <label class="block text-xs text-gray-500">Nombre
                            <input type="text" name="nombre" x-model="nombre" @input.debounce.200ms="sugerir()" required minlength="2" maxlength="150" autocomplete="off"
                                   :placeholder="tipo === 'equipo' ? 'Ej. María Pérez' : 'Ej. Constructora Lima o Juan Torres'" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                        <div x-show="sugerencias.length" class="absolute z-10 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-44 overflow-y-auto">
                            <template x-for="s in sugerencias" :key="s.id"><button type="button" @click="elegir(s)" class="w-full text-left px-3 py-2 text-sm hover:bg-blue-50"><span x-text="s.nombre"></span><span x-show="s.empresa" class="text-xs text-gray-400"> · <span x-text="s.empresa"></span></span></button></template>
                        </div>
                    </div>
                    @error('nombre')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    <button class="w-full bg-pink-600 hover:bg-pink-700 text-white font-semibold py-2.5 rounded-xl text-sm"><i class="fas fa-cake-candles mr-1"></i>Anotar cumpleaños</button>
                    <p class="text-xs text-gray-400">Se repite todos los años en esta fecha. No hace falta el año de nacimiento.</p>
                </form>

                {{-- Feriado añadido a voluntad (días no laborables, puentes, aniversario de la ciudad…) --}}
                <form x-show="tab === 'feriado'" x-cloak method="POST" action="{{ route('cumpleanos.store') }}" class="space-y-3" data-form-feriado>
                    @csrf
                    <input type="hidden" name="fecha" :value="fecha">
                    <input type="hidden" name="tipo" value="feriado">
                    <label class="block text-xs text-gray-500">Feriado
                        <input type="text" name="nombre" required minlength="2" maxlength="150" placeholder="Ej. Feriado puente" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="anual" value="1" class="rounded border-gray-300 text-red-600"> Se repite todos los años en esta fecha</label>
                    <button class="w-full bg-red-600 hover:bg-red-700 text-white font-semibold py-2.5 rounded-xl text-sm"><i class="fas fa-flag mr-1"></i>Añadir feriado</button>
                    <p class="text-xs text-gray-400">Los feriados nacionales del Perú ya salen solos; aquí añada los demás.</p>
                </form>

                {{-- Evento importante de la empresa --}}
                <form x-show="tab === 'evento'" x-cloak method="POST" action="{{ route('cumpleanos.store') }}" class="space-y-3" data-form-evento>
                    @csrf
                    <input type="hidden" name="fecha" :value="fecha">
                    <input type="hidden" name="tipo" value="evento">
                    <label class="block text-xs text-gray-500">Evento
                        <input type="text" name="nombre" required minlength="2" maxlength="150" placeholder="Ej. Cena de fin de año" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                    <label class="block text-xs text-gray-500">Hora (opcional)
                        <input type="time" name="hora" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm mt-1"></label>
                    <button class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-semibold py-2.5 rounded-xl text-sm"><i class="fas fa-champagne-glasses mr-1"></i>Anotar evento</button>
                    <p class="text-xs text-gray-400">Para eventos importantes de la empresa: cenas, fiestas, aniversarios. Las instalaciones y entregas van en el cronograma.</p>
                </form>
            </div>
        </div>
    @endif
</section>
