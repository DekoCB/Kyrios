@props(['placeholder' => 'Buscar…', 'nombre' => 'q'])
{{-- Buscador de un listado: mantiene los demás filtros de la dirección y vuelve a la primera página. Se atiende con App\Support\Buscador. --}}
<form method="GET" action="{{ url()->current() }}" role="search" data-buscar-lista {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2 mb-4']) }}>
    @foreach(request()->except([$nombre, 'page', 'pc', 'pb']) as $clave => $valor)
        @if(is_scalar($valor))<input type="hidden" name="{{ $clave }}" value="{{ $valor }}">@endif
    @endforeach
    <div class="relative flex-1 min-w-[14rem] max-w-md">
        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs pointer-events-none"></i>
        <input type="search" name="{{ $nombre }}" value="{{ request($nombre) }}" placeholder="{{ $placeholder }}" autocomplete="off" aria-label="{{ $placeholder }}"
               class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500">
    </div>
    <button class="px-4 py-2 bg-blue-900 hover:bg-blue-800 text-white text-sm font-medium rounded-lg">Buscar</button>
    @if(request()->filled($nombre))
        <a href="{{ request()->fullUrlWithQuery([$nombre => null, 'page' => null]) }}" class="text-sm text-blue-700 hover:underline">Limpiar</a>
    @endif
</form>
