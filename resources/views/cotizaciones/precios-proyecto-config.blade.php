<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Porcentajes de precios de proyecto - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />


    <div class="md:ml-64 p-4 md:p-8">
        <x-header title="Porcentajes base de precios de proyecto" subtitle="Valores por defecto de cada cálculo; cada cotización puede ajustarlos" />
        @include('cotizaciones.partials.mensajes')
        <a href="{{ url()->previous() }}" class="text-sm text-gray-500 hover:text-gray-800"><i class="fas fa-arrow-left mr-1"></i>Volver</a>

        <form method="POST" action="{{ route('cotizaciones.precios-proyecto.config.guardar') }}" class="bg-white rounded-xl shadow-sm p-5 mt-4 max-w-2xl grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            @csrf @method('PUT')
            @foreach([
                'factor_margen'       => 'Factor de margen por defecto (mínimo 1)',
                'descuento'           => 'Descuento / comisión por defecto (%)',
                'descuento_max'       => 'Descuento máximo permitido (%)',
                'comision'            => 'Comisión del vendedor por defecto (% de la venta sin IGV)',
                'nacionalizacion'     => 'Nacionalización por defecto (% de la compra)',
                'nacionalizacion_min' => 'Nacionalización mínima (%)',
                'nacionalizacion_max' => 'Nacionalización máxima (%)',
                'factor_euro'         => 'Factor euro → dólar (solo proveedores europeos)',
            ] as $k => $etq)
                <label class="block">
                    <span class="block text-xs font-medium text-gray-600 mb-1">{{ $etq }}</span>
                    <input type="number" step="0.01" name="{{ $k }}" value="{{ old($k, (float) $config->$k) }}" @disabled(!$editable)
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg disabled:bg-gray-50">
                    @error($k)<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
            @endforeach
            @if($editable)
                <div class="sm:col-span-2"><button class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2 rounded-lg">Guardar</button></div>
            @else
                <p class="sm:col-span-2 text-xs text-gray-500">Solo Administración puede cambiar estos valores.</p>
            @endif
        </form>
    </div>
</body>
</html>
