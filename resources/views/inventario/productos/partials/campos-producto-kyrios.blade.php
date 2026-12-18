<style>
    .gap-x-4{column-gap:1rem}.gap-y-1\.5{row-gap:.375rem}
</style>

{{--
    Atributos a nivel de producto (modelo) de luminarias Kyrios. Compartido por crear y editar.
    $producto = Producto|null
--}}
@php
    $p = $producto ?? null;
    $v = fn (string $c) => old($c, $p?->{$c});
    $clase = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500';
    // [campo, etiqueta, lista desplegable o null si se escribe]
    $campos = [
        ['nombre_fabrica', 'Nombre de fábrica', null], ['nombre_kyrios', 'Nombre Kyrios', null], ['linea', 'Línea', 'linea'],
        ['procedencia', 'Procedencia', 'procedencia'], ['fuente_luz', 'Fuente de luz', 'fuente_luz'], ['uso', 'Uso', 'uso'],
        ['aplicacion_2', 'Aplicación 2', 'aplicacion'], ['material_1', 'Material 1', 'material'], ['material_2', 'Material 2', 'material'],
        ['nivel_potencia', 'Nivel de potencia', 'nivel_potencia'], ['voltaje', 'Voltaje', 'voltaje'], ['angulo_apertura', 'Ángulo de apertura', null],
        ['ip', 'IP', 'ip'], ['ik', 'IK', 'ik'], ['cri', 'CRI', null], ['ugr', 'UGR', null], ['driver', 'Driver', 'driver'],
        ['protocolo_regulacion', 'Protocolo de regulación', 'protocolo'], ['ficha_tecnica', 'Ficha técnica (SI / NO / URL)', null],
    ];
    $opcionesLista = \App\Models\Catalogo\OpcionProducto::activas();
    $listas = [
        'estilos' => 'Estilo', 'tipos_instalacion' => 'Tipo de instalación', 'tipos_proyecto' => 'Tipo de proyecto',
    ];
@endphp

<details class="mb-8 group border border-gray-200 rounded-xl" @if($p?->exists) open @endif>
    <summary class="flex items-center justify-between px-5 py-4 cursor-pointer select-none">
        <span class="text-lg font-semibold text-gray-900">
            <i class="fas fa-lightbulb mr-2 text-blue-900"></i>Datos técnicos y clasificación
            <span class="ml-2 text-sm font-normal text-gray-400">(opcional)</span>
        </span>
        <i class="fas fa-chevron-down text-gray-400 group-open:rotate-180 transition-transform"></i>
    </summary>

    <div class="p-5 border-t border-gray-200 space-y-5">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach($campos as [$c, $etiqueta, $lista])
                <div data-campo="{{ $c }}">
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ $etiqueta }}</label>
                    @if($lista)
                        @include('inventario.productos.partials.select-lista', ['name' => $c, 'actual' => $v($c), 'modelo' => null,
                            'pares' => \App\Models\Catalogo\OpcionProducto::paraSelect($opcionesLista[$lista] ?? [], [$v($c)])])
                    @else
                        <input type="text" name="{{ $c }}" value="{{ $v($c) }}" class="{{ $clase }}" @if($c === 'ficha_tecnica') list="fichas-kyrios" @endif>
                    @endif
                </div>
            @endforeach
            <datalist id="fichas-kyrios">@foreach($opcionesLista['ficha_tecnica'] ?? [] as $op)<option value="{{ $op }}">@endforeach</datalist>
            <div>
                <label class="block text-xs font-medium text-gray-600 mb-1">Posibilidad de regulación</label>
                <select name="regulable" class="{{ $clase }}">
                    @php $reg = old('regulable', $p?->regulable); @endphp
                    <option value="">—</option>
                    <option value="1" @selected($reg !== null && $reg !== '' && (string) (int) $reg === '1')>Sí</option>
                    <option value="0" @selected($reg !== null && $reg !== '' && (string) (int) $reg === '0')>No</option>
                </select>
            </div>
        </div>

        <input type="hidden" name="listas_enviadas" value="1">
        @php
            $ambMarcados = (array) old('ambientes', $p?->ambientes ?? []);
            $proyectos = array_values(array_unique(array_merge((array) old('tipos_proyecto', $p?->tipos_proyecto ?? []), array_keys(array_filter($ambMarcados)))));
            $ambientesActivos = \App\Models\Catalogo\OpcionProducto::ambientes();
        @endphp
        <div class="space-y-5" x-data="{ proyectos: @js($proyectos) }">
        @foreach($listas as $campo => $titulo)
            @php
                $marcados = (array) old($campo, $p?->{$campo} ?? []);
                // Los estilos se gestionan en el catálogo; los demás listados siguen en config/kyrios.php
                $opciones = $campo === 'estilos' ? \App\Models\Catalogo\Estilo::opciones($marcados) : config("kyrios.{$campo}");
            @endphp
            <fieldset class="border border-gray-200 rounded-lg p-3">
                <legend class="px-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $titulo }}</legend>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1.5">
                    @foreach($opciones as $slug => $etiquetaOpcion)
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="{{ $campo }}[]" value="{{ $slug }}" @checked(in_array($slug, $campo === 'tipos_proyecto' ? $proyectos : $marcados, true))
                                   @if($campo === 'tipos_proyecto') x-model="proyectos" @endif
                                   class="rounded border-gray-300 text-blue-900 focus:ring-blue-500">
                            {{ $etiquetaOpcion }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        {{-- Ambientes: solo los de los tipos de proyecto marcados --}}
        <fieldset id="ambientes" class="border border-gray-200 rounded-lg p-3">
            <legend class="px-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Ambientes <span class="normal-case font-normal text-gray-400">(según el tipo de proyecto marcado)</span></legend>
            <p class="text-sm text-gray-400" x-show="!proyectos.length">Marque un tipo de proyecto para ver sus ambientes.</p>
            <div class="space-y-3">
                @foreach($ambientesActivos as $sector => $lugares)
                    @php $lugares = array_values(array_unique(array_merge($lugares, (array) ($ambMarcados[$sector] ?? [])))); @endphp
                    <div x-show="proyectos.includes('{{ $sector }}')" x-cloak data-sector="{{ $sector }}">
                        <p class="text-xs font-semibold text-gray-700 mb-1">{{ config('kyrios.tipos_proyecto.' . $sector, ucfirst($sector)) }}</p>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-1">
                            @foreach($lugares as $lugar)
                                <label class="flex items-center gap-2 text-sm text-gray-700">
                                    <input type="checkbox" name="ambientes[{{ $sector }}][]" value="{{ $lugar }}" :disabled="!proyectos.includes('{{ $sector }}')" @checked(in_array($lugar, (array) ($ambMarcados[$sector] ?? []), true)) class="rounded border-gray-300 text-blue-900 focus:ring-blue-500">
                                    {{ $lugar }}
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </fieldset>
        </div>

        <div>
            <label class="block text-xs font-medium text-orange-700 mb-1"><i class="fas fa-comment-dots mr-1"></i>Observaciones (se ven en anaranjado en el detalle)</label>
            <textarea name="observaciones" id="observaciones" rows="2" class="w-full px-3 py-2 border border-orange-300 bg-orange-50 text-orange-900 rounded-lg text-sm focus:ring-2 focus:ring-orange-400">{{ $v('observaciones') }}</textarea>
        </div>
    </div>
</details>
