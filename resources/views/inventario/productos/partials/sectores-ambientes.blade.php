{{-- Dónde se puede usar el producto: sectores (residencial, oficina…) y los ambientes marcados en cada uno --}}
@php
    $sectores = (array) $producto->tipos_proyecto;
    $ambientes = (array) $producto->ambientes;
    $todos = collect(array_merge($sectores, array_keys($ambientes)))->unique()->values();
    $nombreSector = fn ($s) => config("kyrios.tipos_proyecto.{$s}", ucfirst(str_replace('-', ' ', $s)));
@endphp
<div class="bg-white rounded-lg shadow-md overflow-hidden" data-sectores-ambientes>
    <div class="bg-sky-700 px-6 py-3 flex items-center justify-between">
        <h3 class="text-white font-semibold"><i class="fas fa-location-dot mr-2"></i>Sectores y ambientes</h3>
        @if(in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true))
            <a href="{{ route('inventario.productos.edit', $producto) }}#ambientes" class="text-xs text-sky-100 hover:text-white underline">Editar</a>
        @endif
    </div>
    <div class="p-6">
        @if($todos->isEmpty())
            <p class="text-sm text-gray-400">Este producto todavía no tiene sectores ni ambientes registrados.</p>
        @else
            <div class="space-y-3">
                @foreach($todos as $sector)
                    <div>
                        <p class="text-sm font-semibold text-gray-800">{{ $nombreSector($sector) }}</p>
                        @if(!empty($ambientes[$sector]))
                            <div class="flex flex-wrap gap-1.5 mt-1">
                                @foreach($ambientes[$sector] as $lugar)<span class="text-xs px-2 py-0.5 rounded-full bg-sky-100 text-sky-800">{{ $lugar }}</span>@endforeach
                            </div>
                        @else
                            <p class="text-xs text-gray-400">Sin ambientes marcados.</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
