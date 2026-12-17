<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Categoria;
use App\Models\Almacen;
use App\Models\Catalogo\Marca;
use App\Models\Catalogo\Modelo;
use App\Models\Catalogo\Color;
use App\Models\Catalogo\UnidadMedida;
use App\Models\Catalogo\ProductoSunat;
use App\Services\CodigoBarrasService;
use App\Services\VarianteService;
use App\Services\CodigoKyriosService;
use App\Models\ProductoImagen;
use App\Models\Catalogo\TipoProducto;
use App\Models\Catalogo\TipoLuminaria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductoController extends Controller
{
    /**
     * Constructor - Definir permisos por rol
     */
    public function __construct()
    {
        // Solo Administración y Logística pueden crear/editar
        $this->middleware('role:Administración,Logística')
                ->except(['index', 'show', 'consultaTienda', 'buscarAjax', 'sugerencias', 'fichaVer', 'fichaDescargar']);

        
        // Solo Admin puede eliminar
        $this->middleware('role:Administración')->only(['destroy']);
    }
    /** Lista desplegable de los buscadores de productos: sin texto, los primeros por orden alfabético. */
    public function sugerencias(Request $request)
    {
        $q = (string) $request->query('q', '');
        $consulta = Producto::activos()->with(['variantes:id,producto_id,codigo_fabricante,codigo_kyrios,nombre_fabrica,nombre_kyrios', 'marca:id,nombre', 'imagenes' => fn ($i) => $i->limit(1)]);
        \App\Support\BuscadorProductos::aplicar($consulta, $q);

        return response()->json(\App\Support\BuscadorProductos::ordenar($consulta, $q)->limit(60)->get()->map(fn ($p) => [
            'id' => $p->id,
            'codigo' => $p->codigo,
            'nombre' => \App\Support\EtiquetaProducto::nombre($p),
            'codigos' => \App\Support\EtiquetaProducto::codigos($p),
            'marca' => $p->marca?->nombre,
            'imagen' => $p->imagenes->first()?->url,
        ])->values());
    }

    public function consultaTienda(Request $request)
{
    $query = Producto::with([
        'categoria', 'marca', 'modelo', 'tipoProducto',
        'variantes:id,producto_id,codigo_fabricante,codigo_kyrios,nombre_fabrica,nombre_kyrios',
        'variantesActivas.color', 'variantesActivas.imagenPrincipal',
        'precios' => fn ($q) => $q->whereIn('tipo_precio', ['venta_regular', 'venta_mayorista'])->where('activo', true)->whereNull('almacen_id'),
    ])->activos();
    
    // Búsqueda simple
    if ($request->filled('buscar')) {
        $query->buscar($request->buscar);
    }
    
    // Filtro por categoría
    if ($request->filled('categoria_id')) {
        $query->where('categoria_id', $request->categoria_id);
    }
    
    $productos = $query->orderBy('nombre')->paginate(\App\Support\Paginacion::cantidad(20));
    $categorias = \App\Models\Categoria::activas()->orderBy('nombre')->get();
    
    return view('inventario.consulta-tienda', compact('productos', 'categorias'));
}
    /**
     * Mostrar listado de productos con filtros
     */
    public function index(Request $request)
    {
        $almacenFiltroId = $request->filled('almacen_id') ? (int) $request->almacen_id : null;

        $query = Producto::with(['categoria', 'tipoProducto', 'tipoLuminaria', 'marca', 'variantes:id,producto_id,codigo_fabricante,codigo_kyrios,nombre_fabrica,nombre_kyrios', 'variantesActivas.color', 'variantesActivas.imagenPrincipal', 'variantesActivas.imagenes']);

        if ($almacenFiltroId) {
            $query->with(['stockAlmacenes' => fn($q) => $q->where('almacen_id', $almacenFiltroId)]);
        }

        // Filtro por búsqueda
        if ($request->filled('buscar')) {
            $query->buscar($request->buscar);
        }

        // Solo los que tienen datos importantes por completar
        if ($request->boolean('incompletos')) {
            $query->whereIn('productos.id', \App\Support\RevisionProducto::idsIncompletos());
        }

        // Filtro por categoría
        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->categoria_id);
        }

        $this->aplicarFiltrosKyrios($query, $request);

        // Filtro por estado — por defecto solo 'activo' (oculta productos migrados a variantes)
        $estadoFiltro = $request->get('estado', 'activo');
        if ($estadoFiltro !== 'todos') {
            $query->where('estado', $estadoFiltro);
        }

        // Filtro por tipo de inventario
        if ($request->filled('tipo_inventario')) {
            $query->where('tipo_inventario', $request->tipo_inventario);
        }

        // Rango de precio de venta (S/ con IGV)
        $this->filtrarPorPrecio($query, $request, 'productos.id', null);

        // «Ver por variante»: cada variante sale como una fila aparte. Es solo una forma de mirar; no cambia lo registrado.
        $porVariante = $request->get('vista') === 'variantes';
        $sinStockFiltrado = $porVariante ? (clone $query) : null;

        // Filtro por estado de stock
        if ($request->filled('stock_estado')) {
            switch ($request->stock_estado) {
                case 'bajo':
                    $query->stockBajo();
                    break;
                case 'sin_stock':
                    $query->sinStock();
                    break;
                default:
                    // «n:5» = exactamente 5 unidades (cantidades de la lista que administra el usuario)
                    if (preg_match('/^n:(\d{1,6})$/', (string) $request->stock_estado, $m)) {
                        $query->whereRaw(Producto::SQL_STOCK_REAL . ' = ?', [(int) $m[1]]);
                    }
            }
        }

        // Filtro por almacén
        if ($request->filled('almacen_id')) {
            $almId = $request->almacen_id;
            $query->whereHas('stockAlmacenes', fn($sa) => $sa->where('almacen_id', $almId)->where('cantidad', '>', 0));
        }

        $productos = $query->orderBy('nombre')->paginate(\App\Support\Paginacion::cantidad(15));
        $categorias = Categoria::activas()->orderBy('nombre')->get();
        $almacenes  = Almacen::activos()->orderBy('nombre')->get();
        $almacenFiltro = $almacenFiltroId ? $almacenes->find($almacenFiltroId) : null;
        $filas = $porVariante ? $this->filasPorVariante($sinStockFiltrado, $request) : null;

        // Productos inactivos/descontinuados — siempre se muestran al pie (sin paginación)
        $productosInactivos = Producto::with(['categoria'])
            ->whereIn('estado', ['inactivo', 'descontinuado'])
            ->orderBy('nombre')
            ->get();

        // Verificar permisos
        $canCreate = in_array(auth()->user()->role->nombre, ['Administración', 'Logística']);
        $canEdit   = in_array(auth()->user()->role->nombre, ['Administración', 'Logística']);
        $canDelete = auth()->user()->role->nombre === 'Administración';

        $filtros = $this->opcionesFiltrosKyrios();

        return view('inventario.productos.index', compact('productos', 'categorias', 'almacenes', 'almacenFiltro', 'canCreate', 'canEdit', 'canDelete', 'productosInactivos', 'filtros', 'porVariante', 'filas') + ['cantidadesStock' => \App\Models\OpcionStock::cantidades()]);
    }

    /**
     * Filtra por el precio de venta regular vigente, en soles y con IGV (lo expresado en dólares se convierte
     * con el tipo de cambio actual; los precios de la lista oficial se guardan sin IGV).
     */
    private function filtrarPorPrecio($consulta, Request $request, string $columnaProducto, ?string $columnaVariante): void
    {
        $min = $request->filled('precio_min') ? max(0, (float) $request->precio_min) : null;
        $max = $request->filled('precio_max') ? (float) $request->precio_max : null;
        if ($min === null && $max === null) {
            return;
        }

        $tc = (float) \App\Models\TipoCambio::actual();
        $soles = "(pp.precio * IF(pp.incluye_igv, 1, 1.18) * IF(pp.moneda = 'USD', {$tc}, 1))";

        $consulta->whereExists(function ($q) use ($columnaProducto, $columnaVariante, $soles, $min, $max) {
            $q->selectRaw('1')->from('producto_precios as pp')
                ->whereColumn('pp.producto_id', $columnaProducto)
                ->where('pp.tipo_precio', 'venta_regular')->where('pp.activo', 1)
                ->where(fn ($w) => $w->whereNull('pp.fecha_inicio')->orWhere('pp.fecha_inicio', '<=', now()))
                ->where(fn ($w) => $w->whereNull('pp.fecha_fin')->orWhere('pp.fecha_fin', '>=', now()));
            if ($columnaVariante) {
                $q->where(fn ($w) => $w->whereNull('pp.variante_id')->orWhereColumn('pp.variante_id', $columnaVariante));
            }
            if ($min !== null) {
                $q->whereRaw("{$soles} >= ?", [$min]);
            }
            if ($max !== null) {
                $q->whereRaw("{$soles} <= ?", [$max]);
            }
        });
    }

    /** Agrega una cantidad a la lista «Stock exacto» del listado de productos. */
    public function guardarCantidadStock(Request $request)
    {
        $d = $request->validate(['cantidad' => 'required|integer|min:0|max:999999']);
        \App\Models\OpcionStock::firstOrCreate(['cantidad' => (int) $d['cantidad']]);

        return back()->with('success', 'Cantidad agregada a la lista.');
    }

    public function eliminarCantidadStock(int $cantidad)
    {
        \App\Models\OpcionStock::where('cantidad', $cantidad)->delete();

        return back()->with('success', 'Cantidad quitada de la lista.');
    }

    /**
     * Las variantes de los productos filtrados, una por fila (los productos sin variantes salen tal cual).
     * Los filtros propios de la variante (búsqueda, acabado, daño, stock, sede) se aplican a cada fila.
     */
    private function filasPorVariante($productos, Request $request)
    {
        $consulta = \DB::table('productos')
            ->leftJoin('producto_variantes as pv', fn ($j) => $j->on('pv.producto_id', '=', 'productos.id')->where('pv.estado', 'activo'))
            ->whereIn('productos.id', $productos->select('productos.id'));

        if ($request->filled('buscar')) {
            $coinciden = ProductoVariante::query()->select('producto_variantes.id');
            \App\Support\BuscadorProductos::aplicarAVariantes($coinciden, (string) $request->buscar);
            $consulta->where(fn ($w) => $w->whereNull('pv.id')->orWhereIn('pv.id', $coinciden));
        }
        foreach (['tamano', 'socket', 'estado_dano'] as $col) {
            if ($request->filled($col)) {
                $consulta->where("pv.{$col}", $request->input($col));
            }
        }
        if ($request->filled('acabado')) {
            $consulta->where(fn ($w) => $w->where('pv.acabado_1', $request->acabado)->orWhere('pv.acabado_2', $request->acabado));
        }

        $stock = 'coalesce(pv.stock_actual, productos.stock_actual, 0)';
        if ($request->stock_estado === 'bajo') {
            $consulta->whereRaw("{$stock} between 1 and productos.stock_minimo");
        } elseif ($request->stock_estado === 'sin_stock') {
            $consulta->whereRaw("{$stock} <= 0");
        } elseif (preg_match('/^n:(\d{1,6})$/', (string) $request->stock_estado, $m)) {
            $consulta->whereRaw("{$stock} = ?", [(int) $m[1]]);
        }

        // Con precio en el rango: el de la variante o, si no tiene propio, el general del producto
        $this->filtrarPorPrecio($consulta, $request, 'productos.id', 'pv.id');

        $almacenId = $request->filled('almacen_id') ? (int) $request->almacen_id : null;
        if ($almacenId) {
            $consulta->whereExists(fn ($q) => $q->selectRaw('1')->from('stock_almacen as sa')
                ->whereColumn('sa.producto_id', 'productos.id')
                ->where('sa.almacen_id', $almacenId)->where('sa.cantidad', '>', 0)
                ->where(fn ($w) => $w->whereNull('pv.id')->orWhereColumn('sa.variante_id', 'pv.id')));
        }

        $filas = $consulta->select('productos.id as producto_id', 'pv.id as variante_id')
            ->orderBy('productos.nombre')->orderBy('productos.id')->orderBy('pv.id')
            ->paginate(\App\Support\Paginacion::cantidad(15));

        $modelos = Producto::with(['categoria', 'tipoProducto', 'tipoLuminaria', 'marca', 'modelo', 'variantesActivas.color', 'variantesActivas.imagenPrincipal', 'variantesActivas.imagenes'])
            ->findMany($filas->getCollection()->pluck('producto_id')->unique())->keyBy('id');
        $enSede = $almacenId
            ? \App\Models\StockAlmacen::where('almacen_id', $almacenId)->whereIn('producto_id', $modelos->keys())->get()
            : null;

        return $filas->through(function ($f) use ($modelos, $enSede) {
            $producto = $modelos[$f->producto_id];
            $variante = $f->variante_id ? $producto->variantesActivas->firstWhere('id', $f->variante_id) : null;
            $stock = $enSede
                ? (int) $enSede->where('producto_id', $producto->id)->when($variante, fn ($s) => $s->where('variante_id', $variante->id))->sum('cantidad')
                : (int) ($variante ? $variante->stock_actual : $producto->stock_actual);

            return (object) compact('producto', 'variante', 'stock');
        });
    }

    /**
     * Filtros de producto (nivel modelo) y de variante (acabado, tamaño, socket, daño).
     */
    private function aplicarFiltrosKyrios($query, Request $request): void
    {
        foreach (['tipo_producto_id', 'tipo_luminaria_id', 'marca_id', 'uso', 'linea', 'procedencia'] as $col) {
            if ($request->filled($col)) {
                $query->where($col, $request->input($col));
            }
        }
        // Fuente de luz / IP: el dato puede estar en el producto o en alguna de sus variantes
        if ($request->filled('fuente_luz')) {
            $fuente = $request->input('fuente_luz');
            $query->where(fn ($q) => $q->where('fuente_luz', $fuente)->orWhereHas('variantes', fn ($v) => $v->where('tipo_lampara', $fuente)));
        }
        if ($request->filled('ip')) {
            $ip = $request->input('ip');
            $query->where(fn ($q) => $q->where('ip', $ip)->orWhereHas('variantes', fn ($v) => $v->where('ip', $ip)));
        }
        foreach (['estilo' => 'estilos', 'instalacion' => 'tipos_instalacion', 'proyecto' => 'tipos_proyecto'] as $param => $col) {
            if ($request->filled($param)) {
                $query->whereJsonContains($col, $request->input($param));
            }
        }

        $variante = array_filter([
            'tamano'      => $request->input('tamano'),
            'socket'      => $request->input('socket'),
            'estado_dano' => $request->input('estado_dano'),
        ], fn ($v) => filled($v));
        $acabado = $request->input('acabado');

        if ($variante || filled($acabado)) {
            $query->whereHas('variantes', function ($q) use ($variante, $acabado) {
                foreach ($variante as $col => $val) {
                    $q->where($col, $val);
                }
                if (filled($acabado)) {
                    $q->where(fn ($w) => $w->where('acabado_1', $acabado)->orWhere('acabado_2', $acabado));
                }
            });
        }
    }

    private function opcionesFiltrosKyrios(): array
    {
        $distinto = fn (string $tabla, string $col) => \DB::table($tabla)->whereNotNull($col)->where($col, '!=', '')
            ->distinct()->orderBy($col)->pluck($col);
        // Texto plano: valor = etiqueta (primera letra en mayúscula al mostrar)
        $plano = fn ($lista) => $lista->mapWithKeys(fn ($v) => [$v => ucfirst($v)])->all();
        // JSON (estilos, instalación, proyecto): se guarda el slug y se muestra el nombre de config/kyrios.php
        $json = fn (string $col, string $cfg) => Producto::whereNotNull($col)->pluck($col)->flatten()->unique()
            ->mapWithKeys(fn ($slug) => [$slug => config("kyrios.{$cfg}.{$slug}", ucfirst($slug))])->sort()->all();

        return [
            'tipos'         => TipoProducto::activos()->orderBy('nombre')->get(['id', 'nombre']),
            'luminarias'    => TipoLuminaria::activos()->orderBy('nombre')->get(['id', 'nombre']),
            'marcas'        => Marca::where('estado', 'activo')->orderBy('nombre')->get(['id', 'nombre']),
            'fuentes_luz'   => $plano($distinto('productos', 'fuente_luz')->merge($distinto('producto_variantes', 'tipo_lampara'))->unique()->sort()->values()),
            'usos'          => $plano($distinto('productos', 'uso')),
            'lineas'        => $plano($distinto('productos', 'linea')),
            'estilos'       => \App\Models\Catalogo\Estilo::opciones(Producto::whereNotNull('estilos')->pluck('estilos')->flatten()->unique()->all()),
            'instalaciones' => $json('tipos_instalacion', 'tipos_instalacion'),
            'proyectos'     => $json('tipos_proyecto', 'tipos_proyecto'),
            'acabados'      => $plano($distinto('producto_variantes', 'acabado_1')),
            'tamanos'       => $plano($distinto('producto_variantes', 'tamano')),
            'sockets'       => $plano($distinto('producto_variantes', 'socket')),
            'danos'         => ['leve' => 'Daño leve', 'moderado' => 'Daño moderado', 'grave' => 'Daño grave', 'ninguno' => 'Sin daño'],
        ];
    }

    // ── Ficha técnica del producto ────────────────────────────────────────

    /** La ficha en PDF: la de una variante (?variante=ID) o una hoja por cada variante activa del producto. */
    private function fichaPdf(Request $request, Producto $producto)
    {
        $producto->load(['imagenes', 'tipoProducto', 'tipoLuminaria', 'marca', 'variantesActivas.color', 'variantesActivas.imagenes']);
        $variantes = $request->filled('variante')
            ? $producto->variantesActivas->where('id', (int) $request->query('variante'))->values()
            : $producto->variantesActivas;
        abort_if($request->filled('variante') && $variantes->isEmpty(), 404);

        $fichas = $variantes->isEmpty()
            ? [\App\Support\FichaTecnica::para($producto, null)]
            : $variantes->map(fn ($v) => \App\Support\FichaTecnica::para($producto, $v))->all();
        $empresa = \App\Models\Empresa::first() ?? new \App\Models\Empresa(['razon_social' => config('app.name'), 'ruc' => '']);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::setOptions(['isHtml5ParserEnabled' => true, 'defaultFont' => 'sans-serif', 'chroot' => public_path()]);
        \App\Support\FuentesPdf::carlito($pdf->getDomPDF());

        return $pdf->loadView('pdf.ficha-tecnica-cotizacion', compact('fichas', 'empresa'))->setPaper('A4', 'portrait');
    }

    private function nombreFicha(Producto $producto, Request $request): string
    {
        return 'ficha-tecnica-' . \Illuminate\Support\Str::slug($producto->codigo ?: $producto->nombre) . ($request->filled('variante') ? '-' . (int) $request->query('variante') : '') . '.pdf';
    }

    /** Ver la ficha en el navegador. */
    public function fichaVer(Request $request, Producto $producto)
    {
        return $this->fichaPdf($request, $producto)->stream($this->nombreFicha($producto, $request));
    }

    /** Descargar la ficha. */
    public function fichaDescargar(Request $request, Producto $producto)
    {
        return $this->fichaPdf($request, $producto)->download($this->nombreFicha($producto, $request));
    }

    /** Pantalla para editar la ficha de una variante: aplicaciones, especificaciones e imágenes. */
    /** Confirma a mano que un dato pendiente ya se revisó (o lo retira). Se pide dos veces en pantalla. */
    public function confirmarDato(Request $request, Producto $producto)
    {
        $datos = $request->validate([
            'clave'    => ['required', 'string', 'max:40'],
            'accion'   => ['required', 'in:confirmar,retirar'],
            'confirmo' => ['nullable', 'boolean'],
        ]);

        $confirmados = (array) $producto->datos_confirmados;
        if ($datos['accion'] === 'retirar') {
            unset($confirmados[$datos['clave']]);
        } else {
            if (!in_array($datos['clave'], \App\Support\RevisionProducto::clavesConfirmables($producto), true)) {
                return back()->with('error', 'Ese dato ya no figura como pendiente.');
            }
            // Segunda confirmación obligatoria: sin ella no se guarda
            if (!$request->boolean('confirmo')) {
                return back()->with('error', 'Falta la segunda confirmación.');
            }
            $confirmados[$datos['clave']] = ['por' => $request->user()->name, 'por_id' => $request->user()->id, 'en' => now()->toDateTimeString()];
        }

        $producto->forceFill(['datos_confirmados' => $confirmados ?: null])->save();
        \Illuminate\Support\Facades\Cache::forget('productos.ids_incompletos');

        return back()->with('success', $datos['accion'] === 'retirar' ? 'Se volvió a marcar como pendiente.' : 'Dato confirmado como revisado.');
    }

    public function fichaEditar(Request $request, Producto $producto)
    {
        $producto->load(['imagenes', 'variantesActivas.imagenes', 'variantesActivas.color']);
        $variante = $producto->variantesActivas->firstWhere('id', (int) $request->query('variante')) ?? $producto->variantesActivas->first();

        $actual = \App\Support\FichaTecnica::para($producto, $variante);
        $propia = \App\Support\FichaTecnica::personalizada($producto, $variante);
        $automatica = \App\Support\FichaTecnica::automatica($producto, $variante);
        $disponibles = \App\Support\FichaTecnica::imagenesDisponibles($producto, $variante);
        $enUso = $propia && isset($propia['imagenes']) ? $propia['imagenes'] : $automatica['imagenes'];

        return view('inventario.productos.ficha-editar', [
            'producto' => $producto, 'variante' => $variante, 'personalizada' => $propia !== null,
            'aplicaciones' => $actual['aplicaciones'],
            'filas' => collect($actual['filas'])->map(fn ($v, $k) => ['k' => $k, 'v' => $v])->values()->all(),
            'disponibles' => $disponibles->map(fn ($i) => ['id' => $i->id, 'url' => $i->url])->all(),
            'enUso' => array_values(array_map('intval', $enUso)),
        ]);
    }

    public function fichaGuardar(Request $request, Producto $producto)
    {
        $datos = $request->validate([
            'variante_id' => 'nullable|integer',
            'restablecer' => 'nullable|boolean',
            'aplicaciones' => 'nullable|string|max:2000',
            'filas' => 'nullable|array|max:40',
            'filas.*.k' => 'nullable|string|max:60',
            'filas.*.v' => 'nullable|string|max:200',
            'imagenes' => 'nullable|array|max:' . \App\Support\FichaTecnica::MAX_FOTOS,
            'imagenes.*' => 'integer',
        ]);

        $variante = null;
        if (!empty($datos['variante_id'])) {
            $variante = $producto->variantes()->whereKey($datos['variante_id'])->firstOrFail();
        }
        $destino = $variante ?? $producto;

        if ($request->boolean('restablecer')) {
            $destino->update(['ficha_personalizada' => null]);

            return redirect()->route('inventario.productos.ficha.editar', array_filter(['producto' => $producto, 'variante' => $variante?->id]))->with('success', 'La ficha volvió a armarse sola con los datos del producto.');
        }

        $filas = collect($datos['filas'] ?? [])->map(fn ($f) => ['k' => trim((string) ($f['k'] ?? '')), 'v' => trim((string) ($f['v'] ?? ''))])
            ->filter(fn ($f) => $f['k'] !== '' && $f['v'] !== '')->values()->all();
        // Solo imágenes de este producto
        $imagenes = $producto->imagenes()->whereIn('id', $datos['imagenes'] ?? [])->pluck('id')->all();
        $orden = array_values(array_filter(array_map('intval', $datos['imagenes'] ?? []), fn ($id) => in_array($id, $imagenes, true)));

        $destino->update(['ficha_personalizada' => [
            'aplicaciones' => isset($datos['aplicaciones']) ? trim($datos['aplicaciones']) : null,
            'filas' => $filas,
            'imagenes' => $orden,
        ]]);

        return redirect()->route('inventario.productos.ficha.editar', array_filter(['producto' => $producto, 'variante' => $variante?->id]))->with('success', 'Ficha técnica guardada. Se usa también en las cotizaciones de este producto.');
    }

    /**
     * Listas marcadas con casillas (estilos, instalación, proyecto y ambientes por sector): si el formulario las envió y no se marcó
     * ninguna, quedan vacías (un formulario sin casillas marcadas no manda nada). Los ambientes se limitan a los sectores y lugares del catálogo.
     */
    private function normalizarListas(array $datos, Request $request): array
    {
        if ($request->boolean('listas_enviadas')) {
            foreach (['estilos', 'tipos_instalacion', 'tipos_proyecto', 'ambientes'] as $c) {
                $datos[$c] = $datos[$c] ?? null;
            }
        }
        if (array_key_exists('ambientes', $datos)) {
            $validos = (array) config('kyrios.ambientes');
            $limpios = [];
            foreach ((array) $datos['ambientes'] as $sector => $lugares) {
                $permitidos = $validos[$sector] ?? null;
                if ($permitidos === null || !is_array($lugares)) {
                    continue;
                }
                $marcados = array_values(array_intersect($permitidos, $lugares));
                if ($marcados) {
                    $limpios[$sector] = $marcados;
                }
            }
            $datos['ambientes'] = $limpios ?: null;
        }

        return $datos;
    }

    private function reglasKyrios(): array
    {
        $txt = fn (int $max) => "nullable|string|max:{$max}";

        return [
            'tipo_producto_id'  => 'nullable|exists:tipos_producto,id',
            'tipo_luminaria_id' => 'nullable|exists:tipos_luminaria,id',
            'nombre_fabrica' => $txt(150), 'nombre_kyrios' => $txt(150),
            'linea' => $txt(60), 'procedencia' => $txt(40), 'fuente_luz' => $txt(40), 'uso' => $txt(40),
            'aplicacion_2' => $txt(60), 'material_1' => $txt(60), 'material_2' => $txt(60),
            'nivel_potencia' => $txt(40), 'voltaje' => $txt(40), 'ip' => $txt(10), 'ik' => $txt(10), 'cri' => $txt(10), 'ugr' => $txt(20),
            'angulo_apertura' => $txt(60), 'driver' => $txt(30), 'regulable' => 'nullable|boolean',
            'protocolo_regulacion' => $txt(80), 'ficha_tecnica' => $txt(255), 'observaciones' => 'nullable|string',
            'estilos' => 'nullable|array', 'estilos.*' => ['string', 'max:60', \Illuminate\Validation\Rule::exists('estilos_producto', 'slug')],
            'tipos_instalacion' => 'nullable|array', 'tipos_instalacion.*' => 'string|max:60|in:' . implode(',', array_keys(config('kyrios.tipos_instalacion'))),
            'tipos_proyecto' => 'nullable|array', 'tipos_proyecto.*' => 'string|max:60|in:' . implode(',', array_keys(config('kyrios.tipos_proyecto'))),
            'ambientes' => 'nullable|array', 'ambientes.*' => 'nullable|array', 'ambientes.*.*' => 'string|max:60',
        ];
    }

    /** Reglas de los atributos de variante (prefijo vacío al editar, 'variante_inicial.' al crear producto). */
    private function reglasVarianteKyrios(string $prefijo = ''): array
    {
        $reglas = [
            'codigo_fabricante' => 'nullable|string|max:60', 'codigo_excel' => 'nullable|string|max:40',
            'acabado_1' => 'nullable|string|max:60', 'acabado_2' => 'nullable|string|max:60',
            'tamano' => 'nullable|string|max:20', 'socket' => 'nullable|string|max:30', 'num_lamparas' => 'nullable|string|max:10',
            'tonalidad_luz' => 'nullable|string|max:40',
            'tipo_lampara' => 'nullable|string|max:60', 'angulo_haz' => 'nullable|string|max:40',
            'protocolo_regulacion' => 'nullable|string|max:120', 'eficiencia_luminica' => 'nullable|numeric|min:0|max:9999',
            'garantia_meses' => 'nullable|integer|min:0|max:600', 'vida_util_horas' => 'nullable|integer|min:0|max:1000000',
            'ip' => 'nullable|string|max:10', 'cri' => 'nullable|string|max:10', 'otros' => 'nullable|string|max:2000',
            'diametro' => 'nullable|numeric|min:0', 'alto' => 'nullable|numeric|min:0', 'ancho' => 'nullable|numeric|min:0',
            'profundidad' => 'nullable|numeric|min:0', 'alto_suspendido' => 'nullable|numeric|min:0',
            'diametro_agujero' => 'nullable|numeric|min:0', 'potencia_w' => 'nullable|numeric|min:0', 'lumenes' => 'nullable|numeric|min:0',
            'temperatura_color' => 'nullable|integer|min:0',
            'estado_dano' => 'nullable|in:ninguno,leve,moderado,grave', 'observacion_dano' => 'nullable|string',
            'largo' => 'nullable|numeric|min:0', 'salida' => 'nullable|numeric|min:0', 'incluye_lampara' => 'nullable|string|max:40',
            'lumenes_nominal' => 'nullable|string|max:60', 'estado_registro' => 'nullable|string|max:60', 'estado_imagen' => 'nullable|string|max:60',
            'caja_lado_cm' => 'nullable|numeric|min:0', 'caja_ancho_cm' => 'nullable|numeric|min:0', 'caja_alto_cm' => 'nullable|numeric|min:0',
        ];

        return collect($reglas)->mapWithKeys(fn ($r, $k) => [$prefijo . $k => $r])->all();
    }

    /**
     * Mostrar formulario de crear producto
     */
