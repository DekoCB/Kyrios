{{-- Visor ampliado de fotos del producto. Se abre con: onclick="abrirVisorProducto(this)" data-visor='@json(VisorImagenes::datos($p))' --}}
@php $puedeSubirFotos = in_array(auth()->user()->role->nombre, ['Administración', 'Logística']); @endphp
<div x-data="visorProducto()" @abrir-visor-producto.window="abrir($event.detail)" @keydown.window.escape="cerrar()"
     @keydown.window.arrow-right="if (abierto) mover(1)" @keydown.window.arrow-left="if (abierto) mover(-1)"
     x-show="abierto" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center p-3 md:p-8" role="dialog" aria-modal="true" aria-label="Fotos del producto">
    <div class="absolute inset-0 bg-black/75" @click="cerrar()"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-4xl max-h-full overflow-y-auto">
        <div class="flex items-start justify-between gap-3 px-5 py-3 border-b border-gray-200">
            <div class="min-w-0">
                <p class="font-semibold text-gray-900 truncate" x-text="d.nombre"></p>
                <p class="text-xs text-gray-500 font-mono" x-text="d.codigo"></p>
            </div>
            <button type="button" @click="cerrar()" class="text-gray-500 hover:text-gray-800 text-2xl leading-none px-2" aria-label="Cerrar">&times;</button>
        </div>

        <div class="p-5">
            <template x-if="fotos.length">
                <div>
                    <div class="relative bg-gray-50 rounded-lg flex items-center justify-center" style="min-height:18rem">
                        <img :src="fotos[i].url" :alt="d.nombre" class="max-h-[60vh] max-w-full object-contain">
                        <button type="button" x-show="fotos.length > 1" @click="mover(-1)" class="absolute left-2 top-1/2 -translate-y-1/2 h-9 w-9 rounded-full bg-white/90 shadow text-gray-700 hover:bg-white" aria-label="Anterior">‹</button>
                        <button type="button" x-show="fotos.length > 1" @click="mover(1)" class="absolute right-2 top-1/2 -translate-y-1/2 h-9 w-9 rounded-full bg-white/90 shadow text-gray-700 hover:bg-white" aria-label="Siguiente">›</button>
                    </div>
                    <p class="text-xs text-gray-500 mt-2 text-center">
                        <span x-text="(i + 1) + ' de ' + fotos.length"></span>
                        <span x-show="fotos[i].variante"> · <span x-text="fotos[i].variante"></span></span>
                        <span x-show="fotos[i].principal" class="ml-1 px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-medium">Principal</span>
                    </p>

                    <div class="flex flex-wrap justify-center gap-2 mt-3">
                        <template x-for="(f, n) in fotos" :key="n">
                            <button type="button" @click="i = n" :class="i === n ? 'ring-2 ring-blue-500' : 'opacity-70 hover:opacity-100'"
                                    class="h-16 w-16 rounded-lg overflow-hidden border border-gray-200 bg-white" :title="f.variante">
                                <img :src="f.url" alt="" class="h-full w-full object-cover" loading="lazy">
                            </button>
                        </template>
                    </div>

                    @if($puedeSubirFotos)
                    <form x-show="fotos[i].principal_url && !fotos[i].principal" method="POST" :action="fotos[i].principal_url" class="mt-3 text-center">
                        @csrf
                        <button class="text-sm px-3 py-1.5 rounded-lg border border-gray-300 hover:bg-gray-50">Mostrar esta foto como principal</button>
                    </form>
                    <form x-show="fotos[i] && fotos[i].quitar_url" method="POST" :action="fotos[i] ? fotos[i].quitar_url : ''" class="mt-2 text-center"
                          data-confirm="¿Quitar esta foto del producto? No se puede deshacer." data-quitar-foto>
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm px-3 py-1.5 rounded-lg border border-red-300 text-red-700 hover:bg-red-50"><i class="fas fa-trash mr-1"></i>Quitar esta foto</button>
                    </form>
                    @endif
                </div>
            </template>

            <div x-show="!fotos.length" class="text-center py-10">
                <div class="mx-auto h-24 w-24 rounded-xl bg-gray-100 flex items-center justify-center text-4xl text-gray-400">📷</div>
                <p class="mt-3 font-medium text-gray-800">Este producto aún no tiene imagen</p>
                @unless($puedeSubirFotos)<p class="text-sm text-gray-500 mt-1">Pídale a Logística o Administración que la suba.</p>@endunless
            </div>

            @if($puedeSubirFotos)
            <form method="POST" enctype="multipart/form-data" :action="destino" x-show="d.variantes.length" class="mt-5 border-t border-gray-200 pt-4">
                @csrf
                <p class="text-sm font-semibold text-gray-800 mb-2" x-text="fotos.length ? 'Subir otra foto' : 'Subir la imagen del producto'"></p>
                <div class="flex flex-col md:flex-row md:items-end gap-3">
                    <label x-show="d.variantes.length > 1" class="text-xs text-gray-600">Para la variante
                        <select x-model.number="varianteId" class="block mt-1 border border-gray-300 rounded-lg text-sm py-1.5 pr-8">
                            <template x-for="v in d.variantes" :key="v.id"><option :value="v.id" x-text="v.etiqueta + ' (' + v.cupo + ' libres)'" :selected="v.id === varianteId"></option></template>
                        </select>
                    </label>
                    <input type="file" name="imagenes[]" accept="image/png,image/jpeg,image/webp" multiple required class="text-sm flex-1">
                    <button class="px-4 py-2 rounded-lg bg-blue-900 text-white text-sm font-semibold hover:bg-blue-800 disabled:opacity-50" :disabled="cupoActual < 1">Subir</button>
                </div>
                <p class="text-xs text-gray-500 mt-1">JPG, PNG o WEBP, hasta 5 MB cada una. <span x-show="cupoActual < 1" class="text-red-600">Esta variante ya tiene el máximo de fotos.</span></p>
            </form>
            <p x-show="!d.variantes.length" class="text-sm text-amber-700 mt-4 text-center">Cree primero una variante para poder subir fotos.</p>
            @endif
        </div>
    </div>
