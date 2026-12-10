{{-- Anexo de imágenes de la proforma tal como saldrá en el PDF: en cada producto se cambian las fotos y las especificaciones solo para esta proforma --}}
@php
    $lineasAnexo = \App\Support\SeccionesProforma::ordenar($c->detalles, $c->formato)->values();
@endphp
<div class="bg-white rounded-xl shadow-sm overflow-hidden" id="anexo">
    <div class="px-5 py-4 border-b">
        <h3 class="font-semibold text-gray-900">Anexo de imágenes de la proforma</h3>
        <p class="text-xs text-gray-500 mt-0.5">Así sale cada producto en el PDF. Cambie la foto con la pestaña <i class="fas fa-caret-down"></i>, añada otra con <i class="fas fa-plus"></i> y ajuste las especificaciones; los cambios valen solo para esta proforma y no tocan el producto.</p>
    </div>

    @foreach($lineasAnexo as $i => $d)
        @php
            $cod = 'L' . str_pad($i + 1, 2, '0', STR_PAD_LEFT);
            $carga = [
                'url' => route('cotizaciones.lineas.personalizar', [$c, $d]),
                'personalizada' => $d->especificaciones !== null || $d->imagenes !== null,
                'especificaciones' => collect(\App\Support\LineaProforma::especificaciones($d))->map(fn ($v, $k) => ['k' => $k, 'v' => $v])->values()->all(),
                'enUso' => collect(\App\Support\LineaProforma::imagenesEnUso($d))->map(fn ($im) => ['token' => isset($im['ruta']) ? 'ruta:' . $im['ruta'] : 'id:' . $im['id'], 'url' => $im['url']])->all(),
                'disponibles' => \App\Support\LineaProforma::imagenesDisponibles($d)->map(fn ($im) => ['token' => 'id:' . $im->id, 'url' => $im->url])->all(),
            ];
        @endphp
        <div id="anexo-{{ $cod }}" x-data="anexoLinea(@js($carga))" class="grid grid-cols-1 sm:grid-cols-[8rem_1fr] gap-x-6 gap-y-2 px-5 py-6 border-b border-gray-100 last:border-b-0">
            <div class="flex items-start gap-1 text-3xl font-extrabold text-gray-900 sm:pt-16">
                <img src="{{ asset('img/proforma/cuadro.png') }}" alt="" class="w-7 mt-1.5">{{ $cod }}
            </div>

            <div>
                {{-- Fotos --}}
                <div class="flex flex-wrap gap-3 items-start">
                    <template x-for="(im, n) in seleccion" :key="im.token">
                        <div class="relative w-44 h-44 border-[5px] border-black bg-white flex items-center justify-center">
                            <img :src="im.url" alt="" class="max-w-full max-h-full object-contain p-1">
                            <div class="absolute top-0 right-0 flex items-center bg-white/90 text-black">
                                <button type="button" @click="abrirMenu('cambiar', n)" title="Elegir la foto del producto" aria-label="Elegir la foto del producto" class="px-1.5 py-0.5 text-lg leading-none hover:text-indigo-600"><i class="fas fa-caret-down"></i></button>
                                <button type="button" x-show="n === seleccion.length - 1 && seleccion.length < max" @click="abrirMenu('añadir', n)" title="Añadir otra imagen" aria-label="Añadir otra imagen" class="px-1.5 py-0.5 text-base leading-none hover:text-indigo-600"><i class="fas fa-plus"></i></button>
                                <button type="button" @click="quitar(n)" title="Quitar esta imagen" aria-label="Quitar esta imagen" class="px-1.5 py-0.5 text-xs leading-none text-red-600 hover:text-red-800"><i class="fas fa-xmark"></i></button>
                            </div>
                            {{-- Selector de foto --}}
                            <div x-show="menu && menu.n === n" x-cloak @click.outside="menu = null" @keydown.escape.window="menu = null" class="absolute left-0 top-full mt-1 z-20 w-64 bg-white border border-gray-200 rounded-xl shadow-lg p-2">
                                <p class="text-[11px] text-gray-500 mb-1" x-text="menu && menu.modo === 'cambiar' ? 'Cambiar por otra foto del producto:' : 'Añadir una foto del producto:'"></p>
                                <div class="flex flex-wrap gap-1.5 max-h-44 overflow-y-auto">
                                    <template x-for="d in linea.disponibles" :key="d.token">
                                        <button type="button" @click="elegir(d)" class="border border-gray-200 rounded-lg p-0.5 hover:border-indigo-400"><img :src="d.url" alt="" class="w-14 h-14 object-contain"></button>
                                    </template>
                                    <p x-show="!linea.disponibles.length" class="text-xs text-gray-400 p-1">Este producto no tiene más fotos.</p>
                                </div>
                                <label class="block mt-2 text-xs text-indigo-600 hover:underline cursor-pointer"><i class="fas fa-upload mr-1"></i>Subir otra imagen (JPG o PNG, hasta 3 MB)
                                    <input type="file" accept="image/jpeg,image/png" multiple class="hidden" @change="subir($event)"></label>
                            </div>
                        </div>
                    </template>

                    {{-- Sin fotos: un recuadro vacío con los mismos controles --}}
                    <div x-show="!seleccion.length" class="relative w-44 h-44 border-[5px] border-black bg-white flex items-center justify-center text-sm text-gray-400">
                        Sin foto
                        <div class="absolute top-0 right-0 flex items-center bg-white/90 text-black">
                            <button type="button" @click="abrirMenu('añadir', 0)" title="Añadir una imagen" aria-label="Añadir una imagen" class="px-1.5 py-0.5 text-lg leading-none hover:text-indigo-600"><i class="fas fa-caret-down"></i><i class="fas fa-plus text-base ml-1"></i></button>
                        </div>
                        <div x-show="menu && seleccion.length === 0" x-cloak @click.outside="menu = null" class="absolute left-0 top-full mt-1 z-20 w-64 bg-white border border-gray-200 rounded-xl shadow-lg p-2">
                            <p class="text-[11px] text-gray-500 mb-1">Añadir una foto del producto:</p>
                            <div class="flex flex-wrap gap-1.5 max-h-44 overflow-y-auto">
                                <template x-for="d in linea.disponibles" :key="d.token">
                                    <button type="button" @click="elegir(d)" class="border border-gray-200 rounded-lg p-0.5 hover:border-indigo-400"><img :src="d.url" alt="" class="w-14 h-14 object-contain"></button>
                                </template>
                            </div>
                            <label class="block mt-2 text-xs text-indigo-600 hover:underline cursor-pointer"><i class="fas fa-upload mr-1"></i>Subir otra imagen (JPG o PNG, hasta 3 MB)
                                <input type="file" accept="image/jpeg,image/png" multiple class="hidden" @change="subir($event)"></label>
                        </div>
                    </div>
                </div>

                {{-- Nombre y especificaciones --}}
                <p class="mt-2 text-sm text-gray-900">{{ \App\Support\LineaProforma::descripcion($d) }}</p>
                <div class="mt-1 space-y-1 max-w-md">
                    <template x-for="(f, n) in especificaciones" :key="n">
                        <div class="flex items-center gap-1.5 text-xs">
                            <input x-model="f.k" @input="sucio = true" maxlength="60" placeholder="Especificación" aria-label="Nombre de la especificación" class="w-2/5 px-2 py-1 border border-gray-300 rounded">
                            <input x-model="f.v" @input="sucio = true" maxlength="160" placeholder="Valor" aria-label="Valor" class="flex-1 px-2 py-1 border border-gray-300 rounded">
                            <button type="button" @click="especificaciones.splice(n, 1); sucio = true" class="px-1 text-red-500 hover:text-red-700" title="Quitar" aria-label="Quitar la especificación"><i class="fas fa-xmark"></i></button>
                        </div>
                    </template>
                </div>

                <div class="mt-2 flex flex-col gap-1.5 w-60">
                    <button type="button" @click="especificaciones.push({k: '', v: ''}); sucio = true" class="rounded-full bg-slate-200 hover:bg-slate-300 text-slate-700 text-[11px] font-bold py-1.5 text-center">Añadir más especificaciones</button>
                    <a href="{{ route('cotizaciones.ficha-tecnica', [$c, 'linea' => $d->id]) }}" target="_blank" class="rounded-full bg-slate-200 hover:bg-slate-300 text-slate-700 text-[11px] font-bold py-1.5 text-center">FICHA TÉCNICA</a>
                    @if($d->producto && in_array(auth()->user()->role?->nombre, ['Administración', 'Logística'], true))
                        <a href="{{ route('inventario.productos.ficha.editar', array_filter([$d->producto_id, 'variante' => $d->variante_id])) }}" class="text-[11px] text-indigo-600 hover:underline text-center">Editar la ficha del producto</a>
                    @endif
                </div>

                {{-- Guardar --}}
                <div class="mt-3 flex flex-wrap items-center gap-3 text-sm" x-show="sucio || personalizada || errores.length">
                    <template x-if="sucio">
                        <span class="flex gap-2">
                            <button type="button" @click="guardar()" :disabled="enviando" class="bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white px-4 py-1.5 rounded-lg font-semibold"><i class="fas fa-check mr-1"></i><span x-text="enviando ? 'Guardando…' : 'Guardar cambios'"></span></button>
                            <button type="button" @click="window.location.reload()" class="border border-gray-300 text-gray-700 hover:bg-gray-100 px-3 py-1.5 rounded-lg">Descartar</button>
                        </span>
                    </template>
                    <span x-show="personalizada && !sucio" class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-700 text-xs">Editado para esta proforma</span>
                    <form method="POST" :action="linea.url" x-show="personalizada && !sucio" data-confirm="Esta línea volverá a las especificaciones e imágenes originales del producto. ¿Continuar?">
                        @csrf <input type="hidden" name="restablecer" value="1">
                        <button class="text-xs text-gray-500 hover:text-red-600 underline">Volver a las del producto</button>
                    </form>
                    <div x-show="errores.length" class="w-full rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs p-2"><template x-for="e in errores"><p x-text="e"></p></template></div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<script>
    function anexoLinea(carga) {
        return {
            linea: carga, personalizada: carga.personalizada, max: {{ \App\Support\LineaProforma::MAX_IMAGENES }},
            especificaciones: carga.especificaciones.map(f => ({k: f.k, v: f.v})), seleccion: carga.enUso.slice(), archivos: {},
            menu: null, sucio: false, enviando: false, errores: [],
            abrirMenu(modo, n) { this.menu = this.menu && this.menu.n === n && this.menu.modo === modo ? null : {modo: modo, n: n}; },
            elegir(im) {
                if (this.menu && this.menu.modo === 'cambiar' && this.seleccion[this.menu.n]) { this.seleccion.splice(this.menu.n, 1, im); }
                else if (this.seleccion.length < this.max) { this.seleccion.push(im); }
                this.menu = null; this.sucio = true;
            },
            quitar(n) { this.seleccion.splice(n, 1); this.menu = null; this.sucio = true; },
            subir(ev) {
                Array.from(ev.target.files).forEach(f => {
                    const token = 'nueva:' + Date.now() + Math.random().toString(36).slice(2, 6);
                    this.archivos[token] = f;
                    const im = {token: token, url: URL.createObjectURL(f)};
                    if (this.menu && this.menu.modo === 'cambiar' && this.seleccion[this.menu.n]) { this.seleccion.splice(this.menu.n, 1, im); this.menu = {modo: 'añadir', n: this.menu.n}; }
                    else if (this.seleccion.length < this.max) { this.seleccion.push(im); }
                });
                ev.target.value = ''; this.menu = null; this.sucio = true;
            },
            async guardar() {
                this.enviando = true; this.errores = [];
                const fd = new FormData();
                fd.append('con_especificaciones', '1'); fd.append('con_imagenes', '1');
                fd.append('_token', document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]').value);
                this.especificaciones.forEach((f, i) => { fd.append('especificaciones[' + i + '][k]', f.k); fd.append('especificaciones[' + i + '][v]', f.v); });
                let n = 0;
                this.seleccion.forEach(im => {
                    if (im.token.startsWith('nueva:')) { fd.append('nuevas[' + n + ']', this.archivos[im.token]); fd.append('imagenes[]', 'nueva:' + n); n++; }
                    else { fd.append('imagenes[]', im.token); }
                });
                try {
                    const r = await fetch(this.linea.url, {method: 'POST', body: fd, headers: {'Accept': 'application/json'}, redirect: 'manual'});
                    if (r.status === 422) { const j = await r.json(); this.errores = Object.values(j.errors || {}).flat(); this.enviando = false; return; }
                    if (r.type === 'opaqueredirect' || r.ok) { window.location.reload(); return; }
                    this.errores = ['No se pudo guardar (error ' + r.status + ').']; this.enviando = false;
                } catch (e) { this.errores = ['No se pudo guardar. Revise la conexión e intente de nuevo.']; this.enviando = false; }
            },
        };
    }
</script>
