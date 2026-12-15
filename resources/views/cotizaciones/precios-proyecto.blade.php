<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Precios de proyecto - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />


    @php
        $c = $cotizacion;
        $t = $calc['totales'];
        $usd = fn ($v) => 'US$ ' . number_format($v, 2);
        $pen = fn ($v) => 'S/ ' . number_format($v, 2);
    @endphp

    <div class="md:ml-64 p-4 md:p-8">
        <x-header title="Precios de proyecto" subtitle="Cotización {{ $c->codigo }} · {{ $c->cliente->nombre }}" />

        @include('cotizaciones.partials.mensajes')

        <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
            <a href="{{ route('cotizaciones.show', $c) }}" class="text-gray-500 hover:text-gray-800"><i class="fas fa-arrow-left mr-1"></i>Volver a la cotización</a>
            <a href="{{ route('cotizaciones.precios-proyecto.config') }}" class="text-indigo-600 hover:underline"><i class="fas fa-sliders mr-1"></i>Porcentajes base</a>
            <span class="px-2 py-0.5 rounded-full text-xs font-semibold {{ $c->lista_precios === 'proyecto' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600' }}">
                {{ $c->lista_precios === 'proyecto' ? 'Precios de proyecto aplicados' : 'Con precios de lista' }}
            </span>
            @unless($esAdmin)<span class="text-xs text-gray-500"><i class="fas fa-eye mr-1"></i>Consulta: solo Administración puede cambiar o aplicar.</span>@endunless
            @if($esAdmin && !$editable)<span class="text-xs text-amber-600">Solo se pueden cambiar los precios de una cotización pendiente.</span>@endif
        </div>

        <form method="POST" action="{{ route('cotizaciones.precios-proyecto', $c) }}" class="space-y-6">
            @csrf
            <div class="bg-white rounded-xl shadow-sm p-4 grid grid-cols-2 md:grid-cols-5 gap-3 text-sm">
                @foreach([
                    'factor_margen'   => ['Factor de margen (mín. 1)', 'x', 0.1],
                    'descuento'       => ['Descuento / comisión (% máx. ' . (float) $config->descuento_max . ')', '%', 0.5],
                    'comision'        => ['Comisión del vendedor (% de la venta)', '%', 0.5],
                    'nacionalizacion' => ['Nacionalización (% de la compra, ' . (float) $config->nacionalizacion_min . '–' . (float) $config->nacionalizacion_max . ')', '%', 0.5],
                    'factor_euro'     => ['Euro → dólar (solo proveedores europeos)', 'x', 0.01],
                ] as $k => [$etq, $u, $paso])
                    <label class="block">
                        <span class="block text-xs font-medium text-gray-600 mb-1">{{ $etq }}</span>
                        <input type="number" step="{{ $paso }}" name="p[{{ $k }}]" value="{{ $p[$k] }}" @disabled(!$editable)
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg disabled:bg-gray-50">
                    </label>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Precio = costo de fábrica sin IGV × 1,3 (solo proveedor europeo) × factor de margen ÷ (1 − descuento). El costo de fábrica y el flete ya incluyen IGV; el IGV se suma una sola vez a la venta. Tipo de cambio: S/ {{ number_format($tc, 3) }} por dólar.</p>

            <div class="bg-white rounded-xl shadow-sm overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-3 py-2 text-left">Producto</th>
                            <th class="px-3 py-2 text-right">Cant.</th>
                            <th class="px-3 py-2 text-right">Costo fábrica (c/IGV)</th>
                            <th class="px-3 py-2 text-right">Flete (c/IGV)</th>
                            <th class="px-3 py-2 text-center">Europeo</th>
                            <th class="px-3 py-2 text-right">Margen</th>
                            <th class="px-3 py-2 text-right">Precio de lista</th>
                            <th class="px-3 py-2 text-right">Precio proyecto (sin IGV)</th>
                            <th class="px-3 py-2 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($calc['lineas'] as $l)
                            <tr class="{{ $l['sin_costo'] ? 'bg-amber-50' : '' }}">
                                <td class="px-3 py-2"><span class="font-mono text-xs text-gray-500">{{ $l['codigo'] }}</span><br>{{ $l['descripcion'] }}
                                    @if($l['sin_costo'])<br><span class="text-xs text-amber-700"><i class="fas fa-triangle-exclamation"></i> Sin costo de fábrica: complételo.</span>@endif</td>
                                <td class="px-3 py-2 text-right">{{ $l['cantidad'] }}</td>
                                <td class="px-3 py-2 text-right"><input type="number" step="0.01" min="0" name="l[{{ $l['clave'] }}][costo]" value="{{ $l['costo'] }}" @disabled(!$editable) class="w-24 px-2 py-1 border border-gray-300 rounded text-right disabled:bg-gray-50"></td>
                                <td class="px-3 py-2 text-right"><input type="number" step="0.01" min="0" name="l[{{ $l['clave'] }}][flete]" value="{{ $l['flete'] }}" @disabled(!$editable) class="w-20 px-2 py-1 border border-gray-300 rounded text-right disabled:bg-gray-50"></td>
                                <td class="px-3 py-2 text-center"><input type="checkbox" name="l[{{ $l['clave'] }}][europeo]" value="1" @checked($l['europeo']) @disabled(!$editable)></td>
                                <td class="px-3 py-2 text-right"><input type="number" step="0.1" min="1" name="l[{{ $l['clave'] }}][margen]" value="{{ $l['margen'] }}" @disabled(!$editable) class="w-16 px-2 py-1 border border-gray-300 rounded text-right disabled:bg-gray-50"></td>
                                <td class="px-3 py-2 text-right text-gray-500">{{ $pen($l['precio_lista']) }}</td>
                                <td class="px-3 py-2 text-right font-semibold">{{ $usd($l['precio_usd']) }}<br><span class="text-xs font-normal text-gray-500">{{ $pen($l['precio_pen']) }}</span></td>
                                <td class="px-3 py-2 text-right">{{ $usd($l['precio_usd'] * $l['cantidad']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-6 gap-3">
                @foreach([
                    ['Venta (con IGV)', $usd($t['venta']), 'border-blue-500'],
                    ['Compra (costo + flete, sin IGV)', $usd($t['compra']), 'border-gray-400'],
                    ['Nacionalización', $usd($t['nacionalizacion']), 'border-amber-400'],
                    ['Comisión', $usd($t['comision']), 'border-purple-400'],
                    ['Ganancia', $usd($t['ganancia']), $t['ganancia'] >= 0 ? 'border-emerald-500' : 'border-red-500'],
                    ['Margen sobre venta', $t['margen_pct'] . ' %', 'border-emerald-300'],
                ] as [$etq, $v, $cl])
                    <div class="bg-white rounded-xl shadow-sm p-3 border-l-4 {{ $cl }}">
                        <p class="text-[11px] text-gray-500 uppercase tracking-wide">{{ $etq }}</p>
                        <p class="text-lg font-bold text-gray-900">{{ $v }}</p>
                    </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-500">Venta sin IGV: {{ $usd($t['venta_sin_igv']) }} ({{ $pen($t['venta_sin_igv'] * $tc) }}). Ganancia = venta sin IGV − compra − nacionalización − comisión.</p>

            @if($esAdmin)
                <div class="flex flex-wrap gap-2">
                    @if($editable)
                        <button class="bg-gray-800 hover:bg-gray-900 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i class="fas fa-rotate mr-1"></i>Recalcular</button>
                        <button formaction="{{ route('cotizaciones.precios-proyecto.aplicar', $c) }}"
                                data-confirm="Se cambiarán los precios de la cotización por los de proyecto. ¿Aplicar?"
                                class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold px-4 py-2 rounded-lg"><i class="fas fa-check mr-1"></i>Aplicar precios de proyecto</button>
                        @if($c->lista_precios === 'proyecto')
                            <button formaction="{{ route('cotizaciones.precios-proyecto.revertir', $c) }}"
                                    data-confirm="La cotización volverá a sus precios de lista. ¿Continuar?"
                                    class="border border-gray-300 bg-white text-gray-700 text-sm font-semibold px-4 py-2 rounded-lg"><i class="fas fa-undo mr-1"></i>Volver a precios de lista</button>
                        @endif
                    @endif
                </div>
            @endif
        </form>
    </div>
</body>
</html>
