<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Herramienta;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\CotizacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Los buscadores de los listados usan las mismas reglas que el de productos: desde una letra, varias palabras y sugerencias en clientes. */
class BuscadoresListadosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($this->admin);
    }

    private function usuario(string $rol): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function clientes(): void
    {
        Cliente::create(['tipo_documento' => 'RUC', 'numero_documento' => '20606247746', 'nombre' => 'Perez Constructora SAC', 'contacto' => 'Ana Lopez', 'estado' => 'activo', 'email' => 'ventas@perez.pe']);
        Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Zeta Diseño', 'contacto' => 'Pedro Gil', 'estado' => 'activo']);
        Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '87654321', 'nombre' => 'Los Pedro Hermanos', 'estado' => 'activo']);
    }

    public function test_el_listado_de_clientes_busca_desde_una_letra_con_varias_palabras_y_pone_primero_lo_que_empieza_igual(): void
    {
        $this->clientes();

        $this->get(route('clientes.index', ['q' => 'p', 'base' => 'completa']))->assertOk()->assertSee('Perez Constructora SAC')->assertSee('Zeta Diseño');
        $this->get(route('clientes.index', ['q' => 'perez sac', 'base' => 'completa']))->assertOk()->assertSee('Perez Constructora SAC')->assertDontSee('Zeta Diseño');
        $this->get(route('clientes.index', ['q' => 'sac perez', 'base' => 'completa']))->assertOk()->assertSee('Perez Constructora SAC');
        $this->get(route('clientes.index', ['q' => 'ana perez', 'base' => 'completa']))->assertOk()->assertSee('Perez Constructora SAC')->assertDontSee('Los Pedro');
        $this->get(route('clientes.index', ['q' => '20-606247746', 'base' => 'completa']))->assertOk()->assertSee('Perez Constructora SAC');
        $this->get(route('clientes.index', ['q' => 'pedro', 'base' => 'completa']))->assertOk()->assertSeeInOrder(['Los Pedro Hermanos', 'Zeta Diseño']);
    }

    public function test_el_buscador_de_clientes_sugiere_mientras_se_escribe(): void
    {
        $this->clientes();

        $this->get(route('clientes.index', ['base' => 'completa']))->assertOk()->assertSee('sugerenciasClientes', false)->assertSee(route('clientes.sugerencias'), false);
        $r = $this->getJson(route('clientes.sugerencias', ['q' => 'pe', 'base' => 'completa']))->assertOk()->json();
        $this->assertSame('Perez Constructora SAC', $r[0]['nombre'], 'el que empieza con lo escrito va primero');
        $this->assertCount(3, $r);
        $this->getJson(route('clientes.sugerencias', ['q' => 'perez sac', 'base' => 'completa']))->assertJsonCount(1);
        $this->getJson(route('clientes.sugerencias', ['q' => '', 'base' => 'completa']))->assertExactJson([]);
        $this->getJson(route('clientes.sugerencias', ['q' => 'zzzz', 'base' => 'completa']))->assertExactJson([]);

        // lo ven los roles que ven la lista de clientes, no los demás
        foreach ([Role::CONTADOR, Role::MARKETING, Role::VENTAS] as $rol) {
            $this->actingAs($this->usuario($rol))->getJson(route('clientes.sugerencias', ['q' => 'perez', 'base' => 'completa']))->assertOk();
        }
        foreach ([Role::LOGISTICA, Role::OPERACIONES, Role::CLIENTE] as $rol) {
            $this->actingAs($this->usuario($rol))->getJson(route('clientes.sugerencias', ['q' => 'perez']))->assertForbidden();
        }
    }

    public function test_las_cotizaciones_se_buscan_por_cliente_con_varias_palabras(): void
    {
        $almacen = Almacen::create(['codigo' => 'ALM-A', 'nombre' => 'Local A', 'tipo' => 'tienda', 'estado' => 'activo']);
        Sucursal::create(['codigo' => 'SUC-A', 'nombre' => 'Sucursal A', 'tipo' => 'tienda', 'almacen_id' => $almacen->id, 'estado' => 'activo']);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-LU2501-0001', 'nombre' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 5, 'estado' => 'activo']);
        $v = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'estado' => 'activo']);
        $a = Cliente::create(['tipo_documento' => 'RUC', 'numero_documento' => '20606247746', 'nombre' => 'Perez Constructora SAC', 'contacto' => 'Ana Lopez', 'estado' => 'activo']);
        $b = Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Zeta Diseño', 'estado' => 'activo']);
        foreach ([$a, $b] as $c) {
            app(CotizacionService::class)->crear(['user_id' => $this->admin->id, 'cliente_id' => $c->id, 'almacen_id' => $almacen->id, 'formato' => 'simple', 'referencia' => 'X'],
                [['producto_id' => $p->id, 'variante_id' => $v->id, 'cantidad' => 1, 'precio_unitario' => 100, 'incluye_igv' => true]]);
        }

        $this->get(route('cotizaciones.index', ['q' => 'p']))->assertOk()->assertSee('Perez Constructora SAC')->assertDontSee('Zeta Diseño');
        $this->get(route('cotizaciones.index', ['q' => 'sac perez']))->assertOk()->assertSee('Perez Constructora SAC')->assertDontSee('Zeta Diseño');
        $this->get(route('cotizaciones.index', ['q' => 'ana perez']))->assertOk()->assertSee('Perez Constructora SAC');
        $this->get(route('cotizaciones.index', ['q' => '12-345678']))->assertOk()->assertSee('Zeta Diseño')->assertDontSee('Perez Constructora SAC');
        $this->get(route('cotizaciones.index', ['q' => 'CT01']))->assertOk()->assertSee('Perez Constructora SAC')->assertSee('Zeta Diseño');
    }

    public function test_las_herramientas_y_los_catalogos_tambien_usan_varias_palabras(): void
    {
        Herramienta::create(['codigo' => 'HR-001', 'nombre' => 'Taladro percutor Bosch', 'categoria' => 'Eléctricas', 'cantidad_total' => 2, 'estado' => 'activa']);
        Herramienta::create(['codigo' => 'HR-002', 'nombre' => 'Escalera telescópica', 'categoria' => 'Altura', 'cantidad_total' => 1, 'estado' => 'activa']);

        $this->get(route('herramientas.index', ['q' => 'bosch taladro']))->assertOk()->assertSee('Taladro percutor Bosch')->assertDontSee('Escalera telescópica');
        $this->get(route('herramientas.index', ['q' => 'e']))->assertOk()->assertSee('Escalera telescópica')->assertSee('Taladro percutor Bosch');
        $this->get(route('herramientas.index', ['q' => 'hr 002']))->assertOk()->assertSee('Escalera telescópica')->assertDontSee('Taladro');
    }
}
