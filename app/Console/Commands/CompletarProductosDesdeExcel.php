<?php

namespace App\Console\Commands;

use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Support\LectorBaseProductos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Pasa a los productos lo que trae la hoja «Base de Productos» (cabecera en la fila 10, datos desde la 11):
 *  - Siempre: llena los datos nuevos (Largo, Salida, Incluye lámpara, Lúmenes nominales, UGR, Estado de registro, Estado de la imagen,
 *    medidas de la caja y ambientes por sector) que estén vacíos.
 *  - Con --actualizar: además corrige los datos descriptivos que ya existían (materiales, acabados, medidas, potencia, IP…) cuando el
 *    Excel trae un valor distinto. Una celda vacía del Excel nunca borra un dato. La marca, el tipo de producto, el tipo de luminaria y
 *    los nombres no se cambian (de ellos depende el código KY-): las diferencias se dejan en un CSV para revisarlas.
 * Sin --aplicar solo informa lo que haría; con --aplicar guarda y deja un respaldo con los valores anteriores (se deshace con --deshacer).
 */
class CompletarProductosDesdeExcel extends Command
{
    protected $signature = 'productos:completar-desde-excel {archivo? : Ruta del Excel} {--aplicar : Guardar los cambios (sin esto solo se simula)} {--sobrescribir : También reemplazar los datos nuevos que ya tengan valor} {--actualizar : Corregir también los datos descriptivos que ya existían con los del Excel} {--deshacer= : Ruta de un respaldo (storage/app/respaldos/…json) para devolver los valores anteriores}';

    protected $description = 'Completa y actualiza los productos con las columnas del Excel «Base de Productos» (simula salvo que se use --aplicar)';

    /** Datos que se corrigen con --actualizar: campo => [columna del Excel, tratamiento]. */
    private const EXISTENTES_VARIANTE = [
        'acabado_1' => [15, 'minusculas'], 'acabado_2' => [16, 'minusculas'], 'tamano' => [14, 'minusculas'],
        'diametro' => [19, 'decimal'], 'diametro_agujero' => [20, 'decimal'], 'ancho' => [21, 'decimal'], 'alto' => [23, 'decimal'],
        'alto_suspendido' => [24, 'decimal'], 'profundidad' => [26, 'decimal'], 'socket' => [28, 'texto'], 'num_lamparas' => [29, 'minusculas'],
        'potencia_w' => [31, 'potencia'], 'lumenes' => [34, 'decimal'], 'temperatura_color' => [37, 'entero'], 'tonalidad_luz' => [36, 'texto'],
        'angulo_haz' => [39, 'texto'], 'protocolo_regulacion' => [44, 'texto'], 'ip' => [45, 'entero_texto'], 'cri' => [38, 'entero_texto'],
        'peso' => [49, 'decimal'], 'volumen' => [50, 'decimal'], 'cantidad_por_caja' => [54, 'entero'],
    ];

    private const EXISTENTES_PRODUCTO = [
        'linea' => [7, 'sin_parentesis'], 'procedencia' => [8, 'texto'], 'fuente_luz' => [27, 'texto'], 'uso' => [11, 'minusculas'],
        'aplicacion_2' => [13, 'minusculas'], 'material_1' => [17, 'minusculas'], 'material_2' => [18, 'minusculas'], 'nivel_potencia' => [32, 'texto'],
        'voltaje' => [41, 'texto'], 'ip' => [45, 'entero_texto'], 'ik' => [46, 'entero_texto'], 'cri' => [38, 'entero_texto'],
        'angulo_apertura' => [39, 'texto'], 'driver' => [42, 'texto'], 'regulable' => [43, 'booleano'], 'protocolo_regulacion' => [44, 'texto'],
        'ficha_tecnica' => [3, 'texto'], 'observaciones' => [55, 'observacion'],
    ];

    public const FILA_CABECERA = 10;
    public const ULTIMA_COLUMNA = 200;

    /** Sectores en el orden de las columnas de «tipo de proyecto» (57 a 69) y, por cada uno, el rango de columnas de sus ambientes (índice desde 0). */
    private const SECTORES = [
        'residencial' => [69, 82], 'comercial' => [83, 93], 'oficina' => [94, 104], 'hotelero' => [105, 121], 'restaurante' => [122, 132],
        'laboratorio' => [133, 145], 'centro-medico' => [146, 157], 'estacion-de-servicios' => [158, 162], 'paisajismo' => [163, 171],
        'clubes' => [172, 181], 'condominios' => [182, 189], 'urbano' => [190, 194], 'galerias-y-museos' => [195, 199],
    ];

