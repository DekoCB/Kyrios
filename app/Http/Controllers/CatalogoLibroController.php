<?php

namespace App\Http\Controllers;

use App\Models\Catalogo\Marca;
use App\Models\Catalogo\TipoLuminaria;
use App\Models\CatalogoLibro;
use App\Models\CatalogoLibroItem;
use App\Models\CatalogoLibroPagina;
use App\Models\Role;
use App\Services\LibroCatalogoService;
use App\Support\EtiquetaProducto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/** Catálogos de temporada: libro 3D para hojear, con páginas de productos, impresión por páginas y enlace público. */
class CatalogoLibroController extends Controller
{
    /** Tamaños de hoja del PDF en milímetros (ancho, alto). */
    public const HOJAS = ['A4' => [210, 297], 'A5' => [148, 210], 'Carta' => [215.9, 279.4]];

    public function __construct(private LibroCatalogoService $servicio)
    {
    }

    private function puedeEditar(): bool
    {
        return in_array(auth()->user()->role->nombre, [Role::ADMINISTRACION, Role::MARKETING], true);
    }

    private function volver(CatalogoLibro $c, string $tab = 'editar', string $mensaje = '')
    {
        return redirect()->to(route('catalogos.index', ['c' => $c->id, 'tab' => $tab]) . '#acciones')->with('success', $mensaje);
    }

