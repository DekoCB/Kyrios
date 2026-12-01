{{-- Selector flotante dólares / soles en las pantallas de Finanzas; los montos ya llegan convertidos y los gráficos usan KYR_MONEDA --}}
@auth
@if(request()->routeIs(...\App\Support\Moneda::RUTAS_FINANZAS))
@php $monedaVista = \App\Support\Moneda::mostrada(); @endphp
<script>window.KYR_MONEDA = {!! json_encode(['codigo' => $monedaVista, 'simbolo' => \App\Support\Moneda::simbolo(), 'factor' => \App\Support\Moneda::factor()]) !!};</script>
<template id="kyr-moneda-plantilla">
    <form method="POST" action="{{ route('moneda-finanzas') }}" data-sin-corrector class="fixed bottom-4 right-4 z-40 flex items-center gap-1 rounded-full border border-gray-200 bg-white p-1 text-xs shadow-lg print:hidden" title="Moneda en que se muestran los montos (tipo de cambio {{ number_format(\App\Models\TipoCambio::actual(), 3) }})">
        @csrf
        <span class="px-2 text-gray-500"><i class="fas fa-coins mr-1"></i>Ver en</span>
        <button name="moneda" value="USD" class="rounded-full px-3 py-1 font-semibold {{ $monedaVista === 'USD' ? 'bg-blue-900 text-white' : 'text-gray-600 hover:bg-gray-100' }}">US$ Dólares</button>
        <button name="moneda" value="PEN" class="rounded-full px-3 py-1 font-semibold {{ $monedaVista === 'PEN' ? 'bg-blue-900 text-white' : 'text-gray-600 hover:bg-gray-100' }}">S/ Soles</button>
    </form>
</template>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var p = document.getElementById('kyr-moneda-plantilla');
        if (p) document.body.appendChild(p.content.cloneNode(true));
    });
</script>
@endif
@endauth
