@extends('layouts.modulo')
@section('titulo', 'Tareas del día')
@section('subtitulo', 'Lo que cada persona del equipo tiene por hacer, un tablero por día')

@section('contenido')
@php
    $prioridades = collect(\App\Models\Tarea::PRIORIDADES)->map(fn ($p, $k) => ['clave' => $k, 'nombre' => $p[0], 'clases' => $p[1], 'orden' => $p[2]])->values();
@endphp

<div x-data="tablero({{ \Illuminate\Support\Js::from([
        'personas' => $personas, 'tareas' => $tareas, 'yo' => $yo, 'esAdmin' => $esAdmin, 'fecha' => $fecha->toDateString(), 'prioridades' => $prioridades,
        'etiquetas' => $etiquetas, 'colores' => $colores, 'eventos' => $eventos, 'repeticiones' => $repeticiones, 'recordatorios' => $recordatorios,
        'urls' => ['tareas' => route('tareas.store'), 'base' => url('/tareas'), 'pendientes' => route('tareas.pendientes'), 'clientes' => route('tareas.clientes'), 'cronograma' => url('/cronograma')],
    ]) }})" x-cloak>

    {{-- Barra del día --}}
    <div class="flex flex-wrap items-center gap-2 mb-5">
        <a href="{{ route('tareas.index', ['fecha' => $fecha->copy()->subDay()->toDateString()]) }}" class="px-3 py-2 bg-white border border-gray-200 rounded-lg text-sm hover:bg-gray-50" title="Día anterior"><i class="fas fa-chevron-left"></i></a>
        <form method="GET" class="inline"><input type="date" name="fecha" value="{{ $fecha->toDateString() }}" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm"></form>
        <a href="{{ route('tareas.index', ['fecha' => $fecha->copy()->addDay()->toDateString()]) }}" class="px-3 py-2 bg-white border border-gray-200 rounded-lg text-sm hover:bg-gray-50" title="Día siguiente"><i class="fas fa-chevron-right"></i></a>
        @unless($fecha->isToday())<a href="{{ route('tareas.index') }}" class="px-3 py-2 text-sm text-blue-700 hover:underline">Hoy</a>@endunless
        <span class="text-sm font-medium text-gray-700 hidden sm:inline">{{ $fecha->isoFormat('dddd D [de] MMMM') }}</span>

        <label class="ml-auto inline-flex items-center gap-2 text-sm text-gray-600 cursor-pointer"><input type="checkbox" x-model="soloMias" class="rounded border-gray-300"> Solo las mías</label>
        @if($pendientesAnteriores > 0)
            <button type="button" @click="abrirPendientes()" class="px-4 py-2 text-sm border border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 rounded-lg"><i class="fas fa-arrow-right-arrow-left mr-1"></i>Ver {{ $pendientesAnteriores }} pendiente(s) de días anteriores</button>
        @endif
    </div>

    {{-- Resumen del día --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5 max-w-2xl">
        <div class="bg-white rounded-xl shadow-sm p-3 text-center"><p class="text-2xl font-bold text-gray-900" x-text="tareas.length"></p><p class="text-xs text-gray-500">Tareas</p></div>
        <div class="bg-white rounded-xl shadow-sm p-3 text-center"><p class="text-2xl font-bold text-emerald-600" x-text="tareas.filter(t => t.estado === 'hecha').length"></p><p class="text-xs text-gray-500">Hechas</p></div>
        <div class="bg-white rounded-xl shadow-sm p-3 text-center"><p class="text-2xl font-bold text-amber-600" x-text="tareas.filter(t => t.estado !== 'hecha').length"></p><p class="text-xs text-gray-500">Por hacer</p></div>
        <div class="bg-white rounded-xl shadow-sm p-3 text-center"><p class="text-2xl font-bold text-blue-700" x-text="fmt(tareas.filter(t => t.estado !== 'hecha').reduce((s, t) => s + (t.horas_dia || 0), 0)) + ' h'"></p><p class="text-xs text-gray-500">Horas por hacer</p></div>
    </div>

    {{-- Tablero --}}
    <div class="flex gap-4 overflow-x-auto pb-4 items-start">
        <template x-for="p in personasVisibles" :key="p.id">
            <section class="w-72 shrink-0 bg-gray-100 border border-gray-200 rounded-2xl p-3" :data-persona="p.id">
                <header class="mb-3">
                    <div class="flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full bg-blue-700 text-white text-xs font-bold flex items-center justify-center" x-text="p.iniciales"></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-semibold text-gray-900 truncate" x-text="p.id === yo ? p.nombre + ' (tú)' : p.nombre"></p>
                            <p class="text-[11px] text-gray-500" x-text="p.rol"></p>
                        </div>
                        <span class="text-xs font-semibold text-gray-600" x-text="hechas(p.id) + '/' + deColumna(p.id).length"></span>
                    </div>
                    <div class="h-1.5 bg-gray-200 rounded-full mt-2 overflow-hidden"><div class="h-full bg-emerald-500 transition-all" :style="'width:' + avance(p.id) + '%'"></div></div>
                    {{-- Carga del día: lo que le llevará frente a su jornada --}}
                    <p class="mt-1.5 text-[11px] flex items-center gap-1" :class="cargaDia(p.id) > p.jornada ? 'text-red-600 font-semibold' : 'text-gray-500'" :title="'Horas estimadas del día frente a su jornada de ' + fmt(p.jornada) + ' h'">
                        <i class="far fa-clock"></i><span x-text="fmt(cargaDia(p.id)) + ' h por hacer de ' + fmt(p.jornada) + ' h'"></span>
                        <span x-show="cargaDia(p.id) > p.jornada" x-text="'(+' + fmt(cargaDia(p.id) - p.jornada) + ' h)'"></span>
                    </p>
                </header>

                <div class="space-y-2">
                    <template x-for="t in deColumna(p.id)" :key="t.id">
                        <article class="bg-white rounded-xl shadow-sm border border-gray-200 p-3 hover:shadow transition" :class="t.estado === 'hecha' ? 'opacity-70' : ''" :data-tarea="t.id">
                            <div class="flex items-start gap-2">
                                <button type="button" @click="alternar(t)" :disabled="!puede(t)" class="mt-0.5 shrink-0 text-lg leading-none disabled:cursor-not-allowed"
                                        :class="t.estado === 'hecha' ? 'text-emerald-500' : 'text-gray-300 hover:text-emerald-400'" :title="t.estado === 'hecha' ? 'Marcar como pendiente' : 'Marcar como hecha'">
                                    <i :class="t.estado === 'hecha' ? 'fas fa-circle-check' : 'far fa-circle'"></i>
                                </button>
                                <button type="button" @click="abrir(t)" class="text-left flex-1 min-w-0">
                                    <span class="block text-sm font-medium text-gray-900" :class="t.estado === 'hecha' ? 'line-through text-gray-500' : ''" x-text="t.titulo"></span>
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-1 mt-2 ml-7" x-show="t.etiquetas.length">
                                <template x-for="e in t.etiquetas" :key="e.id"><span class="text-[10px] font-semibold px-1.5 py-0.5 rounded" :class="e.clases" x-text="e.nombre"></span></template>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-2 ml-7">
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full" :class="clasesPrioridad(t.prioridad)" x-text="nombrePrioridad(t.prioridad)"></span>
                                <span x-show="t.vence_en" class="text-[11px] font-medium px-2 py-0.5 rounded-full inline-flex items-center gap-1" :class="clasesVence(t)" :title="'Vence ' + textoVence(t)">
                                    <i class="far fa-calendar"></i><span x-text="etiquetaVence(t)"></span></span>
                                <span x-show="t.horas_dia" class="text-[11px] text-gray-500 inline-flex items-center gap-1" title="Horas estimadas por día"><i class="far fa-clock"></i><span x-text="fmt(t.horas_dia) + ' h'"></span></span>
                                <span x-show="t.items.length" class="text-[11px] text-gray-500 inline-flex items-center gap-1"><i class="far fa-square-check"></i><span x-text="t.items.filter(i => i.hecho).length + '/' + t.items.length"></span></span>
                                <span x-show="t.evento" class="text-[11px] text-violet-700 inline-flex items-center gap-1 max-w-full truncate" :title="t.evento ? t.evento.tipo + ': ' + t.evento.titulo : ''"><i class="fas fa-calendar-check"></i><span class="truncate" x-text="t.evento ? t.evento.titulo : ''"></span></span>
                                <span x-show="t.repetir !== 'nunca'" class="text-gray-400 text-xs" title="Se repite"><i class="fas fa-rotate"></i></span>
                                <span x-show="t.descripcion" class="text-gray-400 text-xs" title="Tiene descripción"><i class="fas fa-align-left"></i></span>
                            </div>
                        </article>
                    </template>

                    <p x-show="deColumna(p.id).length === 0" class="text-xs text-gray-400 text-center py-3">Sin tareas para este día</p>
                </div>

                <template x-if="puedeAgregar(p.id)">
                    <form @submit.prevent="agregar(p.id)" class="mt-3">
                        <input type="text" x-model="nuevas[p.id]" maxlength="160" placeholder="+ Añadir una tarea…" class="w-full px-3 py-2 text-sm bg-white/70 border border-dashed border-gray-300 rounded-lg focus:bg-white focus:border-blue-400 focus:ring focus:ring-blue-100">
                    </form>
                </template>
            </section>
        </template>
    </div>

    {{-- Cambio de día: qué quedó pendiente, para elegir cuáles pasan antes de confirmar --}}
    <div x-show="pend.abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="pend.abierto = false">
        <div class="absolute inset-0 bg-black/40" @click="pend.abierto = false"></div>
        <form method="POST" action="{{ route('tareas.arrastrar') }}" class="relative bg-white rounded-2xl shadow-2xl w-full max-w-xl max-h-[90vh] overflow-y-auto p-6">
            @csrf <input type="hidden" name="hasta" value="{{ $fecha->toDateString() }}">
            <template x-for="id in pend.elegidas" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <h3 class="text-lg font-bold text-gray-900">Pendientes de días anteriores</h3>
            <p class="text-sm text-gray-500 mb-3">Elige cuáles pasan al {{ $fecha->isoFormat('dddd D [de] MMMM') }}. Las que no marques se quedan en su día.</p>
            <p x-show="pend.cargando" class="text-sm text-gray-400 py-4 text-center">Cargando…</p>
            <div x-show="!pend.cargando && pend.lista.length" class="flex items-center justify-between text-xs mb-2">
                <span class="text-gray-500" x-text="pend.elegidas.length + ' de ' + pend.lista.length + ' marcadas'"></span>
                <span><button type="button" @click="pend.elegidas = pend.lista.map(t => t.id)" class="text-blue-700 hover:underline">Marcar todas</button> · <button type="button" @click="pend.elegidas = []" class="text-blue-700 hover:underline">Ninguna</button></span>
            </div>
            <ul class="space-y-1.5">
                <template x-for="t in pend.lista" :key="t.id">
                    <li>
                        <label class="flex items-start gap-3 p-2.5 border border-gray-200 rounded-lg hover:bg-gray-50 cursor-pointer">
                            <input type="checkbox" :value="t.id" x-model.number="pend.elegidas" class="mt-1 rounded border-gray-300">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-gray-900" x-text="t.titulo"></span>
                                <span class="flex flex-wrap items-center gap-1.5 mt-1 text-[11px] text-gray-500">
                                    <span x-text="'Del ' + fechaCorta(t.fecha)"></span>
                                    <span x-show="esAdmin && t.persona" x-text="'· ' + t.persona"></span>
                                    <span class="font-semibold px-1.5 rounded-full" :class="clasesPrioridad(t.prioridad)" x-text="nombrePrioridad(t.prioridad)"></span>
                                    <span x-show="t.avance !== null" x-text="'· ' + t.avance + '% de pasos'"></span>
                                    <span x-show="t.vence_estado === 'vencida'" class="text-red-600 font-semibold">· vencida</span>
                                    <template x-for="e in t.etiquetas" :key="e.id"><span class="px-1.5 rounded" :class="e.clases" x-text="e.nombre"></span></template>
                                </span>
                            </span>
                        </label>
                    </li>
                </template>
            </ul>
            <p x-show="!pend.cargando && !pend.lista.length" class="text-sm text-gray-400 py-4 text-center">No quedan tareas pendientes de días anteriores.</p>
            <div class="flex gap-3 mt-5">
                <button type="button" @click="pend.abierto = false" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-100 py-2.5 rounded-xl font-semibold">Cancelar</button>
                <button :disabled="!pend.elegidas.length" class="flex-1 bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white py-2.5 rounded-xl font-semibold" x-text="'Pasar ' + pend.elegidas.length + ' tarea(s) a este día'"></button>
            </div>
        </form>
    </div>

    {{-- Detalle de la tarea --}}
    <div x-show="abierta" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" @keydown.escape.window="cerrar()">
        <div class="absolute inset-0 bg-black/40" @click="cerrar()"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-y-auto p-6" x-show="abierta" x-transition>
            <template x-if="abierta">
                <div class="space-y-5">
                    {{-- Título --}}
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <input type="text" x-model="abierta.titulo" @change="guardar('titulo')" :disabled="!puede(abierta)" maxlength="160" class="flex-1 text-lg font-bold text-gray-900 border-0 border-b border-transparent hover:border-gray-300 focus:border-blue-500 focus:ring-0 px-0">
                            <button @click="cerrar()" class="text-gray-400 hover:text-gray-700"><i class="fas fa-xmark text-lg"></i></button>
                        </div>
                        <button type="button" x-show="puede(abierta)" @click="protocolo.abierto = !protocolo.abierto" class="mt-1 text-xs text-blue-700 hover:underline"><i class="fas fa-wand-magic-sparkles"></i> Armar el título según el protocolo</button>
                        <div x-show="protocolo.abierto" x-cloak class="mt-2 p-3 bg-blue-50 border border-blue-100 rounded-lg space-y-2">
                            <p class="text-[11px] text-gray-500">Código de cliente - Nombre del cliente/arquitecto, Estudio - Nombre del proyecto - Acción de la actividad</p>
                            <div class="relative">
                                <input type="text" x-model="protocolo.busqueda" @input.debounce.200ms="buscarCliente()" placeholder="Buscar cliente por nombre o código…" class="w-full px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                <ul x-show="protocolo.resultados.length" class="absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow max-h-40 overflow-y-auto text-sm">
                                    <template x-for="c in protocolo.resultados" :key="c.id"><li><button type="button" @click="elegirCliente(c)" class="w-full text-left px-3 py-1.5 hover:bg-blue-50"><span class="font-mono text-xs text-gray-500" x-text="c.codigo"></span> <span x-text="c.nombre"></span><span x-show="c.contacto" class="text-gray-400" x-text="' · ' + c.contacto"></span></button></li></template>
                                </ul>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <input x-model="protocolo.codigo" placeholder="Código (KYR1234)" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                <input x-model="protocolo.cliente" placeholder="Cliente / arquitecto" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                <input x-model="protocolo.estudio" placeholder="Estudio" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                <input x-model="protocolo.proyecto" placeholder="Nombre del proyecto" class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                <input x-model="protocolo.accion" placeholder="Acción de la actividad" class="col-span-2 px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                            </div>
                            <p class="text-xs text-gray-700 bg-white border border-gray-200 rounded px-2 py-1.5 break-words" x-text="tituloProtocolo() || 'Ejemplo: KYR1234 Juan Perez, Estudio Interior Design - Casa Miraflores - Desarrollo de propuesta de luminarias'"></p>
                            <button type="button" @click="usarTitulo()" :disabled="!tituloProtocolo()" class="px-3 py-1.5 text-sm bg-blue-600 text-white rounded-lg disabled:opacity-50">Usar como título</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-sm">
                        <label class="block"><span class="text-xs text-gray-500">Prioridad</span>
                            <select x-model="abierta.prioridad" @change="guardar('prioridad')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg">
                                <template x-for="pr in prioridades" :key="pr.clave"><option :value="pr.clave" :selected="pr.clave === abierta.prioridad" x-text="pr.nombre"></option></template>
                            </select></label>
                        <label class="block"><span class="text-xs text-gray-500">Estado</span>
                            <select x-model="abierta.estado" @change="guardar('estado')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg">
                                <option value="pendiente">Pendiente</option><option value="en_progreso">En progreso</option><option value="hecha">Hecha</option>
                            </select></label>
                        <label class="block"><span class="text-xs text-gray-500">Día de trabajo</span>
                            <input type="date" x-model="abierta.fecha" @change="guardar('fecha')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                        <label class="block"><span class="text-xs text-gray-500">Responsable</span>
                            <select x-model.number="abierta.asignado_a" @change="guardar('asignado_a')" :disabled="!esAdmin" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg">
                                <template x-for="p in personas" :key="p.id"><option :value="p.id" :selected="p.id === abierta.asignado_a" x-text="p.nombre"></option></template>
                            </select></label>
                    </div>

                    {{-- Etiquetas --}}
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <p class="text-xs text-gray-500">Etiquetas <span class="text-gray-400">(qué tipo de tarea es)</span></p>
                            <button type="button" x-show="esAdmin" @click="editarEtiquetas = !editarEtiquetas" class="text-[11px] text-blue-700 hover:underline" x-text="editarEtiquetas ? 'Listo' : 'Editar etiquetas'"></button>
                        </div>
                        <div class="flex flex-wrap gap-1.5" x-show="!editarEtiquetas">
                            <template x-for="e in etiquetas" :key="e.id">
                                <button type="button" @click="alternarEtiqueta(e)" :disabled="!puede(abierta)" class="text-xs font-semibold px-2.5 py-1 rounded-full border-2 transition disabled:cursor-not-allowed"
                                        :class="[e.clases, tieneEtiqueta(e) ? 'border-gray-700' : 'border-transparent opacity-60 hover:opacity-100']" x-text="e.nombre"></button>
                            </template>
                        </div>
                        <div class="space-y-1.5" x-show="editarEtiquetas">
                            <template x-for="e in etiquetas" :key="e.id">
                                <div class="flex items-center gap-2">
                                    <input x-model="e.nombre" @change="guardarEtiqueta(e)" maxlength="60" class="flex-1 px-2 py-1 border border-gray-300 rounded text-sm">
                                    <select x-model="e.color" @change="e.clases = clasesColor(e.color); guardarEtiqueta(e)" class="px-2 py-1 border border-gray-300 rounded text-sm"><template x-for="c in colores" :key="c.clave"><option :value="c.clave" x-text="c.clave"></option></template></select>
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded" :class="e.clases">Vista</span>
                                    <button type="button" @click="borrarEtiqueta(e)" class="text-gray-400 hover:text-red-600" title="Eliminar la etiqueta"><i class="fas fa-trash-can text-xs"></i></button>
                                </div>
                            </template>
                        </div>
                        <form @submit.prevent="crearEtiqueta()" class="mt-2 flex flex-wrap items-center gap-2">
                            <input x-model="nuevaEtiqueta.nombre" maxlength="60" placeholder="Crear una etiqueta nueva…" class="flex-1 min-w-[140px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                            <div class="flex gap-1"><template x-for="c in colores" :key="c.clave"><button type="button" @click="nuevaEtiqueta.color = c.clave" :title="c.clave" class="w-5 h-5 rounded-full border-2" :class="[c.clases.split(' ')[0], nuevaEtiqueta.color === c.clave ? 'border-gray-800' : 'border-transparent']"></button></template></div>
                            <button class="px-3 py-1.5 text-sm bg-gray-800 text-white rounded-lg">Crear</button>
                        </form>
                    </div>

                    {{-- Fechas --}}
                    <div>
                        <p class="text-xs text-gray-500 mb-1.5">Fechas</p>
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <label class="block"><span class="text-[11px] text-gray-500">Fecha de inicio</span>
                                <input type="date" x-model="abierta.fecha_inicio" @change="guardar('fecha_inicio')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                            <label class="block"><span class="text-[11px] text-gray-500">Fecha de vencimiento</span>
                                <input type="datetime-local" x-model="abierta.vence_en" @change="guardar('vence_en')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                            <label class="block"><span class="text-[11px] text-gray-500">Periódico</span>
                                <select x-model="abierta.repetir" @change="guardar('repetir')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg">
                                    <template x-for="r in repeticiones" :key="r.clave"><option :value="r.clave" :selected="r.clave === abierta.repetir" x-text="r.nombre"></option></template></select></label>
                            <label class="block"><span class="text-[11px] text-gray-500">Crear recordatorio</span>
                                <select x-model.number="abierta.recordar_min" @change="guardar('recordar_min')" :disabled="!puede(abierta) || !abierta.vence_en" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg disabled:bg-gray-100">
                                    <option :value="null" :selected="!abierta.recordar_min">Sin recordatorio</option>
                                    <template x-for="r in recordatorios" :key="r.minutos"><option :value="r.minutos" :selected="r.minutos === abierta.recordar_min" x-text="r.nombre"></option></template></select></label>
                        </div>
                        <p x-show="abierta.vence_en" class="mt-1.5 text-[11px]" :class="abierta.vence_estado === 'vencida' ? 'text-red-600 font-semibold' : 'text-gray-500'" x-text="'Vence ' + textoVence(abierta) + (abierta.vence_estado === 'vencida' ? ' · ya venció' : '')"></p>
                        <p x-show="abierta.repetir !== 'nunca'" class="text-[11px] text-gray-500">Al marcarla como hecha se crea sola la siguiente (con los pasos sin marcar).</p>
                    </div>

                    {{-- Descripción y tiempos --}}
                    <div>
                        <label class="block"><span class="text-xs text-gray-500">Descripción</span>
                            <textarea x-model="abierta.descripcion" @change="guardar('descripcion')" :disabled="!puede(abierta)" rows="3" maxlength="2000" placeholder="Descripción detallada de la tarea, enlaces, a quién llamar…" class="w-full mt-1 px-3 py-2 border border-gray-300 rounded-lg text-sm"></textarea></label>
                        <div class="grid grid-cols-3 gap-3 mt-2 text-sm">
                            <label class="block"><span class="text-[11px] text-gray-500">Tiempo estimado total (h)</span>
                                <input type="number" step="0.25" min="0" x-model.number="abierta.horas_total" @change="guardar('horas_total')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                            <label class="block"><span class="text-[11px] text-gray-500">Tiempo estimado diario (h)</span>
                                <input type="number" step="0.25" min="0" max="24" x-model.number="abierta.horas_dia_manual" @change="guardar('horas_dia')" :placeholder="abierta.horas_dia_auto ? 'Auto: ' + fmt(abierta.horas_dia_auto) : ''" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                            <label class="block"><span class="text-[11px] text-gray-500">Tiempo empleado (h)</span>
                                <input type="number" step="0.25" min="0" x-model.number="abierta.horas_empleadas" @change="guardar('horas_empleadas')" :disabled="!puede(abierta)" class="w-full mt-1 px-2 py-2 border border-gray-300 rounded-lg"></label>
                        </div>
                        <p x-show="abierta.horas_dia_auto && !abierta.horas_dia_manual" class="text-[11px] text-blue-700 mt-1"><i class="fas fa-calculator mr-1"></i>Calculado: <span x-text="fmt(abierta.horas_total) + ' h ÷ ' + abierta.dias_hasta_vence + ' día(s) hasta el vencimiento = ' + fmt(abierta.horas_dia_auto) + ' h por día'"></span>. Escriba otra cifra para cambiarlo.</p>
                        <p x-show="abierta.horas_dia_manual" class="text-[11px] text-gray-500 mt-1">Cifra escrita a mano.<template x-if="abierta.horas_dia_auto"><button type="button" @click="abierta.horas_dia_manual = null; guardar('horas_dia')" :disabled="!puede(abierta)" class="ml-1 text-blue-700 hover:underline">Usar el cálculo automático (<span x-text="fmt(abierta.horas_dia_auto)"></span> h)</button></template></p>
                        <template x-if="abierta.horas_total">
                            <div class="mt-2">
                                <div class="h-1.5 bg-gray-200 rounded-full overflow-hidden"><div class="h-full" :class="abierta.horas_empleadas > abierta.horas_total ? 'bg-red-500' : 'bg-blue-600'" :style="'width:' + Math.min(100, Math.round((abierta.horas_empleadas || 0) * 100 / abierta.horas_total)) + '%'"></div></div>
                                <p class="text-[11px] text-gray-600 mt-1" x-text="resumenTiempo(abierta)"></p>
                            </div>
                        </template>
                    </div>

                    {{-- Cronograma --}}
                    <div x-show="eventos.length || abierta.evento">
                        <p class="text-xs text-gray-500 mb-1.5">Actividad del cronograma</p>
                        <div class="flex items-center gap-2">
                            <select x-model.number="abierta.cronograma_evento_id" @change="guardar('cronograma_evento_id')" :disabled="!puede(abierta)" class="flex-1 px-2 py-2 border border-gray-300 rounded-lg text-sm">
                                <option :value="null" :selected="!abierta.cronograma_evento_id">Sin vincular</option>
                                <template x-if="abierta.evento && !eventos.some(e => e.id === abierta.evento.id)"><option :value="abierta.evento.id" selected x-text="abierta.evento.tipo + ' · ' + abierta.evento.titulo"></option></template>
                                <template x-for="e in eventos" :key="e.id"><option :value="e.id" :selected="e.id === abierta.cronograma_evento_id" x-text="fechaCorta(e.fecha) + ' · ' + e.tipo + ' · ' + e.titulo"></option></template>
                            </select>
                            <a x-show="abierta.evento && esAdminOLogistica" :href="urls.cronograma" class="text-xs text-violet-700 hover:underline whitespace-nowrap">Ver cronograma</a>
                        </div>
                    </div>

                    {{-- Checklist por grupos --}}
                    <div>
                        <p class="text-xs text-gray-500 mb-2">Checklist <span class="text-gray-400">(los pasos se pueden agrupar por categorías; si la tarea dura más de un día, cada grupo lleva su fecha)</span></p>
                        <template x-for="g in gruposVista(abierta)" :key="g.id === null ? 'general' : g.id">
                            <div class="mb-3 border border-gray-200 rounded-lg p-3">
                                <div class="flex items-center gap-2 mb-1">
                                    <template x-if="g.id !== null"><input type="text" x-model="g.titulo" @change="guardarGrupo(g, 'titulo')" :disabled="!puede(abierta)" maxlength="120" class="flex-1 font-semibold text-sm text-gray-900 border-0 border-b border-transparent hover:border-gray-300 focus:border-blue-500 focus:ring-0 px-0"></template>
                                    <template x-if="g.id === null"><span class="flex-1 font-semibold text-sm text-gray-600">Pasos generales</span></template>
                                    <input x-show="g.id !== null" type="date" x-model="g.fecha" @change="guardarGrupo(g, 'fecha')" :disabled="!puede(abierta)" title="Fecha en que se realiza este grupo" class="px-2 py-1 border border-gray-200 rounded text-xs">
                                    <button type="button" x-show="g.id !== null && puede(abierta)" @click="quitarGrupo(g)" class="text-gray-300 hover:text-red-500" title="Quitar el grupo (sus pasos pasan a los generales)"><i class="fas fa-trash-can text-xs"></i></button>
                                </div>
                                <div class="flex items-center gap-2 mb-1.5" x-show="g.items.length">
                                    <span class="text-[10px] text-gray-500 w-7" x-text="Math.round(g.items.filter(i => i.hecho).length * 100 / g.items.length) + '%'"></span>
                                    <div class="flex-1 h-1 bg-gray-200 rounded-full overflow-hidden"><div class="h-full bg-emerald-500" :style="'width:' + Math.round(g.items.filter(i => i.hecho).length * 100 / g.items.length) + '%'"></div></div>
                                </div>
                                <ul class="space-y-1">
                                    <template x-for="i in g.items" :key="i.id">
                                        <li class="flex items-center gap-2 text-sm group">
                                            <input type="checkbox" :checked="i.hecho" @change="marcarPaso(i, $event.target.checked)" :disabled="!puede(abierta)" class="rounded border-gray-300">
                                            <span class="flex-1" :class="i.hecho ? 'line-through text-gray-400' : 'text-gray-800'" x-text="i.texto"></span>
                                            <button x-show="puede(abierta)" @click="quitarPaso(i)" class="text-gray-300 hover:text-red-500 opacity-0 group-hover:opacity-100"><i class="fas fa-trash-can text-xs"></i></button>
                                        </li>
                                    </template>
                                </ul>
                                <form x-show="puede(abierta)" @submit.prevent="agregarPaso(g)" class="mt-2 flex gap-2">
                                    <input type="text" x-model="pasos[g.id === null ? 'general' : g.id]" maxlength="200" placeholder="Añade un elemento…" class="flex-1 px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                                    <button class="px-3 py-1.5 text-sm bg-gray-800 text-white rounded-lg">Añadir</button>
                                </form>
                            </div>
                        </template>
                        <form x-show="puede(abierta)" @submit.prevent="agregarGrupo()" class="flex flex-wrap gap-2">
                            <input type="text" x-model="grupoNuevo.titulo" maxlength="120" placeholder="Nuevo grupo (ej. Stock de luminarias decorativas)" class="flex-1 min-w-[180px] px-3 py-1.5 border border-gray-300 rounded-lg text-sm">
                            <input type="date" x-model="grupoNuevo.fecha" title="Fecha del grupo (opcional)" class="px-2 py-1.5 border border-gray-300 rounded-lg text-sm">
                            <button class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg hover:bg-gray-50"><i class="fas fa-plus mr-1"></i>Grupo</button>
                        </form>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                        <p class="text-xs text-red-500" x-text="error"></p>
                        <button x-show="puede(abierta)" @click="eliminar()" class="text-sm text-red-600 hover:bg-red-50 px-3 py-1.5 rounded-lg"><i class="fas fa-trash mr-1"></i>Eliminar tarea</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

<script>
function tablero(datos) {
    return {
        personas: datos.personas, tareas: datos.tareas, yo: datos.yo, esAdmin: datos.esAdmin, fecha: datos.fecha, prioridades: datos.prioridades,
        etiquetas: datos.etiquetas, colores: datos.colores, eventos: datos.eventos, repeticiones: datos.repeticiones, recordatorios: datos.recordatorios,
        urls: datos.urls, soloMias: false, nuevas: {}, abierta: null, pasos: {}, error: '', editarEtiquetas: false,
        nuevaEtiqueta: { nombre: '', color: 'azul' }, grupoNuevo: { titulo: '', fecha: '' },
        protocolo: { abierto: false, busqueda: '', resultados: [], codigo: '', cliente: '', estudio: '', proyecto: '', accion: '' },
        pend: { abierto: false, cargando: false, lista: [], elegidas: [] },

        get personasVisibles() { return this.soloMias ? this.personas.filter(p => p.id === this.yo) : this.personas; },
        get esAdminOLogistica() { return this.eventos.length > 0 || this.esAdmin; },
        deColumna(id) {
            const orden = Object.fromEntries(this.prioridades.map(p => [p.clave, p.orden]));
            return this.tareas.filter(t => t.asignado_a === id)
                .sort((a, b) => (a.estado === 'hecha') - (b.estado === 'hecha') || orden[a.prioridad] - orden[b.prioridad] || a.id - b.id);
        },
        hechas(id) { return this.deColumna(id).filter(t => t.estado === 'hecha').length; },
        avance(id) { const n = this.deColumna(id).length; return n ? Math.round(this.hechas(id) * 100 / n) : 0; },
        // Horas estimadas del día que aún faltan por hacer
        cargaDia(id) { return this.deColumna(id).filter(t => t.estado !== 'hecha').reduce((s, t) => s + (t.horas_dia || 0), 0); },
        puede(t) { return this.esAdmin || t.asignado_a === this.yo; },
        puedeAgregar(id) { return this.esAdmin || id === this.yo; },
        clasesPrioridad(c) { return (this.prioridades.find(p => p.clave === c) || {}).clases || ''; },
        nombrePrioridad(c) { return (this.prioridades.find(p => p.clave === c) || {}).nombre || c; },
        clasesColor(c) { return (this.colores.find(x => x.clave === c) || {}).clases || ''; },
        fmt(n) { return (Math.round((n || 0) * 100) / 100).toString().replace('.', ','); },
        fechaCorta(f) { const [a, m, d] = String(f).slice(0, 10).split('-'); return d + '/' + m; },

        // ── Vencimiento ──
        textoVence(t) { if (!t.vence_en) return ''; const [f, h] = t.vence_en.split('T'); return this.fechaCorta(f) + '/' + f.slice(0, 4) + ' ' + h; },
        etiquetaVence(t) {
            if (!t.vence_en) return '';
            const [f, h] = t.vence_en.split('T');
            if (t.vence_estado === 'vencida') return 'Vencida · ' + this.fechaCorta(f);
            return (t.vence_estado === 'hoy' ? 'Hoy ' + h : this.fechaCorta(f));
        },
        clasesVence(t) {
            return { vencida: 'bg-red-100 text-red-700', hoy: 'bg-amber-100 text-amber-800', recordatorio: 'bg-blue-100 text-blue-700' }[t.vence_estado] || 'bg-gray-100 text-gray-600';
        },

        // ── Tiempos ──
        resumenTiempo(t) {
            const total = t.horas_total || 0, usado = t.horas_empleadas || 0, resta = Math.max(0, total - usado);
            let s = 'Empleadas ' + this.fmt(usado) + ' de ' + this.fmt(total) + ' h (' + Math.round(usado * 100 / total) + '%).';
            if (usado > total) return s + ' Se pasó ' + this.fmt(usado - total) + ' h de lo estimado.';
            s += ' Restan ' + this.fmt(resta) + ' h';
            if (t.horas_dia) s += ' ≈ ' + Math.ceil(resta / t.horas_dia) + ' día(s) a ' + this.fmt(t.horas_dia) + ' h por día';
            const persona = this.personas.find(p => p.id === t.asignado_a);
            if (persona && t.horas_dia) s += '. Con ' + this.fmt(this.cargaDia(t.asignado_a)) + ' h por hacer hoy de ' + this.fmt(persona.jornada) + ' h de jornada';
            return s + '.';
        },

        async api(metodo, url, cuerpo) {
            this.error = '';
            const r = await fetch(url, {
                method: metodo,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: cuerpo ? JSON.stringify(cuerpo) : undefined,
            });
            const json = await r.json().catch(() => ({}));
            if (!r.ok) { this.error = (json.errors ? Object.values(json.errors).flat()[0] : json.message) || 'No se pudo guardar.'; throw new Error(this.error); }
            return json;
        },
        reemplazar(t) {
            const i = this.tareas.findIndex(x => x.id === t.id);
            i >= 0 ? this.tareas.splice(i, 1, t) : this.tareas.push(t);
            if (this.abierta && this.abierta.id === t.id) this.abierta = JSON.parse(JSON.stringify(t));
            // si la tarea cambió de día, deja de verse en este tablero
            if (t.fecha !== this.fecha) this.tareas = this.tareas.filter(x => x.id !== t.id);
        },

        async agregar(personaId) {
            const titulo = (this.nuevas[personaId] || '').trim();
            if (!titulo) return;
            try {
                const r = await this.api('POST', this.urls.tareas, { titulo, asignado_a: personaId, fecha: this.fecha });
                this.reemplazar(r.tarea);
                this.nuevas[personaId] = '';
            } catch (e) { alert(this.error); }
        },
        async alternar(t) {
            if (!this.puede(t)) return;
            try { this.reemplazar((await this.api('PATCH', this.urls.base + '/' + t.id, { estado: t.estado === 'hecha' ? 'pendiente' : 'hecha' })).tarea); } catch (e) { alert(this.error); }
        },
        abrir(t) {
            this.abierta = JSON.parse(JSON.stringify(t)); this.abierta.cronograma_evento_id = t.evento ? t.evento.id : null;
            this.pasos = {}; this.error = ''; this.editarEtiquetas = false;
            this.protocolo = { abierto: false, busqueda: '', resultados: [], codigo: '', cliente: '', estudio: '', proyecto: '', accion: '' };
        },
        cerrar() { this.abierta = null; },
        async guardar(campo) {
            let valor = this.abierta[campo === 'horas_dia' ? 'horas_dia_manual' : campo];
            if (['horas_total', 'horas_dia', 'horas_empleadas', 'fecha_inicio', 'vence_en', 'recordar_min', 'cronograma_evento_id'].includes(campo) && (valor === '' || valor === undefined)) valor = null;
            try {
                const tarea = (await this.api('PATCH', this.urls.base + '/' + this.abierta.id, { [campo]: valor })).tarea;
                const evento = campo === 'cronograma_evento_id';
                this.reemplazar(tarea);
                if (evento && this.abierta) this.abierta.cronograma_evento_id = tarea.evento ? tarea.evento.id : null;
            } catch (e) {}
        },
        async eliminar() {
            if (!(await window.kyrConfirm('¿Eliminar esta tarea?'))) return;
            try { await this.api('DELETE', this.urls.base + '/' + this.abierta.id); this.tareas = this.tareas.filter(x => x.id !== this.abierta.id); this.abierta = null; } catch (e) {}
        },

        // ── Título según el protocolo ──
        tituloProtocolo() {
            const p = this.protocolo, quien = [p.cliente.trim(), p.estudio.trim()].filter(Boolean).join(', ');
            const cabeza = [p.codigo.trim(), quien].filter(Boolean).join(' ');
            return [cabeza, p.proyecto.trim(), p.accion.trim()].filter(Boolean).join(' - ');
        },
        async buscarCliente() {
            const q = this.protocolo.busqueda.trim();
            if (!q) { this.protocolo.resultados = []; return; }
            try { this.protocolo.resultados = await this.api('GET', this.urls.clientes + '?q=' + encodeURIComponent(q)); } catch (e) { this.protocolo.resultados = []; }
        },
        elegirCliente(c) {
            this.protocolo.codigo = c.codigo || '';
            this.protocolo.cliente = c.contacto || c.nombre;
            this.protocolo.estudio = c.contacto ? c.nombre : '';
            this.protocolo.resultados = []; this.protocolo.busqueda = '';
        },
        async usarTitulo() {
            this.abierta.titulo = this.tituloProtocolo().slice(0, 160);
            await this.guardar('titulo');
            this.protocolo.abierto = false;
        },

        // ── Etiquetas ──
        tieneEtiqueta(e) { return this.abierta.etiquetas.some(x => x.id === e.id); },
        async alternarEtiqueta(e) {
            if (!this.puede(this.abierta)) return;
            const ids = this.abierta.etiquetas.map(x => x.id);
            const nuevas = ids.includes(e.id) ? ids.filter(i => i !== e.id) : ids.concat(e.id);
            try { this.reemplazar((await this.api('PATCH', this.urls.base + '/' + this.abierta.id, { etiquetas: nuevas })).tarea); } catch (er) {}
        },
        async crearEtiqueta() {
            const nombre = this.nuevaEtiqueta.nombre.trim(); if (!nombre) return;
            try {
                const r = await this.api('POST', this.urls.base + '/etiquetas', { nombre, color: this.nuevaEtiqueta.color });
                this.etiquetas.push(r.etiqueta); this.nuevaEtiqueta.nombre = '';
                if (this.puede(this.abierta)) await this.alternarEtiqueta(r.etiqueta);
            } catch (e) {}
        },
        async guardarEtiqueta(e) {
            try {
                const r = await this.api('PATCH', this.urls.base + '/etiquetas/' + e.id, { nombre: e.nombre, color: e.color });
                Object.assign(e, r.etiqueta);
                this.tareas.forEach(t => t.etiquetas = t.etiquetas.map(x => x.id === e.id ? { ...e } : x));
                if (this.abierta) this.abierta.etiquetas = this.abierta.etiquetas.map(x => x.id === e.id ? { ...e } : x);
            } catch (er) {}
        },
        async borrarEtiqueta(e) {
            if (!(await window.kyrConfirm('¿Eliminar la etiqueta «' + e.nombre + '»? Se quita de todas las tareas.'))) return;
            try {
                await this.api('DELETE', this.urls.base + '/etiquetas/' + e.id);
                this.etiquetas = this.etiquetas.filter(x => x.id !== e.id);
                this.tareas.forEach(t => t.etiquetas = t.etiquetas.filter(x => x.id !== e.id));
                if (this.abierta) this.abierta.etiquetas = this.abierta.etiquetas.filter(x => x.id !== e.id);
            } catch (er) {}
        },

        // ── Checklist ──
        gruposVista(t) {
            const grupos = t.grupos.map(g => ({ ...g, items: t.items.filter(i => i.grupo_id === g.id) }));
            const sueltos = t.items.filter(i => !i.grupo_id);
            return (sueltos.length || !grupos.length) ? [{ id: null, titulo: '', fecha: null, items: sueltos }, ...grupos] : grupos;
        },
        async agregarPaso(g) {
            const clave = g.id === null ? 'general' : g.id, texto = (this.pasos[clave] || '').trim(); if (!texto) return;
            try { this.reemplazar((await this.api('POST', this.urls.base + '/' + this.abierta.id + '/items', { texto, grupo_id: g.id })).tarea); this.pasos[clave] = ''; } catch (e) {}
        },
        async marcarPaso(i, hecho) {
            try { this.reemplazar((await this.api('PATCH', this.urls.base + '/items/' + i.id, { hecho })).tarea); } catch (e) {}
        },
        async quitarPaso(i) {
            try { this.reemplazar((await this.api('DELETE', this.urls.base + '/items/' + i.id)).tarea); } catch (e) {}
        },
        async agregarGrupo() {
            const titulo = this.grupoNuevo.titulo.trim(); if (!titulo) return;
            try { this.reemplazar((await this.api('POST', this.urls.base + '/' + this.abierta.id + '/grupos', { titulo, fecha: this.grupoNuevo.fecha || null })).tarea); this.grupoNuevo = { titulo: '', fecha: '' }; } catch (e) {}
        },
        async guardarGrupo(g, campo) {
            try { this.reemplazar((await this.api('PATCH', this.urls.base + '/grupos/' + g.id, { [campo]: g[campo] || null })).tarea); } catch (e) {}
        },
        async quitarGrupo(g) {
            if (!(await window.kyrConfirm('¿Quitar el grupo «' + g.titulo + '»? Sus pasos pasan a los generales.'))) return;
            try { this.reemplazar((await this.api('DELETE', this.urls.base + '/grupos/' + g.id)).tarea); } catch (e) {}
        },

        // ── Cambio de día ──
        async abrirPendientes() {
            this.pend.abierto = true; this.pend.cargando = true; this.pend.lista = []; this.pend.elegidas = [];
            try {
                this.pend.lista = (await this.api('GET', this.urls.pendientes + '?hasta=' + this.fecha)).tareas;
                this.pend.elegidas = this.pend.lista.map(t => t.id);
            } catch (e) {} finally { this.pend.cargando = false; }
        },
    };
}
</script>
@endsection