public function create()
{
    // Verificar que los modelos existen
    if (!class_exists('App\Models\Catalogo\Marca')) {
        dd('El modelo Marca no existe');
    }
    
    // Obtener datos de inventario
    $categorias = Categoria::where('estado', 'activo')
        ->with(['marcas' => fn($q) => $q->where('estado', 'activo')])
        ->orderBy('nombre')
        ->get();
    $almacenes = Almacen::where('estado', 'activo')->orderBy('nombre')->get();
    
    // Obtener datos del catálogo
    $marcas = Marca::where('estado', 'activo')->orderBy('nombre')->get();
    $modelos = Modelo::where('estado', 'activo')->with('marca')->orderBy('nombre')->get();
    $colores = Color::where('estado', 'activo')->orderBy('nombre')->get(); // ✅ YA LO TIENES
    $unidades = UnidadMedida::where('estado', 'activo')->orderBy('nombre')->get(); // ✅ YA LO TIENES
    
    $tiposProducto = TipoProducto::activos()->orderBy('nombre')->get();
    $tiposLuminaria = TipoLuminaria::activos()->orderBy('nombre')->get();

    return view('inventario.productos.create', compact(
        'tiposProducto',
        'tiposLuminaria',
        'categorias',
        'almacenes',
        'marcas',
        'modelos',
        'colores',      // ✅ BIEN
        'unidades'      // ✅ BIEN
    ));
}

    /**
     * Guardar nuevo producto
     */
    public function store(Request $request, CodigoBarrasService $codigoBarrasService)
{
    $validated = $request->validate([
        // Campos básicos
        'nombre' => 'required|string|max:255',
        'descripcion' => 'nullable|string',
        'categoria_id' => 'required|exists:categorias,id',
        
        // ✅ NUEVO: Foreign Keys desde catálogos
        'marca_id' => 'nullable|exists:marcas,id',           // Cambiado de 'marca'
        'modelo_id' => 'nullable|exists:modelos,id',         // Cambiado de 'modelo'
        'color_id' => 'nullable|exists:colores,id',          // ✅ NUEVO
        'unidad_medida_id' => 'required|exists:unidades_medida,id', // Cambiado de 'unidad_medida'
        
        'tipo_inventario' => 'nullable|in:cantidad',
        
        // Códigos
        'codigo_barras' => 'nullable|string|max:50|unique:productos,codigo_barras',
        'codigo_sunat' => 'nullable|string|regex:/^\d{8}$/',

        // Stock
        'stock_minimo' => 'required|integer|min:0',
        'stock_maximo' => 'required|integer|min:1',
        'ubicacion' => 'nullable|string|max:100',
        
        // Imagen y estado
        'imagen' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048',
        'estado' => 'required|in:activo,inactivo,descontinuado',
        
        // Stock inicial (solo para accesorios)
        'stock_inicial' => 'nullable|integer|min:0',
        'almacen_id' => 'nullable|required_with:stock_inicial|exists:almacenes,id',
    ] + $this->reglasKyrios() + $this->reglasVarianteKyrios('variante_inicial.'));

    $validated = $this->normalizarListas($validated, $request);

    // Codificación KYRIOS: el producto toma el código de su primera variante
    $correlativoPrimera = null;
    $codigoPrimeraVariante = null;
    $varianteInicial = (array) ($validated['variante_inicial'] ?? []);
    unset($validated['variante_inicial']);
    // Sin tipo elegido: el producto queda como «Sin tipo» (código ST)
    if (empty($validated['tipo_producto_id'])) {
        $validated['tipo_producto_id'] = TipoProducto::where('codigo', 'ST')->value('id');
    }
    if (!empty($validated['tipo_producto_id'])) {
        [$codigoPrimeraVariante, $correlativoPrimera] = app(CodigoKyriosService::class)->generar(
            TipoProducto::findOrFail($validated['tipo_producto_id']),
            !empty($validated['tipo_luminaria_id']) ? TipoLuminaria::find($validated['tipo_luminaria_id']) : null,
            !empty($validated['marca_id']) ? Marca::find($validated['marca_id']) : null
        );
        $validated['codigo'] = $codigoPrimeraVariante;
    }

    // Generar código automático si no existe
    if (empty($validated['codigo'])) {
        $validated['codigo'] = Producto::generarCodigo();
    }

    // Generar código de barras si no se proporcionó
    if (empty($validated['codigo_barras'])) {
        $validated['codigo_barras'] = $codigoBarrasService->generarCodigoUnico(null, 'accesorio');
    }

    // Manejar imagen
    if ($request->hasFile('imagen')) {
        $validated['imagen'] = $request->file('imagen')->store('productos', 'public');
    }

    $validated['creado_por'] = auth()->id();

    \DB::transaction(function () use ($validated, $request, $varianteInicial, $codigoPrimeraVariante, $correlativoPrimera) {
        // Crear producto
        $producto = Producto::create($validated);

        $primeraVariante = null;
        if ($codigoPrimeraVariante) {
            $primeraVariante = ProductoVariante::create(array_merge($varianteInicial, [
                'producto_id'   => $producto->id,
                'sku'           => $codigoPrimeraVariante,
                'codigo_kyrios' => $codigoPrimeraVariante,
                'correlativo'   => $correlativoPrimera,
                'estado_dano'   => $varianteInicial['estado_dano'] ?? 'ninguno',
                'stock_actual'  => 0,
                'stock_minimo'  => $producto->stock_minimo ?? 0,
                'estado'        => 'activo',
                'creado_por'    => auth()->id(),
            ]));
        }

        \Log::info('Producto creado:', [
            'id' => $producto->id,
            'nombre' => $producto->nombre,
            'tipo_inventario' => $producto->tipo_inventario,
        ]);

        // Stock inicial SOLO para productos tipo 'cantidad' sin variantes
        if ($producto->tipo_inventario === 'cantidad' &&
            $request->filled('stock_inicial') &&
            $request->stock_inicial > 0 &&
            empty($request->variantes_iniciales)) {

            if ($request->filled('almacen_id')) {
                \App\Models\MovimientoInventario::registrarMovimiento([
                    'producto_id'     => $producto->id,
                    'variante_id'     => $primeraVariante?->id,
                    'almacen_id'      => $request->almacen_id,
                    'tipo_movimiento' => 'ingreso',
                    'cantidad'        => $request->stock_inicial,
                    'motivo'          => 'Stock inicial del producto',
                    'usuario_id'      => auth()->id(),
                ]);
            }
        }

        // Si tiene código de barras, guardarlo en la tabla de códigos múltiples
        if ($producto->codigo_barras) {
            $producto->codigosBarras()->create([
                'codigo_barras' => $producto->codigo_barras,
                'descripcion'   => 'Principal',
                'es_principal'  => true,
            ]);
        }

        // Crear variantes iniciales si las hay
        $variantesData = array_filter(
            (array)$request->input('variantes_iniciales', []),
            fn($v) => !empty($v['color_id']) || !empty($v['capacidad'])
        );
        if (!empty($variantesData)) {
            $varianteService = app(VarianteService::class);
            foreach ($variantesData as $vData) {
                $varianteService->obtenerOCrearVariante(
                    $producto,
                    !empty($vData['color_id']) ? (int)$vData['color_id'] : null,
                    !empty($vData['capacidad']) ? $vData['capacidad'] : null,
                    0
                );
            }
        }
    });

    return redirect()
        ->route('inventario.productos.index')
        ->with('success', 'Producto creado exitosamente');
}
    public function show(Producto $producto)
    {
        $producto->load([
            'categoria',
            'marca',
            'modelo',
            'color',
            'unidadMedida',
            'variantesActivas.color',
            'variantesActivas.imagenPrincipal',
            'tipoProducto',
            'tipoLuminaria',
            'movimientos' => fn($q) => $q->latest()->limit(10),
        ]);

        $stockReal = $producto->variantesActivas->isNotEmpty()
            ? $producto->variantesActivas->sum('stock_actual')
            : $producto->stock_actual;

        return view('inventario.productos.show', compact('producto', 'stockReal'));
    }

    /**
     * Mostrar formulario de editar producto
     */
    public function edit(Producto $producto)
    {
        // Cargar relaciones necesarias
        $producto->load(['marca', 'modelo', 'color', 'categoria', 'unidadMedida']);
        
        $tiposProducto = TipoProducto::activos()->orderBy('nombre')->get();
        $tiposLuminaria = TipoLuminaria::activos()->orderBy('nombre')->get();

        // Obtener datos para los selects
        $categorias = Categoria::where('estado', 'activo')->orderBy('nombre')->get();
        $marcas = \App\Models\Catalogo\Marca::where('estado', 'activo')->orderBy('nombre')->get();
        $modelos = \App\Models\Catalogo\Modelo::where('estado', 'activo')
                    ->with('marca')
                    ->orderBy('nombre')
                    ->get();
        
        // Obtener colores y unidades de medida
        $colores = \App\Models\Catalogo\Color::where('estado', 'activo')
                    ->orderBy('nombre')
                    ->get();
        
        $unidades = \App\Models\Catalogo\UnidadMedida::where('estado', 'activo')
                    ->orderBy('nombre')
                    ->get();

        // Obtener códigos de barras (opcional)
        $codigosBarras = $producto->codigosBarras ?? collect();

        // Descripción del código SUNAT ya asignado (para preseleccionar en el buscador)
        $productoSunatSeleccionado = $producto->codigo_sunat
            ? ProductoSunat::where('codigo', $producto->codigo_sunat)->first()
            : null;

        return view('inventario.productos.edit', compact(
            'producto',
            'tiposProducto',
            'tiposLuminaria',
            'categorias',
            'marcas',
            'modelos',
            'colores',
            'unidades',
            'codigosBarras',
            'productoSunatSeleccionado'
        ));
    }

    /**
     * Actualizar producto
     */
    public function update(Request $request, Producto $producto)
{
    $validated = $request->validate([
        'nombre' => 'required|string|max:200',
        'descripcion' => 'nullable|string',
        'categoria_id' => 'required|exists:categorias,id',
        
        // ✅ NUEVO: Foreign Keys
        'marca_id' => 'nullable|exists:marcas,id',
        'modelo_id' => 'nullable|exists:modelos,id',
        'color_id' => 'nullable|exists:colores,id',
        'unidad_medida_id' => 'required|exists:unidades_medida,id',
        
        'tipo_inventario' => 'nullable|in:cantidad',
        
        // Código de barras (único excepto este producto)
        'codigo_barras' => 'nullable|string|max:100|unique:productos,codigo_barras,' . $producto->id,
        'codigo_sunat' => 'nullable|string|regex:/^\d{8}$/',

        // Imagen
        'imagen' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

        // Stock
        'stock_minimo' => 'required|integer|min:0',
        'stock_maximo' => 'required|integer|min:1',
        'ubicacion' => 'nullable|string|max:50',
        'estado' => 'required|in:activo,inactivo,descontinuado',

        // Codificación: el código se puede corregir a mano o generar de nuevo
        'codigo' => ['nullable', 'string', 'max:50',
            \Illuminate\Validation\Rule::unique('productos', 'codigo')->ignore($producto->id),
            function ($campo, $valor, $fallo) use ($producto) {
                if (ProductoVariante::where('producto_id', '!=', $producto->id)->where(fn ($q) => $q->where('codigo_kyrios', $valor)->orWhere('sku', $valor))->exists()) {
                    $fallo('Ese código ya lo tiene una variante de otro producto.');
                }
            }],
        'regenerar_codigo' => 'nullable|boolean',
    ] + $this->reglasKyrios(), ['codigo.unique' => 'Ese código ya lo tiene otro producto.']);

    $validated = $this->normalizarListas($validated, $request);

    // Cambiar solo el tipo o la marca no altera el código: hay que escribirlo o pedir uno nuevo
    $codigoNuevo = trim((string) ($validated['codigo'] ?? ''));
    $regenerar = $request->boolean('regenerar_codigo');
    // Solo Administración cambia códigos
    if (auth()->user()->role?->nombre !== 'Administración') {
        $codigoNuevo = '';
        $regenerar = false;
    }
    unset($validated['codigo'], $validated['regenerar_codigo']);

    // Subir nueva imagen si existe
    if ($request->hasFile('imagen')) {
        if ($producto->imagen) {
            Storage::disk('public')->delete($producto->imagen);
        }
        $validated['imagen'] = $request->file('imagen')->store('productos', 'public');
    }

    // Actualizar producto
    $validated['modificado_por'] = auth()->id();
    $producto->update($validated);

    $codigos = app(\App\Services\CodigoKyriosService::class);
    if ($regenerar) {
        $producto->load(['tipoProducto', 'tipoLuminaria', 'marca']);
        if (!$producto->tipoProducto) {
            return back()->withInput()->with('error', 'Elija el tipo de producto para generar el código.');
        }
        [$codigoNuevo] = $codigos->generar($producto->tipoProducto, $producto->tipoLuminaria, $producto->marca);
    }
    if ($codigoNuevo !== '') {
        $codigos->cambiarCodigo($producto, $codigoNuevo);
    }

    // Actualizar código de barras principal si cambió
    if ($producto->wasChanged('codigo_barras')) {
        // Buscar si ya tiene un código principal
        $principal = $producto->codigosBarras()->where('es_principal', true)->first();
        
        if ($principal) {
            // Actualizar el existente
            $principal->update(['codigo_barras' => $producto->codigo_barras]);
        } else {
            // Crear nuevo
            $producto->codigosBarras()->create([
                'codigo_barras' => $producto->codigo_barras,
                'descripcion' => 'Principal',
                'es_principal' => true
            ]);
        }
    }

    return redirect()
        ->route('inventario.productos.index')
        ->with('success', 'Producto actualizado exitosamente');
}

    /**
     * Eliminar o desactivar producto.
     * Si tiene movimientos → inactivo (ocultado pero conservado).
     * Si no tiene movimientos → borrado definitivo.
     */
    public function destroy(Producto $producto)
    {
        $tieneMovimientos = $producto->movimientos()->exists()
            || \App\Models\DetalleCompra::where('producto_id', $producto->id)->exists()
            || \App\Models\DetalleVenta::where('producto_id', $producto->id)->exists();

        if ($tieneMovimientos) {
            $producto->update(['estado' => 'inactivo']);
            return redirect()
                ->route('inventario.productos.index')
                ->with('info', 'El producto tiene movimientos registrados y fue desactivado. Puedes reactivarlo desde la sección de productos inactivos.');
        }

        // Sin movimientos: borrado físico. Si algo más lo referencia (pedido, cotización, guía de remisión)
        // la base lo impide: en ese caso se desactiva en vez de fallar con un error.
        try {
            $producto->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $producto->update(['estado' => 'inactivo']);

            return redirect()
                ->route('inventario.productos.index')
                ->with('info', 'El producto está en pedidos, cotizaciones o guías y fue desactivado. Puedes reactivarlo desde la sección de productos inactivos.');
        }

        if ($producto->imagen) {
            Storage::disk('public')->delete($producto->imagen);
        }

        return redirect()
            ->route('inventario.productos.index')
            ->with('success', 'Producto eliminado correctamente.');
    }

    /**
     * Reactivar un producto inactivo/descontinuado.
     */
    public function reactivar(Producto $producto)
    {
        $producto->update(['estado' => 'activo']);
        return redirect()
            ->route('inventario.productos.index')
            ->with('success', "Producto \"{$producto->nombre}\" reactivado.");
    }
    /**
     * Mostrar gestión de códigos de barras del producto
     */
    public function codigosBarras(Producto $producto)
    {
        $codigosBarras = $producto->codigosBarras()->orderBy('es_principal', 'desc')->get();
        
        return view('inventario.productos.codigos-barras', compact('producto', 'codigosBarras'));
    }

    /**
     * Guardar nuevo código de barras
     */
    public function storeCodigoBarras(Request $request, Producto $producto)
    {
        $validated = $request->validate([
            'codigo_barras' => 'required|string|max:50|unique:productos_codigos_barras,codigo_barras',
            'descripcion' => 'nullable|string|max:100',
            'es_principal' => 'boolean'
        ]);

        // Si es principal, quitar principal de los demás
        if ($request->boolean('es_principal')) {
            $producto->codigosBarras()->update(['es_principal' => false]);
        }

        $producto->codigosBarras()->create($validated);

        return redirect()->back()->with('success', 'Código de barras agregado');
    }

    /**
     * Eliminar código de barras
     */
    public function destroyCodigoBarras($codigoBarrasId)
    {
        $codigoBarras = \App\Models\ProductoCodigoBarras::findOrFail($codigoBarrasId);
        $codigoBarras->delete();

        return redirect()->back()->with('success', 'Código de barras eliminado');
    }

    /**
 * Generar código de barras automático (AJAX)
 */
