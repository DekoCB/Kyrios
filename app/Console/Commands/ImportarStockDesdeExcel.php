<?php

namespace App\Console\Commands;

use App\Models\Almacen;
use App\Models\Catalogo\TipoProducto;
use App\Models\Categoria;
use App\Models\Herramienta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\StockAlmacen;
use App\Models\User;
use App\Services\CodigoKyriosService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Pasa al sistema el inventario del Excel «Inventario 2026»:
 *  - «INVENTARIO 2026» (código en D, ubicación en E, estante en F, piso en G, stock en L): una existencia por variante y por sala. Cada
 *    ubicación (Sala 6, Sala 7, Sala de pantallas, Cuarto de cajas, Nivel 1…) es un almacén; sin ubicación va al almacén principal. El código se
 *    busca (sin guiones, espacios ni mayúsculas) entre el código del fabricante, el 2° código del Excel, el código Kyrios y el SKU de las
 *    variantes activas; los que no existen o coinciden con más de una variante no se tocan y quedan en un CSV.
 *  - «CUARTO DE LAMPARAS»: almacén «Cuarto de lámparas». Lo que ya existe en el catálogo se carga a su variante; los focos descritos por
 *    su nombre («HALO G53 35W», «LED G9»…) se crean como producto de la categoría Lámpara con su variante. Las filas que parecen un código
 *    del Excel (KLA…, KL9…) que no existe quedan en el CSV.
 *  - «CUARTO DE HERRAMIENTAS»: cada fila («2 ARCOS PARA SIERRA») pasa al módulo Herramientas con su cantidad.
 * Un mismo código en varias filas se suma. El stock se fija con un movimiento de ajuste (queda en el historial). Sin --aplicar solo
 * informa; con --aplicar guarda y deja un respaldo (se deshace con --deshacer).
 */
class ImportarStockDesdeExcel extends Command
{
    protected $signature = 'inventario:importar-stock {archivo? : Ruta del Excel} {--aplicar : Guardar los cambios (sin esto solo se simula)} {--deshacer= : Ruta de un respaldo (storage/app/respaldos/…json) para devolver todo a como estaba}';

    protected $description = 'Actualiza el stock por variante y sala, el cuarto de lámparas y las herramientas con el Excel de inventario (simula salvo que se use --aplicar)';

    public const HOJA = 'INVENTARIO 2026';
    public const HOJA_LAMPARAS = 'CUARTO DE LAMPARAS';
    public const HOJA_HERRAMIENTAS = 'CUARTO DE HERRAMIENTAS';
    public const REFERENCIA = 'INV-2026';
    public const ALMACEN_LAMPARAS = 'Cuarto de lámparas';

    /** @var array<string,Almacen|null> */
    private array $almacenes = [];
    private array $almacenesNuevos = [];

