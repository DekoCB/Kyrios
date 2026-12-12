<?php

namespace App\Console\Commands;

use App\Models\Almacen;
use App\Models\MovimientoInventario;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\StockAlmacen;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Pasa al sistema las existencias de la hoja «INVENTARIO 2026» (código en D, ubicación en E, estante en F, piso en G, stock en L):
 *  - El código se busca (sin guiones, espacios ni mayúsculas) entre el código del fabricante, el 2° código del Excel, el código Kyrios y
 *    el SKU de las variantes activas. Los códigos que no existen o que coinciden con más de una variante no se tocan: quedan en un CSV.
 *  - Un mismo código en varias ubicaciones se suma. El stock de la variante en el almacén pasa a ser ese total con un movimiento de
 *    ajuste (queda en el historial y se puede deshacer).
 * Sin --aplicar solo informa lo que haría; con --aplicar guarda y deja un respaldo (se deshace con --deshacer).
 */
class ImportarStockDesdeExcel extends Command
{
    protected $signature = 'inventario:importar-stock {archivo? : Ruta del Excel} {--almacen= : Id del almacén (por defecto el almacén principal)} {--aplicar : Guardar los cambios (sin esto solo se simula)} {--deshacer= : Ruta de un respaldo (storage/app/respaldos/…json) para devolver el stock anterior}';

    protected $description = 'Actualiza el stock por variante con la hoja «INVENTARIO 2026» del Excel (simula salvo que se use --aplicar)';

    public const HOJA = 'INVENTARIO 2026';
    public const REFERENCIA = 'INV-2026';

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
        $almacen = $this->option('almacen') ? Almacen::find((int) $this->option('almacen')) : Almacen::where('estado', 'activo')->where('tipo', 'deposito')->orderBy('id')->first();
        if (!$almacen) {
            $this->error('No se encontró el almacén. Indique uno con --almacen=ID.');

            return self::FAILURE;
        }
        $this->info("Almacén: {$almacen->nombre} (id {$almacen->id})");

        $filas = $this->leer($archivo);
        if ($filas === null) {
            $this->error('No se pudo leer la hoja «' . self::HOJA . '» con las columnas esperadas. No se cambió nada.');

            return self::FAILURE;
        }

        // Índice código normalizado => variantes activas
        $indice = [];
        foreach (ProductoVariante::activas()->get(['id', 'producto_id', 'sku', 'codigo_kyrios', 'codigo_fabricante', 'codigo_excel']) as $v) {
            foreach (['codigo_fabricante', 'codigo_excel', 'codigo_kyrios', 'sku'] as $campo) {
                if (filled($v->{$campo})) {
                    $indice[$this->clave($v->{$campo})][$v->id] = $v;
                }
            }
        }

        $porVariante = []; // id => [variante, total, ubicaciones[], filas[]]
        $revisar = [];     // filas que no se aplican: [fila, codigo, stock, motivo]
        foreach ($filas as $f) {
            $clave = $this->clave($f['codigo']);
            if ($clave === '') {
                $revisar[] = [$f['fila'], $f['codigo'], $f['stock_texto'], 'Sin código'];
                continue;
            }
            $cantidad = $this->cantidad($f['stock']);
            if ($cantidad === null) {
                $revisar[] = [$f['fila'], $f['codigo'], $f['stock_texto'], 'Sin cantidad válida'];
                continue;
            }
            $candidatas = $indice[$clave] ?? [];
            if (!$candidatas) {
                $revisar[] = [$f['fila'], $f['codigo'], $cantidad, 'No existe en el sistema'];
                continue;
            }
            if (count($candidatas) > 1) {
                $revisar[] = [$f['fila'], $f['codigo'], $cantidad, 'Coincide con ' . count($candidatas) . ' variantes'];
                continue;
            }
            $v = reset($candidatas);
            $porVariante[$v->id] ??= ['variante' => $v, 'total' => 0, 'ubicaciones' => [], 'filas' => []];
            $porVariante[$v->id]['total'] += $cantidad;
            $porVariante[$v->id]['filas'][] = $f['fila'];
            if ($f['ubicacion'] !== '') {
                $porVariante[$v->id]['ubicaciones'][$f['ubicacion']] = $f['ubicacion'];
            }
        }

        $cambios = [];
        $iguales = 0;
        $unidades = 0;
        foreach ($porVariante as $id => $d) {
            $actual = StockAlmacen::cantidadEn($d['variante']->producto_id, $almacen->id, $id);
            $unidades += $d['total'];
            if ($actual === $d['total']) {
                $iguales++;
                continue;
            }
            $cambios[$id] = ['producto_id' => $d['variante']->producto_id, 'antes' => $actual, 'despues' => $d['total'], 'ubicaciones' => array_values($d['ubicaciones'])];
        }

