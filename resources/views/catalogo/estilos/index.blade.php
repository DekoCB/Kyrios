@extends('layouts.modulo')
@section('titulo', 'Estilos de producto')
@section('subtitulo', 'Clásico, moderno, industrial… los que se pueden marcar en cada producto')

@section('contenido')
@php $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm'; @endphp
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2">
        <form method="GET" class="bg-white rounded-xl shadow-sm p-4 mb-4 flex flex-wrap items-center gap-2">
            <input name="buscar" value="{{ request('buscar') }}" placeholder="Buscar estilo" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm">
            <select name="estado" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
                <option value="">Todos</option><option value="activo" @selected(request('estado') === 'activo')>Activos</option><option value="inactivo" @selected(request('estado') === 'inactivo')>Inactivos</option>
            </select>
            <button class="px-4 py-1.5 rounded-lg text-sm font-semibold text-blue-700 border border-blue-300 hover:bg-blue-50">Filtrar</button>
        </form>

        <div class="bg-white rounded-xl shadow-sm overflow-hidden">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr><th class="px-4 py-2 text-left">Estilo</th><th class="px-3 py-2 text-center">Productos</th><th class="px-3 py-2 text-center">Estado</th><th class="px-3 py-2"></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($estilos as $e)
                        @php $uso = $usos[$e->slug] ?? 0; @endphp
                        <tr x-data="{ editar: false }">
                            <td class="px-4 py-2">
                                <span x-show="!editar" class="font-medium text-gray-800">{{ $e->nombre }}</span>
                                <form x-show="editar" x-cloak method="POST" action="{{ route('catalogo.estilos.update', $e) }}" id="editar-{{ $e->id }}" class="flex gap-2">@csrf @method('PUT')
                                    <input name="nombre" value="{{ $e->nombre }}" required maxlength="80" class="{{ $input }}" aria-label="Nombre del estilo">
                                    <select name="estado" class="border border-gray-300 rounded-lg px-2 py-2 text-sm bg-white"><option value="activo" @selected($e->estado === 'activo')>Activo</option><option value="inactivo" @selected($e->estado === 'inactivo')>Inactivo</option></select>
                                    <button class="px-3 rounded-lg bg-blue-900 text-white text-xs font-semibold">Guardar</button>
                                    <button type="button" @click="editar = false" class="px-3 rounded-lg border border-gray-300 text-xs">Cancelar</button>
                                </form>
                            </td>
                            <td class="px-3 py-2 text-center text-gray-600">{{ $uso }}</td>
                            <td class="px-3 py-2 text-center"><span class="text-xs px-2 py-0.5 rounded-full {{ $e->estado === 'activo' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($e->estado) }}</span></td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <button type="button" @click="editar = true" x-show="!editar" class="text-blue-700 hover:underline text-xs mr-3">Editar</button>
                                <form method="POST" action="{{ route('catalogo.estilos.destroy', $e) }}" class="inline" data-confirm="¿Eliminar el estilo «{{ $e->nombre }}»?">@csrf @method('DELETE')
                                    <button class="text-red-600 hover:text-red-800 text-xs" title="{{ $uso ? 'Lo usan ' . $uso . ' producto(s): no se puede eliminar' : 'Eliminar' }}" aria-label="Eliminar {{ $e->nombre }}"><i class="fas fa-trash"></i></button></form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">No hay estilos con ese filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <form method="POST" action="{{ route('catalogo.estilos.store') }}" class="bg-white rounded-xl shadow-sm p-5 space-y-3 h-fit">
        @csrf
        <h2 class="font-bold text-gray-800">Añadir estilo</h2>
        <input name="nombre" value="{{ old('nombre') }}" required maxlength="80" placeholder="Ej. Art déco" class="{{ $input }}">
        @error('nombre')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
        <button class="w-full bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 rounded-lg text-sm"><i class="fas fa-plus mr-1"></i>Añadir</button>
        <p class="text-xs text-gray-500">Los estilos activos aparecen para marcar en cada producto y como filtro en la lista de productos. Un estilo que ya usan productos no se puede eliminar: desactívelo.</p>
    </form>
</div>
@endsection