    public function handle(): int
    {
        if ($this->option('deshacer')) {
            return $this->deshacer((string) $this->option('deshacer'));
        }

        $archivo = (string) $this->argument('archivo');
        if (!is_file($archivo)) {
            $this->error("No existe el archivo: {$archivo}");

            return self::FAILURE;
        }
        $principal = Almacen::where('estado', 'activo')->where('tipo', 'deposito')->orderBy('id')->first();
        if (!$principal) {
            $this->error('No hay un almacén principal activo.');

            return self::FAILURE;
        }
        $this->almacenes[$this->claveAlmacen($principal->nombre)] = $principal;

        $principales = $this->leer($archivo, self::HOJA, ['D', 'E', 'F', 'G', 'L'], 'código');
        if ($principales === null) {
            $this->error('No se pudo leer la hoja «' . self::HOJA . '» con las columnas esperadas. No se cambió nada.');

            return self::FAILURE;
        }
        $lamparas = $this->leer($archivo, self::HOJA_LAMPARAS, ['A', 'B', 'C', 'E', 'F'], 'codigo') ?? [];
        $herramientas = $this->leer($archivo, self::HOJA_HERRAMIENTAS, ['A'], 'código') ?? [];

        // Índice código normalizado => variantes activas
        $indice = [];
        foreach (ProductoVariante::activas()->get(['id', 'producto_id', 'sku', 'codigo_kyrios', 'codigo_fabricante', 'codigo_excel']) as $v) {
            foreach (['codigo_fabricante', 'codigo_excel', 'codigo_kyrios', 'sku'] as $campo) {
                if (filled($v->{$campo})) {
                    $indice[$this->clave($v->{$campo})][$v->id] = $v;
                }
            }
        }

        $revisar = [];
        // clave "almacén|variante" => [variante, almacén (nombre), total, ubicaciones]
        $porVariante = $this->agrupar($principales, 'principal', $indice, $principal, $revisar);
        $nuevosLampara = [];
        $porVarianteLamparas = $this->agruparLamparas($lamparas, $indice, $nuevosLampara, $revisar);
        $herramientasNuevas = $this->parsearHerramientas($herramientas);

        $this->informe($principales, $porVariante, $porVarianteLamparas, $nuevosLampara, $herramientasNuevas, $revisar);

        if (!$this->option('aplicar')) {
            $this->warn('Simulación: no se guardó nada. Use --aplicar para registrar el inventario.');

            return self::SUCCESS;
        }

        $usuario = User::whereHas('role', fn ($q) => $q->where('nombre', Role::ADMINISTRACION))->orderBy('id')->value('id') ?? 1;
        $respaldo = ['cambios' => [], 'productos_creados' => [], 'almacenes_creados' => [], 'herramientas_creadas' => []];

        // Productos nuevos de lámparas (cada uno con una variante)
        foreach ($nuevosLampara as $clave => $n) {
            $variante = $this->crearLampara($n['nombre']);
            $respaldo['productos_creados'][] = $variante->producto_id;
            $porVarianteLamparas[self::ALMACEN_LAMPARAS . '|' . $variante->id] = ['variante' => $variante, 'almacen' => self::ALMACEN_LAMPARAS, 'total' => $n['total'], 'ubicaciones' => $n['ubicaciones']];
        }

        foreach ([$porVariante, $porVarianteLamparas] as $grupo) {
            foreach ($grupo as $d) {
                $almacen = $this->almacen($d['almacen'], true);
                $actual = StockAlmacen::cantidadEn($d['variante']->producto_id, $almacen->id, $d['variante']->id);
                if ($actual === $d['total']) {
                    continue;
                }
                $ubic = array_values($d['ubicaciones']);
                $mov = MovimientoInventario::registrarMovimiento([
                    'producto_id' => $d['variante']->producto_id, 'variante_id' => $d['variante']->id, 'almacen_id' => $almacen->id, 'user_id' => $usuario,
                    'tipo_movimiento' => 'ajuste', 'cantidad' => abs($d['total'] - $actual), 'stock_nuevo' => $d['total'],
                    'motivo' => 'Inventario físico 2026', 'documento_referencia' => self::REFERENCIA,
                    'observaciones' => $ubic ? 'Ubicación: ' . implode(' · ', $ubic) : null,
                ]);
                $respaldo['cambios'][] = ['producto_id' => $d['variante']->producto_id, 'variante_id' => $d['variante']->id, 'almacen_id' => $almacen->id,
                    'antes' => $actual, 'despues' => $d['total'], 'movimiento_id' => $mov->id];
            }
        }

        foreach ($herramientasNuevas as $h) {
            if (Herramienta::whereRaw('LOWER(nombre) = ?', [mb_strtolower($h['nombre'])])->exists()) {
                continue;
            }
            $creada = Herramienta::create(['codigo' => Herramienta::siguienteCodigo(), 'nombre' => $h['nombre'], 'categoria' => 'Cuarto de herramientas', 'descripcion' => $h['descripcion'],
                'ubicacion' => 'Cuarto de herramientas', 'cantidad_total' => $h['cantidad'], 'cantidad_danada' => 0, 'estado' => 'activa']);
            $respaldo['herramientas_creadas'][] = $creada->id;
        }
        $respaldo['almacenes_creados'] = $this->almacenesNuevos;

        $archivoRespaldo = 'respaldos/inventario_stock_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($archivoRespaldo, json_encode($respaldo, JSON_UNESCAPED_UNICODE));
        $this->info(count($respaldo['cambios']) . ' existencias actualizadas, ' . count($respaldo['productos_creados']) . ' productos de lámparas y ' . count($respaldo['herramientas_creadas']) . ' herramientas creados. Respaldo: storage/app/' . $archivoRespaldo);

        return self::SUCCESS;
    }

