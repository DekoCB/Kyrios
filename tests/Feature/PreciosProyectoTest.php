<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\PreciosProyectoConfig;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\User;
use App\Services\CotizacionService;
use App\Services\PrecioProyectoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreciosProyectoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function cotizacion(float $costo = 118.0, ?string $pais = null): Cotizacion
    {
        $cat = Categoria::create(['codigo' => 'CAT-PP', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $alm = Almacen::create(['codigo' => 'ALM-PP', 'nombre' => 'Principal', 'tipo' => 'tienda', 'estado' => 'activo']);
        $cli = Cliente::create(['nombre' => 'Cliente PP', 'tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-PP-1', 'nombre' => 'Aplique PP', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 10, 'estado' => 'activo']);
        $v = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-PP-1', 'codigo_kyrios' => 'KY-PP-1', 'stock_actual' => 5, 'estado' => 'activo', 'precio_fabrica' => $costo]);
        if ($pais) {
            $pv = Proveedor::create(['razon_social' => 'Prov ' . $pais, 'ruc' => '20123456789', 'pais' => $pais, 'estado' => 'activo']);
            $p->proveedores()->attach($pv->id);
        }

        return app(CotizacionService::class)->crear(
            ['user_id' => User::factory()->create()->id, 'cliente_id' => $cli->id, 'almacen_id' => $alm->id],
            [['producto_id' => $p->id, 'variante_id' => $v->id, 'cantidad' => 2, 'precio_unitario' => 500, 'incluye_igv' => true]]
        );
    }

    public function test_formula_no_europeo(): void
    {
        $s = app(PrecioProyectoService::class);
        $p = ['factor_euro' => 1.3, 'factor_margen' => 2.0, 'descuento' => 10.0, 'comision' => 10.0, 'nacionalizacion' => 30.0];
        $l = [['clave' => 'a', 'cantidad' => 2, 'costo' => 118.0, 'flete' => 11.8, 'europeo' => false, 'margen' => 2.0, 'precio_lista' => 0]];
        $r = $s->calcular($l, $p, 3.75);
        // 118/1.18 = 100 → ×2 ÷ 0.9 = 222.2222
        $this->assertEqualsWithDelta(222.2222, $r['lineas'][0]['precio_usd'], 0.0001);
        $t = $r['totales'];
        $this->assertEqualsWithDelta(444.44, $t['venta_sin_igv'], 0.01);
        $this->assertEqualsWithDelta(220.0, $t['compra'], 0.01);            // (118+11.8)/1.18 × 2
        $this->assertEqualsWithDelta(66.0, $t['nacionalizacion'], 0.01);
        $this->assertEqualsWithDelta(44.44, $t['comision'], 0.01);
        $this->assertEqualsWithDelta(444.44 - 220 - 66 - 44.44, $t['ganancia'], 0.02);
    }

    public function test_europeo_aplica_el_factor_euro(): void
    {
        $s = app(PrecioProyectoService::class);
        $p = ['factor_euro' => 1.3, 'factor_margen' => 2.0, 'descuento' => 10.0, 'comision' => 10.0, 'nacionalizacion' => 30.0];
        $r = $s->calcular([['clave' => 'a', 'cantidad' => 1, 'costo' => 118.0, 'flete' => 0, 'europeo' => true, 'margen' => 1.0, 'precio_lista' => 0]], $p, 4.0);
        $this->assertEqualsWithDelta(100 * 1.3 / 0.9, $r['lineas'][0]['precio_usd'], 0.0001);
    }

    public function test_los_limites_se_respetan(): void
    {
        $c = $this->cotizacion();
        $p = app(PrecioProyectoService::class)->parametros($c, ['factor_margen' => 0.5, 'descuento' => 80, 'nacionalizacion' => 50]);
        $this->assertSame(1.0, $p['factor_margen']);
        $this->assertSame(30.0, $p['descuento']);
        $this->assertSame(30.0, $p['nacionalizacion']);
    }

    public function test_admin_aplica_y_revierte(): void
    {
        $c = $this->cotizacion(118.0);
        $original = (float) $c->total;
        $this->actingAs($this->usuario(Role::ADMINISTRACION));

        $this->post(route('cotizaciones.precios-proyecto.aplicar', $c), ['p' => ['factor_margen' => 2, 'descuento' => 10], 'l' => []])
            ->assertRedirect(route('cotizaciones.show', $c));
        $c->refresh();
        $this->assertSame('proyecto', $c->lista_precios);
        $this->assertNotEquals($original, (float) $c->total);
        $this->assertNotEmpty($c->proyecto_calculo['originales']);

        $this->post(route('cotizaciones.precios-proyecto.revertir', $c))->assertRedirect();
        $c->refresh();
        $this->assertSame('lista', $c->lista_precios);
        $this->assertEqualsWithDelta($original, (float) $c->total, 0.01);
    }

    public function test_no_se_aplica_sin_costo_de_fabrica(): void
    {
        $c = $this->cotizacion(0.0);
        $this->actingAs($this->usuario(Role::ADMINISTRACION));
        $this->post(route('cotizaciones.precios-proyecto.aplicar', $c), ['p' => [], 'l' => []])->assertSessionHas('error');
        $this->assertSame('lista', $c->fresh()->lista_precios);
    }

    public function test_proveedor_europeo_se_marca_solo(): void
    {
        $c = $this->cotizacion(118.0, 'Italia');
        $this->actingAs($this->usuario(Role::ADMINISTRACION));
        $this->get(route('cotizaciones.precios-proyecto', $c))->assertOk()->assertSee('checked', false);
    }

    public function test_contador_consulta_pero_no_aplica(): void
    {
        $c = $this->cotizacion();
        $this->actingAs($this->usuario(Role::CONTADOR));
        $this->get(route('cotizaciones.precios-proyecto', $c))->assertOk()->assertDontSee('Aplicar precios de proyecto');
        $this->post(route('cotizaciones.precios-proyecto.aplicar', $c), [])->assertForbidden();
        $this->put(route('cotizaciones.precios-proyecto.config.guardar'), ['factor_euro' => 1.3])->assertForbidden();
    }

    public function test_ventas_no_ve_costos_ni_la_pantalla(): void
    {
        $c = $this->cotizacion();
        $this->actingAs($this->usuario(Role::VENTAS));
        $this->get(route('cotizaciones.precios-proyecto', $c))->assertForbidden();
    }

    public function test_la_venta_hereda_la_lista_y_se_filtra(): void
    {
        $c = $this->cotizacion();
        $c->update(['lista_precios' => 'proyecto']);
        $admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($admin);
        $this->get(route('cotizaciones.index', ['lista_precios' => 'proyecto']))->assertOk()->assertSee($c->codigo);
        $this->get(route('cotizaciones.index', ['lista_precios' => 'lista']))->assertOk()->assertDontSee($c->codigo);
    }

    public function test_config_se_guarda_y_valida(): void
    {
        $this->actingAs($this->usuario(Role::ADMINISTRACION));
        $this->put(route('cotizaciones.precios-proyecto.config.guardar'), [
            'factor_euro' => 1.3, 'factor_margen' => 2.5, 'descuento' => 12, 'descuento_max' => 30, 'comision' => 8,
            'nacionalizacion' => 28, 'nacionalizacion_min' => 25, 'nacionalizacion_max' => 30,
        ])->assertSessionHasNoErrors();
        $this->assertEquals(2.5, (float) PreciosProyectoConfig::actual()->factor_margen);
    }

    public function test_editar_una_cotizacion_con_precios_de_proyecto_avisa_que_hay_que_recalcular(): void
    {
        $c = $this->cotizacion(118.0);
        $admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($admin);
        $this->post(route('cotizaciones.precios-proyecto.aplicar', $c), ['p' => [], 'l' => []]);
        $c->refresh();
        $d = $c->detalles()->first();

        $this->put(route('cotizaciones.update', $c), [
            'cliente_id' => $c->cliente_id, 'almacen_id' => $c->almacen_id, 'validez_dias' => 7, 'formato' => 'simple',
            'detalles' => [['producto_id' => $d->producto_id, 'variante_id' => $d->variante_id, 'cantidad' => 3, 'precio_unitario' => $d->precio_con_igv, 'incluye_igv' => 1]],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($c->fresh()->proyecto_calculo['desactualizado']);
        $this->get(route('cotizaciones.show', $c))->assertSee('vuelva a aplicarlos');

        $this->post(route('cotizaciones.precios-proyecto.aplicar', $c), ['p' => [], 'l' => []]);
        $this->assertArrayNotHasKey('desactualizado', $c->fresh()->proyecto_calculo);
    }

    public function test_el_menu_de_precios_enlaza_y_lista_cotizaciones(): void
    {
        $c = $this->cotizacion();
        $this->actingAs($this->usuario(Role::ADMINISTRACION));
        $this->get(route('cotizaciones.precios-proyecto.config'))->assertOk()->assertSee($c->codigo)->assertSee('Cotizaciones para calcular');
        $this->get(route('cotizaciones.index'))->assertOk()->assertSee('Precios de proyecto');
        $this->actingAs($this->usuario(Role::CONTADOR));
        $this->get(route('cotizaciones.index'))->assertOk()->assertSee('Precios de proyecto');
    }
}