public function generarCodigoBarras(Request $request, CodigoBarrasService $codigoBarrasService)
{
    try {
        $request->validate([
            'tipo' => 'nullable|in:accesorio,otros'
        ]);

        $tipo = $request->get('tipo', 'otros');

        $codigo = $codigoBarrasService->generarCodigoUnico(null, $tipo);
        
        return response()->json([
            'success' => true,
            'codigo' => $codigo,
            'message' => 'Código generado correctamente'
        ]);
        
    } catch (\Exception $e) {
        \Log::error('Error generando código de barras', [
            'error' => $e->getMessage(),
            'tipo' => $request->tipo
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'Error al generar código: ' . $e->getMessage()
        ], 500);
    }
}

/**
 * Validar si un código de barras ya existe (AJAX)
 */
public function validarCodigoBarras(Request $request)
    {
        $codigo = $request->get('codigo');
        $productoId = $request->get('producto_id');
        
        $query = Producto::where('codigo_barras', $codigo);
        
        // Si estamos editando, excluir el producto actual
        if ($productoId) {
            $query->where('id', '!=', $productoId);
        }
        
        $existe = $query->exists();
        
        // También verificar en la tabla de códigos de barras múltiples
        if (!$existe && class_exists('\App\Models\ProductoCodigoBarras')) {
            $existe = \App\Models\ProductoCodigoBarras::where('codigo_barras', $codigo)->exists();
        }
        
        return response()->json([
            'existe' => $existe,
            'codigo' => $codigo
        ]);
    }
    /**
     * Establecer como principal
     */
    public function setPrincipalCodigoBarras($codigoBarrasId)
    {
        $codigoBarras = \App\Models\ProductoCodigoBarras::findOrFail($codigoBarrasId);
        
        // Quitar principal de todos los demás
        $codigoBarras->producto->codigosBarras()->update(['es_principal' => false]);
        
        // Establecer este como principal
        $codigoBarras->update(['es_principal' => true]);

        return redirect()->back()->with('success', 'Código de barras principal actualizado');
    }
    /**
     * Búsqueda AJAX para autocompletado
     */
    public function buscarAjax(Request $request)
{
    $termino = $request->get('q');
    $proveedor_id = $request->get('proveedor_id'); // Para filtrar por proveedor
    
    $query = Producto::activos()
        ->with(['marca', 'modelo', 'color', 'unidadMedida'])
        ->buscar($termino);
    
    // Si se especifica proveedor, filtrar productos que tiene ese proveedor
    if ($proveedor_id) {
        $query->whereHas('proveedores', function($q) use ($proveedor_id) {
            $q->where('proveedor_id', $proveedor_id);
        });
    }
    
    $productos = $query->limit(10)->get([
        'id', 
        'codigo', 
        'nombre', 
        'tipo_inventario',
        'marca_id',
        'modelo_id',
        'color_id',
        'unidad_medida_id'
    ]);
    
    // Formatear respuesta para el select2
    $resultados = $productos->map(function($producto) {
        return [
            'id' => $producto->id,
            'text' => $producto->codigo . ' - ' . \App\Support\EtiquetaProducto::nombre($producto),
            'nombre' => \App\Support\EtiquetaProducto::nombre($producto),
            'codigo' => $producto->codigo,
            'tipo_inventario' => $producto->tipo_inventario,
            'marca' => $producto->marca->nombre ?? '',
            'modelo' => $producto->modelo->nombre ?? '',
            'color' => $producto->color->nombre ?? '',
            'unidad' => $producto->unidadMedida->nombre ?? ''
        ];
    });
    
    return response()->json($resultados);
}