    /** @return array<string,array{variante:ProductoVariante,almacen:string,total:int,ubicaciones:array}> */
    private function agrupar(array $filas, string $origen, array $indice, Almacen $principal, array &$revisar): array
    {
        $r = [];
        foreach ($filas as $f) {
            $clave = $this->clave($f['c0']);
            if ($clave === '') {
                $revisar[] = [$origen, $f['fila'], $f['c0'], $f['c4'], 'Sin código'];
                continue;
            }
            $cantidad = $this->cantidad($f['c4']);
            if ($cantidad === null) {
                $revisar[] = [$origen, $f['fila'], $f['c0'], $f['c4'], 'Sin cantidad válida'];
                continue;
            }
            $candidatas = $indice[$clave] ?? [];
            if (!$candidatas) {
                $revisar[] = [$origen, $f['fila'], $f['c0'], $cantidad, 'No existe en el sistema'];
                continue;
            }
            if (count($candidatas) > 1) {
                $revisar[] = [$origen, $f['fila'], $f['c0'], $cantidad, 'Coincide con ' . count($candidatas) . ' variantes'];
                continue;
            }
            $v = reset($candidatas);
            $nombreAlmacen = $this->nombreSala((string) $f['c1'], $principal->nombre);
            $k = $this->claveAlmacen($nombreAlmacen) . '|' . $v->id;
            $r[$k] ??= ['variante' => $v, 'almacen' => $nombreAlmacen, 'total' => 0, 'ubicaciones' => []];
            $r[$k]['total'] += $cantidad;
            $u = trim(implode(' ', array_filter([$f['c1'], $f['c2'], $f['c3']], fn ($x) => filled($x) && mb_strtolower(trim((string) $x)) !== 'x')));
            if ($u !== '') {
                $r[$k]['ubicaciones'][$u] = $u;
            }
        }

        return $r;
    }

    /** Lámparas: las que existen en el catálogo van a su variante; las demás se agrupan por nombre para crearlas. */
    private function agruparLamparas(array $filas, array $indice, array &$nuevos, array &$revisar): array
    {
        $r = [];
        foreach ($filas as $f) {
            $texto = trim((string) $f['c0']);
            $clave = $this->clave($texto);
            $cantidad = $this->cantidad($f['c3']);
            if ($clave === '' || $cantidad === null) {
                $revisar[] = ['lámparas', $f['fila'], $texto, $f['c3'], $clave === '' ? 'Sin código' : 'Sin cantidad válida'];
                continue;
            }
            $ubic = trim(implode(' ', array_filter([$f['c1'], $f['c2']], fn ($x) => filled($x))));
            $candidatas = $indice[$clave] ?? [];
            if (count($candidatas) > 1) {
                $revisar[] = ['lámparas', $f['fila'], $texto, $cantidad, 'Coincide con ' . count($candidatas) . ' variantes'];
                continue;
            }
            if (count($candidatas) === 1) {
                $v = reset($candidatas);
                $k = self::ALMACEN_LAMPARAS . '|' . $v->id;
                $r[$k] ??= ['variante' => $v, 'almacen' => self::ALMACEN_LAMPARAS, 'total' => 0, 'ubicaciones' => []];
                $r[$k]['total'] += $cantidad;
                $ubic !== '' && $r[$k]['ubicaciones'][$ubic] = $ubic;
                continue;
            }
            // Parece un código del Excel (KLA01-00076, KL902-00025, KIAM 0006…) pero no existe: no se inventa un producto con ese nombre
            if (preg_match('/^(KL|KIAM)/i', $texto)) {
                $revisar[] = ['lámparas', $f['fila'], $texto, $cantidad, 'Código que no existe en el sistema'];
                continue;
            }
            $nuevos[$clave] ??= ['nombre' => $texto, 'total' => 0, 'ubicaciones' => []];
            $nuevos[$clave]['total'] += $cantidad;
            $ubic !== '' && $nuevos[$clave]['ubicaciones'][$ubic] = $ubic;
        }

        return $r;
    }

    /** @return array<int,array{nombre:string,cantidad:int,descripcion:string}> */
    private function parsearHerramientas(array $filas): array
    {
        $r = [];
        foreach ($filas as $f) {
            $texto = trim(preg_replace('/\s+/', ' ', (string) $f['c0']));
            if ($texto === '') {
                continue;
            }
            $cantidad = 1;
            if (preg_match('/^(\d+)\s+(.+)$/u', $texto, $m)) {
                $cantidad = (int) $m[1];
                $texto = $m[2];
            }
            $nombre = mb_strtoupper(mb_substr($texto, 0, 1)) . mb_strtolower(mb_substr($texto, 1));
            $r[] = ['nombre' => mb_substr($nombre, 0, 150), 'cantidad' => max(1, $cantidad), 'descripcion' => 'Del inventario 2026: «' . trim((string) $f['c0']) . '»'];
        }

        return $r;
    }

