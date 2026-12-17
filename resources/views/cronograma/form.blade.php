<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $evento ? 'Editar' : 'Programar' }} programa - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />

    @php
        $defectos = $defectos ?? [];
        $v = fn ($campo, $defecto = null) => old($campo, $evento?->{$campo} ?? ($defectos[$campo] ?? $defecto));
        $clienteJs = $cliente ? ['id' => $cliente->id, 'nombre' => $cliente->nombre, 'tipo_documento' => $cliente->tipo_documento, 'numero_documento' => $cliente->numero_documento] : null;
        $clase = 'w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 bg-white';
    @endphp

    <div class="md:ml-64 p-4 md:p-8">
        <x-header :title="$evento ? 'Editar programación' : 'Programar actividad'" subtitle="Quien quede como responsable recibe un aviso" />

        @if($errors->any())
            <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-lg">
                <ul class="list-disc list-inside text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ $evento ? route('cronograma.update', $evento) : route('cronograma.store') }}" class="max-w-4xl bg-white rounded-lg shadow-md p-6 grid grid-cols-1 md:grid-cols-2 gap-5"
              x-data="formularioPrograma()">
            @csrf
            @if($evento) @method('PUT') @endif

            <div>
                <label for="tipo" class="block text-sm font-medium text-gray-700 mb-2">Tipo de programa <span class="text-red-500">*</span></label>
                <select id="tipo" name="tipo" required x-model="tipo" class="{{ $clase }}" :style="`border-left: 8px solid ${colores[tipo] || '#d1d5db'}`">
                    @php $tipoActual = $v('tipo', $tipos->first()?->clave); @endphp
                    @foreach($tipos as $t)
                        <option value="{{ $t->clave }}">{{ $t->nombre }}</option>
                    @endforeach
                    @if($tipoActual && !$tipos->contains('clave', $tipoActual))
                        <option value="{{ $tipoActual }}">{{ \App\Models\CronogramaEvento::tipos()[$tipoActual] ?? $tipoActual }} (desactivado)</option>
                    @endif
                </select>
                @if(in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true))
                    <a href="{{ route('cronograma.opciones') }}" class="text-xs text-blue-700 hover:underline"><i class="fas fa-sliders mr-1"></i>Administrar tipos y colores</a>
                @endif
            </div>
            <div>
                <label for="titulo" class="block text-sm font-medium text-gray-700 mb-2">Título <span class="text-red-500">*</span></label>
                <input id="titulo" type="text" name="titulo" value="{{ $v('titulo') }}" required maxlength="150" placeholder="Ej. Instalación luminarias Torre Lima" class="{{ $clase }}">
            </div>
            <div>
                <label for="fecha" class="block text-sm font-medium text-gray-700 mb-2">Fecha <span class="text-red-500">*</span></label>
                <input id="fecha" type="date" name="fecha" value="{{ $v('fecha') ? \Carbon\Carbon::parse($v('fecha'))->format('Y-m-d') : '' }}" required class="{{ $clase }}">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="hora" class="block text-sm font-medium text-gray-700 mb-2">Hora de inicio</label>
                    <input id="hora" type="time" name="hora" value="{{ old('hora', $evento?->hora_corta) }}" class="{{ $clase }}">
                </div>
                <div>
                    <label for="hora_fin" class="block text-sm font-medium text-gray-700 mb-2">Hora de fin</label>
                    <input id="hora_fin" type="time" name="hora_fin" value="{{ old('hora_fin', $evento?->hora_fin_corta) }}" class="{{ $clase }}">
                </div>
            </div>

            {{-- Cliente: se escribe y se filtra, igual que en una cotización --}}
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-2">Cliente</label>
                <input type="hidden" name="cliente_id" :value="cliente ? cliente.id : ''">
                <template x-if="cliente">
                    <div class="flex items-center justify-between gap-3 px-4 py-2 border border-gray-300 rounded-lg bg-gray-50">
                        <div class="min-w-0"><p class="font-semibold text-gray-900 truncate" x-text="cliente.nombre"></p>
                            <p class="text-xs text-gray-500"><span x-text="cliente.tipo_documento"></span> <span x-text="cliente.numero_documento"></span></p></div>
                        <button type="button" @click="cliente = null; $nextTick(() => $refs.buscar.focus())" class="text-sm text-blue-700 hover:underline shrink-0">Cambiar</button>
                    </div>
                </template>
                <div x-show="!cliente" x-cloak class="relative">
                    <input type="text" x-ref="buscar" x-model="q" @input.debounce.250ms="buscar()" @keydown.escape="resultados = []" autocomplete="off"
                           placeholder="Escriba el nombre, RUC o DNI del cliente… (opcional)" class="{{ $clase }}">
                    <div x-show="resultados.length" x-cloak class="absolute z-20 left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-64 overflow-y-auto">
                        <template x-for="c in resultados" :key="c.id">
                            <button type="button" @click="elegir(c)" class="w-full text-left px-4 py-2 hover:bg-blue-50 border-b border-gray-50 last:border-0">
                                <p class="text-sm font-medium text-gray-900" x-text="c.nombre"></p>
                                <p class="text-xs text-gray-500"><span x-text="c.tipo_documento"></span> <span x-text="c.numero_documento"></span></p>
                            </button>
                        </template>
                    </div>
                    <p x-show="q.length >= 1 && !resultados.length && !buscando" x-cloak class="text-xs text-gray-500 mt-1">Sin resultados.</p>
                </div>
            </div>

            <div class="md:col-span-2">
                <x-selector-responsable :usuarios="$responsables" :selected="$v('responsable_id')" etiqueta="Responsable" vacio="Sin asignar" />
            </div>
            {{-- Trabajadores a cargo del responsable en esta actividad --}}
            @php $equipoActual = array_map('strval', (array) old('equipo', $evento?->equipo->pluck('id')->all() ?? [])); @endphp
            <div class="md:col-span-2" x-data="{ q: '', elegidos: @js($equipoActual) }">
                <label class="block text-sm font-medium text-gray-700 mb-1">Trabajadores a cargo del responsable</label>
                <p class="text-xs text-gray-500 mb-2">Marque a quienes trabajan con el responsable en esta actividad: reciben un aviso y la ven en su calendario.</p>
                <input type="text" x-model="q" placeholder="Buscar trabajador…" class="{{ $clase }} mb-2" data-equipo-buscar>
                <div class="max-h-44 overflow-y-auto rounded-lg border border-gray-200 divide-y divide-gray-100" data-equipo>
                    @foreach($personal as $p)
                        <label class="flex items-center gap-3 px-3 py-1.5 text-sm cursor-pointer hover:bg-gray-50" x-show="!q || '{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($p->name)) }}'.includes(q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''))">
                            <input type="checkbox" name="equipo[]" value="{{ $p->id }}" x-model="elegidos" class="rounded border-gray-300">
                            <span class="flex-1">{{ $p->name }}</span>
                            <span class="text-xs text-gray-400">{{ $p->role?->nombre }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500 mt-1" x-show="elegidos.length" x-cloak><span x-text="elegidos.length"></span> trabajador(es) a cargo.</p>
            </div>
            <div class="md:col-span-2">
                <label for="direccion" class="block text-sm font-medium text-gray-700 mb-2">Dirección</label>
                <input id="direccion" type="text" name="direccion" value="{{ $v('direccion') }}" maxlength="255" class="{{ $clase }}">
            </div>
            <div>
                <label for="distrito" class="block text-sm font-medium text-gray-700 mb-2">Distrito</label>
                <input id="distrito" type="text" name="distrito" value="{{ $v('distrito') }}" maxlength="80" class="{{ $clase }}" placeholder="Ej. Surco">
            </div>
            <div>
                <label for="provincia" class="block text-sm font-medium text-gray-700 mb-2">Provincia</label>
                <input id="provincia" type="text" name="provincia" value="{{ $v('provincia') }}" maxlength="80" class="{{ $clase }}" placeholder="Ej. Lima">
            </div>

            {{-- Relación: venta, auspicio, consignación o donación (administrable) --}}
            <div class="md:col-span-2">
                <label for="origen" class="block text-sm font-medium text-gray-700 mb-2">Relación</label>
                <select id="origen" name="origen" x-model="origen" class="{{ $clase }}">
                    <option value="">Ninguna</option>
                    @php $origenActual = $v('origen'); @endphp
                    @foreach($origenes as $o)<option value="{{ $o->clave }}">{{ $o->nombre }}</option>@endforeach
                    @if($origenActual && !$origenes->contains('clave', $origenActual))
                        <option value="{{ $origenActual }}">{{ \App\Models\CronogramaOpcion::nombres('origen')[$origenActual] ?? $origenActual }} (desactivado)</option>
                    @endif
                </select>
                @if(in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true))
                    <a href="{{ route('cronograma.opciones') }}" class="text-xs text-blue-700 hover:underline"><i class="fas fa-sliders mr-1"></i>Administrar relaciones (añadir o quitar opciones)</a>
                @endif
            </div>
            <div class="md:col-span-2" x-show="origen === 'venta'" x-cloak>
                <label for="venta_id" class="block text-sm font-medium text-gray-700 mb-2">Venta relacionada</label>
                <select id="venta_id" name="venta_id" class="{{ $clase }}">
                    <option value="">Ninguna</option>
                    @foreach($ventas as $vt)<option value="{{ $vt->id }}" {{ (string) $v('venta_id') === (string) $vt->id ? 'selected' : '' }}>{{ $vt->codigo }}@if($vt->cliente) · {{ $vt->cliente->nombre }}@endif</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2" x-show="origen === 'venta'" x-cloak>
                <label for="pedido_id" class="block text-sm font-medium text-gray-700 mb-2">Orden de compra relacionada</label>
                <select id="pedido_id" name="pedido_id" class="{{ $clase }}">
                    <option value="">Ninguna</option>
                    @foreach($ordenes as $o)<option value="{{ $o->id }}" {{ (string) $v('pedido_id') === (string) $o->id ? 'selected' : '' }}>{{ $o->codigo }}</option>@endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label for="notas" class="block text-sm font-medium text-gray-700 mb-2">Notas</label>
                <textarea id="notas" name="notas" rows="3" maxlength="2000" class="{{ $clase }}">{{ $v('notas') }}</textarea>
            </div>

            <div class="md:col-span-2 flex justify-end gap-3">
                <a href="{{ route('cronograma.index') }}" class="px-5 py-2.5 border-2 border-gray-300 rounded-lg text-gray-700 font-semibold hover:bg-gray-50">Cancelar</a>
                <button type="submit" class="px-5 py-2.5 bg-blue-900 text-white rounded-lg font-semibold hover:bg-blue-800"><i class="fas fa-save mr-2"></i>Guardar</button>
            </div>
        </form>
    </div>

    <script>
        function formularioPrograma() {
            return {
                tipo: @json((string) ($tipoActual ?? '')),
                origen: @json((string) ($origenActual ?? '')),
                colores: @json(\App\Models\CronogramaOpcion::colores()),
                cliente: @json($clienteJs),
                q: '', resultados: [], buscando: false,
                async buscar() {
                    if (this.q.trim().length < 1) { this.resultados = []; return; }
                    this.buscando = true;
                    try {
                        const r = await fetch(@json(route('cronograma.clientes')) + '?q=' + encodeURIComponent(this.q.trim()), { headers: { 'Accept': 'application/json' } });
                        this.resultados = r.ok ? await r.json() : [];
                    } finally { this.buscando = false; }
                },
                elegir(c) { this.cliente = c; this.resultados = []; this.q = ''; },
            };
        }
    </script>
</body>
</html>
