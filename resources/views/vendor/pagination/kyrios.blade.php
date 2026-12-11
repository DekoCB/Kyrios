@php
    $opciones = \App\Support\Paginacion::OPCIONES;
    $actual = $paginator->perPage();
    if (! in_array($actual, $opciones, true)) { $opciones[] = $actual; sort($opciones); }
    $url = fn ($n) => $paginator->url($n);
    $ultima = $paginator->lastPage();
@endphp
@if ($paginator->total() > 0)
<nav role="navigation" aria-label="Paginación" class="kyr-paginacion flex flex-col md:flex-row md:items-center md:justify-between gap-3 text-sm text-gray-600">
    <div class="flex flex-wrap items-center gap-3">
        <p>Mostrando <span class="font-semibold text-gray-800">{{ $paginator->firstItem() }}</span>–<span class="font-semibold text-gray-800">{{ $paginator->lastItem() }}</span>
            de <span class="font-semibold text-gray-800">{{ number_format($paginator->total()) }}</span></p>
        <label class="flex items-center gap-1.5">
            <span class="text-xs text-gray-500">Mostrar</span>
            <select aria-label="Filas por página" class="border border-gray-300 rounded-md text-xs py-1 pl-2 pr-7 bg-white"
                    onchange="var u = new URL(window.location.href); u.searchParams.set('por_pagina', this.value); u.searchParams.delete('{{ $paginator->getPageName() }}'); window.location = u.toString();">
                @foreach ($opciones as $o)
                    <option value="{{ $o }}" @selected($o === $actual)>{{ $o }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @if ($paginator->hasPages())
    <div class="flex flex-wrap items-center gap-1">
        @if ($paginator->onFirstPage())
            <span class="px-3 py-1.5 rounded-md border border-gray-200 text-gray-300 cursor-not-allowed">‹ Anterior</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="px-3 py-1.5 rounded-md border border-gray-300 bg-white hover:bg-gray-50">‹ Anterior</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="px-2 text-gray-400">…</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $pagina => $enlace)
                    @if ($pagina == $paginator->currentPage())
                        <span aria-current="page" class="px-3 py-1.5 rounded-md bg-blue-600 text-white font-semibold">{{ $pagina }}</span>
                    @else
                        <a href="{{ $enlace }}" class="px-3 py-1.5 rounded-md border border-gray-300 bg-white hover:bg-gray-50">{{ $pagina }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="px-3 py-1.5 rounded-md border border-gray-300 bg-white hover:bg-gray-50">Siguiente ›</a>
        @else
            <span class="px-3 py-1.5 rounded-md border border-gray-200 text-gray-300 cursor-not-allowed">Siguiente ›</span>
        @endif

        @if ($ultima > 7)
        <form method="GET" action="{{ url()->current() }}" class="flex items-center gap-1 ml-2"
              onsubmit="var u = new URL(window.location.href); u.searchParams.set('{{ $paginator->getPageName() }}', this.querySelector('input').value); window.location = u.toString(); return false;">
            <label class="text-xs text-gray-500" for="ir-pagina-{{ $paginator->getPageName() }}">Ir a</label>
            <input id="ir-pagina-{{ $paginator->getPageName() }}" type="number" min="1" max="{{ $ultima }}" placeholder="{{ $paginator->currentPage() }}"
                   class="w-16 border border-gray-300 rounded-md text-xs py-1 px-2">
        </form>
        @endif
    </div>
    @endif
</nav>
@endif
