<?php

namespace Tests\Feature;

use App\Models\Catalogo\Marca;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\User;
use App\Support\BuscadorProductos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Buscador de productos de todo el sistema: una letra, varias palabras, códigos sin guiones, marca y relevancia. */
class BuscadorProductosTest extends TestCase
{
    use RefreshDatabase;

    private Categoria $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Administración'])->id, 'estado' => 'activo']));
        $this->cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria colgante', 'estado' => 'activo']);
    }

    private function producto(string $nombre, string $codigo, array $extra = [], ?string $fabricante = null): Producto
    {
        $p = Producto::create($extra + ['codigo' => $codigo, 'nombre' => $nombre, 'categoria_id' => $this->cat->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 100, 'estado' => 'activo']);
        ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'SKU-' . $codigo, 'codigo_kyrios' => $codigo, 'codigo_fabricante' => $fabricante, 'estado' => 'activo']);

        return $p;
    }

    private function buscar(string $q): array
    {
        return BuscadorProductos::ordenar(BuscadorProductos::aplicar(Producto::query(), $q), $q)->pluck('nombre')->all();
    }

    public function test_una_sola_letra_ya_encuentra_y_lo_que_empieza_igual_sale_primero(): void
    {
        $this->producto('Aplique Ring', 'KY-LU2501-0001');
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');
        $this->producto('Coimbra', 'KY-LU2501-0003');

        $r = $this->buscar('r');

        $this->assertSame('Ring Oxygen', $r[0], 'el que empieza con «r» antes del que solo lo contiene');
        $this->assertContains('Aplique Ring', $r);
        $this->assertNotContains('Coimbra', array_slice($r, 0, 2));
        $this->assertSame('Coimbra', $this->buscar('c')[0]);
    }

    public function test_dos_letras_y_una_palabra_a_medias(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');
        $this->producto('Coimbra', 'KY-LU2501-0003');

        $this->assertSame(['Coimbra'], $this->buscar('co'));
        $this->assertSame(['Ring Oxygen'], $this->buscar('oxyg'));
    }

    public function test_varias_palabras_en_cualquier_orden(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');
        $this->producto('Ring Mantra', 'KY-LU2501-0004');

        $this->assertSame(['Ring Oxygen'], $this->buscar('ring oxy'));
        $this->assertSame(['Ring Oxygen'], $this->buscar('oxy ring'));
        $this->assertEqualsCanonicalizing(['Ring Oxygen', 'Ring Mantra'], $this->buscar('ring'));
        $this->assertSame([], $this->buscar('ring zzz'));
    }

    public function test_el_codigo_se_encuentra_aunque_se_escriba_sin_guiones_o_con_espacios(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002', [], '25-0573-N3-B8');
        $this->producto('Coimbra', 'KY-LU2501-0003');

        $this->assertSame(['Ring Oxygen'], $this->buscar('KYLU25010002'));
        $this->assertSame(['Ring Oxygen'], $this->buscar('ky lu2501 0002'));
        $this->assertSame(['Ring Oxygen'], $this->buscar('250573n3b8'), 'también el código de fábrica');
        $this->assertSame(['Ring Oxygen'], $this->buscar('25-0573-N3'));
    }

    public function test_el_codigo_exacto_sale_antes_que_un_nombre_parecido(): void
    {
        $this->producto('Lámpara KY-LU2501-0009 especial', 'KY-LU2501-0100');
        $this->producto('Otro', 'KY-LU2501-0009');

        $this->assertSame('Otro', $this->buscar('KY-LU2501-0009')[0]);
    }

    public function test_busca_tambien_por_marca_y_por_categoria(): void
    {
        $marca = Marca::create(['nombre' => 'Mantra', 'estado' => 'activo']);
        $this->producto('Ring Oxygen', 'KY-LU2501-0002', ['marca_id' => $marca->id]);
        $this->producto('Coimbra', 'KY-LU2501-0003');

        $this->assertSame(['Ring Oxygen'], $this->buscar('mantra'));
        $this->assertSame(['Ring Oxygen'], $this->buscar('ring mantra'));
        $this->assertCount(2, $this->buscar('colgante'), 'por categoría');
    }

    public function test_no_distingue_mayusculas_ni_acentos(): void
    {
        $this->producto('Lámpara Cristal', 'KY-LU2501-0005');

        $this->assertSame(['Lámpara Cristal'], $this->buscar('LAMPARA'));
        $this->assertSame(['Lámpara Cristal'], $this->buscar('cristál'));
    }

    public function test_los_comodines_de_like_se_toman_como_texto(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');

        $this->assertSame([], $this->buscar('%'));
        $this->assertSame([], $this->buscar('r_ng'));
    }

    public function test_sin_texto_no_filtra_y_ordena_por_nombre(): void
    {
        $this->producto('Zeta', 'KY-LU2501-0007');
        $this->producto('Alfa', 'KY-LU2501-0008');

        $this->assertSame(['Alfa', 'Zeta'], $this->buscar(''));
    }

    public function test_la_lista_desplegable_devuelve_marca_y_va_por_relevancia(): void
    {
        $marca = Marca::create(['nombre' => 'Mantra', 'estado' => 'activo']);
        $this->producto('Aplique Ring', 'KY-LU2501-0001');
        $this->producto('Ring Oxygen', 'KY-LU2501-0002', ['marca_id' => $marca->id]);

        $r = $this->getJson(route('inventario.productos.sugerencias', ['q' => 'r']))->assertOk()->json();

        $this->assertStringContainsString('Ring Oxygen', $r[0]['nombre']);
        $this->assertSame('Mantra', $r[0]['marca']);
        $this->assertArrayHasKey('imagen', $r[0]);
    }

    public function test_la_busqueda_de_cotizaciones_encuentra_variantes_desde_una_letra_y_varias_palabras(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');
        $this->producto('Coimbra', 'KY-LU2501-0003');

        $uno = $this->getJson(route('cotizaciones.productos', ['q' => 'c']))->assertOk()->json();
        $this->assertSame('KY-LU2501-0003', $uno[0]['codigo'] ?? null);

        $this->getJson(route('cotizaciones.productos', ['q' => 'ring oxy']))->assertJsonCount(1);
        $this->getJson(route('cotizaciones.productos', ['q' => 'KYLU25010003']))->assertJsonCount(1);
    }

    public function test_el_scope_buscar_de_producto_usa_el_mismo_buscador(): void
    {
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');
        $this->producto('Ring Mantra', 'KY-LU2501-0004');

        $this->assertSame(['Ring Oxygen'], Producto::buscar('ring oxy')->pluck('nombre')->all());
    }

    public function test_funciona_con_only_full_group_by_como_en_produccion(): void
    {
        \Illuminate\Support\Facades\DB::statement("SET SESSION sql_mode = CONCAT(@@SESSION.sql_mode, ',ONLY_FULL_GROUP_BY')");
        $this->producto('Ring Oxygen', 'KY-LU2501-0002');

        $this->assertSame(['Ring Oxygen'], $this->buscar('r'));
        $this->getJson(route('cotizaciones.productos', ['q' => 'r']))->assertOk();
    }
}