    private array $reporte = [
        'filas_excel' => 0, 'emparejadas' => 0, 'sin_producto_en_bd' => 0, 'ambiguas' => 0,
        'variantes_con_cambios' => 0, 'productos_con_cambios' => 0, 'datos_llenados' => 0, 'datos_que_ya_tenian_valor' => 0,
        'datos_corregidos' => 0, 'celdas_vacias_que_no_borran' => 0, 'variantes_del_mismo_producto_que_discrepan' => 0, 'potencias_dudosas_omitidas' => 0,
    ];

    /** Cuántos datos cambian por campo (para el informe) y los valores anteriores (para el respaldo). */
    private array $porCampo = [];
    private array $anteriores = ['variantes' => [], 'productos' => []];
    private array $identidad = [];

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

        $this->info('Leyendo el Excel (puede tardar un par de minutos)...');
        [$cabeceras, $filas] = $this->leer($archivo);
        if (!$this->cabecerasValidas($cabeceras)) {
            $this->error('La hoja no tiene la estructura esperada (fila 10: «Código» … «Largo» … «salida»… ambientes desde la columna 70). No se cambió nada.');

            return self::FAILURE;
        }
        $this->reporte['filas_excel'] = count($filas);

        $variantes = ProductoVariante::with(['producto.tipoProducto', 'producto.tipoLuminaria', 'producto.marca'])->get();
        $actualizar = (bool) $this->option('actualizar');
        $productosVistos = [];
        $porFab = $variantes->filter(fn ($v) => $v->codigo_fabricante)->groupBy(fn ($v) => $this->clave($v->codigo_fabricante));

        $cambiosVariante = []; // id => [campo => valor]
        $cambiosProducto = []; // id => [campo => valor]
        $ambientesProducto = []; // id => [sector => [ambientes]]
        $sobrescribir = (bool) $this->option('sobrescribir');

        foreach ($filas as $fila => $r) {
            $cf = $this->clave($this->texto($r[0] ?? null));
            $ce = $this->texto($r[1] ?? null);
            $candidatas = $cf !== '' ? ($porFab[$cf] ?? collect()) : collect();
            if ($candidatas->count() > 1 && $ce) {
                $exactas = $candidatas->filter(fn ($v) => trim((string) $v->codigo_excel) === $ce)->values();
                $candidatas = $exactas->isNotEmpty() ? $exactas : $candidatas;
            }
            if ($candidatas->isEmpty()) {
                $this->reporte['sin_producto_en_bd']++;
                continue;
            }
            if ($candidatas->count() > 1) {
                $this->reporte['ambiguas']++;
                continue;
            }
            $v = $candidatas->first();
            $this->reporte['emparejadas']++;

            $nuevos = array_filter([
                'largo' => $this->decimal($r[22] ?? null),
                'salida' => $this->decimal($r[25] ?? null),
                'incluye_lampara' => $this->texto($r[30] ?? null),
                'lumenes_nominal' => $this->texto($r[35] ?? null),
                'estado_registro' => $this->texto($r[2] ?? null),
                'estado_imagen' => $this->estadoImagen($r[4] ?? null),
                'caja_lado_cm' => $this->decimal($r[51] ?? null),
                'caja_ancho_cm' => $this->decimal($r[52] ?? null),
                'caja_alto_cm' => $this->decimal($r[53] ?? null),
            ], fn ($x) => $x !== null);
            foreach ($nuevos as $campo => $valor) {
                if ($v->{$campo} !== null && !$sobrescribir) {
                    $this->reporte['datos_que_ya_tenian_valor']++;
                    continue;
                }
                $cambiosVariante[$v->id][$campo] = $valor;
            }

            $p = $v->producto;
            if ($actualizar) {
                foreach (self::EXISTENTES_VARIANTE as $campo => [$col, $trato]) {
                    $nuevo = $this->tratar($r[$col] ?? null, $trato);
                    if ($nuevo === null) {
                        $this->reporte['celdas_vacias_que_no_borran']++;
                        if ($trato === 'potencia' && $this->texto($r[$col] ?? null) !== null) {
                            $this->reporte['potencias_dudosas_omitidas']++;
                        }
                        continue;
                    }
                    if ($this->distinto($v->{$campo}, $nuevo)) {
                        $cambiosVariante[$v->id][$campo] = $nuevo;
                        $this->anteriores['variantes'][$v->id][$campo] = $v->{$campo};
                        $this->porCampo['variante.' . $campo] = ($this->porCampo['variante.' . $campo] ?? 0) + 1;
                    }
                }
                if ($p) {
                    $datosProducto = [];
                    foreach (self::EXISTENTES_PRODUCTO as $campo => [$col, $trato]) {
                        $datosProducto[$campo] = $this->tratar($r[$col] ?? null, $trato);
                    }
                    $marcados = [];
                    foreach (array_keys(self::SECTORES) as $i => $sector) {
                        if ($this->marcado($r[56 + $i] ?? null)) {
                            $marcados[] = $sector;
                        }
                    }
                    $datosProducto['tipos_proyecto'] = $marcados ?: null;

                    if (isset($productosVistos[$p->id])) {
                        // Varias variantes de un mismo producto: manda la primera fila; se cuenta cuántas discrepan
                        $this->reporte['variantes_del_mismo_producto_que_discrepan'] += count(array_filter($datosProducto, fn ($x, $k) => $x !== null && $productosVistos[$p->id][$k] !== null && $this->distinto($productosVistos[$p->id][$k], $x), ARRAY_FILTER_USE_BOTH)) > 0 ? 1 : 0;
                    } else {
                        $productosVistos[$p->id] = $datosProducto;
                        foreach ($datosProducto as $campo => $nuevo) {
                            if ($nuevo === null) {
                                continue;
                            }
                            if ($this->distinto($p->{$campo}, $nuevo)) {
                                $cambiosProducto[$p->id][$campo] = $nuevo;
                                $this->anteriores['productos'][$p->id][$campo] = $p->{$campo};
                                $this->porCampo['producto.' . $campo] = ($this->porCampo['producto.' . $campo] ?? 0) + 1;
                            }
                        }
                    }
                }
                $this->registrarIdentidad($fila, $r, $v);
            }
            if ($p) {
                if (($ugr = $this->texto($r[40] ?? null)) !== null && ($p->ugr === null || $sobrescribir)) {
                    $cambiosProducto[$p->id]['ugr'] = $ugr;
                }
                foreach (self::SECTORES as $sector => [$desde, $hasta]) {
                    for ($c = $desde; $c <= $hasta; $c++) {
                        if ($this->marcado($r[$c] ?? null) && ($nombre = $this->nombreAmbiente($cabeceras[$c] ?? null))) {
                            $ambientesProducto[$p->id][$sector][$nombre] = $nombre;
                        }
                    }
                }
            }
        }

