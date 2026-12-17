<?php

namespace App\Http\Controllers;

use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\CotizacionDetalle;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\ProductoPrecio;
use App\Models\ProductoVariante;
use App\Models\StockAlmacen;
use App\Models\Sucursal;
use App\Services\CotizacionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Módulo de cotizaciones (propio, separado de ventas). Se convierten a nota de venta, boleta o factura.
 */
class CotizacionController extends Controller
{
    public function __construct(private CotizacionService $service)
    {
    }

    /** Todas las cotizaciones son visibles para los roles con acceso (Administración y, en lectura, Contador). */
    /** Ventas es el vendedor: solo ve y trabaja las cotizaciones que registró. */
    private function esVentas(): bool
    {
        return in_array(auth()->user()?->role?->nombre, [\App\Models\Role::VENTAS, \App\Models\Role::PROYECTOS], true);
    }

    /** Solo Administración y Contador distinguen (y filtran) las listas de proyecto. */
    private function veListasDeProyecto(): bool
    {
        return in_array(auth()->user()?->role?->nombre, [\App\Models\Role::ADMINISTRACION, \App\Models\Role::CONTADOR], true);
    }

    private function autorizar(Cotizacion $cotizacion): void
    {
        abort_if($this->esVentas() && (int) $cotizacion->user_id !== (int) auth()->id(), 403, 'Solo puedes ver las cotizaciones que registraste.');
    }

    private function reglas(): array
    {
        return [
            'cliente_id'                  => 'required|exists:clientes,id',
            'almacen_id'                  => 'required|exists:almacenes,id',
            'formato'                     => 'nullable|in:simple,ambiente,piso',
            'referencia'                  => 'nullable|string|max:160',
            'validez_dias'                => 'required|integer|min:1|max:365',
            'condiciones'                 => 'nullable|string|max:3000',
            'observaciones'               => 'nullable|string|max:2000',
            'detalles'                    => 'required|array|min:1|max:200',
            'detalles.*.producto_id'      => 'required|exists:productos,id',
            'detalles.*.variante_id'      => 'nullable|exists:producto_variantes,id',
            'detalles.*.cantidad'         => 'required|integer|min:1|max:100000',
            'detalles.*.precio_unitario'  => 'required|numeric|min:0.01|max:9999999',
            'detalles.*.incluye_igv'      => 'nullable|boolean',
            'detalles.*.piso'             => 'nullable|string|max:60',
            'detalles.*.ambiente'         => 'nullable|string|max:60',
        ];
    }

    // ── Listado ───────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $base = Cotizacion::query()->when($this->esVentas(), fn ($q) => $q->where('user_id', auth()->id()));

        $query = (clone $base)->with(['cliente', 'vendedor', 'almacen'])->latest('fecha')->latest('id');

        if ($request->filled('q')) {
            \App\Support\Buscador::aplicar($query, $request->q, ['referencia'], ['codigo'], ['cliente' => [['nombre', 'contacto'], ['numero_documento']]]);
        }
        if ($request->filled('estado')) {
            match ($request->estado) {
                'vencida'  => $query->vencidas(),
                'pendiente', 'aceptada' => $query->where('estado', $request->estado)->whereDate('fecha_vencimiento', '>=', today()),
                default    => $query->where('estado', $request->estado),
            };
        }
        if ($this->veListasDeProyecto() && in_array($request->lista_precios, ['lista', 'proyecto'], true)) {
            $query->where('lista_precios', $request->lista_precios);
        }
        if ($request->filled('cliente_id')) {
            $query->where('cliente_id', $request->cliente_id);
        }
        if ($request->filled('desde')) {
            $query->whereDate('fecha', '>=', $request->desde);
        }
        if ($request->filled('hasta')) {
            $query->whereDate('fecha', '<=', $request->hasta);
        }

