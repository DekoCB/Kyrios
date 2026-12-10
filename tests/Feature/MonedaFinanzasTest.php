<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TipoCambio;
use App\Models\User;
use App\Support\Moneda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finanzas se ve en dólares por defecto y cada persona puede alternar a soles. */
class MonedaFinanzasTest extends TestCase
{
    use RefreshDatabase;

    private const PANTALLAS = [
        'centro-costos.importaciones', 'centro-costos.ventas', 'reportes.ventas', 'reportes.compras',
        'inventario.reportes.stock-valorizado', 'inventario.reportes.abc', 'inventario.reportes.valorizacion-prorateada', 'inventario.reportes.kardex',
        'finanzas.dashboard', 'cuentas-por-pagar.index', 'admin.cajas.dashboard', 'admin.cajas.reportes', 'admin.cajas.index', 'caja.index',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        TipoCambio::create(['fecha' => today(), 'compra' => 3.80, 'venta' => 4.00, 'fuente' => 'manual']);
        $this->actingAs(User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => 'Administración'])->id, 'estado' => 'activo']));
    }

    public function test_por_defecto_se_muestra_en_dolares_y_se_convierte_con_el_tipo_de_cambio(): void
    {
        $this->assertSame('USD', Moneda::mostrada());
        $this->assertSame('US$ 250.00', Moneda::fmt(1000));
        $this->assertSame('US$ 1,250', Moneda::fmt(5000, 0));
        $this->assertSame('US$ 0.00', Moneda::fmt(null));
        $this->assertEquals(0.25, Moneda::factor());
    }

    public function test_con_soles_elegidos_los_montos_quedan_como_se_guardan(): void
    {
        $this->app['request']->cookies->set(Moneda::COOKIE, 'PEN');

        $this->assertSame('PEN', Moneda::mostrada());
        $this->assertSame('S/ 1,000.00', Moneda::fmt(1000));
        $this->assertEquals(1.0, Moneda::factor());
    }

    public function test_alternar_guarda_la_eleccion_en_una_cookie_de_un_anio_y_valida_la_moneda(): void
    {
        $r = $this->from('/finanzas')->post(route('moneda-finanzas'), ['moneda' => 'PEN']);
        $r->assertRedirect('/finanzas')->assertCookie(Moneda::COOKIE, 'PEN');

        $this->post(route('moneda-finanzas'), ['moneda' => 'EUR'])->assertSessionHasErrors('moneda');
    }

    public function test_las_pantallas_de_finanzas_cargan_en_ambas_monedas_y_traen_el_selector(): void
    {
        foreach (['USD', 'PEN'] as $moneda) {
            foreach (self::PANTALLAS as $ruta) {
                $r = $this->withCookie(Moneda::COOKIE, $moneda)->get(route($ruta));
                $this->assertContains($r->getStatusCode(), [200], "$ruta en $moneda respondió " . $r->getStatusCode());
                $r->assertSee('kyr-moneda-plantilla', false);
                $r->assertSee('"codigo":"' . $moneda . '"', false);
            }
        }
    }

    public function test_la_caja_chica_se_maneja_siempre_en_soles_sin_selector(): void
    {
        $this->withCookie(Moneda::COOKIE, 'USD')->get(route('caja-chica.index'))->assertOk()->assertDontSee('kyr-moneda-plantilla', false)->assertDontSee('US$');
        $this->assertSame('S/ 1,234.50', Moneda::soles(1234.5));
    }

    public function test_el_selector_no_aparece_fuera_de_finanzas(): void
    {
        $this->get(route('clientes.index'))->assertOk()->assertDontSee('kyr-moneda-plantilla', false);
    }
}
