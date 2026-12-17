<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Proyectos - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />

    <div class="md:ml-64 p-4 md:p-8">
        <x-header title="Panel de Proyectos" subtitle="Bienvenido, {{ auth()->user()->name }}" />
        <x-tareas-hoy />
        <x-pendientes />
        <x-cumpleanos />

        <div class="bg-white rounded-lg shadow-md p-6 flex flex-wrap justify-center gap-3 text-sm">
            <a href="{{ route('cronograma.index') }}" class="border border-gray-200 rounded-lg px-4 py-2 hover:bg-gray-50"><i class="fas fa-calendar-days mr-2"></i>Mi cronograma</a>
            <a href="{{ route('inventario.productos.index') }}" class="border border-gray-200 rounded-lg px-4 py-2 hover:bg-gray-50"><i class="fas fa-boxes mr-2"></i>Productos y stock</a>
            <a href="{{ route('catalogos.index') }}" class="border border-gray-200 rounded-lg px-4 py-2 hover:bg-gray-50"><i class="fas fa-book-open mr-2"></i>Catálogos</a>
        </div>
    </div>
</body>
</html>
