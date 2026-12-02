{{-- Todas las columnas del Excel de productos, agrupadas como su cabecera; los datos vacíos salen con «—» --}}
@php
    $variantesFicha = $producto->variantesActivas->isNotEmpty() ? $producto->variantesActivas : collect([null]);
@endphp
<div class="bg-white rounded-lg shadow-md overflow-hidden" id="ficha-completa" data-ficha-completa>
    <div class="bg-slate-700 px-6 py-3 flex items-center justify-between">
        <h3 class="text-white font-semibold"><i class="fas fa-table-list mr-2"></i>Ficha completa del producto</h3>
        <span class="text-xs text-slate-300">Todos los datos del Excel; «—» = sin dato</span>
    </div>
    <div class="divide-y divide-gray-100">
        @foreach($variantesFicha as $i => $variante)
            <details class="group" @if($i === 0) open @endif>
                <summary class="px-6 py-3 cursor-pointer select-none flex items-center justify-between hover:bg-gray-50">
                    <span class="text-sm font-semibold text-gray-800">
                        @if($variante){{ $variante->nombre_completo }} <span class="ml-2 text-xs font-mono text-gray-400">{{ $variante->codigo_kyrios ?? $variante->sku }}</span>@else Datos del producto @endif
                    </span>
                    <i class="fas fa-chevron-down text-gray-400 text-xs group-open:rotate-180 transition-transform"></i>
                </summary>
                <div class="px-6 pb-5 space-y-4">
                    @foreach(\App\Support\FichaProducto::completa($producto, $variante) as $seccion => $campos)
                        <section>
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">{{ $seccion }}</h4>
                            <dl class="grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-2 text-sm">
                                @foreach($campos as $etiqueta => $valor)
                                    <div class="{{ str_starts_with($etiqueta, 'Ambientes') || $etiqueta === 'Tipos de proyecto (sectores)' ? 'col-span-2 md:col-span-4' : '' }}">
                                        <dt class="text-xs text-gray-400">{{ $etiqueta }}</dt>
                                        <dd class="break-words {{ filled($valor) ? 'font-medium text-gray-800' : 'text-gray-300' }}">{{ filled($valor) ? $valor : '—' }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>
            </details>
        @endforeach
    </div>
</div>