    private function informe(array $principales, array $porVariante, array $porVarianteLamparas, array $nuevosLampara, array $herramientas, array $revisar): void
    {
        $unidades = array_sum(array_column($porVariante, 'total'));
        $salas = collect($porVariante)->groupBy('almacen')->map(fn ($g) => $g->sum('total'))->sortDesc();
        $this->table(['Concepto', 'Cantidad'], [
            ['Filas de la hoja principal', count($principales)],
            ['Existencias a registrar (variante × sala)', count($porVariante)],
            ['Unidades a registrar', $unidades],
            ['Lámparas que ya existen en el catálogo', count($porVarianteLamparas)],
            ['Productos de lámparas por crear', count($nuevosLampara)],
            ['Unidades de lámparas nuevas', array_sum(array_column($nuevosLampara, 'total'))],
            ['Herramientas por crear', count($herramientas)],
            ['Filas que no se aplican (ver CSV)', count($revisar)],
        ]);
        $this->table(['Almacén', 'Unidades'], $salas->map(fn ($u, $a) => [$a . ($this->almacen($a, false) ? '' : ' (se crea)'), $u])->values()->all());

        $ruta = 'respaldos/inventario_filas_a_revisar_' . now()->format('Ymd_His') . '.csv';
        $csv = "\xEF\xBB\xBFhoja;fila;codigo;stock;motivo\n" . implode("\n", array_map(fn ($r) => implode(';', array_map(fn ($x) => str_replace([';', "\n", "\r"], ' ', (string) $x), $r)), $revisar)) . "\n";
        Storage::disk('local')->put($ruta, $csv);
        $this->line('Filas que no se aplican: storage/app/' . $ruta);
    }

    /** Almacén por nombre; con $crear lo crea si no existe. */
    private function almacen(string $nombre, bool $crear): ?Almacen
    {
        $clave = $this->claveAlmacen($nombre);
        if (array_key_exists($clave, $this->almacenes) && ($this->almacenes[$clave] || !$crear)) {
            return $this->almacenes[$clave];
        }
        $a = Almacen::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
        if (!$a && $crear) {
            $a = Almacen::create(['codigo' => $this->codigoAlmacen($nombre), 'nombre' => $nombre, 'tipo' => 'deposito', 'estado' => 'activo']);
            $this->almacenesNuevos[] = $a->id;
        }

        return $this->almacenes[$clave] = $a;
    }

