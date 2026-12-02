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
 * Completa los productos con las columnas nuevas de la hoja «Base de Productos» (cabecera en la fila 10, datos desde la 11):
 * Largo, Salida, Incluye lámpara, Lúmenes nominales, UGR, Estado de registro, Estado de la imagen, medidas de la caja y los
 * ambientes marcados por sector. No toca ninguna otra columna: solo llena los datos nuevos que están vacíos.
 * Sin --aplicar solo informa lo que haría.
 */
class CompletarProductosDesdeExcel extends Command
{
    protected $signature = 'productos:completar-desde-excel {archivo : Ruta del Excel} {--aplicar : Guardar los cambios (sin esto solo se simula)} {--sobrescribir : También reemplazar los datos nuevos que ya tengan valor}';

    protected $description = 'Llena en los productos las columnas nuevas del Excel (largo, salida, UGR, caja, ambientes…) sin tocar lo demás';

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
    ];

    public function handle(): int
    {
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

        $variantes = ProductoVariante::with('producto')->get();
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
        $this->reporte['datos_llenados'] = array_sum(array_map('count', $cambiosVariante)) + array_sum(array_map('count', $cambiosProducto));

        if ($this->option('aplicar')) {
            $this->guardar($cambiosVariante, $cambiosProducto);
        }

        $this->table(['Concepto', 'Cantidad'], collect($this->reporte)->map(fn ($v, $k) => [$k, $v])->values()->all());
        $this->option('aplicar') ? $this->info('Cambios guardados.') : $this->warn('Simulación: no se guardó nada. Use --aplicar para guardar.');

        return self::SUCCESS;
    }

    private function guardar(array $cambiosVariante, array $cambiosProducto): void
    {
        // Respaldo: los datos nuevos estaban vacíos, así que deshacer es volver a dejarlos en null; se guarda qué se tocó
        $respaldo = 'respaldos/completar_productos_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($respaldo, json_encode(['variantes' => $cambiosVariante, 'productos' => $cambiosProducto], JSON_UNESCAPED_UNICODE));
        $this->line("Respaldo de lo que se llenó: storage/app/{$respaldo}");

        DB::transaction(function () use ($cambiosVariante, $cambiosProducto) {
            foreach ($cambiosVariante as $id => $datos) {
                ProductoVariante::whereKey($id)->update($datos);
            }
            foreach ($cambiosProducto as $id => $datos) {
                Producto::whereKey($id)->update($datos);
            }
        });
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

        // Las siglas (SSHH, SUM, SPA) quedan como están; el resto con solo la primera en mayúscula
        return in_array(mb_strtoupper($t), ['SSHH', 'SUM', 'SPA'], true) ? mb_strtoupper($t) : mb_strtoupper(mb_substr($t, 0, 1)) . mb_strtolower(mb_substr($t, 1));
    }
}
