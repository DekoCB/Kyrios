<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\User;
use App\Support\FichaProducto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** El detalle del producto muestra todas las columnas del Excel y el comando llena las nuevas sin tocar las demás. */
class ProductoFichaCompletaTest extends TestCase
{
    use RefreshDatabase;

    private Producto $producto;
    private ProductoVariante $variante;
    private string $excel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Administración'])->id, 'estado' => 'activo']));
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $this->producto = Producto::create(['codigo' => 'KY-1', 'nombre' => 'Ring', 'nombre_kyrios' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad',
            'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo']);
        $this->variante = ProductoVariante::create(['producto_id' => $this->producto->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'codigo_fabricante' => '25-0573-N3-B8',
            'codigo_excel' => 'KLU01-00003', 'estado' => 'activo', 'alto' => 1800]);
        $this->excel = tempnam(sys_get_temp_dir(), 'prod') . '.xlsx';
    }

    protected function tearDown(): void
    {
        @unlink($this->excel);
        parent::tearDown();
    }

    /** Un Excel con la estructura nueva: cabecera en la fila 10 (200 columnas) y los datos desde la 11. */
    private function excel(array $filas): void
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet()->setTitle('Base de Productos');
        $cab = array_fill(0, 200, '·');
        foreach ([0 => 'Código', 2 => 'Estado de registro', 4 => 'IMAGEN', 22 => 'Largo', 25 => 'salida', 30 => 'Incluye lampara', 35 => 'Nominal', 40 => 'UGR', 51 => 'Lado (cm)', 52 => 'Ancho (cm)', 53 => 'Alto (cm)', 199 => 'SALONES'] as $i => $t) {
            $cab[$i] = $t;
        }
        $cab[69] = 'FACHADA'; $cab[70] = 'INGRESO /HALL'; $cab[72] = 'ESCRITORIO'; $cab[73] = 'SALA'; $cab[83] = 'FACHADA '; $cab[84] = 'VITRINA'; $cab[116] = 'SSHH';
        foreach ($cab as $i => $t) {
            $hoja->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '10', $t);
        }
        $fila = 11;
        foreach ($filas as $datos) {
            foreach ($datos as $i => $v) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . $fila, $v);
            }
            $fila++;
        }
        (new Xlsx($libro))->save($this->excel);
    }

    public function test_la_ficha_completa_trae_todas_las_secciones_y_los_campos_nuevos(): void
    {
        $this->variante->update(['largo' => 120, 'salida' => 90, 'incluye_lampara' => 'SI', 'lumenes_nominal' => '1540 / 170', 'estado_imagen' => 'SIN IMAGEN', 'caja_lado_cm' => 39, 'caja_ancho_cm' => 22, 'caja_alto_cm' => 12]);
        $this->producto->update(['ugr' => '19', 'tipos_proyecto' => ['residencial'], 'ambientes' => ['residencial' => ['Fachada', 'Sala']]]);

        $f = FichaProducto::completa($this->producto->fresh(), $this->variante->fresh());

        $this->assertSame(['Identificación y estado', 'Clasificación comercial', 'Tipología y diseño', 'Acabado y materiales', 'Dimensiones (mm)', 'Fuente de luz',
            'Sistema eléctrico', 'Dimensiones de la caja', 'Sectores y ambientes', 'Otros datos'], array_keys($f));
        $this->assertSame('120 mm', $f['Dimensiones (mm)']['Largo']);
        $this->assertSame('90 mm', $f['Dimensiones (mm)']['Salida']);
        $this->assertSame('SI', $f['Fuente de luz']['Incluye lámpara']);
        $this->assertSame('1540 / 170', $f['Fuente de luz']['Lúmenes (nominales)']);
        $this->assertSame('19', $f['Fuente de luz']['UGR']);
        $this->assertSame('39 cm', $f['Dimensiones de la caja']['Lado']);
        $this->assertSame('SIN IMAGEN', $f['Identificación y estado']['Estado de la imagen']);
        $this->assertSame('Residencial', $f['Sectores y ambientes']['Tipos de proyecto (sectores)']);
        $this->assertSame('Fachada, Sala', $f['Sectores y ambientes']['Ambientes · Residencial']);
        $this->assertNull($f['Dimensiones (mm)']['Ancho'], 'los datos vacíos igual aparecen como campo');
    }

    public function test_el_detalle_del_producto_muestra_la_ficha_completa_con_los_vacios_como_guion(): void
    {
        $this->variante->update(['largo' => 120]);

        $this->get(route('inventario.productos.show', $this->producto))->assertOk()
            ->assertSee('Ficha completa del producto')->assertSee('data-ficha-completa', false)
            ->assertSee('Diámetro de agujero')->assertSee('Largo')->assertSee('Salida')->assertSee('Incluye lámpara')->assertSee('Lúmenes (nominales)')
            ->assertSee('UGR')->assertSee('Estado de registro')->assertSee('Sectores y ambientes')->assertSee('120 mm');
    }

    public function test_el_comando_llena_los_datos_nuevos_sin_tocar_el_resto_y_simula_por_defecto(): void
    {
        $this->excel([[0 => '25-0573-N3-B8', 1 => 'KLU01-00003', 2 => 'COMPLETO', 4 => 'NO IMAGEN', 22 => 120, 25 => 90, 30 => 'SI', 35 => '1540 / 170', 40 => 19,
            51 => 39, 52 => 22, 53 => 12, 69 => 'X', 70 => 'x', 72 => '-', 73 => 'X', 83 => 'X', 84 => 'X', 116 => 'X', 5 => 'Accesorio', 23 => 5000]]);

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel])->assertSuccessful();
        $this->assertNull($this->variante->fresh()->largo, 'sin --aplicar solo se simula');

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--aplicar' => true])->assertSuccessful();

        $v = $this->variante->fresh();
        $this->assertEquals(120, $v->largo);
        $this->assertEquals(90, $v->salida);
        $this->assertSame('SI', $v->incluye_lampara);
        $this->assertSame('1540 / 170', $v->lumenes_nominal);
        $this->assertSame('COMPLETO', $v->estado_registro);
        $this->assertSame('NO IMAGEN', $v->estado_imagen);
        $this->assertEquals([39, 22, 12], [(float) $v->caja_lado_cm, (float) $v->caja_ancho_cm, (float) $v->caja_alto_cm]);
        $this->assertEquals(1800, $v->alto, 'lo demás no se toca aunque el Excel traiga otro valor');

        $p = $this->producto->fresh();
        $this->assertSame('19', $p->ugr);
        $this->assertSame(['Fachada', 'Ingreso / hall', 'Sala'], $p->ambientes['residencial']);
        $this->assertSame(['Fachada', 'Vitrina'], $p->ambientes['comercial']);
        $this->assertArrayNotHasKey('oficina', $p->ambientes);
    }

    public function test_no_reemplaza_datos_nuevos_que_ya_tienen_valor_salvo_que_se_pida(): void
    {
        $this->variante->update(['largo' => 50]);
        $this->excel([[0 => '25-0573-N3-B8', 22 => 120]]);

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--aplicar' => true])->assertSuccessful();
        $this->assertEquals(50, $this->variante->fresh()->largo);

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--aplicar' => true, '--sobrescribir' => true])->assertSuccessful();
        $this->assertEquals(120, $this->variante->fresh()->largo);
    }

    public function test_actualizar_corrige_lo_descriptivo_no_borra_con_celdas_vacias_y_se_puede_deshacer(): void
    {
        $this->producto->update(['material_1' => 'acero', 'material_2' => 'cristal', 'uso' => 'interior', 'ip' => '20']);
        $this->variante->update(['potencia_w' => 75, 'ancho' => 100, 'acabado_1' => 'gris']);

        // Excel: material 1 distinto, material 2 vacío, uso igual, IP 44, ancho 150, potencia «2020» (fecha mal leída), acabado en mayúsculas, otra marca
        $this->excel([[0 => '25-0573-N3-B8', 1 => 'KLU01-00003', 6 => 'LEDS-C4 (1)', 11 => 'Interior', 15 => 'GRIS', 17 => 'aluminio', 31 => 2020, 21 => 150, 45 => 44.0]]);

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--actualizar' => true])->assertSuccessful();
        $this->assertSame('acero', $this->producto->fresh()->material_1, 'simulación: no cambia nada');

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--actualizar' => true, '--aplicar' => true])->assertSuccessful();

        $p = $this->producto->fresh();
        $v = $this->variante->fresh();
        $this->assertSame('aluminio', $p->material_1);
        $this->assertSame('cristal', $p->material_2, 'una celda vacía no borra el dato');
        $this->assertSame('44', $p->ip);
        $this->assertEquals(150, $v->ancho);
        $this->assertEquals(75, $v->potencia_w, 'una potencia que parece fecha no se usa');
        $this->assertSame('gris', $v->acabado_1, 'solo cambia mayúsculas: no es una corrección');

        $respaldo = collect(glob(storage_path('app/private/respaldos/completar_productos_*.json') ?: []))->merge(glob(storage_path('app/respaldos/completar_productos_*.json')))->sort()->last();
        $this->assertNotNull($respaldo, 'queda un respaldo con los valores anteriores');

        $this->artisan('productos:completar-desde-excel', ['--deshacer' => $respaldo])->assertSuccessful();
        $this->assertSame('acero', $this->producto->fresh()->material_1);
        $this->assertEquals(100, $this->variante->fresh()->ancho);
        @unlink($respaldo);
    }

    public function test_un_excel_con_otra_estructura_se_rechaza_sin_cambiar_nada(): void
    {
        $libro = new Spreadsheet();
        $libro->getActiveSheet()->setTitle('Base de Productos')->setCellValue('A10', 'Otra cosa');
        (new Xlsx($libro))->save($this->excel);

        $this->artisan('productos:completar-desde-excel', ['archivo' => $this->excel, '--aplicar' => true])->assertFailed();
    }

    public function test_los_campos_nuevos_se_editan_en_la_variante_y_se_validan(): void
    {
        $r = $this->put(route('inventario.productos.variantes.update', $this->variante), ['stock_minimo' => 0, 'largo' => 120, 'salida' => 90, 'incluye_lampara' => 'NO',
            'lumenes_nominal' => '900', 'caja_lado_cm' => 39, 'estado_registro' => 'COMPLETO']);
        $r->assertSessionHasNoErrors();

        $v = $this->variante->fresh();
        $this->assertEquals(120, $v->largo);
        $this->assertSame('NO', $v->incluye_lampara);
        $this->assertEquals(39, $v->caja_lado_cm);

        $this->put(route('inventario.productos.variantes.update', $this->variante), ['stock_minimo' => 0, 'largo' => -5])->assertSessionHasErrors('largo');
    }
}