// ─────────────────────────────────────────────────────────────────────────────
// GESTIÓN DE VARIANTES
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Mostrar variantes de un producto (vista web)
 */
/** GET /inventario/productos/{producto}/fotos: edición e impresión de las fotos del producto. */
public function fotos(Producto $producto)
{
    $producto->load(['variantes.imagenes', 'imagenes']);

    return view('inventario.productos.fotos', compact('producto'));
}

public function variantes(Producto $producto)
{
    $producto->load(['variantes.color', 'variantes.imagenes', 'marca', 'modelo', 'categoria', 'tipoProducto', 'tipoLuminaria']);
    $colores = Color::where('estado', 'activo')->orderBy('nombre')->get();

    $stockTotalReal = $producto->stock_actual;

    return view('inventario.productos.variantes', compact('producto', 'colores', 'stockTotalReal'));
}

/**
 * POST /inventario/productos/{producto}/variantes
 * Crear variante desde el formulario web
 */
public function storeVariante(Request $request, Producto $producto, VarianteService $varianteService)
{
    $validated = $request->validate([
        'color_id'     => 'nullable|exists:colores,id',
        'capacidad'    => 'nullable|string|max:50',
        'sobreprecio'  => 'nullable|numeric|min:0',
        'stock_inicial'=> 'nullable|integer|min:0',
    ] + $this->reglasVarianteKyrios());

    // Productos con codificación Kyrios: la variante recibe su código KY-... automáticamente
    if ($producto->tipo_producto_id) {
        try {
            $attrs = array_intersect_key($validated, $this->reglasVarianteKyrios());
            $variante = $varianteService->crearVarianteKyrios($producto, $attrs);

            if (!empty($validated['stock_inicial']) && $validated['stock_inicial'] > 0) {
                $variante->incrementarStock($validated['stock_inicial']);
            }

            return redirect()
                ->route('inventario.productos.variantes', $producto)
                ->with('success', 'Variante agregada: ' . $variante->codigo_kyrios);
        } catch (\Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    try {
        $colorId   = $validated['color_id'] ?? null;
        $capacidad = $validated['capacidad'] ? trim($validated['capacidad']) : null;

        $yaExiste = ProductoVariante::where('producto_id', $producto->id)
            ->when($colorId,   fn($q) => $q->where('color_id', $colorId),   fn($q) => $q->whereNull('color_id'))
            ->when($capacidad, fn($q) => $q->where('capacidad', $capacidad), fn($q) => $q->whereNull('capacidad'))
            ->exists();

        if ($yaExiste) {
            return back()->withInput()->with('error', 'Ya existe una variante con ese color y capacidad para este producto.');
        }

        $variante = $varianteService->obtenerOCrearVariante(
            $producto,
            $colorId,
            $capacidad,
            (float)($validated['sobreprecio'] ?? 0)
        );

        if (!empty($validated['stock_inicial']) && $validated['stock_inicial'] > 0) {
            $variante->incrementarStock($validated['stock_inicial']);
        }

        return redirect()
            ->route('inventario.productos.variantes', $producto)
            ->with('success', 'Variante agregada: ' . $variante->sku);

    } catch (\Exception $e) {
        return back()->withInput()->with('error', $e->getMessage());
    }
}

/**
 * PUT /inventario/productos/variantes/{variante}
 * Editar variante existente
 */
public function updateVariante(Request $request, ProductoVariante $variante)
{
    $validated = $request->validate([
        'color_id'    => 'nullable|exists:colores,id',
        'capacidad'   => 'nullable|string|max:50',
        'stock_minimo'=> 'nullable|integer|min:0',
        'codigo_kyrios' => ['nullable', 'string', 'max:50',
            function ($campo, $valor, $fallo) use ($variante) {
                if (ProductoVariante::where('id', '!=', $variante->id)->where(fn ($q) => $q->where('codigo_kyrios', $valor)->orWhere('sku', $valor))->exists()
                    || Producto::where('id', '!=', $variante->producto_id)->where('codigo', $valor)->exists()) {
                    $fallo('Ese código ya está en uso.');
                }
            }],
    ] + $this->reglasVarianteKyrios());

    // Variante con código Kyrios: se editan los atributos y, si se quiere, el código
    if ($variante->codigo_kyrios) {
        $attrs = array_intersect_key($validated, $this->reglasVarianteKyrios());
        $variante->update($attrs + ['stock_minimo' => $validated['stock_minimo'] ?? $variante->stock_minimo]);

        $nuevo = trim((string) ($validated['codigo_kyrios'] ?? ''));
        if (auth()->user()->role?->nombre !== 'Administración') {
            $nuevo = '';
        }
        if ($nuevo !== '' && $nuevo !== $variante->codigo_kyrios) {
            $codigos = app(\App\Services\CodigoKyriosService::class);
            // Si era el código del producto, el producto cambia con ella
            if ($variante->producto->codigo === $variante->codigo_kyrios) {
                $codigos->cambiarCodigo($variante->producto, $nuevo);
                $variante->refresh();
            } else {
                $codigos->cambiarCodigoVariante($variante, $nuevo);
            }
        }

        return redirect()
            ->route('inventario.productos.variantes', $variante->producto_id)
            ->with('success', 'Variante actualizada: ' . $variante->codigo_kyrios);
    }

    // Regenerar SKU si cambió color o capacidad
    $colorCambio = ($validated['color_id']  ?? null) != $variante->color_id;
    $capCambio   = ($validated['capacidad'] ?? null) != $variante->capacidad;

    $variante->update([
        'color_id'    => $validated['color_id']  ?? null,
        'capacidad'   => $validated['capacidad'] ?? null,
        'stock_minimo'=> $validated['stock_minimo'] ?? $variante->stock_minimo,
    ]);

    if ($colorCambio || $capCambio) {
        $color = $variante->color_id ? Color::find($variante->color_id) : null;
        $nuevoSku = \App\Models\ProductoVariante::generarSku($variante->producto, $color, $variante->capacidad);
        $variante->update(['sku' => $nuevoSku]);
    }

    return redirect()
        ->route('inventario.productos.variantes', $variante->producto_id)
        ->with('success', 'Variante actualizada: ' . $variante->fresh()->sku);
}

/**
 * POST /inventario/productos/variantes/{variante}/imagenes
 * Sube imágenes de la variante (máximo 6 en total).
 */
public function storeImagenes(Request $request, ProductoVariante $variante)
{
    $request->validate([
        'imagenes'   => 'required|array|min:1',
        'imagenes.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
    ]);

    $archivos = $request->file('imagenes');
    $existentes = $variante->imagenes()->count();
    $libres = ProductoImagen::MAX_POR_VARIANTE - $existentes;

    if (count($archivos) > $libres) {
        if ($request->expectsJson()) {
            return response()->json(['message' => "Esta variante admite máximo {$libres} imagen(es) más."], 422);
        }

        return back()->with('error', sprintf(
            'Cada variante admite máximo %d imágenes. Tiene %d y intentó agregar %d.',
            ProductoImagen::MAX_POR_VARIANTE, $existentes, count($archivos)
        ));
    }

    $ocupados = $variante->imagenes()->pluck('orden')->all();
    foreach ($archivos as $archivo) {
        $orden = collect(range(1, ProductoImagen::MAX_POR_VARIANTE))->first(fn ($n) => !in_array($n, $ocupados, true));
        $ocupados[] = $orden;

        $variante->imagenes()->create([
            'producto_id'  => $variante->producto_id,
            'ruta'         => $archivo->store("productos/{$variante->id}", 'public'),
            'orden'        => $orden,
            'es_principal' => $existentes === 0 && count($ocupados) === 1,
        ]);
    }

    if ($request->expectsJson()) {
        $imgs = $variante->imagenes()->orderBy('orden')->get();

        return response()->json([
            'ok' => true,
            'cupo' => max(0, ProductoImagen::MAX_POR_VARIANTE - $imgs->count()),
            'imagenes' => $imgs->map(fn ($i) => \App\Support\VisorImagenes::imagen($i))->values()->all(),
        ]);
    }

    return back()->with('success', 'Imágenes agregadas a ' . ($variante->codigo_kyrios ?? $variante->sku));
}

/** POST /inventario/productos/variantes/{variante}/imagenes/orden — ids de las fotos en el orden nuevo. */
public function ordenarImagenes(Request $request, ProductoVariante $variante)
{
    $datos = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);
    $propias = $variante->imagenes()->pluck('id')->all();
    $ids = array_values(array_unique(array_map('intval', $datos['ids'])));
    abort_if(array_diff($ids, $propias) !== [], 422, 'Hay fotos que no son de esta variante.');
    // las no mencionadas quedan al final, en su orden actual
    $ids = array_merge($ids, array_values(array_diff($variante->imagenes()->orderBy('orden')->pluck('id')->all(), $ids)));

    \Illuminate\Support\Facades\DB::transaction(function () use ($variante, $ids) {
        // primero valores temporales para no chocar con unique(variante_id, orden)
        foreach ($ids as $i => $id) {
            $variante->imagenes()->where('id', $id)->update(['orden' => 100 + $i]);
        }
        foreach ($ids as $i => $id) {
            $variante->imagenes()->where('id', $id)->update(['orden' => $i + 1]);
        }
        // La que queda primera es la principal (la que se ve en el listado)
        $variante->imagenes()->update(['es_principal' => false]);
        $variante->imagenes()->where('id', $ids[0])->update(['es_principal' => true]);
    });

    return response()->json(['ok' => true]);
}

/** DELETE /inventario/productos/imagenes/{imagen} */
public function destroyImagen(ProductoImagen $imagen)
{
    $variante = $imagen->variante;
    $eraPrincipal = $imagen->es_principal;
    $ruta = $imagen->ruta;
    $imagen->delete();
    Producto::where('id', $imagen->producto_id)->where('imagen', $ruta)->update(['imagen' => null]);
    $this->borrarArchivoSinUso($ruta);

    if ($eraPrincipal && ($siguiente = $variante->imagenes()->first())) {
        $siguiente->update(['es_principal' => true]);
    }

    return back()->with('success', 'Imagen eliminada');
}

/** DELETE /inventario/productos/{producto}/imagen-antigua — quita la foto del propio producto (campo imagen). */
public function destroyImagenAntigua(Producto $producto)
{
    $ruta = $producto->imagen;
    if ($ruta) {
        $producto->update(['imagen' => null]);
        $this->borrarArchivoSinUso($ruta);
    }

    return back()->with('success', 'Imagen eliminada');
}

/** El archivo solo se borra del disco si ninguna otra foto, producto o variante lo usa. */
private function borrarArchivoSinUso(string $ruta): void
{
    $enUso = ProductoImagen::where('ruta', $ruta)->exists()
        || Producto::where('imagen', $ruta)->exists()
        || ProductoVariante::where('imagen', $ruta)->exists();

    if (!$enUso) {
        Storage::disk('public')->delete($ruta);
    }
}

/** POST /inventario/productos/imagenes/{imagen}/principal */
public function principalImagen(ProductoImagen $imagen)
{
    ProductoImagen::where('variante_id', $imagen->variante_id)->update(['es_principal' => false]);
    $imagen->update(['es_principal' => true]);

    return back()->with('success', 'Imagen principal actualizada');
}

/**
 * DELETE /inventario/productos/variantes/{variante}
 * Desactivar variante
 */
public function destroyVariante(ProductoVariante $variante, VarianteService $varianteService)
{
    try {
        $productoId = $variante->producto_id;
        $varianteService->desactivarVariante($variante);

        return redirect()
            ->route('inventario.productos.variantes', $productoId)
            ->with('success', 'Variante desactivada');
    } catch (\Exception $e) {
        return back()->with('error', $e->getMessage());
    }
}


/**
 * Asociar producto a proveedor
 */
public function asociarProveedor(Request $request, $productoId)
{
    $validated = $request->validate([
        'proveedor_id' => 'required|exists:proveedores,id',
        'codigo_proveedor' => 'nullable|string|max:100',
        'plazo_entrega_dias' => 'nullable|integer|min:0',
        'es_preferente' => 'boolean'
    ]);
    
    $producto = Producto::findOrFail($productoId);
    
    $producto->proveedores()->syncWithoutDetaching([
        $validated['proveedor_id'] => [
            'codigo_proveedor' => $validated['codigo_proveedor'] ?? null,
            'plazo_entrega_dias' => $validated['plazo_entrega_dias'] ?? 0,
            'es_preferente' => $validated['es_preferente'] ?? false
        ]
    ]);
    
    return response()->json(['success' => true]);
}
}