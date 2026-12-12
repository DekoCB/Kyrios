<?php

namespace Tests\Feature;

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** inventario:importar-stock: stock por variante y sala, cuarto de lámparas y herramientas, sin tocar lo que no reconoce. */
class ImportarStockExcelTest extends TestCase
{
    use RefreshDatabase;

    private Almacen $principal;
    private ProductoVariante $a;
    private ProductoVariante $b;
    private ProductoVariante $lampExistente;
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => Role::ADMINISTRACION])->id, 'estado' => 'activo']);
        $this->principal = Almacen::create(['codigo' => 'ALM-P', 'nombre' => 'Almacén Principal', 'tipo' => 'deposito', 'estado' => 'activo']);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $catLamp = Categoria::create(['codigo' => 'CAT-LA', 'nombre' => 'Lámpara', 'estado' => 'activo']);
        TipoProducto::create(['codigo' => 'LA', 'nombre' => 'Lámpara', 'estado' => 'activo']);

        $p = Producto::create(['codigo' => 'KY-LU2501-0001', 'nombre' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo']);
        $this->a = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'codigo_fabricante' => '25-0573-N3-B8', 'estado' => 'activo']);
        $this->b = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-2', 'codigo_kyrios' => 'KY-LU2501-0002', 'codigo_fabricante' => 'PAN-148-03', 'estado' => 'activo']);
        ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-3', 'codigo_kyrios' => 'KY-LU2501-0003', 'codigo_fabricante' => '00-2380-21-20', 'estado' => 'activo']);
        ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-4', 'codigo_kyrios' => 'KY-LU2501-0004', 'codigo_excel' => '00-2380-21-20', 'estado' => 'activo']);
        $pl = Producto::create(['codigo' => 'KY-LA0001-0001', 'nombre' => 'Lámpara G9', 'categoria_id' => $catLamp->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo']);
        $this->lampExistente = ProductoVariante::create(['producto_id' => $pl->id, 'sku' => 'KY-LA0001-0001', 'codigo_kyrios' => 'KY-LA0001-0001', 'codigo_excel' => 'KLA01-00076', 'estado' => 'activo']);

        $libro = new Spreadsheet();
        $ws = $libro->getActiveSheet()->setTitle('INVENTARIO 2026');
        $ws->fromArray(['', '', 'Imagen', 'Código', 'Ubicación', 'ESTANTE', 'PISO', 'Tipo', 'Uso', 'Marca', 'Modelo', 'Stock', '', 'Estado'], null, 'A1');
        $filas = [
            ['25-0573-N3-B8', 'SALA 7', 'E1', 'N2', 5],   // se suma con la siguiente, que es de otra sala
            ['25 0573 n3 b8', 'S6', 'E2', 'N1', 3],
            ['25-0573-N3-B8', 'SALA 7 ', 'E3', 'N1', 2],  // misma sala: se suma
            ['PAN-148-03', null, 'E1', 'N1', 45.0],        // sin ubicación: almacén principal
            ['NO-EXISTE-1', 'S6', 'E1', 'N1', 9],
            ['00-2380-21-20', 'S6', 'E1', 'N1', 2],       // coincide con dos variantes
            ['25-0573-N3-B8', 'S7', 'E1', 'N1', '-'],     // sin cantidad válida
            ['-', 'S7', 'E1', 'N1', 1],
        ];
        foreach ($filas as $i => [$cod, $u, $e, $n, $stock]) {
            $r = $i + 2;
            $ws->setCellValue("D{$r}", $cod)->setCellValue("E{$r}", $u)->setCellValue("F{$r}", $e)->setCellValue("G{$r}", $n)->setCellValue("L{$r}", $stock);
        }

        $lam = $libro->createSheet()->setTitle('CUARTO DE LAMPARAS');
        $lam->fromArray(['CODIGO', 'Ubicación', 'ESTANTE', 'PISO', 'STOCK', 'OBSERVACION'], null, 'A1');
        $lam->fromArray([
            ['KLA01-00076', 'SALA DE LAMPARAS', 'S2E1N13', null, 8],   // existe: va a su variante
            ['KLA01-00076', 'SALA DE LAMPARAS', 'S2E1N13', null, 8],
            ['HALO G53 35W', 'SALA DE LAMPARAS', 'S2E4N5', null, 1],    // nuevo
            ['HALO G53 35W', 'SALA DE LAMPARAS', 'S2E4N6', null, 4],
            ['KLA02-00001', 'SALA DE LAMPARAS', 'S2E1N10', null, 1],    // parece código pero no existe: no se inventa
        ], null, 'A2');

        $her = $libro->createSheet()->setTitle('CUARTO DE HERRAMIENTAS');
        $her->fromArray(['Código', 'Ubicación', 'ESTANTE', 'PISO', 'STOCK'], null, 'A1');
        $her->fromArray([['2 ARCOS PARA SIERRA'], ['SERRUCHOS PARA MADERA (OXIDADOS)'], ['5 HOJAS DE SIERRA (OXIDADAS)']], null, 'A2');

        $this->archivo = sys_get_temp_dir() . '/inv_' . uniqid() . '.xlsx';
        (new Xlsx($libro))->save($this->archivo);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    private function stock(ProductoVariante $v, string $almacen): int
    {
        $a = Almacen::where('nombre', $almacen)->first();

        return $a ? StockAlmacen::cantidadEn($v->producto_id, $a->id, $v->id) : 0;
    }

    public function test_simula_por_defecto_y_no_cambia_nada(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo])->assertSuccessful();
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertDatabaseCount('almacenes', 1);
        $this->assertSame(0, Herramienta::count());
        $this->assertSame(2, Producto::count());
    }

    public function test_reparte_por_sala_suma_dentro_de_la_sala_y_no_toca_lo_dudoso(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();

        $this->assertSame(7, $this->stock($this->a, 'Sala 7'));  // 5 + 2
        $this->assertSame(3, $this->stock($this->a, 'Sala 6'));
        $this->assertSame(45, $this->stock($this->b, 'Almacén Principal'));
        $this->assertSame(10, (int) $this->a->fresh()->stock_actual);
        $this->assertDatabaseHas('almacenes', ['nombre' => 'Sala 7', 'tipo' => 'deposito', 'estado' => 'activo']);
        $mov = MovimientoInventario::where('variante_id', $this->a->id)->where('almacen_id', Almacen::where('nombre', 'Sala 7')->value('id'))->first();
        $this->assertSame('ajuste', $mov->tipo_movimiento);
        $this->assertSame(\App\Console\Commands\ImportarStockDesdeExcel::REFERENCIA, $mov->documento_referencia);
        $this->assertStringContainsString('SALA 7 E1 N2', (string) $mov->observaciones);
        $this->assertStringContainsString('SALA 7 E3 N1', (string) $mov->observaciones);

        $n = MovimientoInventario::count();
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();
        $this->assertSame($n, MovimientoInventario::count(), 'volver a correrlo no repite movimientos');
        $this->assertSame(1, Almacen::where('nombre', 'Sala 7')->count());
    }

    public function test_el_cuarto_de_lamparas_usa_las_existentes_y_crea_las_nuevas(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();

        $this->assertSame(16, $this->stock($this->lampExistente, 'Cuarto de lámparas'));
        $nueva = Producto::where('nombre', 'Lámpara HALO G53 35W')->first();
        $this->assertNotNull($nueva);
        $this->assertStringStartsWith('KY-LA', $nueva->codigo);
        $this->assertSame('Lámpara', Categoria::find($nueva->categoria_id)->nombre);
        $variante = $nueva->variantes()->first();
        $this->assertSame(5, $this->stock($variante, 'Cuarto de lámparas'));
        $this->assertNull(Producto::where('nombre', 'like', '%KLA02%')->first(), 'un código que no existe no se convierte en producto');

        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();
        $this->assertSame(1, Producto::where('nombre', 'like', '%HALO G53 35W%')->count());
    }

    public function test_las_herramientas_pasan_al_modulo_con_su_cantidad(): void
    {
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();

        $this->assertSame(3, Herramienta::count());
        $this->assertSame(2, Herramienta::where('nombre', 'Arcos para sierra')->value('cantidad_total'));
        $this->assertSame(1, Herramienta::where('nombre', 'like', 'Serruchos para madera%')->value('cantidad_total'));
        $this->assertSame(5, Herramienta::where('nombre', 'like', 'Hojas de sierra%')->value('cantidad_total'));
        $this->assertSame('HE-0001', Herramienta::orderBy('id')->value('codigo'));

        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();
        $this->assertSame(3, Herramienta::count());
    }

    public function test_se_deshace_con_el_respaldo(): void
    {
        StockAlmacen::fila($this->a->producto_id, Almacen::first()->id, $this->a->id)->update(['cantidad' => 4]);
        $this->artisan('inventario:importar-stock', ['archivo' => $this->archivo, '--aplicar' => true])->assertSuccessful();

        $respaldo = collect(Storage::disk('local')->files('respaldos'))->first(fn ($f) => str_contains($f, 'inventario_stock_'));
        $this->assertNotNull($respaldo);
        $this->artisan('inventario:importar-stock', ['--deshacer' => $respaldo])->assertSuccessful();

        $this->assertSame(0, $this->stock($this->a, 'Sala 7'));
        $this->assertSame(0, $this->stock($this->b, 'Almacén Principal'));
        $this->assertSame(0, $this->stock($this->lampExistente, 'Cuarto de lámparas'));
        $this->assertSame(0, Herramienta::count());
        $this->assertSame('inactivo', Producto::where('nombre', 'Lámpara HALO G53 35W')->value('estado'));
        $this->assertSame('inactivo', Almacen::where('nombre', 'Sala 7')->value('estado'));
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
