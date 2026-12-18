<?php

namespace Tests\Feature;

use App\Models\Catalogo\Marca;
use App\Models\Catalogo\OpcionProducto;
use App\Models\Catalogo\TipoProducto;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listas desplegables del producto, su gestión por Administración y los ambientes por tipo de proyecto. */
class ListasProductoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->usuario(Role::ADMINISTRACION));
    }

    private function usuario(string $rol): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function producto(array $extra = []): array
    {
        $cat = Categoria::firstOrCreate(['codigo' => 'CAT-L'], ['nombre' => 'Cat', 'estado' => 'activo']);
        $p = Producto::create($extra + ['codigo' => 'KY-L-1', 'nombre' => 'Lámpara lista', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 10, 'estado' => 'activo']);
        $v = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-L-1', 'codigo_kyrios' => 'KY-L-1', 'stock_actual' => 0, 'estado' => 'activo']);

        return [$p, $v];
    }

    public function test_las_listas_del_excel_quedan_cargadas_y_las_marcas_completas(): void
    {
        $listas = OpcionProducto::activas();
        $this->assertCount(12, $listas['linea']);
        $this->assertContains('DALI', $listas['protocolo']);
        $this->assertCount(20, $listas['num_lamparas']);
        $this->assertCount(14, $listas['ambiente_residencial']);
        $this->assertTrue(Marca::where('nombre', 'Mejaran')->where('codigo', '54')->exists());
    }

    public function test_el_formulario_usa_listas_y_conserva_un_valor_que_no_esta_en_ellas(): void
    {
        [$p] = $this->producto(['material_1' => 'bambú raro', 'linea' => 'grok (g)', 'tipo_producto_id' => TipoProducto::where('codigo', 'ST')->value('id')]);
        $html = $this->get(route('inventario.productos.edit', $p))->assertOk()->getContent();

        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $html);
        $x = new \DOMXPath($doc);
        $elegido = fn (string $campo) => $x->evaluate("string(//select[@name='{$campo}']/option[@selected]/@value)");

        $this->assertSame('bambú raro', $elegido('material_1'));
        $this->assertSame('grok (g)', $elegido('linea'));
        $this->assertSame(1, $x->query("//select[@name='voltaje']")->length);
        $this->assertSame(1, $x->query("//select[@name='tipo_producto_id' and @required]")->length);
        $this->assertSame(1, $x->query("//select[@name='marca_id' and @required]")->length);
        $this->assertStringContainsString('según el tipo de proyecto marcado', $html);
        $this->get(route('inventario.productos.create'))->assertOk()->assertSee('name="variante_inicial[lamparas_incluidas]"', false);
        $this->get(route('inventario.productos.variantes', $p))->assertOk()->assertSee('name="lamparas_incluidas"', false);
    }

    public function test_la_cantidad_de_lamparas_solo_se_guarda_si_las_incluye(): void
    {
        [, $v] = $this->producto();
        $this->put(route('inventario.productos.variantes.update', $v), ['stock_minimo' => 0, 'incluye_lampara' => 'SI', 'lamparas_incluidas' => 'x3'])->assertSessionHasNoErrors();
        $this->assertSame('x3', $v->fresh()->lamparas_incluidas);
        $this->put(route('inventario.productos.variantes.update', $v), ['stock_minimo' => 0, 'incluye_lampara' => 'NO'])->assertSessionHasNoErrors();
        $this->assertNull($v->fresh()->lamparas_incluidas);
    }

    public function test_administracion_gestiona_las_opciones_y_los_tipos(): void
    {
        $this->get(route('catalogo.listas.index'))->assertOk()->assertSee('Listas de productos');
        $this->post(route('catalogo.listas.store'), ['lista' => 'material', 'valor' => '  Bambú '])->assertSessionHasNoErrors();
        $this->post(route('catalogo.listas.store'), ['lista' => 'material', 'valor' => 'bambu'])->assertSessionHasErrors('valor');
        $o = OpcionProducto::where('lista', 'material')->where('valor', 'Bambú')->firstOrFail();

        $this->put(route('catalogo.listas.update', $o), ['valor' => 'Bambú', 'estado' => 'inactivo'])->assertSessionHasNoErrors();
        $this->assertNotContains('Bambú', OpcionProducto::activas()['material']);
        $this->delete(route('catalogo.listas.destroy', $o))->assertSessionHas('success');
        $this->assertNull($o->fresh());

        $this->post(route('catalogo.listas.tipos.store', 'tipo_producto'), ['nombre' => 'Tira flexible', 'codigo' => 'tf'])->assertSessionHasNoErrors();
        $this->assertSame('TF', TipoProducto::where('nombre', 'Tira flexible')->value('codigo'));
    }

    public function test_la_migracion_de_correccion_completa_solo_las_listas_vacias(): void
    {
        $total = OpcionProducto::count();
        // Como quedó producción (solo ambientes) y con una lista ya tocada a mano
        OpcionProducto::where('lista', 'not like', 'ambiente%')->delete();
        OpcionProducto::create(['lista' => 'material', 'valor' => 'Propio', 'estado' => 'activo', 'orden' => 1]);

        (require database_path('migrations/2026_12_18_170000_cargar_listas_de_producto_faltantes.php'))->up();

        $this->assertSame(['Propio'], OpcionProducto::activas()['material']);
        $this->assertCount(48, OpcionProducto::activas()['acabado']);
        $this->assertSame($total - 28 + 1, OpcionProducto::count());
    }

    public function test_otros_perfiles_no_gestionan_las_listas(): void
    {
        foreach ([Role::LOGISTICA, Role::PROYECTOS] as $rol) {
            $this->actingAs($this->usuario($rol))->get(route('catalogo.listas.index'))->assertForbidden();
            $this->post(route('catalogo.listas.store'), ['lista' => 'material', 'valor' => 'x'])->assertForbidden();
        }
    }
}
