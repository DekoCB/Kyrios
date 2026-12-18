{{--
    Atributos de variante para luminarias Kyrios.
    $modo   = 'nuevo'  → inputs con old()/valor inicial
              'editar' → inputs enlazados con Alpine (x-model="form.campo")
    $prefijo = prefijo del name (p. ej. 'variante_inicial[' + ']' al crear el producto)
--}}
@php
    $modo = $modo ?? 'nuevo';
    $prefijo = $prefijo ?? '';
    $nombre = fn (string $c) => $prefijo === '' ? $c : $prefijo . '[' . $c . ']';
    $oldKey = fn (string $c) => $prefijo === '' ? $c : $prefijo . '.' . $c;
    $opcionesLista = \App\Models\Catalogo\OpcionProducto::activas();
    // Al editar, los datos que ya tienen las variantes quedan como opción aunque no estén en la lista
    $variantesEditables = $modo === 'editar' && isset($producto) ? $producto->variantes : collect();
    $actuales = fn (string $c) => $modo === 'editar' ? $variantesEditables->pluck($c)->map(fn ($x) => (string) $x)->unique()->all() : [(string) old($oldKey($c))];
    $pares = fn (string $lista, string $c) => \App\Models\Catalogo\OpcionProducto::paraSelect($opcionesLista[$lista] ?? [], $actuales($c));
    $grupos = [
        'Acabado y tamaño' => [
            ['acabado_1', 'Color / Acabado 1', 'lista', 'acabado'],
            ['acabado_2', 'Color / Acabado 2', 'lista', 'acabado'],
            ['tamano', 'Tamaño', 'lista', 'tamano'],
        ],
        'Dimensiones (mm)' => [
            ['diametro', 'Diámetro / lado', 'number'], ['alto', 'Alto', 'number'], ['ancho', 'Ancho', 'number'],
            ['profundidad', 'Profundidad', 'number'], ['alto_suspendido', 'Alto suspendido', 'number'],
            ['diametro_agujero', 'Diám. agujero', 'number'], ['largo', 'Largo', 'number'], ['salida', 'Salida', 'number'],
        ],
        'Lámpara y luz' => [
            ['socket', 'Socket', 'lista', 'socket'], ['num_lamparas', 'N° de lámparas', 'lista', 'num_lamparas'], ['incluye_lampara', 'Incluye lámpara', 'incluye'],
            ['potencia_w', 'Potencia (W)', 'number'], ['lumenes', 'Lúmenes (reales)', 'number'], ['lumenes_nominal', 'Lúmenes (nominales)', 'text'],
            ['temperatura_color', 'T° color (K)', 'lista', 'temperatura_color'], ['tonalidad_luz', 'Tonalidad de luz', 'lista', 'tonalidad'],
        ],
        'Atributos que diferencian la variante' => [
            ['tipo_lampara', 'Tipo de lámpara', 'lista', 'fuente_luz'],
            ['angulo_haz', 'Ángulo de haz de luz', 'text'],
            ['protocolo_regulacion', 'Protocolo de regulación', 'lista', 'protocolo'],
            ['eficiencia_luminica', 'Eficiencia lumínica (lm/W)', 'number'],
            ['garantia_meses', 'Garantía (meses)', 'integer'],
            ['vida_util_horas', 'Vida útil (horas)', 'integer'],
            ['ip', 'IP', 'lista', 'ip'], ['cri', 'CRI', 'text'],
            ['otros', 'Otros', 'textarea'],
        ],
        'Dimensiones de la caja (cm)' => [
            ['caja_lado_cm', 'Lado', 'number'], ['caja_ancho_cm', 'Ancho', 'number'], ['caja_alto_cm', 'Alto', 'number'],
        ],
        'Códigos y estado' => [
            ['codigo_fabricante', 'Código del fabricante', 'text'],
            ['codigo_excel', '2° código (Excel anterior)', 'text'],
            ['estado_registro', 'Estado de registro', 'text'],
            ['estado_imagen', 'Estado de la imagen', 'text'],
        ],
    ];
    $clase = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500';
@endphp

