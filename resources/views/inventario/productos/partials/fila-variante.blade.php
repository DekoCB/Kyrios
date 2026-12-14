{{-- Una variante vista como si fuera un producto aparte (solo en el listado «Por variante»). --}}
@php
    ['producto' => $producto, 'variante' => $v, 'stock' => $stock] = (array) $fila;
    $codigo = $v ? ($v->codigo_kyrios ?: $v->sku) : $producto->codigo;
    $foto = $v?->imagenPrincipal?->url ?? $v?->imagenes->first()?->url ?? $producto->imagen_url;
    $dano = $v && $v->estado_dano && $v->estado_dano !== 'ninguno' ? $v->estado_dano : null;
    $color = $stock <= 0 ? 'bg-red-100 text-red-800' : ($stock <= $producto->stock_minimo ? 'bg-yellow-100 text-yellow-800' : 'bg-green-100 text-green-800');
@endphp
<tr class="hover:bg-gray-50" data-fila-variante="{{ $v?->id }}">
    <td class="px-6 py-4 whitespace-nowrap">
        <span class="text-sm font-medium text-gray-900">{{ $codigo }}</span>
        @if($v?->codigo_fabricante)<p class="text-xs text-gray-500" title="Código del fabricante">Fáb.: {{ $v->codigo_fabricante }}</p>@endif
    </td>
    <td class="px-6 py-4">
        <div class="flex items-center">
            <button type="button" onclick="abrirVisorProducto(this)" data-visor="{{ json_encode(\App\Support\VisorImagenes::datos($producto)) }}" class="shrink-0 mr-3 rounded-lg" title="Ver fotos">
                @if($foto)
                    <img src="{{ $foto }}" alt="{{ $codigo }}" class="h-12 w-12 rounded-lg object-cover" loading="lazy">
                @else
                    <span class="h-12 w-12 rounded-lg bg-gray-200 border border-dashed border-gray-400 flex items-center justify-center"><i class="fas fa-camera text-gray-500"></i></span>
                @endif
            </button>
            <div>
                <p class="text-sm font-medium {{ \App\Support\EtiquetaProducto::tieneNombre($producto) ? 'text-gray-900' : 'text-gray-400 italic' }}">{{ ($v ? \App\Support\EtiquetaProducto::nombreVariante($v) : null) ?: \App\Support\EtiquetaProducto::nombrePrincipal($producto) }}</p>
                @if($v && filled($v->nombre_completo))<p class="text-xs text-gray-600">{{ $v->nombre_completo }}</p>@endif
                <p class="text-xs text-gray-500">{{ $producto->tipoProducto->nombre ?? 'Sin tipo' }}@if($producto->tipoLuminaria) · {{ $producto->tipoLuminaria->nombre }}@endif</p>
                @if($dano)<span class="inline-flex items-center gap-1 mt-0.5 px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800"><i class="fas fa-exclamation-triangle"></i> Daño {{ $dano }}</span>@endif
            </div>
        </div>
    </td>
    <td class="px-6 py-4 whitespace-nowrap"><span class="text-sm text-gray-600">{{ $producto->categoria->nombre ?? 'Sin categoría' }}</span></td>
    <td class="px-6 py-4 text-sm">
        @if($producto->marca)<p class="font-medium">{{ $producto->marca->nombre }}</p>@endif
        @if($producto->modelo)<p class="text-xs text-gray-500">{{ $producto->modelo->nombre }}</p>@endif
    </td>
    <td class="px-6 py-4 whitespace-nowrap text-center"><span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $color }}">{{ $stock }} unt</span></td>
    <td class="px-6 py-4 whitespace-nowrap text-center"><span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $producto->estado === 'activo' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' }}">{{ ucfirst($producto->estado) }}</span></td>
    <td class="px-6 py-4 whitespace-nowrap text-center text-sm">
        <div class="flex items-center justify-center space-x-2">
            <a href="{{ route('inventario.productos.show', $producto) }}" class="text-gray-600 hover:text-gray-900" title="Ver detalles"><i class="fas fa-eye"></i></a>
            <a href="{{ route('inventario.productos.ficha.descargar', $producto) }}" class="text-red-600 hover:text-red-800" title="Descargar ficha técnica"><i class="fas fa-file-pdf"></i></a>
            @if($canEdit)<a href="{{ route('inventario.productos.edit', $producto) }}" class="text-blue-600 hover:text-blue-900" title="Editar producto"><i class="fas fa-edit"></i></a>@endif
            @if($v)<a href="{{ route('inventario.productos.variantes', $producto) }}" class="text-indigo-600 hover:text-indigo-900" title="Gestionar variantes"><i class="fas fa-layer-group"></i></a>@endif
        </div>
    </td>
</tr>
