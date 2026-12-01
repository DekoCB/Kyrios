@props(['name' => 'buscar', 'value' => '', 'placeholder' => 'Buscar por código o nombre...', 'enviar' => true])
{{-- Buscador de productos con lista desplegable: se puede escribir (sugiere mientras tanto) o abrir la lista completa.
     Sigue siendo un campo de texto normal del formulario, así que Enter y «Buscar» funcionan como siempre. --}}
<div class="relative" x-data="buscadorProducto(@js(route('inventario.productos.sugerencias')), @js($enviar))" @click.outside="abierto = false" @keydown.escape="abierto = false">
    <input type="text" name="{{ $name }}" x-ref="campo" x-model="texto" value="{{ $value }}" autocomplete="off"
           @input.debounce.150ms="cargar()" @keydown.arrow-down.prevent="mover(1)" @keydown.arrow-up.prevent="mover(-1)" @keydown.enter="confirmar($event)"
           placeholder="{{ $placeholder }}"
           {{ $attributes->merge(['class' => 'w-full pl-4 pr-10 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500']) }}>
    <button type="button" data-lista-productos @click="abierto ? abierto = false : abrir()" class="absolute right-0 top-0 h-full px-3 text-gray-500 hover:text-blue-600" title="Ver lista de productos" tabindex="-1">
        <i class="fas fa-chevron-down text-xs"></i>
    </button>

    <div x-show="abierto" x-cloak class="absolute z-30 w-full mt-1 bg-white border border-gray-200 rounded-xl shadow-lg max-h-72 overflow-y-auto text-left" role="listbox">
        <template x-for="(p, i) in resultados" :key="p.id">
            <button type="button" @click="elegir(p)" @mouseenter="activo = i" role="option" :aria-selected="i === activo"
                    :class="i === activo ? 'bg-blue-50' : ''" class="w-full text-left px-3 py-2 border-b border-gray-50 last:border-0 transition-colors flex items-center gap-3">
                <span class="w-9 h-9 flex-shrink-0 rounded-lg bg-gray-100 overflow-hidden flex items-center justify-center text-gray-300">
                    <img x-show="p.imagen" :src="p.imagen" alt="" loading="lazy" class="w-full h-full object-cover"><i x-show="!p.imagen" class="fas fa-lightbulb text-sm"></i>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-gray-900 truncate" x-html="resaltar(p.nombre)"></span>
                    <span class="block text-xs text-gray-400 font-mono truncate"><span x-html="resaltar(p.codigos || p.codigo)"></span><span x-show="p.marca" class="font-sans"> · <span x-text="p.marca"></span></span></span>
                </span>
            </button>
        </template>
        <p x-show="cargando" class="px-4 py-3 text-center text-xs text-gray-400">Buscando…</p>
        <p x-show="!cargando && resultados.length === 0" class="px-4 py-3 text-center text-xs text-gray-400">Sin resultados</p>
    </div>
</div>

@once
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('buscadorProducto', (url, enviar) => ({
                texto: '', abierto: false, cargando: false, resultados: [], pedido: 0, activo: -1,
                init() { this.texto = this.$refs.campo.getAttribute('value') || ''; },
                abrir() { this.abierto = true; this.cargar(); },
                async cargar() {
                    const n = ++this.pedido;
                    this.abierto = true; this.cargando = true;
                    try {
                        const r = await fetch(url + '?q=' + encodeURIComponent(this.texto.trim()), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                        const datos = r.ok ? await r.json() : [];
                        if (n === this.pedido) { this.resultados = datos; this.activo = -1; }
                    } catch (e) {
                        if (n === this.pedido) this.resultados = [];
                    } finally {
                        if (n === this.pedido) this.cargando = false;
                    }
                },
                // Flechas: recorren la lista; Enter elige la resaltada (si no hay ninguna, envía lo escrito como siempre)
                mover(paso) {
                    if (!this.abierto) { this.abrir(); return; }
                    const n = this.resultados.length;
                    if (!n) return;
                    this.activo = (this.activo + paso + n) % n;
                    this.$nextTick(() => this.$root.querySelectorAll('[role=option]')[this.activo]?.scrollIntoView({ block: 'nearest' }));
                },
                confirmar(ev) {
                    if (this.abierto && this.activo >= 0 && this.resultados[this.activo]) { ev.preventDefault(); this.elegir(this.resultados[this.activo]); }
                },
                // Marca en negrita lo escrito (cada palabra), escapando antes el texto
                resaltar(t) {
                    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                    const palabras = this.texto.trim().split(/\s+/).filter(Boolean).map(w => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
                    let salida = esc(t);
                    if (palabras.length) salida = salida.replace(new RegExp('(' + palabras.map(esc).join('|') + ')', 'gi'), '<mark class="bg-yellow-200 text-inherit rounded px-0.5">$1</mark>');
                    return salida;
                },
                elegir(p) {
                    this.texto = p.codigo || p.nombre;
                    this.abierto = false;
                    if (enviar) this.$refs.campo.form?.requestSubmit();
                },
            }));
        });
    </script>
@endonce