        $stats = [
            'total'       => (clone $base)->count(),
            'vigentes'    => (clone $base)->vigentes()->count(),
            'monto_vigente' => (float) (clone $base)->vigentes()->sum('total'),
            'vencidas'    => (clone $base)->vencidas()->count(),
            'convertidas' => (clone $base)->where('estado', 'convertida')->count(),
            'monto_convertido' => (float) (clone $base)->where('estado', 'convertida')->sum('total'),
        ];

        $cotizaciones = $query->paginate(\App\Support\Paginacion::cantidad(20))->withQueryString();

        return view('cotizaciones.index', compact('cotizaciones', 'stats'));
    }

    // ── Alta y edición ────────────────────────────────────────────────────

    public function create(Request $request)
    {
        return view('cotizaciones.form', $this->datosFormulario(null, $request->integer('cliente_id') ?: null));
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->reglas());

        try {
            $cotizacion = $this->service->crear(
                ['user_id' => auth()->id()] + collect($validated)->except('detalles')->all(),
                $validated['detalles']
            );
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('cotizaciones.show', $cotizacion)->with('success', 'Cotización ' . $cotizacion->codigo . ' creada.');
    }

    public function edit(Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);

        if (!$cotizacion->puede_editarse) {
            return redirect()->route('cotizaciones.show', $cotizacion)->with('error', 'Solo se puede editar una cotización pendiente.');
        }

        return view('cotizaciones.form', $this->datosFormulario($cotizacion->load(['detalles.producto', 'detalles.variante', 'cliente'])));
    }

    public function update(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $validated = $request->validate($this->reglas());

        try {
            $this->service->actualizar($cotizacion, collect($validated)->except('detalles')->all(), $validated['detalles']);
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('cotizaciones.show', $cotizacion)->with('success', 'Cotización actualizada.');
    }

    private function datosFormulario(?Cotizacion $cotizacion, ?int $clienteId = null): array
    {
        $user = auth()->user();
        $almacenes = Almacen::activos()->orderBy('nombre')->get(['id', 'nombre', 'tipo']);

        $almacenPredeterminado = $cotizacion?->almacen_id
            ?? ($user->almacen_id ?: $almacenes->first()?->id);  // solo sirve para mostrar el stock: no se descuenta nada al cotizar

        // Líneas iniciales: las de la cotización (edición) o las que se enviaron antes de un error de validación
        if ($enviadas = old('detalles')) {
            $lineas = collect($enviadas)->map(function ($l) {
                $producto = Producto::find($l['producto_id'] ?? 0);
                $variante = !empty($l['variante_id']) ? ProductoVariante::find($l['variante_id']) : null;

                return [
                    'producto_id' => $l['producto_id'] ?? null, 'variante_id' => $l['variante_id'] ?? null,
                    'codigo' => $producto ? \App\Support\EtiquetaProducto::codigos($producto, $variante) : '',
                    'descripcion' => ($producto ? \App\Support\EtiquetaProducto::documento($producto, $variante) : '') . ($variante && $variante->nombre_completo !== 'Variante base' ? ' — ' . $variante->nombre_completo : ''),
                    'cantidad' => $l['cantidad'] ?? 1, 'precio_unitario' => $l['precio_unitario'] ?? 0,
                    'piso' => $l['piso'] ?? null, 'ambiente' => $l['ambiente'] ?? null,
                ];
            })->values();
        } else {
            $lineas = ($cotizacion?->detalles ?? collect())->map(fn ($d) => [
                'producto_id' => $d->producto_id, 'variante_id' => $d->variante_id, 'codigo' => $d->codigos_mostrar, 'descripcion' => $d->nombre_mostrar,
                'cantidad' => $d->cantidad, 'precio_unitario' => (float) $d->precio_con_igv,
                'piso' => $d->piso, 'ambiente' => $d->ambiente,
            ])->values();
        }

        $cliente = $cotizacion?->cliente ?? ($clienteId ? Cliente::find($clienteId) : null);

        return [
            'cotizacion'  => $cotizacion,
            'almacenes'   => $almacenes,
            'almacenId'   => old('almacen_id', $almacenPredeterminado),
            'lineas'      => $lineas,
            'cliente'     => old('cliente_id') ? Cliente::find(old('cliente_id')) : $cliente,
            'formato'     => \App\Support\SeccionesProforma::formatoValido(old('formato', $cotizacion?->formato)),
            'referencia'  => old('referencia', $cotizacion?->referencia),
            'validez'     => old('validez_dias', $cotizacion?->validez_dias ?? config('kyrios.cotizacion.validez_dias', 7)),
            'condiciones' => old('condiciones', $cotizacion?->condiciones ?? \App\Support\CondicionesCotizacion::porDefecto('PEN')),
        ];
    }

    // ── Ver / PDF ─────────────────────────────────────────────────────────

    public function show(Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $cotizacion->load(['cliente', 'vendedor', 'almacen', 'detalles.producto', 'detalles.variante', 'venta']);

        // Stock disponible por línea en el almacén de la cotización (aviso antes de convertir)
        $stock = $cotizacion->detalles->mapWithKeys(fn ($d) => [
            $d->id => $d->variante_id
                ? StockAlmacen::disponibleEn($d->producto_id, $cotizacion->almacen_id, $d->variante_id, $cotizacion->id)
                : StockAlmacen::disponibleTotalEn($d->producto_id, $cotizacion->almacen_id, $cotizacion->id),
        ]);

        $esVendedor = $this->esVentas();

        return view('cotizaciones.show', compact('cotizacion', 'stock', 'esVendedor'));
    }

    /**
     * Proforma con el diseño oficial. Sale en dólares como la oficial; con ?moneda=PEN sale en soles.
     * El formato (simple, por ambiente o por piso) agrupa los ítems con sus títulos.
     */
    public function pdf(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $cotizacion->asignarNumeroProforma();
        $cotizacion->load(['cliente', 'vendedor', 'detalles.producto', 'detalles.variante']);

        $enDolares = $request->query('moneda') !== 'PEN';
        $tc = \App\Models\TipoCambio::ventaDelDia($cotizacion->fecha);

        // El texto de condiciones por defecto habla de soles con IGV incluido: solo se imprime si la persona lo cambió
        // (se compara sin importar los saltos de línea: el formulario los envía distintos a como están en la configuración)
        $plano = fn (?string $t) => preg_replace('/\s+/u', ' ', trim((string) $t));
        $porDefecto = collect(\App\Support\CondicionesCotizacion::defectos())->map($plano);
        $notas = filled($cotizacion->condiciones) && !$porDefecto->contains($plano($cotizacion->condiciones))
            ? $cotizacion->condiciones : null;

        return \App\Support\ProformaPdf::generar([
            'numero'     => $cotizacion->proforma_numero,
            'fecha'      => $cotizacion->fecha,
            'cliente'    => $cotizacion->cliente,
            'referencia' => mb_strtoupper($cotizacion->referencia ?: $cotizacion->codigo),
            'asesor'     => $cotizacion->vendedor?->name,
            'formato'    => $cotizacion->formato,
            'detalles'   => $cotizacion->detalles,
            'notas'      => $notas,
        ], $enDolares, $tc)->stream('proforma-' . str_replace('/', '-', $cotizacion->proforma_numero) . ($enDolares ? '-usd' : '-pen') . '.pdf');
    }

    /**
     * Edición individual de una línea de la proforma: sus especificaciones y sus imágenes (solo para esta proforma).
     * Con «restablecer» vuelve a las automáticas del producto.
     */
    public function personalizarLinea(Request $request, Cotizacion $cotizacion, CotizacionDetalle $detalle)
    {
        $this->autorizar($cotizacion);
        abort_unless($detalle->cotizacion_id === $cotizacion->id, 404);
        if (in_array($cotizacion->estado, ['anulada'], true)) {
            return back()->with('error', 'La cotización está anulada: ya no se puede cambiar su proforma.');
        }

        $guardadas = collect($detalle->imagenes ?? [])->pluck('ruta')->filter()->all();

        if ($request->boolean('restablecer')) {
            foreach ($guardadas as $ruta) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($ruta);
            }
            $detalle->update(['especificaciones' => null, 'imagenes' => null]);

            return back()->with('success', 'La línea volvió a las especificaciones e imágenes del producto.');
        }

        $max = \App\Support\LineaProforma::MAX_ESPECIFICACIONES;
        $request->validate([
            'especificaciones' => 'nullable|array|max:' . $max,
            'especificaciones.*.k' => 'nullable|string|max:60',
            'especificaciones.*.v' => 'nullable|string|max:160',
            'imagenes' => 'nullable|array|max:' . \App\Support\LineaProforma::MAX_IMAGENES,
            'imagenes.*' => 'string|max:200',
            'nuevas' => 'nullable|array|max:' . \App\Support\LineaProforma::MAX_IMAGENES,
            'nuevas.*' => 'file|mimes:jpg,jpeg,png|max:3000',
        ], ['nuevas.*.mimes' => 'Las imágenes deben ser JPG o PNG.', 'nuevas.*.max' => 'Cada imagen puede pesar hasta 3 MB.', 'imagenes.max' => 'Máximo ' . \App\Support\LineaProforma::MAX_IMAGENES . ' imágenes por producto.']);

        // Cada parte se cambia solo si llega (el editor manda «con_…» aunque la lista haya quedado vacía)
        $tocaEspecificaciones = $request->has('especificaciones') || $request->boolean('con_especificaciones');
        $tocaImagenes = $request->has('imagenes') || $request->has('nuevas') || $request->boolean('con_imagenes');

        $especificaciones = collect($request->input('especificaciones', []))
            ->map(fn ($f) => ['k' => trim((string) ($f['k'] ?? '')), 'v' => trim((string) ($f['v'] ?? ''))])
            ->filter(fn ($f) => $f['k'] !== '' && $f['v'] !== '')->values()->all();

        // Imágenes en el orden elegido: «id:N» (del producto), «ruta:…» (ya subida a esta línea) o «nueva:N» (archivo recién subido)
        $disponibles = \App\Support\LineaProforma::imagenesDisponibles($detalle->load(['producto', 'variante']))->pluck('id')->all();
        $archivos = $request->file('nuevas', []);
        $imagenes = [];
        foreach ((array) $request->input('imagenes', []) as $token) {
            [$tipo, $valor] = array_pad(explode(':', $token, 2), 2, null);
            if ($tipo === 'id' && in_array((int) $valor, $disponibles, true)) {
                $imagenes[] = ['id' => (int) $valor];
            } elseif ($tipo === 'ruta' && in_array($valor, $guardadas, true)) {
                $imagenes[] = ['ruta' => $valor];
            } elseif ($tipo === 'nueva' && isset($archivos[(int) $valor])) {
                $imagenes[] = ['ruta' => $archivos[(int) $valor]->store('cotizaciones/lineas', 'public')];
            }
        }

        $cambios = [];
        if ($tocaEspecificaciones) {
            $cambios['especificaciones'] = $especificaciones;
        }
        if ($tocaImagenes) {
            $cambios['imagenes'] = $imagenes;
            // Lo subido antes que ya no se usa se borra
            foreach (array_diff($guardadas, collect($imagenes)->pluck('ruta')->filter()->all()) as $ruta) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($ruta);
            }
        } else {
            // Sin tocar las imágenes: no se guardan archivos nuevos sueltos
            foreach (array_diff(collect($imagenes)->pluck('ruta')->filter()->all(), $guardadas) as $ruta) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($ruta);
            }
        }
        $cambios && $detalle->update($cambios);

        return back()->with('success', 'Se guardaron las especificaciones e imágenes de esa línea para esta proforma.');
    }

    /** Ficha técnica en PDF: las características de cada producto cotizado. */
    public function fichaTecnica(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $cotizacion->load(['cliente', 'detalles.producto.imagenes', 'detalles.producto.tipoProducto', 'detalles.producto.tipoLuminaria',
            'detalles.variante.color', 'detalles.variante.imagenPrincipal']);

        // Con ?linea=ID solo la ficha de ese producto (el botón «Ficha técnica» de cada línea del anexo)
        if ($request->filled('linea')) {
            $linea = $cotizacion->detalles->where('id', (int) $request->query('linea'));
            abort_if($linea->isEmpty(), 404);
            $cotizacion->setRelation('detalles', $linea->values());
        }

        $empresa = Empresa::first() ?? new Empresa(['razon_social' => config('app.name'), 'ruc' => '']);

        $pdf = Pdf::setOptions(['isHtml5ParserEnabled' => true, 'defaultFont' => 'sans-serif', 'chroot' => public_path()]);
        \App\Support\FuentesPdf::carlito($pdf->getDomPDF());

        return $pdf->loadView('pdf.ficha-tecnica-cotizacion', compact('cotizacion', 'empresa'))
            ->setPaper('A4', 'portrait')
            ->stream('ficha-tecnica-' . $cotizacion->codigo . '.pdf');
    }

    // ── Acciones ──────────────────────────────────────────────────────────

    public function estado(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $datos = $request->validate([
            'estado' => 'required|in:pendiente,aceptada,rechazada,anulada',
            'motivo' => 'nullable|string|max:500',
        ]);

        try {
            $this->service->cambiarEstado($cotizacion, $datos['estado'], $datos['motivo'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cotización marcada como ' . $datos['estado'] . '.');
    }

    public function renovar(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $datos = $request->validate(['validez_dias' => 'required|integer|min:1|max:365']);

        try {
            $this->service->renovar($cotizacion, (int) $datos['validez_dias']);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Validez renovada hasta el ' . $cotizacion->fresh()->fecha_vencimiento->format('d/m/Y') . '.');
    }

    public function duplicar(Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        $copia = $this->service->duplicar($cotizacion->load('detalles'), auth()->user());

        return redirect()->route('cotizaciones.show', $copia)->with('success', 'Copia creada: ' . $copia->codigo . '.');
    }

    public function convertir(Request $request, Cotizacion $cotizacion)
    {
        $this->autorizar($cotizacion);
        abort_if(auth()->user()?->role?->nombre === \App\Models\Role::PROYECTOS, 403, 'Convertir a venta lo hace Administración o Ventas.');
        $datos = $request->validate([
            'tipo_comprobante' => 'required|in:nota_venta,boleta,factura',
            'condicion'        => 'nullable|in:contado,pendiente_cobro',
            'metodo_pago'      => 'nullable|in:efectivo,transferencia,yape,plin,mixto',
        ]);
        // Ventas no cobra: la venta queda pendiente de cobro para que la confirme Administración
        if ($this->esVentas()) {
            $datos['condicion'] = 'pendiente_cobro';
            $datos['metodo_pago'] = null;
        }

        try {
            $venta = $this->service->convertir($cotizacion, $datos['tipo_comprobante'], $datos, auth()->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            // Errores del flujo de venta: stock insuficiente, caja cerrada, etc.
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ventas.show', $venta)
            ->with('success', 'Cotización ' . $cotizacion->codigo . ' convertida en ' . str_replace('_', ' ', $datos['tipo_comprobante']) . '.');
    }

    // ── Búsquedas (JSON) para el formulario ───────────────────────────────

    public function clientes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        // Desde una letra; varias palabras exigen todas; primero los que empiezan con lo escrito
        return response()->json(
            \App\Support\Buscador::ordenar(Cliente::where('estado', 'activo')->buscar($q), $q, 'nombre')
                ->orderBy('nombre')->limit(15)
                ->get(['id', 'nombre', 'tipo_documento', 'numero_documento', 'telefono', 'email'])
        );
    }

    /** Variantes (y productos sin variantes) que se pueden cotizar, con precio sugerido y stock en el almacén. */
    public function productos(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $almacenId = (int) $request->query('almacen_id');
        if ($q === '') {
            return response()->json([]);
        }

        // Los productos más parecidos a lo escrito primero (desde una sola letra); luego sus variantes
        $ids = \App\Support\BuscadorProductos::ordenar(
            \App\Support\BuscadorProductos::aplicar(Producto::where('estado', 'activo'), $q), $q
        )->limit(25)->pluck('id');

        $variantes = $ids->isEmpty() ? collect() : \App\Support\BuscadorProductos::aplicarAVariantes(ProductoVariante::activas()->whereIn('producto_id', $ids), $q)
            ->with(['producto:id,codigo,nombre,nombre_fabrica,nombre_kyrios,marca_id', 'producto.marca:id,nombre', 'imagenPrincipal'])
            ->orderByRaw('FIELD(producto_id, ' . $ids->implode(',') . ')')->orderBy('id')->limit(30)->get();

        $sinVariantes = $ids->isEmpty() ? collect() : Producto::whereIn('id', $ids)
            ->whereDoesntHave('variantesActivas')
            ->with('marca:id,nombre')->orderByRaw('FIELD(id, ' . $ids->implode(',') . ')')->limit(10)->get();

        $precios = ProductoPrecio::where('tipo_precio', 'venta_regular')->where('activo', true)->whereNull('almacen_id')
            ->whereIn('producto_id', $variantes->pluck('producto_id')->merge($sinVariantes->pluck('id'))->unique())
            ->orderByDesc('prioridad')->get();

        $precioDe = function (int $productoId, ?int $varianteId) use ($precios): ?float {
            $p = $precios->first(fn ($x) => $x->producto_id === $productoId && $x->variante_id === $varianteId)
                ?? $precios->first(fn ($x) => $x->producto_id === $productoId && $x->variante_id === null);

            return $p ? round((float) $p->precio_soles * ($p->incluye_igv ? 1 : CotizacionService::IGV), 2) : null;
        };

        $items = $variantes->map(fn ($v) => [
            'producto_id' => $v->producto_id,
            'variante_id' => $v->id,
            'codigo'      => \App\Support\EtiquetaProducto::codigos($v->producto, $v),
            'nombre'      => \App\Support\EtiquetaProducto::nombre($v->producto),
            'detalle'     => $v->nombre_completo !== 'Variante base' ? $v->nombre_completo : null,
            'marca'       => $v->producto->marca?->nombre,
            'imagen'      => $v->imagenPrincipal?->url,
            'precio'      => $precioDe($v->producto_id, $v->id),
            'stock'       => $almacenId ? StockAlmacen::disponibleEn($v->producto_id, $almacenId, $v->id) : (int) $v->stock_actual,
            'stock_total' => (int) $v->stock_actual,   // en todos los almacenes
            'dano'        => $v->estado_dano !== 'ninguno' ? $v->estado_dano : null,
        ]);

        $items = $items->merge($sinVariantes->map(fn ($p) => [
            'producto_id' => $p->id,
            'variante_id' => null,
            'codigo'      => $p->codigo,
            'nombre'      => \App\Support\EtiquetaProducto::nombre($p),
            'detalle'     => null,
            'marca'       => $p->marca?->nombre,
            'imagen'      => $p->imagen_url,
            'precio'      => $precioDe($p->id, null),
            'stock'       => $almacenId ? StockAlmacen::disponibleTotalEn($p->id, $almacenId) : (int) $p->stock_actual,
            'stock_total' => (int) $p->stock_actual,
            'dano'        => null,
        ]));

        return response()->json($items->values());
    }
}
