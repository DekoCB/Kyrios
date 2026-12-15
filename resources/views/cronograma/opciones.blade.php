<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tipos y relaciones de programas - {{ config('app.name') }}</title>
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    @include('partials.tema-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50">
    <x-sidebar :role="auth()->user()->role->nombre" />

    <div class="md:ml-64 p-4 md:p-8">
        <x-header title="Tipos y relaciones de programas" subtitle="Añada, renombre, coloree o quite las opciones que se ofrecen al programar" />

        @include('cotizaciones.partials.mensajes')
        @if($errors->any())
            <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-lg text-sm">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        @endif

        <a href="{{ route('cronograma.index') }}" class="text-sm text-blue-700 hover:underline"><i class="fas fa-arrow-left mr-1"></i>Volver al cronograma</a>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 mt-4 max-w-6xl">
            @foreach($grupos as $grupo => $titulo)
                <section class="bg-white rounded-xl shadow-sm p-5" data-grupo="{{ $grupo }}">
                    <h2 class="font-bold text-gray-900 mb-1">{{ $titulo }}</h2>
                    <p class="text-xs text-gray-500 mb-4">
                        @if($grupo === 'tipo') Cada tipo tiene su color en el calendario. @else Es lo que se elige en «Relación» al programar. @endif
                        Si una opción ya se usó en algún programa no se borra: se desactiva.
                    </p>

                    <div class="space-y-2">
                        @foreach($opciones[$grupo] ?? [] as $o)
                            @php $n = $usos[$grupo][$o->clave] ?? 0; @endphp
                            <div class="flex flex-wrap items-center gap-2 border border-gray-200 rounded-lg p-2 {{ $o->activo ? '' : 'bg-gray-50 opacity-70' }}">
                                <form method="POST" action="{{ route('cronograma.opciones.update', $o) }}" class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
                                    @csrf @method('PUT')
                                    @if($grupo === 'tipo')<input type="color" name="color" value="{{ $o->color ?? \App\Models\CronogramaOpcion::COLOR_NEUTRO }}" class="w-9 h-9 rounded border border-gray-300 p-0.5 bg-white" title="Color en el calendario">@endif
                                    <input type="text" name="nombre" value="{{ $o->nombre }}" required maxlength="80" class="flex-1 min-w-[10rem] px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                    <label class="inline-flex items-center gap-1 text-xs text-gray-600"><input type="checkbox" name="activo" value="1" @checked($o->activo)> Activo</label>
                                    <button class="text-xs font-semibold text-blue-700 border border-blue-300 hover:bg-blue-50 rounded-lg px-2.5 py-1.5">Guardar</button>
                                </form>
                                <span class="text-xs text-gray-400">{{ $n }} uso(s)</span>
                                <form method="POST" action="{{ route('cronograma.opciones.destroy', $o) }}" data-confirm="¿Eliminar «{{ $o->nombre }}»?">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-red-600 hover:underline px-1" title="Eliminar"><i class="fas fa-trash"></i></button>
                                </form>
                            </div>
                        @endforeach
                    </div>

                    <form method="POST" action="{{ route('cronograma.opciones.store') }}" class="flex flex-wrap items-center gap-2 mt-4 pt-4 border-t border-gray-100">
                        @csrf
                        <input type="hidden" name="grupo" value="{{ $grupo }}">
                        @if($grupo === 'tipo')<input type="color" name="color" value="#BDD7EE" class="w-9 h-9 rounded border border-gray-300 p-0.5 bg-white" title="Color en el calendario">@endif
                        <input type="text" name="nombre" required maxlength="80" placeholder="{{ $grupo === 'tipo' ? 'Nuevo tipo de programa…' : 'Nueva relación…' }}" class="flex-1 min-w-[10rem] px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                        <button class="bg-blue-900 hover:bg-blue-800 text-white text-sm font-semibold rounded-lg px-4 py-1.5"><i class="fas fa-plus mr-1"></i>Añadir</button>
                    </form>
                </section>
            @endforeach
        </div>
    </div>
</body>
</html>
