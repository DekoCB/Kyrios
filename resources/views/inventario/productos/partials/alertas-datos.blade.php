{{-- Avisos del producto: en rojo los datos que faltan y en anaranjado las observaciones escritas en «Editar». Se ve en el detalle y en la edición. --}}
@php $enEdicion = $enEdicion ?? false; @endphp
@php
    $revision = \App\Support\RevisionProducto::resumen(\App\Support\RevisionProducto::pendientes($producto, true));
    $puedeCompletar = in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true);
@endphp
@if($revision['faltan'] || $revision['sugeridos'])
    <div class="mb-6 rounded-lg border-l-4 {{ $revision['faltan'] ? 'border-red-500 bg-red-50' : 'border-amber-400 bg-amber-50' }} p-4" data-alerta-producto>
        @if($revision['faltan'])
            <p class="font-semibold text-red-800"><i class="fas fa-triangle-exclamation mr-2"></i>Faltan datos importantes en este producto</p>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach($revision['faltan'] as $x)
                    <li>
                        @if($puedeCompletar && $x['enlace'] && !($enEdicion && $x['enlace'] === route('inventario.productos.edit', $producto)))
                            <a href="{{ $x['enlace'] }}" class="inline-block text-xs px-2.5 py-1 rounded-full bg-red-100 text-red-800 hover:bg-red-200">{{ $x['texto'] }} →</a>
                        @elseif($puedeCompletar && $x['clave'] === 'imagen' && !$enEdicion)
                            <button type="button" onclick="abrirVisorProducto(document.querySelector('[data-visor]'))" class="text-xs px-2.5 py-1 rounded-full bg-red-100 text-red-800 hover:bg-red-200">{{ $x['texto'] }} →</button>
                        @else
                            <span class="inline-block text-xs px-2.5 py-1 rounded-full bg-red-100 text-red-800">{{ $x['texto'] }}</span>
                        @endif
                        @if($puedeCompletar)@include('inventario.productos.partials.confirmar-dato', ['x' => $x])@endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if($revision['sugeridos'])
            <p class="{{ $revision['faltan'] ? 'mt-3' : '' }} text-sm font-medium text-amber-800"><i class="fas fa-circle-info mr-2"></i>Para una ficha completa también conviene registrar:</p>
            <ul class="mt-2 flex flex-wrap gap-2">
                @foreach($revision['sugeridos'] as $x)
                    <li>
                        @if($puedeCompletar && $x['enlace'] && !($enEdicion && $x['enlace'] === route('inventario.productos.edit', $producto)))
                            <a href="{{ $x['enlace'] }}" class="inline-block text-xs px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 hover:bg-amber-200">{{ $x['texto'] }} →</a>
                        @else
                            <span class="inline-block text-xs px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">{{ $x['texto'] }}</span>
                        @endif
                        @if($puedeCompletar)@include('inventario.productos.partials.confirmar-dato', ['x' => $x])@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@else
    <div class="mb-6 rounded-lg border-l-4 border-green-500 bg-green-50 p-3 text-sm text-green-800"><i class="fas fa-circle-check mr-2"></i>Producto con todos sus datos completos.</div>
@endif

@if($revision['confirmados'])
    <div class="mb-6 rounded-lg border-l-4 border-gray-400 bg-gray-50 p-3 text-sm text-gray-700" data-datos-confirmados>
        <p class="font-medium"><i class="fas fa-clipboard-check mr-2"></i>Datos revisados y confirmados a mano</p>
        <ul class="mt-2 space-y-1">
            @foreach($revision['confirmados'] as $x)
                <li class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="px-2 py-0.5 rounded-full bg-gray-200">{{ $x['texto'] }}</span>
                    <span class="text-gray-500">confirmó {{ $x['confirmado']['por'] ?? '—' }} · {{ \Carbon\Carbon::parse($x['confirmado']['en'] ?? now())->format('d/m/Y H:i') }}</span>
                    @if($puedeCompletar)
                        <form method="POST" action="{{ route('inventario.productos.confirmar-dato', $producto) }}" data-confirm="¿Volver a marcar «{{ $x['texto'] }}» como pendiente?">
                            @csrf
                            <input type="hidden" name="clave" value="{{ $x['clave'] }}"><input type="hidden" name="accion" value="retirar">
                            <button class="text-blue-700 hover:underline">Volver a pendiente</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif

@if(filled($producto->observaciones))
    <div class="mb-6 rounded-lg border-l-4 border-orange-500 bg-orange-50 p-4" data-observaciones-producto>
        <p class="font-semibold text-orange-800"><i class="fas fa-comment-dots mr-2"></i>Observaciones</p>
        <p class="mt-1 text-sm text-orange-900 whitespace-pre-line">{{ $producto->observaciones }}</p>
    </div>
@endif
