@extends('layouts.modulo')
@section('titulo', 'Resultados mensuales')
@section('subtitulo', 'Registro de indicadores y resultados por red social')

@section('contenido')
@php
    use App\Models\Marketing\ResultadoMensual;
    use App\Support\Marketing;
    $input = 'w-full border border-gray-300 rounded-xl px-3 py-2.5 text-sm focus:ring-2 focus:ring-blue-500';
    $placeholders = ['seguidores' => 'Ej. 2650', 'alcance' => 'Ej. 18000', 'interacciones' => 'Ej. 1100', 'reproducciones' => 'Ej. 10500', 'publicaciones' => 'Ej. 18', 'consultas' => 'Ej. 32'];
@endphp

<div class="grid grid-cols-1 xl:grid-cols-3 gap-6 mb-6">
    {{-- Formulario --}}
    <div class="xl:col-span-1 bg-white rounded-xl shadow-sm p-5 h-fit">
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-gray-800">Registro mensual de resultados</h2>
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full {{ $registro ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-700' }}">{{ $registro ? 'Editando registro' : 'Nuevo registro' }}</span>
        </div>

        {{-- Elegir mes y red: carga el registro si ya existe --}}
        <form method="GET" class="grid grid-cols-2 gap-3 mb-4" id="elegir-periodo">
            <label class="block text-xs text-gray-500">Mes
                <select name="mes" onchange="this.form.submit()" class="{{ $input }} mt-1 bg-white">
                    @foreach($meses as $m)<option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $mes->format('Y-m'))>{{ $controller->nombreMes($m) }}</option>@endforeach
                </select></label>
            <label class="block text-xs text-gray-500">Red social
                <select name="red" onchange="this.form.submit()" class="{{ $input }} mt-1 bg-white">
                    @foreach(ResultadoMensual::REDES as $r)<option value="{{ $r }}" @selected($r === $red)>{{ Marketing::nombreRed($r) }}</option>@endforeach
                </select></label>
        </form>

        <form method="POST" action="{{ route('marketing.resultados.store') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="mes" value="{{ $mes->format('Y-m') }}"><input type="hidden" name="red" value="{{ $red }}">
            <h3 class="text-sm font-semibold text-gray-800 pt-1">Datos del rendimiento</h3>
            @error('seguidores')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <div class="grid grid-cols-2 gap-3">
                @foreach(ResultadoMensual::INDICADORES as $campo => $etiqueta)
                    <label class="block text-xs text-gray-500">{{ $etiqueta }}
                        <input type="number" min="0" step="1" name="{{ $campo }}" value="{{ old($campo, $registro?->{$campo}) }}" placeholder="{{ $placeholders[$campo] }}" class="{{ $input }} mt-1">
                        @if($campo !== 'seguidores')@error($campo)<span class="text-red-600">{{ $message }}</span>@enderror @endif
                    </label>
                @endforeach
            </div>
            <label class="block text-xs text-gray-500">Observaciones del mes
                <textarea name="observaciones" rows="3" maxlength="2000" placeholder="Ej. Los Reels de instalaciones tuvieron mayor alcance…" class="{{ $input }} mt-1">{{ old('observaciones', $registro?->observaciones) }}</textarea></label>
            <button class="w-full bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2.5 rounded-xl text-sm"><i class="fas fa-check mr-1"></i>{{ $registro ? 'Actualizar registro' : 'Guardar registro' }}</button>
        </form>
        @if($registro)
            <form method="POST" action="{{ route('marketing.resultados.destroy', $registro) }}" data-confirm="¿Eliminar el registro de {{ Marketing::nombreRed($red) }} de {{ $controller->nombreMes($mes) }}?" class="mt-2 text-center">@csrf @method('DELETE')
                <button class="text-xs text-red-600 hover:underline">Eliminar este registro</button></form>
            <p class="text-xs text-gray-400 mt-2 text-center">Última carga: {{ $registro->updated_at->format('d/m/Y H:i') }}{{ $registro->usuario ? ' · ' . $registro->usuario->name : '' }}</p>
        @endif
    </div>

    {{-- Gráfico --}}
    <div class="xl:col-span-2 bg-white rounded-xl shadow-sm p-5">
        <h2 class="font-bold text-gray-800 mb-3">Seguidores por mes (últimos 12 meses)</h2>
        @if(collect($grafico['series'])->flatMap(fn ($s) => $s['datos'])->filter(fn ($d) => $d !== null)->isEmpty())
            <p class="text-sm text-gray-500">Aún no hay seguidores registrados. Cuando cargue los primeros meses, aquí se verá cómo crece cada red.</p>
        @else
            <div style="height: 300px"><canvas id="grafico-resultados" aria-label="Seguidores por mes y por red"></canvas></div>
            <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
            <script>
                (function () {
                    const g = @json($grafico);
                    new Chart(document.getElementById('grafico-resultados'), {
                        type: 'line',
                        data: { labels: g.etiquetas, datasets: g.series.map(s => ({ label: s.nombre, data: s.datos, borderColor: s.color, backgroundColor: s.color, tension: 0.25, spanGaps: true, pointRadius: 3 })) },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: false, ticks: { precision: 0 } } } },
                    });
                })();
            </script>
        @endif
    </div>
</div>

{{-- Historial por red --}}
<div class="space-y-5">
    @foreach(ResultadoMensual::REDES as $r)
        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <div class="px-5 py-3 border-b flex items-center gap-2">
                <span class="inline-flex w-8 h-8 rounded-full items-center justify-center {{ Marketing::claseRed($r) }}"><i class="{{ Marketing::iconoRed($r) }}"></i></span>
                <h3 class="font-semibold text-gray-800">{{ Marketing::nombreRed($r) }}</h3>
            </div>
            @if(empty($historial[$r]))
                <p class="px-5 py-4 text-sm text-gray-500">Sin registros todavía.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                            <tr><th class="px-4 py-2 text-left">Mes</th>
                                @foreach(ResultadoMensual::INDICADORES as $etq)<th class="px-3 py-2 text-right">{{ $etq }}</th>@endforeach
                                <th class="px-3 py-2 text-left">Observaciones</th><th class="px-3 py-2"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($historial[$r] as $h)
                                @php $f = $h['fila']; @endphp
                                <tr>
                                    <td class="px-4 py-2 font-medium text-gray-800 whitespace-nowrap">{{ $controller->nombreMes($f->mes) }}</td>
                                    @foreach(array_keys(ResultadoMensual::INDICADORES) as $c)
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ Marketing::numero($f->{$c}) }}
                                            @if(isset($h['variacion'][$c]) && $h['variacion'][$c] !== null)
                                                <span class="block text-[11px] {{ $h['variacion'][$c] >= 0 ? 'text-emerald-600' : 'text-red-600' }}">{{ $h['variacion'][$c] >= 0 ? '▲' : '▼' }} {{ number_format(abs($h['variacion'][$c]), 1) }} %</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="px-3 py-2 text-xs text-gray-500 max-w-xs truncate" title="{{ $f->observaciones }}">{{ $f->observaciones ?: '—' }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap"><a href="{{ route('marketing.resultados.index', ['mes' => $f->mes->format('Y-m'), 'red' => $r]) }}" class="text-blue-700 hover:underline text-xs">Editar</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</div>
@endsection