@foreach($grupos as $titulo => $campos)
    <fieldset class="border border-gray-200 rounded-lg p-3">
        <legend class="px-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $titulo }}</legend>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
            @foreach($campos as $campo)
                @php [$c, $etiqueta, $tipo] = $campo; $extra = $campo[3] ?? null; @endphp
                <div data-campo="{{ $c }}">
                    <label class="block text-xs font-medium text-gray-600 mb-1">{{ $etiqueta }}</label>
                    @if($tipo === 'lista')
                        @include('inventario.productos.partials.select-lista', ['name' => $nombre($c), 'pares' => $pares($extra, $c), 'actual' => old($oldKey($c)), 'modelo' => $modo === 'editar' ? 'form.' . $c : null])
                    @elseif($tipo === 'incluye')
                        {{-- Primero Sí o No; si incluye, cuántas --}}
                        <div x-data="{ inc: @js($modo === 'editar' ? '' : (string) old($oldKey($c))) }" class="flex gap-2">
                            <select name="{{ $nombre($c) }}" {!! $modo === 'editar' ? 'x-model="form.incluye_lampara"' : 'x-model="inc"' !!} class="{{ $clase }} bg-white">
                                <option value="">—</option>
                                @foreach(\App\Models\Catalogo\OpcionProducto::paraSelect(['SI', 'NO'], $actuales($c)) as [$valor, $texto])
                                    <option value="{{ $valor }}">{{ ['si' => 'Sí', 'no' => 'No'][\App\Models\Catalogo\OpcionProducto::normalizar($valor)] ?? $texto }}</option>
                                @endforeach
                            </select>
                            <div class="flex-1" x-show="/^s/i.test({{ $modo === 'editar' ? "form.incluye_lampara || ''" : 'inc' }})" x-cloak data-cuantas>
                                <select name="{{ $nombre('lamparas_incluidas') }}" {!! $modo === 'editar' ? 'x-model="form.lamparas_incluidas"' : '' !!} aria-label="Cuántas lámparas incluye" class="{{ $clase }} bg-white">
                                    <option value="">¿Cuántas?</option>
                                    @foreach($pares('num_lamparas', 'lamparas_incluidas') as [$valor, $texto])
                                        <option value="{{ $valor }}" @selected($modo !== 'editar' && (string) old($oldKey('lamparas_incluidas')) === $valor)>{{ $texto }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @elseif($tipo === 'select')
                        <select name="{{ $nombre($c) }}" {!! $modo === 'editar' ? 'x-model="form.' . $c . '"' : '' !!} class="{{ $clase }}">
                            <option value="">—</option>
                            @foreach($extra as $op)
                                <option value="{{ $op }}" @selected($modo === 'nuevo' && old($oldKey($c)) === $op)>{{ ucfirst($op) }}</option>
                            @endforeach
                        </select>
                    @elseif($tipo === 'textarea')
                        <textarea rows="2" maxlength="2000" name="{{ $nombre($c) }}"
                                  @if($modo === 'editar') x-model="form.{{ $c }}" @endif
                                  class="{{ $clase }}">@if($modo !== 'editar'){{ old($oldKey($c)) }}@endif</textarea>
                    @else
                        <input type="{{ $tipo === 'integer' ? 'number' : $tipo }}" @if($tipo === 'number') step="0.01" min="0" @elseif($tipo === 'integer') step="1" min="0" @endif
                               name="{{ $nombre($c) }}"
                               @if($extra && !is_array($extra)) list="{{ $extra }}" @endif
                               @if($modo === 'editar') x-model="form.{{ $c }}" @else value="{{ old($oldKey($c)) }}" @endif
                               class="{{ $clase }}">
                    @endif
                </div>
            @endforeach
        </div>
    </fieldset>
@endforeach

<fieldset class="border border-gray-200 rounded-lg p-3">
    <legend class="px-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Estado</legend>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Estado de daño</label>
            <select name="{{ $nombre('estado_dano') }}" {!! $modo === 'editar' ? 'x-model="form.estado_dano"' : '' !!} class="{{ $clase }}">
                @foreach(['ninguno' => 'Sin daño', 'leve' => 'Daño leve', 'moderado' => 'Daño moderado', 'grave' => 'Daño grave'] as $k => $e)
                    <option value="{{ $k }}" @selected($modo === 'nuevo' && old($oldKey('estado_dano'), 'ninguno') === $k)>{{ $e }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="block text-xs font-medium text-gray-600 mb-1">Observación del daño</label>
            <input type="text" name="{{ $nombre('observacion_dano') }}"
                   @if($modo === 'editar') x-model="form.observacion_dano" @else value="{{ old($oldKey('observacion_dano')) }}" @endif
                   class="{{ $clase }}">
        </div>
    </div>
</fieldset>