        $this->table(['Concepto', 'Cantidad'], [
            ['Filas del Excel leídas', count($filas)],
            ['Variantes con stock a registrar', count($porVariante)],
            ['Unidades que se registran', $unidades],
            ['…de ellas ya estaban igual en el sistema', $iguales],
            ['Variantes que cambian de stock', count($cambios)],
            ['Filas que no se aplican (ver CSV)', count($revisar)],
        ]);

        $ruta = 'respaldos/inventario_filas_a_revisar_' . now()->format('Ymd_His') . '.csv';
        $csv = "\xEF\xBB\xBFfila;codigo;stock;motivo\n" . implode("\n", array_map(fn ($r) => implode(';', array_map(fn ($x) => str_replace([';', "\n", "\r"], ' ', (string) $x), $r)), $revisar)) . "\n";
        Storage::disk('local')->put($ruta, $csv);
        $this->line('Filas que no se aplican: storage/app/' . $ruta);

        if (!$this->option('aplicar')) {
            $this->warn('Simulación: no se guardó nada. Use --aplicar para registrar el stock.');

            return self::SUCCESS;
        }

        $usuario = User::whereHas('role', fn ($q) => $q->where('nombre', Role::ADMINISTRACION))->orderBy('id')->value('id') ?? 1;
        $respaldo = ['almacen_id' => $almacen->id, 'cambios' => []];
        foreach ($cambios as $varianteId => $c) {
            $mov = MovimientoInventario::registrarMovimiento([
                'producto_id' => $c['producto_id'], 'variante_id' => $varianteId, 'almacen_id' => $almacen->id, 'user_id' => $usuario,
                'tipo_movimiento' => 'ajuste', 'cantidad' => abs($c['despues'] - $c['antes']), 'stock_nuevo' => $c['despues'],
                'motivo' => 'Inventario físico 2026', 'documento_referencia' => self::REFERENCIA,
                'observaciones' => $c['ubicaciones'] ? 'Ubicación: ' . implode(' · ', $c['ubicaciones']) : null,
            ]);
            $respaldo['cambios'][$varianteId] = $c + ['movimiento_id' => $mov->id];
        }

        $archivoRespaldo = 'respaldos/inventario_stock_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($archivoRespaldo, json_encode($respaldo, JSON_UNESCAPED_UNICODE));
        $this->info(count($cambios) . ' variantes actualizadas. Respaldo: storage/app/' . $archivoRespaldo);

        return self::SUCCESS;
    }

    /** Devuelve cada variante al stock que tenía según el respaldo (con un nuevo ajuste, para que quede en el historial). */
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
        foreach ((array) ($r['cambios'] ?? []) as $varianteId => $c) {
            $actual = StockAlmacen::cantidadEn($c['producto_id'], $r['almacen_id'], (int) $varianteId);
            if ($actual === (int) $c['antes']) {
                continue;
            }
            MovimientoInventario::registrarMovimiento([
                'producto_id' => $c['producto_id'], 'variante_id' => (int) $varianteId, 'almacen_id' => $r['almacen_id'], 'user_id' => $usuario,
                'tipo_movimiento' => 'ajuste', 'cantidad' => abs($actual - (int) $c['antes']), 'stock_nuevo' => (int) $c['antes'],
                'motivo' => 'Se deshace la importación del inventario 2026', 'documento_referencia' => self::REFERENCIA . '-DESHACER',
            ]);
            $n++;
        }
        $this->info("{$n} variantes devueltas a su stock anterior.");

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

    /** @return array<int,array{fila:int,codigo:string,ubicacion:string,stock:mixed,stock_texto:string}>|null */
    private function leer(string $archivo): ?array
    {
        $lector = IOFactory::createReaderForFile($archivo);
        $lector->setReadDataOnly(true);
        $lector->setLoadSheetsOnly(self::HOJA);
        $lector->setReadFilter(new class implements IReadFilter {
            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return in_array($columnAddress, ['D', 'E', 'F', 'G', 'L'], true);
            }
        });
        try {
            $hoja = $lector->load($archivo)->getSheetByName(self::HOJA);
        } catch (\Throwable) {
            return null;
        }
        if (!$hoja || mb_strtolower(trim((string) $hoja->getCell('D1')->getValue())) !== 'código') {
            return null;
        }

        $filas = [];
        for ($i = 2, $max = $hoja->getHighestRow(); $i <= $max; $i++) {
            $codigo = trim((string) $hoja->getCell("D{$i}")->getValue());
            $stock = $hoja->getCell("L{$i}")->getValue();
            if ($codigo === '' && ($stock === null || $stock === '')) {
                continue;
            }
            $ubicacion = collect(['E', 'F', 'G'])->map(fn ($c) => trim((string) $hoja->getCell("{$c}{$i}")->getValue()))->filter(fn ($t) => $t !== '' && $t !== 'x')->implode(' ');
            $filas[] = ['fila' => $i, 'codigo' => $codigo, 'ubicacion' => $ubicacion, 'stock' => $stock, 'stock_texto' => (string) $stock];
        }

        return $filas;
    }
}
