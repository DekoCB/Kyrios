@extends('layouts.modulo')
@section('titulo', 'Ficha técnica del producto')
@section('subtitulo', \App\Support\EtiquetaProducto::nombrePrincipal($producto))

@section('contenido')
@php
    $celda = 'border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500';
    $input = 'w-full ' . $celda;
    $max = \App\Support\FichaTecnica::MAX_FOTOS;
    $parametroVariante = $variante ? ['variante' => $variante->id] : [];
@endphp

<div class="flex flex-wrap items-center gap-2 mb-4">
    <a href="{{ route('inventario.productos.show', $producto) }}" class="inline-flex items-center gap-2 border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 px-3 py-2 rounded-xl text-sm"><i class="fas fa-arrow-left"></i> Volver al producto</a>
    <a href="{{ route('inventario.productos.ficha.ver', [$producto] + $parametroVariante) }}" target="_blank" class="inline-flex items-center gap-2 border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 px-3 py-2 rounded-xl text-sm"><i class="fas fa-eye text-teal-600"></i> Ver PDF</a>
    <a href="{{ route('inventario.productos.ficha.descargar', [$producto] + $parametroVariante) }}" class="inline-flex items-center gap-2 border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 px-3 py-2 rounded-xl text-sm"><i class="fas fa-download text-blue-700"></i> Descargar PDF</a>
    @if($personalizada)<span class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">Editada a mano</span>@else<span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">Automática</span>@endif
</div>

@if($producto->variantesActivas->count() > 1)
    <div class="bg-white rounded-xl shadow-sm p-4 mb-4">
        <p class="text-xs text-gray-500 mb-2">Cada variante tiene su propia ficha:</p>
        <div class="flex flex-wrap gap-2">
            @foreach($producto->variantesActivas as $v)
                <a href="{{ route('inventario.productos.ficha.editar', [$producto, 'variante' => $v->id]) }}" class="text-xs px-3 py-1.5 rounded-full border {{ $variante && $variante->id === $v->id ? 'bg-blue-900 text-white border-blue-900' : 'border-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $v->nombre_completo }}</a>
            @endforeach
        </div>
    </div>
@endif

@if($errors->any())<div class="mb-4 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm p-3">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif

<form method="POST" action="{{ route('inventario.productos.ficha.guardar', $producto) }}" x-data="{ filas: @js($filas), elegidas: @js($enUso), max: {{ $max }},
        alternar(id) { const i = this.elegidas.indexOf(id); if (i >= 0) { this.elegidas.splice(i, 1); } else if (this.elegidas.length < this.max) { this.elegidas.push(id); } } }" class="space-y-5">
    @csrf @method('PUT')
    <input type="hidden" name="variante_id" value="{{ $variante?->id }}">

    <section class="bg-white rounded-xl shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 mb-1">Aplicaciones</h2>
        <p class="text-xs text-gray-500 mb-2">El texto de la barra «Aplicaciones» de la ficha.</p>
        <textarea name="aplicaciones" rows="3" maxlength="2000" class="{{ $input }}">{{ old('aplicaciones', $aplicaciones) }}</textarea>
    </section>

    <section class="bg-white rounded-xl shadow-sm p-5">
        <div class="flex items-center justify-between mb-2">
            <h2 class="font-semibold text-gray-900">Especificaciones técnicas</h2>
            <button type="button" @click="filas.push({k: '', v: ''})" class="text-xs font-semibold text-blue-700 hover:underline"><i class="fas fa-plus"></i> Añadir especificación</button>
        </div>
        <div class="space-y-1.5">
            <template x-for="(f, i) in filas" :key="i">
                <div class="flex gap-2">
                    <input :name="'filas[' + i + '][k]'" x-model="f.k" maxlength="60" placeholder="Ej. Acabado" aria-label="Nombre de la especificación" class="w-2/5 min-w-0 {{ $celda }}">
                    <input :name="'filas[' + i + '][v]'" x-model="f.v" maxlength="200" placeholder="Ej. gris" aria-label="Valor" class="flex-1 min-w-0 {{ $celda }}">
                    <button type="button" @click="filas.splice(i, 1)" class="px-2 text-red-500 hover:text-red-700" title="Quitar" aria-label="Quitar la especificación"><i class="fas fa-xmark"></i></button>
                </div>
            </template>
            <p x-show="!filas.length" class="text-xs text-gray-400">Sin especificaciones: la ficha dirá «Sin características técnicas registradas».</p>
        </div>
    </section>

    <section class="bg-white rounded-xl shadow-sm p-5">
        <h2 class="font-semibold text-gray-900 mb-1">Imágenes de la ficha <span class="text-xs font-normal text-gray-400">(hasta {{ $max }})</span></h2>
        <p class="text-xs text-gray-500 mb-2">Son las fotos cargadas en el producto; para subir otras use «Fotos» del producto.</p>
        <template x-for="id in elegidas" :key="id"><input type="hidden" name="imagenes[]" :value="id"></template>
        <div class="flex flex-wrap gap-3">
            @forelse($disponibles as $im)
                <label class="relative cursor-pointer">
                    <input type="checkbox" class="sr-only peer" :checked="elegidas.includes({{ $im['id'] }})" @change="alternar({{ $im['id'] }}); $event.target.checked = elegidas.includes({{ $im['id'] }})">
                    <img src="{{ $im['url'] }}" alt="" class="w-24 h-24 object-contain border-2 rounded-lg bg-white border-gray-200 peer-checked:border-blue-600 peer-checked:ring-2 peer-checked:ring-blue-300">
                    <span x-show="elegidas.includes({{ $im['id'] }})" x-cloak class="absolute top-1 right-1 bg-blue-600 text-white text-[10px] font-bold rounded-full w-5 h-5 flex items-center justify-center" x-text="elegidas.indexOf({{ $im['id'] }}) + 1"></span>
                </label>
            @empty
                <p class="text-sm text-gray-400">Este producto no tiene fotos cargadas.</p>
            @endforelse
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <button class="bg-blue-900 hover:bg-blue-800 text-white font-semibold px-6 py-2.5 rounded-xl text-sm"><i class="fas fa-check mr-1"></i>Guardar ficha</button>
        <span class="text-xs text-gray-500">Lo que guarde aquí sale también en la ficha técnica de las cotizaciones (salvo lo que se cambie en una línea de la proforma).</span>
    </div>
</form>

@if($personalizada)
    <form method="POST" action="{{ route('inventario.productos.ficha.guardar', $producto) }}" class="mt-4" data-confirm="La ficha volverá a armarse sola con los datos del producto y se pierde lo editado. ¿Continuar?">
        @csrf @method('PUT')
        <input type="hidden" name="variante_id" value="{{ $variante?->id }}"><input type="hidden" name="restablecer" value="1">
        <button class="text-sm text-gray-500 hover:text-red-600 underline">Volver a la ficha automática</button>
    </form>
@endif
@endsection
