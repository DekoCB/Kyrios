<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\StockAlmacen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** inventario:importar-stock: pasa a stock por variante la hoja «INVENTARIO 2026» sin tocar lo que no reconoce. */
class ImportarStockExcelTest extends TestCase
{
    use RefreshDatabase;

    private Almacen $almacen;
    private ProductoVariante $a;
    private ProductoVariante $b;
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => Role::ADMINISTRACION])->id, 'estado' => 'activo']);
        $this->almacen = Almacen::create(['codigo' => 'ALM-P', 'nombre' => 'Principal', 'tipo' => 'deposito', 'estado' => 'activo']);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-LU2501-0001', 'nombre' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo']);
        $this->a = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'codigo_fabricante' => '25-0573-N3-B8', 'estado' => 'activo']);
        $this->b = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-2', 'codigo_kyrios' => 'KY-LU2501-0002', 'codigo_fabricante' => 'PAN-148-03', 'estado' => 'activo']);
        ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-3', 'codigo_kyrios' => 'KY-LU2501-0003', 'codigo_fabricante' => '00-2380-21-20', 'estado' => 'activo']);
        ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-4', 'codigo_kyrios' => 'KY-LU2501-0004', 'codigo_excel' => '00-2380-21-20', 'estado' => 'activo']);

        $hoja = new Spreadsheet();
        $ws = $hoja->getActiveSheet()->setTitle('INVENTARIO 2026');
        $ws->fromArray(['', '', 'Imagen', 'Código', 'Ubicación', 'ESTANTE', 'PISO', 'Tipo', 'Uso', 'Marca', 'Modelo', 'Stock', '', 'Estado'], null, 'A1');
        $filas = [
            ['25-0573-N3-B8', 'SALA 7', 'E1', 'N2', 5],   // se suma con la siguiente
            ['25 0573 n3 b8', 'SALA 6', 'E2', 'N1', 3],
            ['PAN-148-03', 'S6', 'E1', 'N1', 45.0],
            ['NO-EXISTE-1', 'S6', 'E1', 'N1', 9],
            ['00-2380-21-20', 'S6', 'E1', 'N1', 2],       // coincide con dos variantes
            ['25-0573-N3-B8', 'S7', 'E1', 'N1', '-'],     // sin cantidad válida
            ['-', 'S7', 'E1', 'N1', 1],
        ];
        foreach ($filas as $i => [$cod, $u, $e, $n, $stock]) {
            $r = $i + 2;
            $ws->setCellValue("D{$r}", $cod)->setCellValue("E{$r}", $u)->setCellValue("F{$r}", $e)->setCellValue("G{$r}", $n)->setCellValue("L{$r}", $stock);
        }
        $this->archivo = sys_get_temp_dir() . '/inv_' . uniqid() . '.xlsx';
        (new Xlsx($hoja))->save($this->archivo);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    public function test_simula_por_defecto_y_no_cambia_nada(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo])->assertSuccessful();
        $this->assertSame(0, StockAlmacen::cantidadEn($this->a->producto_id, $this->almacen->id, $this->a->id));
        $this->assertDatabaseCount('movimientos_inventario', 0);
    }

    public function test_aplica_suma_ubicaciones_deja_historial_y_no_toca_lo_dudoso(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();

        $this->assertSame(8, StockAlmacen::cantidadEn($this->a->producto_id, $this->almacen->id, $this->a->id));
        $this->assertSame(45, StockAlmacen::cantidadEn($this->b->producto_id, $this->almacen->id, $this->b->id));
        $this->assertSame(53, (int) Producto::find($this->a->producto_id)->stock_actual);
        $this->assertSame(8, (int) $this->a->fresh()->stock_actual);
        // la ambigua y la inexistente no crean stock
        $this->assertDatabaseCount('movimientos_inventario', 2);
        $mov = \App\Models\MovimientoInventario::where('variante_id', $this->a->id)->first();
        $this->assertSame('ajuste', $mov->tipo_movimiento);
        $this->assertSame(\App\Console\Commands\ImportarStockDesdeExcel::REFERENCIA, $mov->documento_referencia);
        $this->assertStringContainsString('SALA 7 E1 N2', (string) $mov->observaciones);

        // volver a correrlo no cambia nada (ya está igual)
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();
        $this->assertDatabaseCount('movimientos_inventario', 2);
    }

    public function test_se_deshace_con_el_respaldo(): void
    {
        StockAlmacen::fila($this->a->producto_id, $this->almacen->id, $this->a->id)->update(['cantidad' => 4]);
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();
        $this->assertSame(8, StockAlmacen::cantidadEn($this->a->producto_id, $this->almacen->id, $this->a->id));

        $respaldo = collect(Storage::disk('local')->files('respaldos'))->first(fn ($f) => str_contains($f, 'inventario_stock_'));
        $this->assertNotNull($respaldo);
        $this->artisan('inventario:importar-stock', ['--deshacer' => $respaldo])->assertSuccessful();
        $this->assertSame(4, StockAlmacen::cantidadEn($this->a->producto_id, $this->almacen->id, $this->a->id));
        $this->assertSame(0, StockAlmacen::cantidadEn($this->b->producto_id, $this->almacen->id, $this->b->id));
    }

    public function test_rechaza_un_archivo_sin_la_hoja_esperada(): void
    {
        $otro = new Spreadsheet();
        $otro->getActiveSheet()->setTitle('OTRA');
        $ruta = sys_get_temp_dir() . '/otro_' . uniqid() . '.xlsx';
        (new Xlsx($otro))->save($ruta);

        $this->artisan('inventario:importar-stock', ['archivo' => $ruta, '--aplicar' => true])->assertFailed();
        @unlink($ruta);
    }
}
