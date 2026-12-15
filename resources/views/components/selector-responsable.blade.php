@props([
    'usuarios',                      // usuarios activos con su rol cargado
    'name' => 'responsable_id',
    'selected' => null,
    'etiqueta' => 'Responsable',
    'requerido' => false,
    'vacio' => 'Sin asignar',
])
{{-- Se elige primero el rol y luego, entre los usuarios de ese rol, la persona exacta. --}}
@php
    $porRol = $usuarios->groupBy(fn ($u) => $u->role?->nombre ?? 'Sin rol')
        ->map(fn ($g) => $g->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values());
    $rolInicial = $selected ? ($usuarios->firstWhere('id', (int) $selected)?->role?->nombre ?? '') : '';
@endphp
<div x-data="{ porRol: @js($porRol), rol: @js($rolInicial), usuario: @js($selected ? (string) $selected : '') }" {{ $attributes->merge(['class' => 'grid grid-cols-1 sm:grid-cols-2 gap-3']) }}>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ $etiqueta }}: rol @if($requerido)<span class="text-red-500">*</span>@endif</label>
        <select x-model="rol" @change="usuario = ''" class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 bg-white">
            <option value="">{{ $vacio }}</option>
            <template x-for="(lista, nombre) in porRol" :key="nombre"><option :value="nombre" x-text="nombre + ' (' + lista.length + ')'"></option></template>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">{{ $etiqueta }}: persona @if($requerido)<span class="text-red-500">*</span>@endif</label>
        <select name="{{ $name }}" x-model="usuario" :disabled="!rol" @required($requerido) class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 bg-white disabled:bg-gray-100 disabled:text-gray-400">
            <option value="" x-text="rol ? '— Elegir —' : 'Primero elija el rol'"></option>
            <template x-for="u in (porRol[rol] || [])" :key="u.id"><option :value="String(u.id)" x-text="u.name" :selected="String(u.id) === usuario"></option></template>
        </select>
    </div>
</div>
