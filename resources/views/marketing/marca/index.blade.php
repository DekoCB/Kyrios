@extends('layouts.modulo')
@section('titulo', 'Manual de marca y recursos gráficos')
@section('subtitulo', 'Biblioteca de identidad corporativa')

@section('contenido')
@php
    use App\Models\Marketing\RecursoMarca;
    $input = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm';
@endphp

<div class="bg-white rounded-xl shadow-sm p-5 mb-6 flex items-center gap-3">
    <i class="fas fa-folder-open text-emerald-600 text-xl"></i>
    <div><h2 class="font-bold text-gray-800">Biblioteca de identidad corporativa</h2>
        <p class="text-xs text-gray-500">Solo Marketing y Administración pueden ver y descargar estos archivos. Al subir una versión nueva con el mismo título, la anterior queda en el historial.</p></div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    @foreach(RecursoMarca::CATEGORIAS as $clave => [$titulo, $descripcion, $icono])
        @php
            $lista = $recursos->get($clave, collect());
            $vigentes = $lista->where('vigente', true);
            $anteriores = $lista->where('vigente', false)->groupBy('titulo');
        @endphp
        <section class="bg-white rounded-xl shadow-sm p-5" id="marca-{{ $clave }}" x-data="{ subir: false }">
            <div class="flex items-start justify-between gap-3 mb-3">
                <div><p class="text-2xl text-gray-700"><i class="fas {{ $icono }}"></i></p>
                    <h3 class="font-bold text-gray-900 mt-1">{{ $titulo }}</h3>
                    <p class="text-sm text-gray-500">{{ $descripcion }}</p></div>
                <button type="button" @click="subir = !subir" class="text-sm font-semibold text-blue-700 border border-blue-300 hover:bg-blue-50 rounded-lg px-3 py-1.5 whitespace-nowrap"><i class="fas fa-upload mr-1"></i>Subir archivo</button>
            </div>

            <form x-show="subir" x-cloak method="POST" action="{{ route('marketing.marca.store') }}" enctype="multipart/form-data" class="bg-gray-50 rounded-lg p-3 space-y-2 mb-4">
                @csrf <input type="hidden" name="categoria" value="{{ $clave }}">
                <input name="titulo" required maxlength="150" placeholder="Título (ej. {{ $clave === 'manual' ? 'Manual de marca 2026' : 'Logotipo principal' }})" class="{{ $input }}">
                <div class="grid grid-cols-2 gap-2">
                    <input name="version" maxlength="40" placeholder="Versión (ej. v2.1)" class="{{ $input }}">
                    <input name="notas" maxlength="1000" placeholder="Nota (ej. fondo blanco)" class="{{ $input }}">
                </div>
                <input type="file" name="archivo" required class="text-sm w-full" accept=".pdf,.png,.jpg,.jpeg,.webp,.svg,.ai,.eps,.psd,.zip">
                <p class="text-xs text-gray-500">PDF, PNG, JPG, WEBP, SVG, AI, EPS, PSD o ZIP · hasta 50 MB.</p>
                @if($errors->has('archivo') || $errors->has('titulo'))<p class="text-xs text-red-600">{{ $errors->first('archivo') ?: $errors->first('titulo') }}</p>@endif
                <button class="w-full bg-blue-900 hover:bg-blue-800 text-white font-semibold py-2 rounded-lg text-sm">Guardar en {{ $titulo }}</button>
            </form>

            @forelse($vigentes as $r)
                <div class="flex items-center gap-3 py-3 border-t border-gray-100">
                    @if($r->es_imagen)
                        <a href="{{ route('marketing.marca.ver', $r) }}" target="_blank" rel="noopener" class="w-16 h-16 rounded-lg border border-gray-200 bg-gray-50 flex items-center justify-center shrink-0 overflow-hidden"><img src="{{ route('marketing.marca.ver', $r) }}" alt="{{ $r->titulo }}" class="max-w-full max-h-full object-contain" loading="lazy"></a>
                    @else
                        <span class="w-16 h-16 rounded-lg bg-gray-100 text-gray-500 flex items-center justify-center shrink-0 text-xs font-bold uppercase">{{ $r->formato }}</span>
                    @endif
                    <div class="flex-1 min-w-0 text-sm">
                        <p class="font-semibold text-gray-800 truncate" title="{{ $r->titulo }}">{{ $r->titulo }}@if($r->version) <span class="ml-1 text-xs font-normal text-gray-500">{{ $r->version }}</span>@endif</p>
                        <p class="text-xs text-gray-500">{{ strtoupper($r->formato) }} · {{ $r->tamano_legible }} · {{ $r->created_at->format('d/m/Y') }}{{ $r->usuario ? ' · ' . $r->usuario->name : '' }}</p>
                        @if($r->notas)<p class="text-xs text-gray-400 truncate" title="{{ $r->notas }}">{{ $r->notas }}</p>@endif
                    </div>
                    <a href="{{ route('marketing.marca.descargar', $r) }}" class="text-blue-700 hover:text-blue-900 px-2" title="Descargar" aria-label="Descargar {{ $r->titulo }}"><i class="fas fa-download"></i></a>
                    <form method="POST" action="{{ route('marketing.marca.destroy', $r) }}" data-confirm="¿Eliminar «{{ $r->titulo }}»{{ $r->version ? ' ' . $r->version : '' }}?">@csrf @method('DELETE')
                        <button class="text-red-500 hover:text-red-700 px-2" title="Eliminar" aria-label="Eliminar {{ $r->titulo }}"><i class="fas fa-trash"></i></button></form>
                </div>
            @empty
                <p class="text-sm text-gray-400 border-t border-gray-100 pt-4">Todavía no hay archivos. Use «Subir archivo».</p>
            @endforelse

            @if($anteriores->isNotEmpty())
                <details class="mt-2 border-t border-gray-100 pt-2">
                    <summary class="text-xs text-gray-500 cursor-pointer select-none">Versiones anteriores ({{ $anteriores->flatten()->count() }})</summary>
                    <div class="mt-2 space-y-1">
                        @foreach($anteriores->flatten() as $r)
                            <div class="flex items-center gap-2 text-xs text-gray-600">
                                <span class="flex-1 truncate">{{ $r->titulo }}{{ $r->version ? ' · ' . $r->version : '' }} · {{ strtoupper($r->formato) }} · {{ $r->created_at->format('d/m/Y') }}</span>
                                <a href="{{ route('marketing.marca.descargar', $r) }}" class="text-blue-700 hover:underline">Descargar</a>
                                <form method="POST" action="{{ route('marketing.marca.destroy', $r) }}" data-confirm="¿Eliminar esta versión anterior?">@csrf @method('DELETE')<button class="text-red-500 hover:text-red-700" aria-label="Eliminar versión anterior"><i class="fas fa-trash"></i></button></form>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        </section>
    @endforeach
</div>
@endsection
