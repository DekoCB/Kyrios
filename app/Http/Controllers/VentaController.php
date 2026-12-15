<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\GuiaRemision;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\StockAlmacen;
use App\Models\Sucursal;
use App\Models\CuentaPorCobrar;
use App\Models\AuditoriaVenta;
use App\Services\VentaService;
use App\Services\VarianteService;
use App\Http\Requests\StoreVentaRequest;
use App\Http\Requests\UpdateVentaRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class VentaController extends Controller
{
    /** Ventas es el vendedor: registra ventas «pendientes de cobro» (las confirma Administración) y ve solo las suyas. */
    private function esVentas(): bool
    {
        return auth()->user()?->role?->nombre === \App\Models\Role::VENTAS;
    }

    private function autorizarVenta(Venta $venta): void
    {
        abort_if($this->esVentas() && (int) $venta->user_id !== (int) auth()->id(), 403, 'Solo puedes ver las ventas que registraste.');
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        // Base con restricciones de rol: Ventas solo ve lo que registró; con tienda asignada, solo la suya
        $base = Venta::query()
            ->when($this->esVentas(), fn($q) => $q->where('user_id', $user->id))
            ->when($user->almacen_id, fn($q) => $q->where('almacen_id', $user->almacen_id));

        // Aplicar filtros de búsqueda
        $query = (clone $base)->with('vendedor', 'cliente', 'almacen');

        if ($request->filled('buscar')) {
            \App\Support\Buscador::aplicar($query, $request->buscar, [], ['codigo'], ['cliente' => [['nombre', 'contacto'], ['numero_documento']]]);
        }

        if ($request->filled('estado_pago')) {
            $query->where('estado_pago', $request->estado_pago);
        }

        if (in_array($request->lista_precios, ['lista', 'proyecto'], true) && in_array($user->role?->nombre, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::CONTADOR], true)) {
            $query->where('lista_precios', $request->lista_precios);
        }

        if ($request->filled('tipo_comprobante')) {
            $query->where('tipo_comprobante', $request->tipo_comprobante);
        }

        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }

        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        $ventas = $query->orderBy('created_at', 'desc')->paginate(\App\Support\Paginacion::cantidad(15))->withQueryString();

        // Stats siempre sobre la base SIN filtros de búsqueda
        $statsBase = clone $base;
        $stats = [
            'hoy'        => (clone $statsBase)->whereDate('fecha', today())->sum('total'),
            'mes_total'  => (clone $statsBase)->whereMonth('fecha', now()->month)->whereYear('fecha', now()->year)->sum('total'),
            'mes_count'  => (clone $statsBase)->whereMonth('fecha', now()->month)->whereYear('fecha', now()->year)->count(),
            'pendientes' => (clone $statsBase)->where('estado_pago', 'pendiente')->count(),
        ];

        return view('ventas.index', compact('ventas', 'stats'));
    }

    public function create()
    {
        $user      = auth()->user();
        $clientes  = Cliente::activos()->orderBy('nombre')->get();
        $categorias = Categoria::activas()->orderBy('nombre')->get();

        // Ventas solo en tiendas (puntos de venta)
        // Usuario con tienda asignada: solo la suya | sin asignación: todas las tiendas activas
        $rolNombre = $user->role->nombre;
        if (!$user->almacen_id) {
            $almacenes = Almacen::where('estado', 'activo')->where('tipo', 'tienda')->orderBy('nombre')->get();
        } elseif ($user->almacen_id) {
            $almacenes = Almacen::where('estado', 'activo')
                ->where('tipo', 'tienda')
                ->where('id', $user->almacen_id)
                ->orderBy('nombre')
                ->get();
        } else {
            // Sin tienda asignada: ve todas las tiendas activas
            $almacenes = Almacen::where('estado', 'activo')->where('tipo', 'tienda')->orderBy('nombre')->get();
        }

        // Modo «vendedor» (pedido que cobra otro): lo usa el rol Ventas; Administración registra y cobra directo
        $esVendedor = $this->esVentas();

        // Preseleccionar si solo hay un almacén disponible
        $almacenPredeterminado = $almacenes->count() === 1
            ? $almacenes->first()->id
            : ($user->almacen_id ?: null);

        $productos = Producto::where('estado', 'activo')
            ->with(['categoria', 'variantesActivas.color', 'precios' => function ($q) {
                $q->where('activo', true)
                  ->whereNull('almacen_id')
                  ->whereIn('tipo_precio', ['venta_regular', 'venta_mayorista'])
                  ->latest();
            }])
            ->orderBy('nombre')
            ->get();

        // Stock por almacén para productos de cantidad. stock_almacen tiene una fila por
        // (producto, variante, almacén): total por producto y desglose por variante.
        $filasStock = StockAlmacen::whereIn('producto_id', $productos->pluck('id'))->get();

        $stockPorAlmacen = $filasStock
            ->groupBy('producto_id')
            ->map(fn($rows) => $rows->groupBy('almacen_id')->map(fn($r) => (int) $r->sum('cantidad')));

        $stockVariantePorAlmacen = $filasStock->whereNotNull('variante_id')
            ->groupBy('variante_id')
            ->map(fn($rows) => $rows->pluck('cantidad', 'almacen_id'));

        // Precio de respaldo (el mismo criterio de Producto::precio_venta) en UNA consulta para todos los
        // productos; antes cada producto sin precio cargado hacía su propia consulta (cientos por pantalla).
        $ahora = now();
        $precioRespaldo = \App\Models\ProductoPrecio::query()
            ->whereIn('producto_id', $productos->pluck('id'))
            ->where('tipo_precio', 'venta_regular')
            ->where('activo', true)
            ->where(fn ($q) => $q->whereNull('fecha_inicio')->orWhere('fecha_inicio', '<=', $ahora))
            ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhere('fecha_fin', '>=', $ahora))
            ->orderByDesc('prioridad')
            ->get(['producto_id', 'precio', 'moneda'])
            ->groupBy('producto_id')
            ->map(fn ($filas) => (float) $filas->first()->precio_soles);

        $productos = $productos->map(function($p) use ($stockPorAlmacen, $stockVariantePorAlmacen, $precioRespaldo) {
            // Separar precios por tipo
            $preciosRegulares  = $p->precios->where('tipo_precio', 'venta_regular');
            $preciosMayoristas = $p->precios->where('tipo_precio', 'venta_mayorista');
            // Indexar precios por variante_id para lookup O(1)
            $preciosPorVariante          = $preciosRegulares->whereNotNull('variante_id')->unique('variante_id')->keyBy('variante_id');
            $preciosMayoristaPorVariante = $preciosMayoristas->whereNotNull('variante_id')->unique('variante_id')->keyBy('variante_id');
            // Precio base del producto (sin variante) — fallback
            $precioBase          = $preciosRegulares->first(fn($pr) => is_null($pr->variante_id));
            $precioMayoristaBase = $preciosMayoristas->first(fn($pr) => is_null($pr->variante_id));
            // Para incluye_igv usamos el primer precio activo (configuración global del producto)
            $precioActivo = $preciosRegulares->first();

            $variantes = $p->variantesActivas->map(function($v) use ($stockVariantePorAlmacen, $p, $preciosPorVariante, $preciosMayoristaPorVariante, $precioMayoristaBase) {
                // 1) precio manual en el campo nuevo del variante (override), 2) Gestión de Precios, 3) null
                $precioGestion   = $preciosPorVariante->get($v->id);
                $precioMayorista = $preciosMayoristaPorVariante->get($v->id) ?? $precioMayoristaBase;
                $precioVenta = $v->precio_venta !== null
                    ? (float)$v->precio_venta
                    : ($precioGestion ? (float)$precioGestion->precio_soles : null);

                return [
                'id'                => $v->id,
                'sku'               => $v->sku,
                'color_id'          => $v->color_id,
                'color_nombre'      => $v->color?->nombre,
                'color_hex'         => $v->color?->codigo_hex,
                'capacidad'         => $v->capacidad,
                'sobreprecio'       => (float)$v->sobreprecio,
                'precio_venta'      => $precioVenta,
                'precio_mayorista'  => $precioMayorista ? (float)$precioMayorista->precio_soles : null,
                'incluye_igv'       => $precioGestion ? (bool)$precioGestion->incluye_igv : null,
                'stock_actual'      => (int)$v->stock_actual,
                // Stock de la variante en cada almacén (la pantalla de venta lo usa por tienda)
                'stock_por_almacen' => ($stockVariantePorAlmacen[$v->id] ?? collect())->toArray(),
                'nombre_completo'   => $v->nombre_completo,
                'codigos'           => \App\Support\EtiquetaProducto::codigos($p, $v),
                'tiene_stock'       => $v->tieneStock(),
                ];
            });

            $stockMap = ($stockPorAlmacen[$p->id] ?? collect())->toArray();

            return [
                'id'               => $p->id,
                'nombre'           => \App\Support\EtiquetaProducto::nombre($p),
                'codigo'           => $p->codigo,
                'codigos'          => \App\Support\EtiquetaProducto::codigos(['codigo' => $p->codigo, 'variantes' => $p->variantesActivas]),
                // Todo lo que el vendedor puede teclear o escanear para encontrarlo (nombres y códigos de producto y variantes)
                'texto_busqueda'   => mb_strtolower(implode(' ', array_filter(array_merge(
                    [$p->nombre, $p->nombre_kyrios, $p->nombre_fabrica, $p->codigo],
                    $p->variantesActivas->flatMap(fn ($v) => [$v->codigo_kyrios, $v->codigo_fabricante, $v->codigo_excel, $v->sku])->all()
                )))),
                'codigo_barras'    => $p->codigo_barras ?? null,
                'categoria_id'     => $p->categoria_id,
                'tipo_inventario'  => $p->tipo_inventario,
                // Suma de $stockMap (live, por almacén) en vez de productos.stock_actual:
                // esa columna puede desincronizarse en varios flujos (reversión de ventas, etc.) y así se garantiza que coincida con lo que se ve por tienda.
                'stock_actual'     => (int) array_sum($stockMap),
                'stock_por_almacen'=> $stockMap,  // {almacen_id: qty}
                'precio_venta'     => (float) ($variantes->isNotEmpty()
                    ? ($variantes->filter(fn($v) => $v['precio_venta'] !== null)->min('precio_venta') ?? $precioBase?->precio_soles ?? ($precioRespaldo[$p->id] ?? 0.0))
                    : ($precioBase?->precio_soles ?? $precioActivo?->precio_soles ?? ($precioRespaldo[$p->id] ?? 0.0))),
                'precio_mayorista' => $precioMayoristaBase ? (float)$precioMayoristaBase->precio_soles : null,
                'incluye_igv'      => (bool) ($precioActivo?->incluye_igv ?? false),
                'imagen'           => $p->imagen_url ?? null,
                'tiene_variantes'  => $variantes->isNotEmpty(),
                'variantes'        => $variantes,
            ];
        });

        // Pagos digitales configurados para la sucursal del usuario
        $sucursal = Sucursal::where('almacen_id', $almacenPredeterminado)->first();
        $pagosConfig = $sucursal
            ? $sucursal->pagos()->where('activo', true)->get()
                ->mapWithKeys(fn($p) => [$p->tipo_pago => [
                    'titular' => $p->titular,
                    'numero'  => $p->numero,
                    'banco'   => $p->banco,
                    'cci'     => $p->cci,
                    'qr_url'  => $p->qr_imagen_path ? asset('storage/' . $p->qr_imagen_path) : null,
                ]])
            : collect();

        $empresa = Empresa::first();

        // Último conductor privado usado (mismo criterio que el módulo de Guías de
        // Remisión) para precargar el formulario de guía del POS. Antes el POS solo
        // guardaba esto en localStorage del navegador, así que no "jalaba" datos
        // guardados desde otro equipo/navegador ni desde el módulo de guías.
        $ultimoConductor = GuiaRemision::whereNotNull('conductor_dni')
            ->whereNotNull('conductor_nombre')
            ->latest()
            ->first();

        // Estado de la caja del usuario actual
        $cajaActual     = \App\Models\Caja::where('user_id', auth()->id())
            ->where('estado', 'abierta')
            ->latest()
            ->first();
        $cajaAbierta    = (bool) $cajaActual;
        $cajaDiaAnterior = $cajaActual && $cajaActual->fecha->lt(today());

        // Ventas pendientes de cobro del modo vendedor
        $misPendientes = $esVendedor
            ? Venta::with(['cliente', 'detalles.producto', 'detalles.variante.color'])
                ->where('user_id', $user->id)
                ->where('estado_pago', 'pendiente')
                ->orderBy('created_at', 'desc')
                ->take(20)
                ->get()
            : collect();

        return view('ventas.create', compact(
            'clientes', 'productos', 'almacenes', 'categorias', 'almacenPredeterminado', 'pagosConfig', 'empresa',
            'cajaAbierta', 'cajaDiaAnterior', 'cajaActual', 'esVendedor', 'misPendientes', 'ultimoConductor'
        ));
    }

    public function store(StoreVentaRequest $request)
    {
        $validated = $request->validated();

        $subtotal        = collect($validated['detalles'])->sum(fn($d) => $d['cantidad'] * $d['precio_unitario']);
        $tipoComprobante = $validated['tipo_comprobante'] ?? 'boleta';
        $condicionPago   = $validated['condicion_pago'] ?? 'contado';

        // Ventas no cobra: su venta siempre queda pendiente de cobro, sin importar lo que envíe el formulario
        if ($this->esVentas()) {
            $condicionPago = 'pendiente_cobro';
            $validated['metodo_pago'] = null;
            $validated['pagos_detalle'] = null;
            $validated['credito'] = null;
        }

        $esPendienteCobro = $condicionPago === 'pendiente_cobro';
        $esCredito        = $condicionPago === 'credito';
        $metodoPago       = $validated['metodo_pago'] ?? null;
        $pago             = ($metodoPago && !$esCredito && !$esPendienteCobro) ? ['metodo_pago' => $metodoPago] : null;
        $creditoData      = $esCredito ? ($validated['credito'] ?? []) : null;

        // Resolver sucursal del almacén seleccionado
        $sucursalId = Sucursal::where('almacen_id', $validated['almacen_id'])->value('id');

        $datosVenta = [
            'user_id'          => auth()->id(),
            'cliente_id'       => $validated['cliente_id'] ?? null,
            'almacen_id'       => $validated['almacen_id'],
            'sucursal_id'      => $sucursalId,
            'fecha'            => now()->toDateString(),
            'subtotal'         => $subtotal,
            'igv'              => 0,
            'total'            => $subtotal,
            'observaciones'    => $validated['observaciones'] ?? null,
            'tipo_comprobante' => $tipoComprobante,
            'condicion_pago'   => $condicionPago,
            'pagos_detalle'    => $validated['pagos_detalle'] ?? null,
            // Guía de remisión (nueva estructura)
            'guia_data'        => $validated['guia_data'] ?? null,
        ];

        try {
            $service = app(VentaService::class);

            if ($esCredito) {
                $venta = $service->crearVenta($datosVenta, $validated['detalles'], null, $creditoData);
                $msg   = 'Venta a crédito registrada exitosamente. Se han generado las cuotas de pago.';
            } elseif ($esPendienteCobro) {
                $datosVenta['estado_pago']    = 'pendiente';
                $datosVenta['condicion_pago'] = 'contado';
                $venta = $service->crearVenta($datosVenta, $validated['detalles'], null);
                $msg   = 'Venta pendiente registrada. El cajero procesará el cobro.';
            } else {
                $venta = $service->crearVenta($datosVenta, $validated['detalles'], $pago);
                $msg   = 'Venta registrada exitosamente.';
            }

            if ($request->wantsJson()) {
                return response()->json(['venta_id' => $venta->id]);
            }

            return redirect()->route('ventas.show', $venta)->with('success', $msg);
        } catch (\Exception $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(Venta $venta)
    {
        $this->autorizarVenta($venta);
        $venta->load('vendedor', 'confirmador', 'cliente', 'almacen', 'sucursal', 'serieComprobante',
            'detalles.producto.categoria', 'detalles.producto.unidadMedida', 'detalles.variante.color',
            'guiaRemision', 'cuentaPorCobrar.cuotas');

        return view('ventas.show', compact('venta'));
    }

    public function guiaPdf(Venta $venta)
    {
        $this->autorizarVenta($venta);
        $venta->load('cliente', 'almacen', 'detalles.producto.unidadMedida', 'detalles.variante', 'guiaRemision');

        $guia = $venta->guiaRemision;

        if (!$guia) {
            abort(404, 'Esta venta no tiene guía de remisión.');
        }

        $empresa = Empresa::first();

        $pdf = Pdf::setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled'      => true,
            'defaultFont'          => 'DejaVu Sans',
            'chroot'               => public_path(),
        ])->loadView('pdf.guia-remision', compact('venta', 'guia', 'empresa'));

        $pdf->setPaper('A4', 'portrait');

        $filename = 'guia-' . $venta->codigo . '.pdf';
        return $pdf->stream($filename);
    }

    /** PDF sencillo con las proformas (cotizaciones) y el presupuesto de la venta. */
    public function resumenPdf(Request $request, Venta $venta)
    {
        $this->autorizarVenta($venta);
        // Como la proforma oficial, sale en dólares; con ?moneda=PEN sale en soles
        $venta->asignarNumeroProforma();
        $enDolares = $request->query('moneda') !== 'PEN';
        $tc = \App\Models\TipoCambio::ventaDelDia($venta->fecha);
        $venta->load('vendedor', 'cliente', 'serieComprobante', 'detalles.producto', 'detalles.variante');

        return \App\Support\ProformaPdf::generar([
            'numero'     => $venta->proforma_numero,
            'fecha'      => $venta->fecha,
            'cliente'    => $venta->cliente,
            'referencia' => $venta->observaciones ? mb_strtoupper($venta->observaciones) : 'VENTA ' . $venta->codigo,
            'asesor'     => $venta->vendedor?->name,
            'formato'    => 'simple',
            'detalles'   => $venta->detalles,
            'notas'      => null,
        ], $enDolares, $tc)
            ->stream('proforma-' . str_replace('/', '-', $venta->proforma_numero) . ($enDolares ? '-usd' : '-pen') . '.pdf');
    }

    public function pdf(Request $request, Venta $venta)
    {
        $this->autorizarVenta($venta);
        $formato = $request->get('formato', 'a4'); // a4 | ticket

        $venta->load('vendedor', 'cliente', 'almacen', 'sucursal', 'serieComprobante', 'guiaRemision',
            'detalles.producto.unidadMedida', 'detalles.variante.color');

        $empresa  = Empresa::first() ?? new Empresa(['razon_social' => config('app.name'), 'ruc' => '']);
        $sucursal = $venta->sucursal ?? Sucursal::where('almacen_id', $venta->almacen_id)->first();
        $pagos    = $sucursal
            ? $sucursal->pagos()->where('activo', true)->get()->keyBy('tipo_pago')
            : collect();

        $view = $formato === 'ticket' ? 'pdf.factura-ticket' : 'pdf.factura-a4';

        $pdf = Pdf::setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled'      => true,
            'defaultFont'          => 'sans-serif',
            'chroot'               => public_path(),
        ])->loadView($view, compact('venta', 'empresa', 'sucursal', 'pagos'));

        if ($formato === 'ticket') {
            // 80mm = 226.77pt ancho, altura dinámica amplia
            $pdf->setPaper([0, 0, 226.77, 841.89], 'portrait');
        } else {
            $pdf->setPaper('A4', 'portrait');
        }

        $filename = 'comprobante-' . ($venta->numero_documento ?? $venta->codigo) . '.pdf';
        return $pdf->stream($filename);
    }

    public function consultaPublica(string $codigo)
    {
        $venta = Venta::where('codigo', $codigo)
            ->whereIn('tipo_comprobante', ['boleta', 'factura', 'nota_venta'])
            ->firstOrFail();

        $venta->load('vendedor', 'cliente', 'almacen', 'sucursal', 'serieComprobante', 'guiaRemision',
            'detalles.producto.unidadMedida', 'detalles.variante.color');

        $empresa  = Empresa::first() ?? new Empresa(['razon_social' => config('app.name'), 'ruc' => '']);
        $sucursal = $venta->sucursal ?? Sucursal::where('almacen_id', $venta->almacen_id)->first();
        $pagos    = $sucursal
            ? $sucursal->pagos()->where('activo', true)->get()->keyBy('tipo_pago')
            : collect();

        $pdf = Pdf::setOptions([
            'isHtml5ParserEnabled' => true,
            'isRemoteEnabled'      => true,
            'defaultFont'          => 'sans-serif',
            'chroot'               => public_path(),
        ])->loadView('pdf.factura-a4', compact('venta', 'empresa', 'sucursal', 'pagos'));

        $pdf->setPaper('A4', 'portrait');

        $filename = 'comprobante-' . $venta->codigo . '.pdf';
        return $pdf->stream($filename);
    }

    public function colaCaja(Request $request)
    {
        $user = auth()->user();

        $ventas = Venta::with(['cliente', 'detalles.producto', 'detalles.variante.color', 'vendedor'])
            ->where('estado_pago', 'pendiente')
            ->when($user->almacen_id, fn($q) => $q->where('almacen_id', $user->almacen_id))
            ->orderBy('created_at')
            ->get();

        return view('cajero.cola', compact('ventas'));
    }

    public function colaJson(Request $request)
    {
        $user = auth()->user();

        $ventas = Venta::with(['cliente', 'detalles.producto', 'detalles.variante.color', 'vendedor'])
            ->where('estado_pago', 'pendiente')
            ->when($user->almacen_id, fn($q) => $q->where('almacen_id', $user->almacen_id))
            ->orderBy('created_at')
            ->get();

        return response()->json($ventas->map(fn($v) => [
            'id'            => $v->id,
            'codigo'        => $v->codigo,
            'total'         => round((float) $v->total, 2),
            'cliente'       => $v->cliente ? trim($v->cliente->nombre . ' ' . ($v->cliente->apellido ?? '')) : null,
            'vendedor'      => $v->vendedor?->name ?? '—',
            'hora_creacion' => $v->created_at->format('H:i'),
            'detalles'      => $v->detalles->map(fn($d) => [
                'id'       => $d->id,
                'cantidad' => $d->cantidad,
                'producto' => trim(($d->producto ? \App\Support\EtiquetaProducto::nombre($d->producto) : '—') . ($d->variante ? ' · ' . $d->variante->nombre_completo : '')),
                'subtotal' => round((float) $d->subtotal_con_igv, 2),
            ])->values(),
        ])->values());
    }

    public function confirmarPago(Request $request, Venta $venta)
    {
        $validated = $request->validate([
            'metodo_pago'              => 'required|in:efectivo,transferencia,yape,plin,mixto',
            'pagos_detalle'            => 'nullable|array',
            'pagos_detalle.*.metodo'   => 'required_with:pagos_detalle|in:efectivo,transferencia,yape,plin',
            'pagos_detalle.*.monto'    => 'required_with:pagos_detalle|numeric|min:0.01',
            'pagos_detalle.*.referencia' => 'nullable|string|max:100',
            'formato_impresion'        => 'nullable|in:ticket,a4',
        ]);

        try {
            app(VentaService::class)->confirmarPago(
                $venta->id,
                $validated['metodo_pago'],
                auth()->id(),
                ['pagos_detalle' => $validated['pagos_detalle'] ?? null]
            );

            $formato = $validated['formato_impresion'] ?? 'ticket';

            if ($request->expectsJson()) {
                return response()->json([
                    'success'   => true,
                    'venta_id'  => $venta->id,
                    'print_url' => route('ventas.pdf', ['venta' => $venta->id, 'formato' => $formato]),
                ]);
            }

            return redirect()->route('cajero.cola')->with('success', 'Pago confirmado — ' . $venta->codigo);
        } catch (\Exception $e) {
            if ($request->expectsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    public function misPendientes()
    {
        $ventas = Venta::with(['cliente', 'detalles.producto', 'detalles.variante.color'])
            ->where('user_id', auth()->id())
            ->where('estado_pago', 'pendiente')
            ->orderBy('created_at', 'desc')
            ->take(20)
            ->get();

        return response()->json($ventas->map(fn($v) => [
            'id'          => $v->id,
            'codigo'      => $v->codigo,
            'total'       => $v->total,
            'cliente'     => $v->cliente ? trim($v->cliente->nombre . ' ' . ($v->cliente->apellido ?? '')) : null,
            'hora'        => $v->created_at->format('H:i'),
            'hace'        => $v->created_at->diffForHumans(),
            'items_count' => $v->detalles->count(),
            'detalles'    => $v->detalles->map(fn($d) => [
                'id'       => $d->id,
                'producto' => trim(($d->producto ? \App\Support\EtiquetaProducto::nombre($d->producto) : '—') . ($d->variante ? ' · ' . $d->variante->nombre_completo : '')),
                'cantidad' => $d->cantidad,
                'subtotal' => (float) $d->subtotal_con_igv,
            ])->values(),
        ])->values());
    }

    public function editVenta(Venta $venta)
    {
        $ventanaMaxima = config('ventas.edit_window_hours', 24);
        $horasTranscurridas = $venta->created_at->diffInHours(now());

        if ($venta->estado_pago === 'anulado') {
            return redirect()->route('ventas.show', $venta)->with('error', 'No se puede editar una venta anulada.');
        }

        if ($horasTranscurridas > $ventanaMaxima) {
            return redirect()->route('ventas.show', $venta)
                ->with('error', "Solo se pueden editar comprobantes dentro de las {$ventanaMaxima} horas de emisión.");
        }

        $venta->load('guiaRemision', 'cliente');

        return view('ventas.edit', compact('venta', 'ventanaMaxima'));
    }

    public function updateVenta(UpdateVentaRequest $request, Venta $venta)
    {
        $requirioClave = $this->claveTiendaVerificada($venta);

        try {
            app(VentaService::class)->editarVenta($venta, $request->validated(), $requirioClave);
            return redirect()->route('ventas.show', [$venta, 'actualizado' => 1]);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function anularVenta(Request $request, Venta $venta)
    {
        $requirioClave = $this->claveTiendaVerificada($venta);

        try {
            $cajaActualizada = app(VentaService::class)->anularVenta($venta, $requirioClave);
            $mensaje = 'Venta anulada correctamente. El stock ha sido revertido.';
            if (!$cajaActualizada) {
                $mensaje .= ' Aviso: no se encontró ninguna caja asociada a esta venta — registra manualmente el egreso de S/ '
                    . number_format($venta->total, 2) . ' cuando corresponda.';
            }
            return redirect()->route('ventas.show', $venta)->with('success', $mensaje);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function generarNotaCredito(Request $request, Venta $venta)
    {
        $request->validate([
            'motivo_codigo' => 'required|string|size:2',
        ]);

        if (!array_key_exists($request->motivo_codigo, \App\Services\VentaService::MOTIVOS_NC)) {
            return back()->with('error', 'Motivo de nota de crédito inválido.');
        }

        $requirioClave = $this->claveTiendaVerificada($venta);

        try {
            $nc = app(VentaService::class)->generarNotaCredito(
                $venta,
                $request->motivo_codigo,
                $requirioClave
            );

            $mensaje = "Nota de Crédito {$nc->codigo} generada correctamente. Envíala a SUNAT para completar el proceso.";
            if (!$nc->getAttribute('caja_actualizada')) {
                $mensaje .= ' Aviso: no se encontró ninguna caja asociada a esta venta — registra manualmente el egreso de S/ '
                    . number_format($nc->total, 2) . ' cuando corresponda.';
            }

            return redirect()
                ->route('ventas.show', $nc)
                ->with('success', $mensaje);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function eliminarVenta(Request $request, Venta $venta)
    {
        $requirioClave = $this->claveTiendaVerificada($venta);

        try {
            $cajaActualizada = app(VentaService::class)->eliminarVenta($venta, $requirioClave);
            $mensaje = 'Venta eliminada correctamente. El stock ha sido revertido.';
            if (!$cajaActualizada) {
                $mensaje .= ' Aviso: no se encontró el ingreso original en caja para revertirlo — verifica manualmente si corresponde restar S/ '
                    . number_format($venta->total, 2) . '.';
            }
            return redirect()->route('ventas.index')->with('success', $mensaje);
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Verificar contraseña propia antes de una acción sensible (ya no la exige ningún rol: Administración no la necesita).
     * POST /ventas/{venta}/verificar-clave — devuelve JSON
     */
    public function verificarClave(Request $request, Venta $venta)
    {
        $rol = auth()->user()->role->nombre;

        // Administración no necesita verificar clave
        if ($rol === 'Administración') {
            return response()->json(['ok' => true]);
        }

        $request->validate(['clave' => 'required|string']);

        if (!Hash::check($request->clave, auth()->user()->password)) {
            return response()->json(['ok' => false, 'mensaje' => 'Contraseña incorrecta.'], 422);
        }

        // Token válido por 3 minutos, de un solo uso
        session(['venta_clave_ok.' . $venta->id => now()->addMinutes(3)->timestamp]);

        return response()->json(['ok' => true]);
    }

    /**
     * Bitácora de auditoría — Administración y Contador
     */
    public function bitacora(Request $request)
    {
        $query = AuditoriaVenta::with('venta', 'usuario')
            ->orderByDesc('created_at');

        if ($request->filled('accion')) {
            $query->where('accion', $request->accion);
        }
        if ($request->filled('usuario_id')) {
            $query->where('usuario_id', $request->usuario_id);
        }
        if ($request->filled('desde')) {
            $query->whereDate('created_at', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->whereDate('created_at', '<=', $request->hasta);
        }

        $registros = $query->paginate(\App\Support\Paginacion::cantidad(20))->withQueryString();

        $usuarios = \App\Models\User::orderBy('name')->get(['id', 'name']);

        return view('ventas.auditoria.index', compact('registros', 'usuarios'));
    }

    /**
     * Helper: verifica si el token de clave ya fue validado para esta venta.
     * - Administración → no necesita clave
     * - Cualquier otro rol que llegue aquí debe haber verificado su contraseña (token de un solo uso).
     * Retorna true si requirió clave, false si es Administración.
     */
    private function claveTiendaVerificada(Venta $venta): bool
    {
        $rol = auth()->user()->role->nombre;

        if ($rol === 'Administración') {
            return false; // Administración no necesita clave
        }

        $key       = 'venta_clave_ok.' . $venta->id;
        $expiry    = session($key);

        if (!$expiry || now()->timestamp > $expiry) {
            abort(403, 'Se requiere verificación de contraseña para realizar esta acción.');
        }

        // Consumir token (un solo uso)
        session()->forget($key);

        return true; // Sí requirió clave
    }

    public function showCredito(Venta $venta)
    {
        if (!$venta->es_credito) {
            return redirect()->route('ventas.show', $venta)->with('error', 'Esta venta no es a crédito.');
        }

        $venta->load('cliente', 'vendedor', 'almacen', 'detalles.producto');
        $cuenta = $venta->cuentaPorCobrar()->with(['cuotas', 'pagos.usuario'])->firstOrFail();

        return view('ventas.credito.show', compact('venta', 'cuenta'));
    }

    public function registrarPagoCredito(Request $request, Venta $venta)
    {
        $validated = $request->validate([
            'monto'          => 'required|numeric|min:0.01',
            'metodo_pago'    => 'required|in:efectivo,transferencia,yape,plin',
            'fecha_pago'     => 'required|date|before_or_equal:today',
            'cuota_cobro_id' => 'nullable|exists:cuotas_cobro,id',
            'referencia'     => 'nullable|string|max:100',
            'observaciones'  => 'nullable|string|max:300',
        ]);

        $cuenta = $venta->cuentaPorCobrar;

        if (!$cuenta || !$venta->es_credito) {
            return back()->with('error', 'Esta venta no tiene cuenta por cobrar.');
        }

        if ($cuenta->estado === 'anulado') {
            return back()->with('error', 'La cuenta por cobrar está anulada.');
        }

        if ($cuenta->estado === 'pagado') {
            return back()->with('error', 'Esta cuenta ya fue pagada completamente.');
        }

        // La cuota que se marca como pagada debe ser de ESTA cuenta (el id llega del formulario).
        if (!empty($validated['cuota_cobro_id'])
            && !$cuenta->cuotas()->whereKey($validated['cuota_cobro_id'])->exists()) {
            return back()->with('error', 'La cuota elegida no pertenece a esta cuenta por cobrar.');
        }

        // Verificar que el monto no exceda el saldo pendiente
        $saldo = (float) $cuenta->monto_total - (float) $cuenta->monto_pagado;
        if ((float) $validated['monto'] > round($saldo, 2) + 0.01) {
            return back()->with('error', 'El monto excede el saldo pendiente de S/ ' . number_format($saldo, 2));
        }

        try {
            app(VentaService::class)->registrarPagoCredito($cuenta, $validated);
            return redirect()->route('ventas.credito.show', $venta)
                ->with('success', 'Pago de S/ ' . number_format($validated['monto'], 2) . ' registrado exitosamente.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
