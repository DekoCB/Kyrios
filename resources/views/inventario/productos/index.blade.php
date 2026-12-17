<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Productos - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <!-- Sidebar -->
    <x-sidebar :role="auth()->user()->role->nombre" />

    <!-- Main Content -->
    <div class="md:ml-64 p-4 md:p-8">
        <!-- Header -->
        <x-header 
            title="Gestión de Productos" 
            subtitle="Administra el catálogo completo de productos" 
        />

        <!-- Mensajes -->
        @if(session('success'))
            <div class="mb-6 bg-green-100 border-l-4 border-green-500 text-green-700 p-4 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-check-circle text-xl mr-3"></i>
                    <p>{{ session('success') }}</p>
                </div>
            </div>
        @endif

        @if(session('error'))
            <div class="mb-6 bg-red-100 border-l-4 border-red-500 text-red-700 p-4 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle text-xl mr-3"></i>
                    <p>{{ session('error') }}</p>
                </div>
            </div>
        @endif

        @if(session('info'))
            <div class="mb-6 bg-blue-50 border-l-4 border-blue-400 text-blue-700 p-4 rounded-lg">
                <div class="flex items-center gap-3">
                    <i class="fas fa-info-circle text-xl"></i>
                    <p>{{ session('info') }}</p>
                </div>
            </div>
        @endif

        <!-- Estadísticas -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
            <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-blue-900">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600 font-medium">{{ $porVariante ? 'Variantes en la lista' : 'Total Productos' }}</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">{{ $porVariante ? $filas->total() : $productos->total() }}</p>
                    </div>
                    <div class="bg-blue-100 rounded-full p-3">
                        <i class="fas fa-box text-blue-900 text-2xl"></i>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-green-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600 font-medium">Productos Activos</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">{{ \App\Models\Producto::query()->activos()->count() }}</p>
                    </div>
                    <div class="bg-green-100 rounded-full p-3">
                        <i class="fas fa-check-circle text-green-600 text-2xl"></i>
                    </div>
                </div>
            </div>

            @php
                $incompletos = count(\App\Support\RevisionProducto::idsIncompletos());
                $filtrando = request()->boolean('incompletos');
            @endphp
            {{-- Activada, toda la tarjeta se tiñe de rojo con las letras blancas --}}
            <a href="{{ $filtrando ? route('inventario.productos.index') : route('inventario.productos.index', ['incompletos' => 1]) }}" data-tarjeta-incompletos
               @if($filtrando) aria-current="true" @endif
               title="{{ $filtrando ? 'Quitar el filtro' : 'Ver solo los productos con datos por completar' }}"
               class="block rounded-lg shadow-md p-6 border-l-4 hover:shadow-lg transition {{ $filtrando ? 'bg-red-700 border-red-900' : 'bg-white border-red-500' }}">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium {{ $filtrando ? 'text-white' : 'text-gray-600' }}">Con datos por completar</p>
                        <p class="text-3xl font-bold mt-2 {{ $filtrando ? 'text-white' : 'text-gray-900' }}">{{ $incompletos }}</p>
                        <p class="text-xs mt-1 {{ $filtrando ? 'text-white' : 'text-gray-500' }}">{{ $filtrando ? 'Mostrando solo estos · clic para ver todos' : 'Clic para verlos' }}</p>
                    </div>
                    <div class="rounded-full p-3 {{ $filtrando ? 'bg-white/20' : 'bg-red-100' }}">
                        <i class="fas fa-clipboard-list text-2xl {{ $filtrando ? 'text-white' : 'text-red-600' }}"></i>
                    </div>
                </div>
            </a>

            <div class="bg-white rounded-lg shadow-md p-6 border-l-4 border-yellow-500">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-600 font-medium">Sin Stock</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">{{ \App\Models\Producto::query()->sinStock()->count() }}</p>
                    </div>
                    <div class="bg-yellow-100 rounded-full p-3">
                        <i class="fas fa-times-circle text-yellow-600 text-2xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filtros y búsqueda -->
        <div class="bg-white rounded-lg shadow-md p-6 mb-6">
            <form action="{{ route('inventario.productos.index') }}" method="GET" class="space-y-4">
                @if($porVariante)<input type="hidden" name="vista" value="variantes">@endif
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <!-- Búsqueda -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Buscar</label>
                        <x-buscador-producto name="buscar" :value="request('buscar')" placeholder="Código Kyrios, del fabricante, nombre o código de barras" />
                    </div>

                    <!-- Categoría -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Categoría</label>
                        <select name="categoria_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Todas las categorías</option>
                            @foreach($categorias as $categoria)
                                <option value="{{ $categoria->id }}" {{ request('categoria_id') == $categoria->id ? 'selected' : '' }}>
                                    {{ $categoria->nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Estado -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Estado</label>
                        <select name="estado" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="todos"       {{ request('estado') == 'todos'        ? 'selected' : '' }}>Todos los estados</option>
                            <option value="activo"      {{ request('estado', 'activo') == 'activo'      ? 'selected' : '' }}>Activo</option>
                            <option value="inactivo"    {{ request('estado') == 'inactivo'    ? 'selected' : '' }}>Inactivo</option>
                            <option value="descontinuado" {{ request('estado') == 'descontinuado' ? 'selected' : '' }}>Descontinuado</option>
                        </select>
                    </div>

                    <!-- Rango de precio de venta -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Precio de venta (S/ con IGV)</label>
                        <div class="flex gap-2" data-filtro-precio>
                            <input type="number" name="precio_min" value="{{ request('precio_min') }}" min="0" step="0.01" placeholder="Mín." class="w-1/2 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <input type="number" name="precio_max" value="{{ request('precio_max') }}" min="0" step="0.01" placeholder="Máx." class="w-1/2 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        </div>
                        <p class="mt-1 text-xs text-gray-500">{{ request()->filled('precio_min') || request()->filled('precio_max') ? 'Solo productos con precio vigente en ese rango.' : 'Vacío = cualquier precio.' }}</p>
                    </div>

                    <!-- Estado de Stock -->
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Stock</label>
                        <select name="stock_estado" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Todos</option>
                            <option value="bajo" {{ request('stock_estado') == 'bajo' ? 'selected' : '' }}>Stock Bajo</option>
                            <option value="sin_stock" {{ request('stock_estado') == 'sin_stock' ? 'selected' : '' }}>Sin Stock</option>
                            @if(!empty($cantidadesStock))
                                <optgroup label="Cantidad exacta">
                                    @foreach($cantidadesStock as $n)
                                        <option value="n:{{ $n }}" {{ request('stock_estado') === 'n:'.$n ? 'selected' : '' }}>Exactamente {{ $n }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        @if($canEdit)
                            <details class="mt-1 text-xs" data-lista-stock>
                                <summary class="cursor-pointer text-blue-700 hover:underline">Gestionar lista de cantidades</summary>
                                <div class="mt-2 p-2 border border-gray-200 rounded-lg bg-gray-50 space-y-2">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($cantidadesStock as $n)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-white border rounded-full">{{ $n }}
                                                <button type="submit" form="quitar-cantidad-{{ $n }}" class="text-red-500 hover:text-red-700" title="Quitar">&times;</button>
                                            </span>
                                        @endforeach
                                    </div>
                                    <div class="flex gap-1">
                                        <input type="number" min="0" max="999999" name="cantidad" form="agregar-cantidad" required id="nueva-cantidad-stock" placeholder="Nueva cantidad" class="flex-1 px-2 py-1 border border-gray-300 rounded">
                                        <button type="submit" form="agregar-cantidad" class="px-2 py-1 bg-blue-900 text-white rounded">Agregar</button>
                                    </div>
                                </div>
                            </details>
                        @endif
                    </div>
                </div>

                <!-- Filtro por tipo de inventario y almacén -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Sede / Sucursal</label>
                        <select name="almacen_id" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                            <option value="">Todas las sedes</option>
                            @foreach($almacenes as $alm)
                                <option value="{{ $alm->id }}" {{ request('almacen_id') == $alm->id ? 'selected' : '' }}>
                                    {{ $alm->nombre }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-2"></div>
                </div>

                @php
                    $sel = fn ($name) => request($name);
                    $avanzadosActivos = collect(['tipo_producto_id','tipo_luminaria_id','marca_id','linea','fuente_luz','uso','estilo','instalacion','proyecto','acabado','tamano','socket','estado_dano'])
                        ->contains(fn ($k) => request()->filled($k));
                @endphp
                <details class="group border border-gray-200 rounded-lg" {{ $avanzadosActivos ? 'open' : '' }}>
                    <summary class="flex items-center justify-between px-4 py-3 cursor-pointer select-none text-sm font-semibold text-gray-700">
                        <span><i class="fas fa-sliders-h mr-2 text-blue-900"></i>Filtros de producto y variante
                            @if($avanzadosActivos)<span class="ml-2 text-xs bg-blue-100 text-blue-800 px-2 py-0.5 rounded-full">activos</span>@endif
                        </span>
                        <i class="fas fa-chevron-down text-gray-400 group-open:rotate-180 transition-transform"></i>
                    </summary>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 p-4 border-t border-gray-200">
                        @foreach([
                            ['tipo_producto_id',  'Tipo de producto',   $filtros['tipos'],      'id', 'nombre'],
                            ['tipo_luminaria_id', 'Tipo de luminaria',  $filtros['luminarias'], 'id', 'nombre'],
                            ['marca_id',          'Marca',              $filtros['marcas'],     'id', 'nombre'],
                        ] as [$campo, $etiqueta, $items, $valor, $texto])
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">{{ $etiqueta }}</label>
                                <select name="{{ $campo }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                    <option value="">Todos</option>
                                    @foreach($items as $it)
                                        <option value="{{ $it->$valor }}" {{ $sel($campo) == $it->$valor ? 'selected' : '' }}>{{ $it->$texto }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach

                        @foreach([
                            ['linea',       'Línea',                 $filtros['lineas']],
                            ['fuente_luz',  'Fuente de luz',         $filtros['fuentes_luz']],
                            ['uso',         'Uso',                   $filtros['usos']],
                            ['estilo',      'Estilo',                $filtros['estilos']],
                            ['instalacion', 'Tipo de instalación',   $filtros['instalaciones']],
                            ['proyecto',    'Tipo de proyecto',      $filtros['proyectos']],
                            ['acabado',     'Color / Acabado',       $filtros['acabados']],
                            ['tamano',      'Tamaño',                $filtros['tamanos']],
                            ['socket',      'Socket',                $filtros['sockets']],
                        ] as [$campo, $etiqueta, $items])
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">{{ $etiqueta }}</label>
                                <select name="{{ $campo }}" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                    <option value="">Todos</option>
                                    @foreach($items as $valor => $etiquetaOpcion)
                                        <option value="{{ $valor }}" {{ $sel($campo) === (string) $valor ? 'selected' : '' }}>{{ $etiquetaOpcion }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Estado de daño</label>
                            <select name="estado_dano" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                                <option value="">Todos</option>
                                @foreach($filtros['danos'] as $k => $etiqueta)
                                    <option value="{{ $k }}" {{ $sel('estado_dano') === $k ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </details>

                <div class="flex items-center justify-between pt-4 border-t border-gray-200">
                    <a href="{{ route('inventario.productos.index') }}" class="text-gray-600 hover:text-gray-900">
                        <i class="fas fa-redo mr-2"></i>Limpiar filtros
                    </a>
                    <button type="submit" class="bg-blue-900 text-white px-6 py-2 rounded-lg hover:bg-blue-800">
                        <i class="fas fa-search mr-2"></i>Buscar
                    </button>
                </div>
            </form>
            @if($canEdit)
                {{-- Formularios de la lista «Stock exacto» (fuera del formulario de filtros: no se pueden anidar) --}}
                <form id="agregar-cantidad" method="POST" action="{{ route('inventario.productos.cantidades-stock.store') }}" class="hidden">@csrf</form>
                @foreach($cantidadesStock as $n)
                    <form id="quitar-cantidad-{{ $n }}" method="POST" action="{{ route('inventario.productos.cantidades-stock.destroy', $n) }}" class="hidden">@csrf @method('DELETE')</form>
                @endforeach
            @endif
        </div>

        <!-- Tabla de Productos -->
        <div class="bg-white rounded-lg shadow-md overflow-hidden">
            <div class="p-6 border-b border-gray-200">
                <div class="flex items-center justify-between">
                    <h2 class="text-xl font-bold text-gray-900">
                        <i class="fas fa-list mr-2 text-blue-900"></i>
                        Listado de Productos
                    </h2>
                    <div class="flex flex-wrap items-center gap-3">
                    <div class="inline-flex rounded-lg border border-gray-300 overflow-hidden text-sm" role="group" aria-label="Cómo ver la lista" data-selector-vista>
                        <a href="{{ route('inventario.productos.index', request()->except('vista', 'page')) }}" class="px-3 py-1.5 {{ $porVariante ? 'bg-white text-gray-700 hover:bg-gray-50' : 'bg-blue-900 text-white' }}">Por producto</a>
                        <a href="{{ route('inventario.productos.index', request()->except('page') + ['vista' => 'variantes']) }}" class="px-3 py-1.5 border-l border-gray-300 {{ $porVariante ? 'bg-blue-900 text-white' : 'bg-white text-gray-700 hover:bg-gray-50' }}">Por variante</a>
                    </div>
                    @if($canCreate)
                        <a href="{{ route('inventario.productos.create') }}" class="bg-blue-900 text-white px-4 py-2 rounded-md hover:bg-blue-800 transition-colors flex items-center">
                            <i class="fas fa-plus mr-2"></i>
                            Nuevo Producto
                        </a>
                    @endif
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Código</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Producto</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Categoría</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Marca/Modelo</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">
                                @if($almacenFiltro)
                                    Stock en {{ $almacenFiltro->nombre }}
                                @else
                                    Stock total
                                @endif
                            </th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Estado</th>
                            <th class="px-6 py-3 text-center text-xs font-medium text-gray-500 uppercase">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @if($porVariante)
                        @forelse($filas as $fila)
                            @include('inventario.productos.partials.fila-variante', ['fila' => $fila])
                        @empty
                        <tr><td colspan="7" class="px-6 py-12 text-center text-gray-500">No se encontraron variantes con esos filtros.</td></tr>
                        @endforelse
                        @else
                        @forelse($productos as $producto)
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-sm font-medium text-gray-900">{{ $producto->codigo }}</span>
                                @php $codigosFab = $producto->variantesActivas->pluck('codigo_fabricante')->filter()->unique()->values(); @endphp
                                @if($codigosFab->isNotEmpty())
                                    <p class="text-xs text-gray-500" title="Código del fabricante">Fáb.: {{ $codigosFab->take(2)->implode(', ') }}@if($codigosFab->count() > 2) +{{ $codigosFab->count() - 2 }}@endif</p>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center">
                                    @php
                                        $imgVariante = $producto->variantesActivas->map->imagenPrincipal->filter()->first();
                                        $danos = $producto->variantesActivas->pluck('estado_dano')->filter(fn ($d) => $d && $d !== 'ninguno')->countBy();
                                    @endphp
                                    <button type="button" onclick="abrirVisorProducto(this)" data-visor="{{ json_encode(\App\Support\VisorImagenes::datos($producto)) }}"
                                            class="shrink-0 mr-3 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 group relative"
                                            title="{{ \App\Support\VisorImagenes::tieneFoto($producto) ? 'Ver fotos' : 'Sin imagen: clic para subirla' }}">
                                        @if($producto->imagen)
                                            <img src="{{ $producto->imagen_url }}" alt="{{ \App\Support\EtiquetaProducto::nombrePrincipal($producto) }}" class="h-12 w-12 rounded-lg object-cover group-hover:opacity-80">
                                        @elseif($imgVariante)
                                            <img src="{{ $imgVariante->url }}" alt="{{ \App\Support\EtiquetaProducto::nombrePrincipal($producto) }}" class="h-12 w-12 rounded-lg object-cover group-hover:opacity-80">
                                        @else
                                            <div class="h-12 w-12 rounded-lg bg-gray-200 border border-dashed border-gray-400 flex items-center justify-center group-hover:bg-gray-300">
                                                <i class="fas fa-camera text-gray-500"></i>
                                            </div>
                                        @endif
                                    </button>
                                    <div>
                                        <p class="text-sm font-medium {{ \App\Support\EtiquetaProducto::tieneNombre($producto) ? 'text-gray-900' : 'text-gray-400 italic' }}">{{ \App\Support\EtiquetaProducto::nombrePrincipal($producto) }}</p>
                                        @if(filled($producto->nombre_fabrica) && mb_strtolower(trim($producto->nombre_fabrica)) !== mb_strtolower(\App\Support\EtiquetaProducto::nombrePrincipal($producto)))
                                            <p class="text-xs text-gray-500">Fábrica: {{ $producto->nombre_fabrica }}</p>
                                        @endif
                                        @php $otrosK = \App\Support\EtiquetaProducto::otrosNombresK($producto); @endphp
                                        @if($otrosK)
                                            <p class="text-xs text-gray-600" title="Otros nombres K de sus variantes">También: {{ implode(' · ', array_slice($otrosK, 0, 4)) }}@if(count($otrosK) > 4) <span class="text-gray-400">y {{ count($otrosK) - 4 }} más</span>@endif</p>
                                        @endif
                                        <p class="text-xs text-gray-500">{{ $producto->tipoProducto->nombre ?? 'Sin tipo' }}@if($producto->tipoLuminaria) · {{ $producto->tipoLuminaria->nombre }}@endif</p>
                                        @php $pend = \App\Support\RevisionProducto::resumen(\App\Support\RevisionProducto::pendientes($producto)); @endphp
                                        @if($pend['faltan'])
                                            <p class="mt-0.5" data-alerta-fila>
                                                <span class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-red-100 text-red-700" title="Falta: {{ collect($pend['faltan'])->pluck('texto')->implode(', ') }}">
                                                    <i class="fas fa-triangle-exclamation"></i> Falta {{ collect($pend['faltan'])->pluck('texto')->take(2)->implode(', ') }}@if(count($pend['faltan']) > 2) y {{ count($pend['faltan']) - 2 }} más @endif
                                                </span>
                                            </p>
                                        @elseif($pend['sugeridos'])
                                            <p class="mt-0.5" data-alerta-fila>
                                                <span class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-700" title="Conviene registrar: {{ collect($pend['sugeridos'])->pluck('texto')->implode(', ') }}">
                                                    <i class="fas fa-circle-info"></i> {{ count($pend['sugeridos']) }} {{ count($pend['sugeridos']) === 1 ? 'dato sugerido' : 'datos sugeridos' }}
                                                </span>
                                            </p>
                                        @endif
                                        @if($producto->codigo_barras)
                                            <p class="text-xs text-gray-500">CB: {{ $producto->codigo_barras }}</p>
                                        @endif
                                        @foreach(['grave' => 'bg-gray-700 text-white', 'moderado' => 'bg-cyan-100 text-cyan-800', 'leve' => 'bg-yellow-100 text-yellow-800'] as $nivel => $clase)
                                            @if(($danos[$nivel] ?? 0) > 0)
                                                <span class="inline-flex items-center gap-1 mt-0.5 mr-1 px-2 py-0.5 rounded-full text-xs font-medium {{ $clase }}">
                                                    <i class="fas fa-exclamation-triangle"></i> {{ $danos[$nivel] }} daño {{ $nivel }}
                                                </span>
                                            @endif
                                        @endforeach
                                        @if($producto->variantesActivas->count() > 0)
                                            <span class="inline-flex items-center gap-1 mt-0.5 px-2 py-0.5 bg-indigo-100 text-indigo-700 rounded-full text-xs font-medium">
                                                <i class="fas fa-layer-group text-indigo-500"></i>
                                                {{ $producto->variantesActivas->count() }} variante(s)
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="text-sm text-gray-600">{{ $producto->categoria->nombre ?? 'Sin categoría' }}</span>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm">
                                    @if($producto->marca)
                                        <p class="font-medium">{{ $producto->marca->nombre ?? 'N/A' }}</p>
                                    @endif
                                    @if($producto->modelo)
                                        <p class="text-xs text-gray-500">{{ $producto->modelo->nombre ?? '' }}</p>
                                    @endif
                                    @if($producto->color)
                                        <p class="text-xs text-gray-500">Color: {{ $producto->color->nombre ?? '' }}</p>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                @php
                                    if ($almacenFiltro) {
                                        // Stock de la sede seleccionada
                                        $stockTotal = (int) $producto->stockAlmacenes->sum('cantidad');
                                    } else {
                                        // Stock global: si tiene variantes, sumar su stock (siempre al día,
                                        // a diferencia de productos.stock_actual que puede desincronizarse).
                                        if ($producto->variantesActivas->count() > 0) {
                                            $stockTotal = $producto->variantesActivas->sum('stock_actual');
                                        } else {
                                            $stockTotal = $producto->stock_actual ?? 0;
                                        }
                                    }
                                    $colorClass = $stockTotal == 0
                                        ? 'bg-red-100 text-red-800'
                                        : ($stockTotal <= $producto->stock_minimo ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800');
                                @endphp
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $colorClass }}">
                                    {{ $stockTotal }} unt
                                </span>
                                @if($canEdit)
                                    <a href="{{ route('inventario.productos.edit', $producto) }}#stock_minimo" class="block text-[11px] text-gray-400 hover:text-blue-700 mt-0.5" title="Cambiar el stock mínimo">mín. {{ $producto->stock_minimo }} <i class="fas fa-pen text-[9px]"></i></a>
                                @endif
                                @if(!$almacenFiltro && $producto->variantesActivas->count() > 0)
                                    <div class="flex items-center justify-center gap-1 mt-1 flex-wrap">
                                        @foreach($producto->variantesActivas as $v)
                                            <span title="{{ $v->nombre_completo }}: {{ $v->stock_actual }} unt"
                                                  class="inline-flex items-center gap-1 text-xs text-gray-500">
                                                @if($v->color?->codigo_hex)
                                                    <span class="w-2.5 h-2.5 rounded-full border border-gray-300 shrink-0"
                                                          style="background-color:{{ $v->color->codigo_hex }}"></span>
                                                @endif
                                                {{ $v->stock_actual }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center">
                                @if($producto->estado === 'activo')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                        Activo
                                    </span>
                                @elseif($producto->estado === 'inactivo')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800">
                                        Inactivo
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                        Descontinuado
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-center text-sm font-medium">
                                <div class="flex items-center justify-center space-x-2">
                                    <!-- Botón Ver Detalles -->
                                    <a href="{{ route('inventario.productos.show', $producto) }}" class="text-gray-600 hover:text-gray-900" title="Ver detalles">
                                        <i class="fas fa-eye"></i>
                                    </a>

                                    <!-- Descargar la ficha técnica -->
                                    <a href="{{ route('inventario.productos.ficha.descargar', $producto) }}" class="text-red-600 hover:text-red-800" title="Descargar ficha técnica" data-ficha-descargar>
                                        <i class="fas fa-file-pdf"></i>
                                    </a>

                                    @if($canEdit)
                                        <a href="{{ route('inventario.productos.edit', $producto) }}" class="text-blue-600 hover:text-blue-900" title="Editar">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    @endif

                                    <!-- Botón Gestionar Variantes -->
                                    @if($producto->variantesActivas->count() > 0)
                                        <a href="{{ route('inventario.productos.variantes', $producto) }}"
                                           class="text-indigo-600 hover:text-indigo-900"
                                           title="Gestionar variantes{{ $producto->variantesActivas->count() > 0 ? ' (' . $producto->variantesActivas->count() . ')' : '' }}">
                                            <i class="fas fa-layer-group"></i>
                                        </a>
                                    @endif

                                    <!-- Ver stock por almacén -->
                                    <a href="{{ route('traslados.stock', ['buscar' => \App\Support\EtiquetaProducto::tieneNombre($producto) ? \App\Support\EtiquetaProducto::nombrePrincipal($producto) : $producto->codigo]) }}"
                                       class="text-teal-600 hover:text-teal-900"
                                       title="Ver stock por almacén">
                                        <i class="fas fa-boxes"></i>
                                    </a>

                                    <!-- Botón para gestionar códigos de barras adicionales -->
                                    <a href="{{ route('inventario.productos.codigos-barras', $producto) }}"
                                       class="text-indigo-600 hover:text-indigo-900"
                                       title="Códigos de barras">
                                        <i class="fas fa-barcode"></i>
                                    </a>
                                    
                                    @if($canDelete)
                                        <form action="{{ route('inventario.productos.destroy', $producto) }}" method="POST" class="inline"
                                              data-confirm="Si el producto tiene movimientos se desactivará (no se borrará). ¿Continuar?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-900" title="Desactivar / Eliminar">
                                                <i class="fas fa-power-off"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <div class="flex flex-col items-center justify-center text-gray-500">
                                    <i class="fas fa-inbox text-6xl mb-4"></i>
                                    <p class="text-lg font-medium">No se encontraron productos</p>
                                    <p class="text-sm text-gray-400 mt-1">Intenta con otros filtros o crea un nuevo producto</p>
                                    @if($canCreate)
                                        <a href="{{ route('inventario.productos.create') }}" class="mt-4 bg-blue-900 text-white px-4 py-2 rounded-md hover:bg-blue-800">
                                            <i class="fas fa-plus mr-2"></i>
                                            Crear Producto
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endforelse
                        @endif
                    </tbody>
                </table>
            </div>

            <!-- Información adicional del listado -->
            @php $lista = $porVariante ? $filas : $productos; @endphp
            <div class="px-6 py-3 bg-gray-50 border-t border-gray-200">
                <div class="flex items-center justify-between text-sm text-gray-600">
                    <div>
                        <i class="fas fa-info-circle mr-1"></i>
                        Mostrando {{ $lista->firstItem() ?? 0 }} - {{ $lista->lastItem() ?? 0 }} de {{ $lista->total() }} {{ $porVariante ? 'variantes' : 'productos' }}
                    </div>
                    <div class="flex space-x-4">
                        <span class="flex items-center">
                            <span class="w-3 h-3 bg-green-100 border border-green-500 rounded-full mr-1"></span>
                            Stock normal
                        </span>
                        <span class="flex items-center">
                            <span class="w-3 h-3 bg-yellow-100 border border-yellow-500 rounded-full mr-1"></span>
                            Stock bajo
                        </span>
                        <span class="flex items-center">
                            <span class="w-3 h-3 bg-red-100 border border-red-500 rounded-full mr-1"></span>
                            Sin stock
                        </span>
                    </div>
                </div>
            </div>

            <!-- Paginación -->
            @if($lista->hasPages())
                <div class="px-6 py-4 border-t border-gray-200">
                    {{ $lista->appends(request()->query())->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- ══════════════ PANEL PRODUCTOS INACTIVOS ══════════════ --}}
    @if($productosInactivos->isNotEmpty())
    <div class="md:ml-64 px-4 md:px-8 pb-10">
        <details class="group bg-white rounded-2xl shadow border border-gray-200 overflow-hidden">
            <summary class="flex items-center justify-between px-5 py-4 cursor-pointer select-none
                            bg-gray-50 hover:bg-gray-100 transition list-none">
                <div class="flex items-center gap-3">
                    <i class="fas fa-archive text-gray-400"></i>
                    <span class="font-semibold text-gray-600 text-sm">
                        Productos Inactivos / Descontinuados
                    </span>
                    <span class="bg-gray-200 text-gray-600 text-xs font-bold px-2 py-0.5 rounded-full">
                        {{ $productosInactivos->count() }}
                    </span>
                </div>
                <i class="fas fa-chevron-down text-gray-400 group-open:rotate-180 transition-transform"></i>
            </summary>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-xs text-gray-500 uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-3 text-left">Producto</th>
                            <th class="px-4 py-3 text-left">Categoría</th>
                            <th class="px-4 py-3 text-left">Estado</th>
                            <th class="px-4 py-3 text-left">Desactivado</th>
                            @if($canDelete)
                            <th class="px-4 py-3 text-center">Acción</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @foreach($productosInactivos as $p)
                        <tr class="opacity-60 hover:opacity-100 transition-opacity">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    @if($p->imagen)
                                        <img src="{{ Storage::url($p->imagen) }}" class="w-8 h-8 rounded object-cover">
                                    @else
                                        <div class="w-8 h-8 rounded bg-gray-100 flex items-center justify-center">
                                            <i class="fas fa-box text-gray-300 text-xs"></i>
                                        </div>
                                    @endif
                                    <div>
                                        <p class="font-medium text-gray-700 line-through">{{ \App\Support\EtiquetaProducto::nombre($p) }}</p>
                                        <p class="text-xs text-gray-400">{{ $p->codigo }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $p->categoria?->nombre ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if($p->estado === 'inactivo')
                                    <span class="inline-flex items-center gap-1 text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full font-medium">
                                        <i class="fas fa-ban text-[10px]"></i> Inactivo
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs bg-orange-100 text-orange-600 px-2 py-0.5 rounded-full font-medium">
                                        <i class="fas fa-exclamation-circle text-[10px]"></i> Descontinuado
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-400 text-xs">
                                {{ $p->updated_at->format('d/m/Y') }}
                            </td>
                            @if($canDelete)
                            <td class="px-4 py-3 text-center">
                                <form action="{{ route('inventario.productos.reactivar', $p) }}" method="POST" class="inline"
                                      data-confirm="¿Reactivar el producto {{ \App\Support\EtiquetaProducto::nombre($p) }}?">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                            class="inline-flex items-center gap-1 px-3 py-1 text-xs font-semibold bg-green-50 hover:bg-green-100 text-green-700 border border-green-200 rounded-lg transition">
                                        <i class="fas fa-redo-alt"></i> Reactivar
                                    </button>
                                </form>
                            </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function() {});
    </script>
    @include('inventario.productos.partials.visor-imagenes')
</body>
</html>