        // Los ambientes se llenan por producto (una variante comparte los de su producto)
        foreach ($ambientesProducto as $productoId => $porSector) {
            $producto = Producto::find($productoId);
            if ($producto && ($producto->ambientes === null || $sobrescribir)) {
                $cambiosProducto[$productoId]['ambientes'] = collect($porSector)->map(fn ($l) => array_values($l))->all();
            } elseif ($producto) {
                $this->reporte['datos_que_ya_tenian_valor']++;
            }
        }

        $this->reporte['variantes_con_cambios'] = count($cambiosVariante);
        $this->reporte['productos_con_cambios'] = count($cambiosProducto);
        $total = array_sum(array_map('count', $cambiosVariante)) + array_sum(array_map('count', $cambiosProducto));
        $this->reporte['datos_corregidos'] = array_sum($this->porCampo);
        $this->reporte['datos_llenados'] = $total - $this->reporte['datos_corregidos'];

        if ($this->option('aplicar')) {
            $this->guardar($cambiosVariante, $cambiosProducto);
        }

        $this->table(['Concepto', 'Cantidad'], collect($this->reporte)->map(fn ($v, $k) => [$k, $v])->values()->all());
        if ($this->porCampo) {
            arsort($this->porCampo);
            $this->table(['Dato corregido', 'Cambios'], collect($this->porCampo)->map(fn ($n, $k) => [$k, $n])->values()->all());
        }
        $this->escribirIdentidad();
        $this->option('aplicar') ? $this->info('Cambios guardados.') : $this->warn('Simulación: no se guardó nada. Use --aplicar para guardar.');