    public function index(Request $request)
    {
        $catalogos = CatalogoLibro::orderByDesc('anio')->orderBy('temporada')->orderBy('nombre')->get();
        $sel = $catalogos->firstWhere('id', (int) $request->query('c')) ?? $catalogos->first();
        $libro = $sel ? $this->servicio->construir($sel) : null;
        $tab = in_array($request->query('tab'), ['editar', 'imprimir', 'compartir'], true) ? $request->query('tab') : 'editar';

        return view('catalogos.index', [
            'catalogos' => $catalogos,
            'sel' => $sel,
            'libro' => $libro,
            'paginas' => $sel ? $sel->paginas()->with(['items.variante.producto', 'items.variante.imagenes'])->get() : collect(),
            'diseno' => $sel?->disenoFinal(),
            'stats' => $sel ? $this->servicio->estadisticas($sel) : null,
            'qr' => $sel ? $this->qr($sel->url_publica) : null,
            'tab' => $tab,
            'puedeEditar' => $this->puedeEditar(),
            'tiposLuminaria' => TipoLuminaria::orderBy('nombre')->get(['id', 'nombre']),
            'marcas' => Marca::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    private function qr(string $url): string
    {
        return (string) QrCode::format('svg')->size(300)->margin(0)->errorCorrection('M')->generate($url);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:120',
            'temporada' => ['required', Rule::in(CatalogoLibro::TEMPORADAS)],
            'anio' => 'required|integer|min:2020|max:2100',
        ], ['nombre.required' => 'Escriba un nombre para el catálogo.']);
    }

    public function store(Request $request)
    {
        $datos = $this->datos($request);
        $filtros = $request->validate(['armar' => 'nullable|boolean', 'tipo_luminaria_id' => 'nullable|integer', 'marca_id' => 'nullable|integer',
            'tipo' => ['nullable', Rule::in(array_keys(CatalogoLibro::TIPOS))]]);
        $c = CatalogoLibro::create($datos + ['tipo' => $filtros['tipo'] ?? 'tecnico', 'estado' => 'borrador', 'creado_por' => auth()->id()]);
        $n = 0;
        if ($request->boolean('armar')) {
            $n = $this->servicio->armarAuto($c, ['tipo_luminaria_id' => $filtros['tipo_luminaria_id'] ?? null, 'marca_id' => $filtros['marca_id'] ?? null]);
        }

        return $this->volver($c, 'editar', $n ? "Catálogo creado con {$n} productos." . ($n >= LibroCatalogoService::MAX_AUTO ? ' Se llegó al máximo de ' . LibroCatalogoService::MAX_AUTO . '; agregue el resto a mano.' : '') : 'Catálogo creado. Agregue sus páginas.');
    }

    public function update(Request $request, CatalogoLibro $catalogo)
    {
        $datos = $this->datos($request) + $request->validate([
            'estado' => ['required', Rule::in(CatalogoLibro::ESTADOS)],
            'vigencia' => 'nullable|date',
            'tipo' => ['nullable', Rule::in(array_keys(CatalogoLibro::TIPOS))],
        ]);
        $catalogo->update(array_filter($datos, fn ($v, $k) => $k !== 'tipo' || $v !== null, ARRAY_FILTER_USE_BOTH));

        return $this->volver($catalogo, 'editar', 'Catálogo actualizado.');
    }

    public function estado(Request $request, CatalogoLibro $catalogo)
    {
        $catalogo->update(['estado' => $catalogo->estado === 'publicado' ? 'archivado' : 'publicado']);

        return $this->volver($catalogo, 'editar', $catalogo->estado === 'publicado' ? 'Catálogo publicado.' : 'Catálogo archivado.');
    }

    public function duplicar(CatalogoLibro $catalogo)
    {
        $copia = $this->servicio->duplicar($catalogo, auth()->id());

        return $this->volver($copia, 'editar', 'Se creó una copia como borrador. Cambie lo que necesite.');
    }

    public function destroy(CatalogoLibro $catalogo)
    {
        $catalogo->delete();

        return redirect()->route('catalogos.index')->with('success', 'Catálogo eliminado.');
    }

    // ── Diseño ───────────────────────────────────────────────────────────

    /** Tipografía, colores, portada y características que se muestran en todo el catálogo. */
    public function disenoUpdate(Request $request, CatalogoLibro $catalogo)
    {
        if ($request->boolean('restablecer')) {
            $this->quitarFotoPortada($catalogo);
            $catalogo->update(['diseno' => null]);

            return $this->volver($catalogo, 'editar', 'Diseño restablecido al de partida.');
        }

        $d = $request->validate([
            'fuente' => ['required', Rule::in(array_keys(CatalogoLibro::FUENTES))],
            'colores' => 'required|array',
            'colores.*' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'portada.titulo' => 'nullable|string|max:80',
            'portada.subtitulo' => 'nullable|string|max:120',
            'portada.lema' => 'nullable|string|max:60',
            'portada.estilo' => ['required', Rule::in(array_keys(CatalogoLibro::PORTADAS))],
            'portada.logo' => 'nullable|boolean',
            'portada_imagen' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'quitar_imagen' => 'nullable|boolean',
            'precios' => 'nullable|boolean',
            'caracteristicas' => 'nullable|array',
            'caracteristicas.*' => ['nullable', Rule::in(CatalogoLibro::CARACTERISTICAS)],
        ], ['colores.*.regex' => 'Los colores deben ser del tipo #RRGGBB.', 'portada_imagen.image' => 'La foto de la portada debe ser una imagen (JPG, PNG o WebP).',
            'portada_imagen.max' => 'La foto de la portada pesa más de 4 MB.']);

        $precios = $request->has('precios') ? $request->boolean('precios') : $catalogo->disenoFinal()['precios'];
        $imagen = $catalogo->disenoFinal()['portada']['imagen'];
        if ($request->boolean('quitar_imagen')) {
            $this->quitarFotoPortada($catalogo);
            $imagen = null;
        }
        if ($request->hasFile('portada_imagen')) {
            $this->quitarFotoPortada($catalogo);
            $imagen = $request->file('portada_imagen')->store('catalogos/portadas', 'public');
        }
        if ($d['portada']['estilo'] === 'foto' && !$imagen) {
            return back()->withErrors(['portada_imagen' => 'Suba la foto de la portada para usar ese estilo.'])->withInput();
        }

        $catalogo->update(['diseno' => [
            'fuente' => $d['fuente'],
            'colores' => array_filter($d['colores']),
            'portada' => [
                'titulo' => $d['portada']['titulo'] ?? null, 'subtitulo' => $d['portada']['subtitulo'] ?? null, 'lema' => $d['portada']['lema'] ?? null,
                'estilo' => $d['portada']['estilo'], 'logo' => (bool) ($d['portada']['logo'] ?? false), 'imagen' => $imagen,
            ],
            'caracteristicas' => array_values(array_intersect(CatalogoLibro::CARACTERISTICAS, array_filter($d['caracteristicas'] ?? []))),
            'precios' => $precios,
        ]]);

        return $this->volver($catalogo, 'editar', 'Diseño guardado.');
    }

    /** Borra la foto de portada del disco si ningún otro catálogo la usa. */
    private function quitarFotoPortada(CatalogoLibro $catalogo): void
    {
        $ruta = $catalogo->disenoFinal()['portada']['imagen'];
        if ($ruta && !CatalogoLibro::where('id', '!=', $catalogo->id)->where('diseno->portada->imagen', $ruta)->exists()) {
            Storage::disk('public')->delete($ruta);
        }
    }

    // ── Cada producto del catálogo ───────────────────────────────────────

    /** Qué fotos del producto van en el catálogo (y en qué orden), qué tan grande se ve y qué características muestra. */
    public function itemUpdate(Request $request, CatalogoLibro $catalogo, CatalogoLibroItem $item)
    {
        abort_unless($item->pagina?->catalogo_id === $catalogo->id, 404);
        $d = $request->validate([
            'imagenes' => 'nullable|array|max:4',
            'imagenes.*' => 'integer',
            'tamano' => ['nullable', Rule::in(array_keys(CatalogoLibroItem::TAMANOS))],
            'caracteristicas' => 'nullable|array',
            'caracteristicas.*' => ['nullable', Rule::in(CatalogoLibro::CARACTERISTICAS)],
            'usar_diseno' => 'nullable|boolean',
            'extras' => 'nullable|array|max:' . CatalogoLibro::MAX_DATOS_PROPIOS,
            'extras.*.k' => 'nullable|string|max:40',
            'extras.*.v' => 'nullable|string|max:80',
            'ocultar_precio' => 'nullable|boolean',
        ], ['extras.max' => 'Puede escribir hasta ' . CatalogoLibro::MAX_DATOS_PROPIOS . ' datos propios por producto.']);
        // Solo valen las fotos de esa misma variante, en el orden en que se eligieron
        $propias = $item->variante?->imagenes()->pluck('id')->all() ?? [];
        $imagenes = collect($d['imagenes'] ?? [])->map(fn ($i) => (int) $i)->filter(fn ($i) => in_array($i, $propias, true))->unique()->values()->all();

        // Los datos propios y el precio solo cambian si el formulario los envió («con_datos»)
        $datos = [];
        if ($request->has('extras') || $request->boolean('con_datos')) {
            $filas = collect($d['extras'] ?? [])->map(fn ($f) => ['k' => trim((string) ($f['k'] ?? '')), 'v' => trim((string) ($f['v'] ?? ''))])
                ->filter(fn ($f) => $f['k'] !== '' && $f['v'] !== '')->values()->all();
            $datos = ['extras' => $filas ?: null, 'ocultar_precio' => $request->boolean('ocultar_precio')];
        }

        $item->update($datos + [
            'imagenes' => $imagenes ?: null,
            'tamano' => ($d['tamano'] ?? 'grande') === 'grande' ? null : $d['tamano'],
            'caracteristicas' => $request->boolean('usar_diseno') ? null : array_values(array_intersect(CatalogoLibro::CARACTERISTICAS, array_filter($d['caracteristicas'] ?? []))),
        ]);

        return $this->volver($catalogo, 'editar', 'Producto actualizado.');
    }

    // ── Páginas ──────────────────────────────────────────────────────────

    public function paginaStore(Request $request, CatalogoLibro $catalogo)
    {
        $datos = $request->validate([
            'tipo' => ['required', Rule::in(CatalogoLibroPagina::DISENOS[$catalogo->tipo ?: 'tecnico'])],
            'titulo' => 'nullable|string|max:60',
            'variantes' => 'required|array|min:1',
            'variantes.*' => 'integer|exists:producto_variantes,id',
        ], ['variantes.required' => 'Marque al menos un producto.', 'variantes.min' => 'Marque al menos un producto.']);
        $ids = array_values(array_unique($datos['variantes']));
        $max = CatalogoLibroPagina::CAPACIDAD[$datos['tipo']];
        if (count($ids) > $max) {
            return back()->withErrors(['variantes' => $datos['tipo'] === 'seccion' ? 'Elija un solo producto para la foto de fondo.' : "Este diseño admite hasta {$max} productos."])->withInput();
        }
        if ($datos['tipo'] === 'seccion' && blank($datos['titulo'] ?? null)) {
            return back()->withErrors(['titulo' => 'Escriba el título de la sección.'])->withInput();
        }
        $orden = (int) $catalogo->paginas()->max('orden') + 1;
        $this->servicio->crearPagina($catalogo, $orden, $datos['tipo'], $datos['tipo'] === 'seccion' ? trim($datos['titulo']) : null, $ids);

        return $this->volver($catalogo, 'editar', 'Página agregada al final del catálogo.');
    }

    public function paginaMover(Request $request, CatalogoLibro $catalogo, CatalogoLibroPagina $pagina)
    {
        abort_unless($pagina->catalogo_id === $catalogo->id, 404);
        $sube = $request->input('direccion') === 'sube';
        $paginas = $catalogo->paginas()->get()->values();
        $i = $paginas->search(fn ($p) => $p->id === $pagina->id);
        $j = $sube ? $i - 1 : $i + 1;
        if ($paginas->has($j)) {
            [$a, $b] = [$paginas[$i], $paginas[$j]];
            [$oa, $ob] = [$a->orden, $b->orden];
            $a->update(['orden' => $ob]);
            $b->update(['orden' => $oa]);
        }

        return $this->volver($catalogo);
    }

    public function paginaDestroy(CatalogoLibro $catalogo, CatalogoLibroPagina $pagina)
    {
        abort_unless($pagina->catalogo_id === $catalogo->id, 404);
        $pagina->delete();

        return $this->volver($catalogo, 'editar', 'Página quitada.');
    }

    /** Arma las páginas solas: con los productos que ya están (agrupados) o, si no hay, con los filtros. */
    public function armar(Request $request, CatalogoLibro $catalogo)
    {
        $f = $request->validate(['todos' => 'nullable|boolean', 'tipo_luminaria_id' => 'nullable|integer', 'marca_id' => 'nullable|integer']);
        $actuales = $catalogo->paginas()->with('items')->get()->flatMap(fn ($p) => $p->tipo === 'seccion' ? [] : $p->items->pluck('variante_id'))->unique()->values()->all();
        if ($request->boolean('todos') || !$actuales) {
            $n = $this->servicio->armarAuto($catalogo, ['tipo_luminaria_id' => $f['tipo_luminaria_id'] ?? null, 'marca_id' => $f['marca_id'] ?? null]);
        } else {
            $n = $this->servicio->armarAuto($catalogo, [], $actuales);
        }

        return $this->volver($catalogo, 'editar', "Páginas armadas con {$n} productos.");
    }

    /** Buscador de productos para agregar páginas (variantes con foto). */
    public function productos(Request $request)
    {
        $vs = $this->servicio->variantesDisponibles([
            'q' => $request->query('q'), 'tipo_luminaria_id' => $request->query('tipo'), 'marca_id' => $request->query('marca'),
        ])->with('imagenPrincipal')->orderBy('producto_id')->limit(30)->get();

        return response()->json($vs->map(fn ($v) => [
            'id' => $v->id,
            'cod' => $v->codigo_kyrios,
            'nombre' => $v->producto ? EtiquetaProducto::nombre($v->producto) : 'Producto',
            'sub' => trim(($v->producto?->tipoLuminaria?->nombre ?? '') . ($v->producto?->marca ? ' · ' . $v->producto->marca->nombre : ''), ' ·'),
            'img' => $v->imagenPrincipal?->url,
        ]));
    }

    // ── Enlace público ───────────────────────────────────────────────────

    public function enlace(Request $request, CatalogoLibro $catalogo)
    {
        $d = $request->validate([
            'enlace_activo' => 'nullable|boolean',
            'dias' => ['nullable', Rule::in(['7', '30', '90', ''])],
            'precio_enlace' => ['required', Rule::in(CatalogoLibro::PRECIOS)],
        ]);
        $catalogo->update([
            'enlace_activo' => $request->boolean('enlace_activo'),
            'precio_enlace' => $d['precio_enlace'],
            'enlace_expira_at' => filled($d['dias'] ?? null) ? now()->addDays((int) $d['dias']) : null,
        ]);

        return $this->volver($catalogo, 'compartir', $catalogo->enlace_activo ? 'Enlace público guardado.' : 'Enlace público apagado.');
    }

    // ── PDF ──────────────────────────────────────────────────────────────

    /** La foto de la portada lista para el PDF (incrustada, porque dompdf no lee fuera de `public`) y su proporción. */
    private function fotoPortadaPdf(?string $ruta): ?array
    {
        if (!$ruta || !Storage::disk('public')->exists($ruta)) {
            return null;
        }
        $archivo = Storage::disk('public')->path($ruta);
        $t = @getimagesize($archivo);
        $mime = $t['mime'] ?? 'image/jpeg';

        return ['data' => 'data:' . $mime . ';base64,' . base64_encode(Storage::disk('public')->get($ruta)), 'ratio' => $t && $t[1] > 0 ? $t[0] / $t[1] : null];
    }

    public function pdf(Request $request, CatalogoLibro $catalogo)
    {
        $d = $request->validate([
            'precios' => ['nullable', Rule::in(CatalogoLibro::PRECIOS)],
            'tam' => ['nullable', Rule::in(array_keys(self::HOJAS))],
            'formato' => ['nullable', Rule::in(['una', 'libro'])],
            'paginas' => 'nullable|array',
            'paginas.*' => 'integer|min:0',
        ]);
        $libro = $this->servicio->construir($catalogo, true);
        // Páginas imprimibles en orden: portada, índice, las de producto y la contraportada
        $secuencia = array_merge([['t' => 'portada']], $libro['paginas']);
        $elegidas = collect($d['paginas'] ?? [])->unique()->sort()->values();
        $indices = $elegidas->isEmpty() ? array_keys($secuencia) : $elegidas->filter(fn ($i) => isset($secuencia[$i]))->all();
        abort_if(!$indices, 422, 'Elija al menos una página.');

        [$ancho, $alto] = self::HOJAS[$d['tam'] ?? 'A4'];
        $formato = $d['formato'] ?? 'una';
        $hojas = [];
        if ($formato === 'libro') {
            foreach ($indices as $k) {
                $j = $k === 0 ? 0 : ($k + 1) >> 1;                       // hoja física donde cae cada página
                $hojas[$j][$k === 0 || $k % 2 === 0 ? 'der' : 'izq'] = $k;
            }
            ksort($hojas);
        } else {
            foreach ($indices as $k) {
                $hojas[] = ['der' => $k];
            }
        }

        $url = $catalogo->url_publica;
        $qr = 'data:image/svg+xml;base64,' . base64_encode($this->qr($url));
        $logo = \App\Models\Empresa::logoDocumentoDataUri(null);
        $nombre = 'catalogo-' . \Illuminate\Support\Str::slug($catalogo->nombre) . '-' . ($d['precios'] ?? 'none') . '.pdf';

        return Pdf::setOptions(['isHtml5ParserEnabled' => true, 'defaultFont' => 'sans-serif', 'chroot' => public_path()])
            ->loadView('catalogos.pdf', [
                'catalogo' => $catalogo, 'secuencia' => $secuencia, 'secciones' => $libro['secciones'], 'hojas' => $hojas, 'modo' => $libro['diseno']['precios'] ? ($d['precios'] ?? 'none') : 'none',
                'diseno' => $libro['diseno'], 'brochure' => $catalogo->esBrochure(), 'logoClaro' => public_path('img/logo-kyrios-fondo-claro.png'),
                'fotoPortada' => $this->fotoPortadaPdf($libro['diseno']['portada']['imagen']),
                'ancho' => $ancho, 'alto' => $alto, 'doble' => $formato === 'libro', 'qr' => $qr, 'logoOscuro' => public_path('img/logo-kyrios-fondo-oscuro.png'), 'url' => $url,
            ])
            ->setPaper($formato === 'libro' ? [0, 0, $ancho * 2 * 2.8346, $alto * 2.8346] : [0, 0, $ancho * 2.8346, $alto * 2.8346])
            ->stream($nombre);
    }
}
