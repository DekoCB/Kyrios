@extends('layouts.modulo')
@section('titulo', 'Listas de productos')
@section('subtitulo', 'Las opciones que se eligen al registrar un producto')

@section('contenido')
@php $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm'; @endphp
<form method="GET" class="bg-white rounded-xl shadow-sm p-4 mb-4 flex flex-wrap items-center gap-3">
    <label for="lista" class="text-sm font-semibold text-gray-700">Lista</label>
    <select id="lista" name="lista" onchange="this.form.submit()" class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm bg-white">
        @foreach($titulos as $clave => $titulo)<option value="{{ $clave }}" @selected($clave === $lista)>{{ $titulo }}</option>@endforeach
    </select>
    <a href="{{ route('catalogo.marcas.index') }}" class="text-sm text-blue-700 hover:underline ml-auto"><i class="fas fa-trademark mr-1"></i>Las marcas se gestionan aquí</a>
</form>

@if($errors->any())<div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-3 mb-4 rounded-lg text-sm">{{ $errors->first() }}</div>@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-xl shadow-sm overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr><th class="px-4 py-2 text-left">{{ $titulos[$lista] }} ({{ $opciones->count() }})</th><th class="px-3 py-2 text-center">Estado</th><th class="px-3 py-2"></th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($opciones as $o)
                    @php $nombre = $conCodigo ? $o->nombre : $o->valor; @endphp
                    <tr x-data="{ editar: false }">
                        <td class="px-4 py-2">
                            <span x-show="!editar" class="font-medium text-gray-800">@if($conCodigo)<span class="text-gray-400 mr-2">{{ $o->codigo }}</span>@endif{{ $nombre }}</span>
                            <form x-show="editar" x-cloak method="POST" class="flex flex-wrap gap-2" action="{{ $conCodigo ? route('catalogo.listas.tipos.update', [$lista, $o->id]) : route('catalogo.listas.update', $o->id) }}">@csrf @method('PUT')
                                <input name="{{ $conCodigo ? 'nombre' : 'valor' }}" value="{{ $nombre }}" required maxlength="100" class="border border-gray-300 rounded-lg px-3 py-2 text-sm flex-1" aria-label="Nombre">
                                <select name="estado" class="border border-gray-300 rounded-lg px-2 py-2 text-sm bg-white"><option value="activo" @selected($o->estado === 'activo')>Activo</option><option value="inactivo" @selected($o->estado === 'inactivo')>Inactivo</option></select>
                                <button class="px-3 rounded-lg bg-blue-900 text-white text-xs font-semibold">Guardar</button>
                                <button type="button" @click="editar = false" class="px-3 rounded-lg border border-gray-300 text-xs">Cancelar</button>
                            </form>
                        </td>
                        <td class="px-3 py-2 text-center"><span class="text-xs px-2 py-0.5 rounded-full {{ $o->estado === 'activo' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($o->estado) }}</span></td>
                        <td class="px-3 py-2 text-right whitespace-nowrap">
                            <button type="button" @click="editar = true" x-show="!editar" class="text-blue-700 hover:underline text-xs mr-3">Editar</button>
                            @unless($conCodigo)
                                <form method="POST" action="{{ route('catalogo.listas.destroy', $o->id) }}" class="inline" data-confirm="¿Quitar «{{ $nombre }}» de la lista?">@csrf @method('DELETE')
                                    <button class="text-red-600 hover:text-red-800 text-xs" aria-label="Eliminar {{ $nombre }}"><i class="fas fa-trash"></i></button></form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-8 text-center text-gray-400">Esta lista está vacía.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ $conCodigo ? route('catalogo.listas.tipos.store', $lista) : route('catalogo.listas.store') }}" class="bg-white rounded-xl shadow-sm p-5 space-y-3 h-fit">
        @csrf
        <h2 class="font-bold text-gray-800">Añadir opción</h2>
        @if($conCodigo)
            <input name="nombre" value="{{ old('nombre') }}" required maxlength="100" placeholder="Nombre" class="{{ $input }}">
            <input name="codigo" value="{{ old('codigo') }}" required maxlength="2" placeholder="Código de 2 letras o números" class="{{ $input }} uppercase">
            @if($lista === 'tipo_producto')
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="usa_luminaria" value="1" class="rounded border-gray-300">Su código incluye el tipo de luminaria</label>
            @endif
            <p class="text-xs text-gray-500">El código forma parte del código KY- del producto y no se puede cambiar después.</p>
        @else
            <input type="hidden" name="lista" value="{{ $lista }}">
            <input name="valor" value="{{ old('valor') }}" required maxlength="80" placeholder="Nueva opción" class="{{ $input }}">
            <p class="text-xs text-gray-500">Renombrar o quitar una opción no cambia los productos ya registrados.</p>
        @endif
        <button class="w-full bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 rounded-lg text-sm"><i class="fas fa-plus mr-1"></i>Añadir</button>
    </form>
</div>
@endsection
