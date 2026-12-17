<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuarios - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
<x-sidebar :role="auth()->user()->role->nombre" />
<div class="md:ml-64 p-4 md:p-8">
    <x-header title="Usuarios" subtitle="Consulta del equipo (solo lectura)" />
    <form method="GET" class="mb-4 flex gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, correo o rol…" class="flex-1 max-w-md px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
        <button class="px-4 py-2 bg-blue-900 text-white rounded-lg"><i class="fas fa-search mr-1"></i>Buscar</button>
    </form>
    <div class="bg-white rounded-lg shadow-md overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Correo</th><th class="px-4 py-3">Rol</th><th class="px-4 py-3">Estado</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($users as $u)
                    <tr><td class="px-4 py-2 font-medium text-gray-900">{{ $u->name }}</td><td class="px-4 py-2 text-gray-600">{{ $u->email }}</td><td class="px-4 py-2">{{ $u->role?->nombre }}</td>
                        <td class="px-4 py-2"><span class="px-2 py-0.5 rounded-full text-xs {{ $u->estado === 'activo' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($u->estado) }}</span></td></tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Sin resultados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
</div>
</body>
</html>
