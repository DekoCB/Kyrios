{{-- Confirmación manual en dos pasos de un dato pendiente (datos que se revisan a mano y pueden no aplicar al producto). --}}
<span x-data="{ paso: 0 }" class="inline-flex items-center gap-1 ml-1 align-middle" data-confirmar-dato="{{ $x['clave'] }}">
    <button type="button" x-show="paso === 0" @click="paso = 1" class="text-[11px] px-1.5 py-0.5 rounded border border-gray-300 text-gray-600 hover:bg-white" title="Ya lo revisé a mano y no hace falta completarlo">
        <i class="fas fa-check"></i> Revisado
    </button>
    <span x-show="paso === 1" x-cloak class="inline-flex items-center gap-1 text-[11px] text-gray-700">
        ¿Ya lo revisó y no se completará?
        <button type="button" @click="paso = 2" class="px-1.5 py-0.5 rounded bg-gray-700 text-white">Sí</button>
        <button type="button" @click="paso = 0" class="px-1.5 py-0.5 rounded border border-gray-300">No</button>
    </span>
    <form x-show="paso === 2" x-cloak method="POST" action="{{ route('inventario.productos.confirmar-dato', $producto) }}" class="inline-flex items-center gap-1 text-[11px] text-red-700 font-medium">
        @csrf
        <input type="hidden" name="clave" value="{{ $x['clave'] }}">
        <input type="hidden" name="accion" value="confirmar">
        <input type="hidden" name="confirmo" value="1">
        Confirme otra vez: dejará de avisar.
        <button type="submit" class="px-1.5 py-0.5 rounded bg-red-600 text-white">Confirmar</button>
        <button type="button" @click="paso = 0" class="px-1.5 py-0.5 rounded border border-gray-300 text-gray-700">Cancelar</button>
    </form>
</span>