</div>
<script>
    function abrirVisorProducto(el) {
        window.dispatchEvent(new CustomEvent('abrir-visor-producto', { detail: JSON.parse(el.getAttribute('data-visor')) }));
    }
    function visorProducto() {
        return {
            abierto: false, d: { nombre: '', codigo: '', variantes: [], antigua: null }, fotos: [], i: 0, varianteId: null,
            get destino() { return (this.d.variantes.find(v => v.id === this.varianteId) || {}).subir || ''; },
            get cupoActual() { return (this.d.variantes.find(v => v.id === this.varianteId) || { cupo: 0 }).cupo; },
            abrir(datos) {
                this.d = datos; this.i = 0;
                this.fotos = datos.variantes.flatMap(v => v.imagenes.map(f => ({ ...f, variante: datos.variantes.length > 1 ? v.etiqueta : '' })));
                // Lleva primero las fotos principales
                this.fotos.sort((a, b) => Number(b.principal) - Number(a.principal));
                // La foto del propio producto va delante: es la que se ve en el listado
                if (datos.antigua && !this.fotos.some(f => f.url === datos.antigua)) {
                    this.fotos.unshift({ id: 0, url: datos.antigua, principal: !this.fotos.length, variante: '', quitar_url: datos.antigua_quitar });
                }
                this.varianteId = (datos.variantes.find(v => v.cupo > 0) || datos.variantes[0] || {}).id ?? null;
                this.abierto = true;
            },
            cerrar() { this.abierto = false; },
            mover(p) { this.i = (this.i + p + this.fotos.length) % this.fotos.length; },
        };
    }
</script>