        return self::SUCCESS;
    }

    private function guardar(array $cambiosVariante, array $cambiosProducto): void
    {
        // Respaldo: lo que se cambió y los valores anteriores (los datos nuevos estaban vacíos: su valor anterior es null)
        $respaldo = 'respaldos/completar_productos_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($respaldo, json_encode(['variantes' => $cambiosVariante, 'productos' => $cambiosProducto, 'anteriores' => $this->anteriores], JSON_UNESCAPED_UNICODE));
        $this->line("Respaldo (con los valores anteriores): storage/app/{$respaldo}");

        DB::transaction(function () use ($cambiosVariante, $cambiosProducto) {
            foreach ($cambiosVariante as $id => $datos) {
                ProductoVariante::whereKey($id)->update($datos);
            }
            foreach ($cambiosProducto as $id => $datos) {
                Producto::whereKey($id)->update($datos);
            }
        });
    }

    /** Devuelve cada dato cambiado a su valor anterior según un respaldo; los datos nuevos que se llenaron vuelven a quedar vacíos. */
    private function deshacer(string $ruta): int
    {
        $archivo = is_file($ruta) ? $ruta : Storage::disk('local')->path($ruta);
        if (!is_file($archivo)) {
            $this->error("No existe el respaldo: {$ruta}");

            return self::FAILURE;
        }
        $d = json_decode((string) file_get_contents($archivo), true);
        $n = 0;
        DB::transaction(function () use ($d, &$n) {
            foreach (['variantes' => ProductoVariante::class, 'productos' => Producto::class] as $clave => $modelo) {
                foreach ($d[$clave] ?? [] as $id => $campos) {
                    $volver = [];
                    foreach (array_keys($campos) as $campo) {
                        $volver[$campo] = $d['anteriores'][$clave][$id][$campo] ?? null;
                    }
                    $modelo::whereKey($id)->update($volver);
                    $n += count($volver);
                }
            }
        });
        $this->info("Se devolvieron {$n} datos a su valor anterior.");

        return self::SUCCESS;
    }

    /** Valor del Excel ya limpio para guardarlo (null = celda vacía o sin sentido). */
    private function tratar($v, string $trato)
    {
        return match ($trato) {
            'texto' => $this->texto($v),
            'minusculas' => ($t = $this->texto($v)) === null ? null : mb_strtolower($t),
            'sin_parentesis' => ($t = $this->texto($v)) === null ? null : trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $t)),
            'decimal' => $this->decimal($v),
            // Una potencia de más de 1500 W es casi seguro una fecha que Excel confundió con un número (p. ej. «20/20»)
            'potencia' => ($d = $this->decimal($v)) !== null && $d <= 1500 ? $d : null,
            'entero' => ($d = $this->decimal($v)) === null ? null : (int) round($d),
            'entero_texto' => ($d = $this->decimal($v)) === null ? null : (string) (int) round($d),
            'booleano' => match (mb_strtolower((string) $this->texto($v))) { 'si', 'sí' => true, 'no' => false, default => null },
            // Solo texto con contenido; las marcas sueltas («si», «no», «1») de esa columna no son una observación
            'observacion' => ($t = $this->texto($v)) !== null && !in_array(mb_strtolower($t), ['si', 'sí', 'no', '1', 'x'], true) ? $t : null,
            default => null,
        };
    }

    /** ¿Cambia el dato? Compara texto sin importar mayúsculas, números con tolerancia y listas sin importar el orden. */
    private function distinto($actual, $nuevo): bool
    {
        if (is_array($nuevo)) {
            $a = collect((array) $actual)->sort()->values()->all();
            $b = collect($nuevo)->sort()->values()->all();

            return $a !== $b;
        }
        if ($actual === null) {
            return true;
        }
        if (is_bool($nuevo)) {
            return (bool) $actual !== $nuevo;
        }
        if (is_numeric($actual) && is_numeric($nuevo)) {
            return abs((float) $actual - (float) $nuevo) >= 0.005;
        }

        return mb_strtolower(trim((string) $actual)) !== mb_strtolower(trim((string) $nuevo));
    }

    /** Marca, tipo de producto, tipo de luminaria y nombres: no se cambian solos; las diferencias se guardan para revisarlas. */
    private function registrarIdentidad(int $fila, array $r, ProductoVariante $v): void
    {
        $p = $v->producto;
        $pares = [
            'Marca' => [$this->sinParentesis($this->texto($r[6] ?? null)), $p?->marca?->nombre],
            'Tipo de producto' => [$this->texto($r[5] ?? null), $p?->tipoProducto?->nombre],
            'Tipo de luminaria' => [$this->texto($r[12] ?? null), $p?->tipoLuminaria?->nombre],
            'Nombre de fábrica' => [$this->texto($r[9] ?? null), $v->nombre_fabrica ?: $p?->nombre_fabrica],
            'Nombre Kyrios' => [$this->texto($r[10] ?? null), $v->nombre_kyrios ?: $p?->nombre_kyrios],
        ];
        foreach ($pares as $dato => [$excel, $bd]) {
            if ($excel !== null && $this->clave($excel) !== $this->clave((string) $bd)) {
                $this->identidad[] = [$fila, $v->codigo_kyrios, $v->codigo_fabricante, $dato, $excel, $bd];
            }
        }
    }

    private function escribirIdentidad(): void
    {
        if (!$this->identidad) {
            return;
        }
        $ruta = 'respaldos/diferencias_a_revisar_' . now()->format('Ymd_His') . '.csv';
        $f = fopen('php://temp', 'w+');
        fputcsv($f, ['Fila del Excel', 'Código Kyrios', 'Código del fabricante', 'Dato', 'Excel dice', 'Sistema dice'], ';');
        foreach ($this->identidad as $linea) {
            fputcsv($f, $linea, ';');
        }
        rewind($f);
        Storage::disk('local')->put($ruta, "\xEF\xBB\xBF" . stream_get_contents($f));
        $this->line(count($this->identidad) . " diferencias de marca, tipo o nombre para revisar a mano: storage/app/{$ruta}");
    }

    private function sinParentesis(?string $v): ?string
    {
        return $v === null ? null : trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $v));
    }

    /** @return array{0: array<int,mixed>, 1: array<int, array<int,mixed>>} cabeceras (fila 10) y filas de datos [fila Excel => [columna => valor]] */
    private function leer(string $archivo): array
    {
        $filtro = new class implements IReadFilter {
            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= CompletarProductosDesdeExcel::FILA_CABECERA && Coordinate::columnIndexFromString($columnAddress) <= CompletarProductosDesdeExcel::ULTIMA_COLUMNA;
            }
        };

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $reader->setLoadSheetsOnly('Base de Productos');
        $reader->setReadFilter($filtro);
        $ws = $reader->load($archivo)->getActiveSheet();

        $cabeceras = [];
        $filas = [];
        foreach ($ws->getRowIterator(self::FILA_CABECERA) as $row) {
            $r = [];
            foreach ($row->getCellIterator('A', Coordinate::stringFromColumnIndex(self::ULTIMA_COLUMNA)) as $cell) {
                $valor = $cell->getValue();
                if (is_string($valor) && str_starts_with($valor, '=')) {
                    $valor = $cell->getOldCalculatedValue();
                }
                $r[Coordinate::columnIndexFromString($cell->getColumn()) - 1] = $valor;
            }
            if ($row->getRowIndex() === self::FILA_CABECERA) {
                $cabeceras = $r;
            } elseif (array_filter($r, fn ($v) => $v !== null && $v !== '')) {
                $filas[$row->getRowIndex()] = $r;
            }
        }
        $ws->getParent()->disconnectWorksheets();

        return [$cabeceras, $filas];
    }

    private function cabecerasValidas(array $c): bool
    {
        $es = fn (int $col, string $texto) => $this->clave($this->texto($c[$col] ?? null)) === $texto;

        return $es(0, 'codigo') && $es(22, 'largo') && $es(25, 'salida') && $es(40, 'ugr') && $es(69, 'fachada') && $es(199, 'salones');
    }

    private function texto($v): ?string
    {
        return LectorBaseProductos::texto($v);
    }

    private function clave(?string $s): string
    {
        return $s === null ? '' : preg_replace('/\s+/', ' ', trim(mb_strtolower(\Illuminate\Support\Str::ascii($s))));
    }

    private function decimal($v): ?float
    {
        $t = $this->texto($v);
        if ($t === null) {
            return null;
        }
        $t = str_replace(',', '.', $t);

        return is_numeric($t) && (float) $t >= 0 ? round((float) $t, 2) : null;
    }

    private function estadoImagen($v): ?string
    {
        $t = $this->texto($v);

        return $t === null || is_numeric($t) ? null : mb_strtoupper($t);
    }

    private function marcado($v): bool
    {
        return is_string($v) && mb_strtolower(trim($v)) === 'x';
    }

    private function nombreAmbiente($cabecera): ?string
    {
        $t = $this->texto($cabecera);

        if ($t === null) {
            return null;
        }
        $t = preg_replace('/\s+/', ' ', trim($t));

        // Las siglas (SSHH, SUM, SPA) quedan como están; el resto con solo la primera en mayúscula y con los errores de la cabecera corregidos
        return in_array(mb_strtoupper($t), ['SSHH', 'SUM', 'SPA'], true) ? mb_strtoupper($t)
            : \App\Support\Ambientes::corregirNombre(mb_strtoupper(mb_substr($t, 0, 1)) . mb_strtolower(mb_substr($t, 1)));
    }
}