    private function codigoAlmacen(string $nombre): string
    {
        $base = 'ALM-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', \Illuminate\Support\Str::ascii($nombre)), 0, 10));
        $codigo = $base;
        for ($i = 2; Almacen::where('codigo', $codigo)->exists(); $i++) {
            $codigo = $base . $i;
        }

        return $codigo;
    }

    private function claveAlmacen(string $nombre): string
    {
        return mb_strtolower(trim($nombre));
    }

    /** «S7», «SALA 7 », «NIVEL 3»… → nombre de almacén; vacío o «x» → almacén principal. */
    private function nombreSala(string $ubicacion, string $principal): string
    {
        $u = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $ubicacion)));
        if ($u === '' || $u === 'X') {
            return $principal;
        }
        if (preg_match('/^S(?:ALA)? ?(\d+)$/', $u, $m)) {
            return 'Sala ' . $m[1];
        }
        if (preg_match('/^NIVEL (\d+)$/', $u, $m)) {
            return 'Nivel ' . $m[1];
        }
        if (str_contains($u, 'SHOW')) {
            return 'Showroom';
        }

        return mb_strtoupper(mb_substr($u, 0, 1)) . mb_strtolower(mb_substr($u, 1));
    }

    /** Crea un producto de la categoría Lámpara con una variante (código KY-LA…). */
    private function crearLampara(string $texto): ProductoVariante
    {
        $categoria = Categoria::where('nombre', 'like', 'L%mpara')->orderBy('id')->first() ?? Categoria::create(['codigo' => 'CAT-LA', 'nombre' => 'Lámpara', 'estado' => 'activo']);
        $tipo = TipoProducto::where('nombre', 'like', 'L%mpara')->orderBy('id')->firstOrFail();
        $nombre = 'Lámpara ' . $texto;

        // Si ya se creó en una corrida anterior se reutiliza (no se duplica)
        $existente = Producto::where('categoria_id', $categoria->id)->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->first();
        if ($existente && ($variante = $existente->variantes()->where('estado', 'activo')->first())) {
            return $variante;
        }

        return DB::transaction(function () use ($categoria, $tipo, $nombre) {
            [$codigo, $correlativo] = app(CodigoKyriosService::class)->generar($tipo, null, null);
            $producto = Producto::create(['codigo' => $codigo, 'nombre' => $nombre, 'nombre_kyrios' => $nombre, 'categoria_id' => $categoria->id, 'tipo_producto_id' => $tipo->id,
                'tipo_inventario' => 'cantidad', 'stock_minimo' => 2, 'stock_maximo' => 0, 'estado' => 'activo',
                'observaciones' => 'Creado desde el inventario 2026 (cuarto de lámparas): completar marca, socket y potencia.']);

            return ProductoVariante::create(['producto_id' => $producto->id, 'sku' => $codigo, 'codigo_kyrios' => $codigo, 'correlativo' => $correlativo,
                'estado_dano' => 'ninguno', 'stock_actual' => 0, 'stock_minimo' => 0, 'estado' => 'activo']);
        });
    }

    /** Devuelve todo a como estaba: stock anterior (con un nuevo ajuste), y lo creado se da de baja. */
    private function deshacer(string $ruta): int
    {
        $archivo = is_file($ruta) ? $ruta : Storage::disk('local')->path($ruta);
        if (!is_file($archivo)) {
            $this->error("No existe el respaldo: {$ruta}");

            return self::FAILURE;
        }
        $r = json_decode((string) file_get_contents($archivo), true);
        $usuario = User::whereHas('role', fn ($q) => $q->where('nombre', Role::ADMINISTRACION))->orderBy('id')->value('id') ?? 1;
        $n = 0;
        foreach ((array) ($r['cambios'] ?? []) as $c) {
            $actual = StockAlmacen::cantidadEn($c['producto_id'], $c['almacen_id'], (int) $c['variante_id']);
            if ($actual === (int) $c['antes']) {
                continue;
            }
            MovimientoInventario::registrarMovimiento([
                'producto_id' => $c['producto_id'], 'variante_id' => (int) $c['variante_id'], 'almacen_id' => $c['almacen_id'], 'user_id' => $usuario,
                'tipo_movimiento' => 'ajuste', 'cantidad' => abs($actual - (int) $c['antes']), 'stock_nuevo' => (int) $c['antes'],
                'motivo' => 'Se deshace la importación del inventario 2026', 'documento_referencia' => self::REFERENCIA . '-DESHACER',
            ]);
            $n++;
        }
        Producto::whereIn('id', (array) ($r['productos_creados'] ?? []))->update(['estado' => 'inactivo']);
        ProductoVariante::whereIn('producto_id', (array) ($r['productos_creados'] ?? []))->update(['estado' => 'inactivo']);
        Herramienta::whereIn('id', (array) ($r['herramientas_creadas'] ?? []))->delete();
        Almacen::whereIn('id', (array) ($r['almacenes_creados'] ?? []))->update(['estado' => 'inactivo']);
        $this->info("{$n} existencias devueltas a su stock anterior; productos, herramientas y almacenes creados quedan dados de baja.");

        return self::SUCCESS;
    }

    private function clave($valor): string
    {
        return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim((string) $valor)));
    }

    /** Entero ≥ 0 o null cuando la celda no trae una cantidad (vacío, «-», «x»…). */
    private function cantidad($valor): ?int
    {
        if (!is_numeric($valor)) {
            return null;
        }
        $n = (float) $valor;

        return $n >= 0 ? (int) round($n) : null;
    }

    /**
     * Filas de una hoja como [fila, c0, c1, …] según las columnas pedidas (en orden). Devuelve null si la hoja no existe
     * o su celda A1/D1 no tiene el encabezado esperado.
     *
     * @return array<int,array<string,mixed>>|null
     */
    private function leer(string $archivo, string $hoja, array $columnas, string $encabezado): ?array
    {
        $lector = IOFactory::createReaderForFile($archivo);
        $lector->setReadDataOnly(true);
        $lector->setLoadSheetsOnly($hoja);
        $lector->setReadFilter(new class($columnas) implements IReadFilter {
            public function __construct(private array $columnas)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return in_array($columnAddress, $this->columnas, true);
            }
        });
        try {
            $ws = $lector->load($archivo)->getSheetByName($hoja);
        } catch (\Throwable) {
            return null;
        }
        if (!$ws || mb_strtolower(trim((string) $ws->getCell($columnas[0] . '1')->getValue())) !== $encabezado) {
            return null;
        }

        $filas = [];
        for ($i = 2, $max = $ws->getHighestRow(); $i <= $max; $i++) {
            $f = ['fila' => $i];
            $vacia = true;
            foreach ($columnas as $n => $col) {
                $v = $ws->getCell("{$col}{$i}")->getValue();
                $f['c' . $n] = is_string($v) ? trim($v) : $v;
                $vacia = $vacia && ($v === null || $v === '');
            }
            if (!$vacia) {
                $filas[] = $f;
            }
        }

        return $filas;
    }
}
