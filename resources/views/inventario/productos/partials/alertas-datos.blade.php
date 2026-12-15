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
                        
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@else
    <div class="mb-6 rounded-lg border-l-4 border-green-500 bg-green-50 p-3 text-sm text-green-800"><i class="fas fa-circle-check mr-2"></i>Producto con todos sus datos completos.</div>
@endif

@php $validado = ((array) $producto->datos_confirmados)['_todo'] ?? null; @endphp
@if($validado)
    <div class="mb-6 rounded-lg border-l-4 border-green-600 bg-green-50 p-3 text-sm text-green-800 flex flex-wrap items-center justify-between gap-2" data-datos-confirmados>
        <span><i class="fas fa-clipboard-check mr-2"></i>Información validada para este producto por {{ $validado['por'] ?? '—' }} el {{ \Carbon\Carbon::parse($validado['en'] ?? now())->format('d/m/Y H:i') }}.</span>
        @if($puedeCompletar)
            <form method="POST" action="{{ route('inventario.productos.confirmar-dato', $producto) }}" data-confirm="¿Quitar la validación? Los avisos de datos pendientes volverán a mostrarse.">
                @csrf
                <input type="hidden" name="clave" value="_todo"><input type="hidden" name="accion" value="retirar">
                <button class="text-blue-700 hover:underline text-xs">Quitar validación</button>
            </form>
        @endif
    </div>
@elseif($puedeCompletar)
    <div class="mb-6" x-data="{ paso: 0 }" data-validar-producto>
        <button type="button" x-show="paso === 0" @click="paso = 1" class="inline-flex items-center gap-2 text-sm px-3 py-2 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50"><i class="fas fa-clipboard-check"></i> Toda la información de este producto ha sido validada</button>
        <div x-show="paso === 1" x-cloak class="inline-flex flex-wrap items-center gap-2 text-sm text-gray-700">
            ¿Revisó todos los datos del producto y están correctos?
            <button type="button" @click="paso = 2" class="px-3 py-1 rounded bg-gray-700 text-white">Sí, revisé</button>
            <button type="button" @click="paso = 0" class="px-3 py-1 rounded border border-gray-300">No</button>
        </div>
        <form x-show="paso === 2" x-cloak method="POST" action="{{ route('inventario.productos.confirmar-dato', $producto) }}" class="inline-flex flex-wrap items-center gap-2 text-sm text-red-700 font-medium">
            @csrf
            <input type="hidden" name="clave" value="_todo"><input type="hidden" name="accion" value="confirmar"><input type="hidden" name="confirmo" value="1">
            Confirme otra vez: se dejarán de mostrar los avisos de datos pendientes.
            <button type="submit" class="px-3 py-1 rounded bg-red-600 text-white">Confirmar validación</button>
            <button type="button" @click="paso = 0" class="px-3 py-1 rounded border border-gray-300 text-gray-700">Cancelar</button>
        </form>
    </div>
@endif

@if(filled($producto->observaciones))
    <div class="mb-6 rounded-lg border-l-4 border-orange-500 bg-orange-50 p-4" data-observaciones-producto>
        <p class="font-semibold text-orange-800"><i class="fas fa-comment-dots mr-2"></i>Observaciones</p>
        <p class="mt-1 text-sm text-orange-900 whitespace-pre-line">{{ $producto->observaciones }}</p>
    </div>
@endif
