{{-- Pendientes del dashboard: datos de clientes y de productos por completar. Cada persona ve solo lo que puede completar. --}}
@php
    $rolPend = auth()->user()->role?->nombre;
    $puedeProductos = in_array($rolPend, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::LOGISTICA], true);
    $puedeClientes = $rolPend === \App\Models\Role::ADMINISTRACION;
    $items = [];

    if ($puedeProductos) {
        $n = count(\App\Support\RevisionProducto::idsIncompletos());
        $items[] = ['grupo' => 'Productos', 'icono' => 'fa-box-open', 'texto' => 'Productos con datos por completar', 'total' => $n, 'enlace' => route('inventario.productos.index', ['incompletos' => 1]), 'accion' => 'Completar'];
        $sinPrecio = \Illuminate\Support\Facades\Cache::remember('pendientes.productos_sin_precio', now()->addMinutes(2), fn () => \App\Models\ProductoVariante::where('estado', 'activo')->where('stock_actual', '>', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('producto_precios as pp')->whereColumn('pp.variante_id', 'producto_variantes.id')->where('pp.tipo_precio', 'venta_regular')->where('pp.activo', 1)->where('pp.precio', '>', 0))->count());
        $items[] = ['grupo' => 'Productos', 'icono' => 'fa-tags', 'texto' => 'Variantes con stock y sin precio de venta', 'total' => $sinPrecio, 'enlace' => route('precios.index'), 'accion' => 'Ponerles precio'];
    }
    if ($puedeClientes) {
        $sinDoc = \App\Models\Cliente::where('estado', 'activo')->where(fn ($q) => $q->whereNull('numero_documento')->orWhere('numero_documento', ''))->count();
        $sinContacto = \App\Models\Cliente::where('estado', 'activo')->where(fn ($q) => $q->whereNull('telefono')->orWhere('telefono', ''))->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->count();
        $items[] = ['grupo' => 'Clientes', 'icono' => 'fa-id-card', 'texto' => 'Clientes sin DNI ni RUC', 'total' => $sinDoc, 'enlace' => route('clientes.index', ['tipo_documento' => 'SIN', 'base' => 'completa']), 'accion' => 'Completar'];
        $items[] = ['grupo' => 'Clientes', 'icono' => 'fa-phone', 'texto' => 'Clientes sin teléfono ni correo', 'total' => $sinContacto, 'enlace' => route('clientes.index', ['base' => 'completa']), 'accion' => 'Ver clientes'];
    }
@endphp
@if($items)
    <section class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 mb-6" data-pendientes>
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-semibold text-gray-900"><i class="fas fa-clipboard-list text-amber-600 mr-2"></i>Pendientes</h2>
            <span class="text-xs text-gray-400">Datos de clientes y productos por completar</span>
        </div>
        <ul class="grid md:grid-cols-2 gap-x-6 gap-y-2">
            @foreach($items as $it)
                <li class="flex items-center gap-3 text-sm">
                    <i class="fas {{ $it['icono'] }} w-5 text-center {{ $it['total'] > 0 ? 'text-amber-600' : 'text-emerald-500' }}"></i>
                    <span class="flex-1 text-gray-800"><span class="text-[10px] uppercase text-gray-400 mr-1">{{ $it['grupo'] }}</span>{{ $it['texto'] }}</span>
                    @if($it['total'] > 0)
                        <span class="font-semibold text-gray-900" data-pendiente-total>{{ number_format($it['total']) }}</span>
                        <a href="{{ $it['enlace'] }}" class="text-xs text-blue-700 hover:underline whitespace-nowrap">{{ $it['accion'] }} →</a>
                    @else
                        <span class="text-xs text-emerald-600"><i class="fas fa-check mr-1"></i>Al día</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
