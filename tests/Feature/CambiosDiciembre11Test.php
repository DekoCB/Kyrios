<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\CuentaPorCobrar;
use App\Models\Empleado;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\User;
use App\Support\Ambientes;
use App\Support\MenuLateral;
use App\Support\Paginacion;
use App\Support\RevisionProducto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Paginación común, visor de fotos, alertas de datos faltantes, ambientes, buscador del menú y buscadores de más listados. */
class CambiosDiciembre11Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Producto $producto;
    private ProductoVariante $variante;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($this->admin);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $this->producto = Producto::create(['codigo' => 'KY-LU2501-0001', 'nombre' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad',
            'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo']);
        $this->variante = ProductoVariante::create(['producto_id' => $this->producto->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'estado' => 'activo']);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        return User::factory()->create($extra + ['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function foto(): ProductoImagen
    {
        Storage::disk('public')->put('productos/a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return ProductoImagen::create(['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'ruta' => 'productos/a.png', 'orden' => 1, 'es_principal' => true]);
    }

    // ── 1. Paginación ────────────────────────────────────────────────────

    public function test_la_cantidad_por_pagina_la_elige_la_persona_con_valores_permitidos(): void
    {
        $this->assertSame(15, Paginacion::cantidad(15));
        $this->app['request']->query->set('por_pagina', '50');
        $this->assertSame(50, Paginacion::cantidad(15));
        $this->app['request']->query->set('por_pagina', '7777');
        $this->assertSame(15, Paginacion::cantidad(15));
    }

    public function test_los_listados_muestran_el_total_y_las_filas_por_pagina(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Proveedor::create(['ruc' => '2060000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'razon_social' => 'Proveedor ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'estado' => 'activo']);
        }
        // Los proveedores se cortan de a 20 y el paginador muestra el total y el selector «Mostrar»
        $this->get(route('proveedores.index'))->assertOk()->assertSee('Mostrando')->assertSee('25')->assertSee('Filas por página', false)->assertSee('Proveedor 01')->assertDontSee('Proveedor 25');
        $this->get(route('proveedores.index', ['page' => 2]))->assertOk()->assertSee('Proveedor 25')->assertDontSee('Proveedor 01');
        $this->get(route('proveedores.index', ['por_pagina' => 50]))->assertOk()->assertSee('Proveedor 25');
        // Productos con su paginador común
        $this->get(route('inventario.productos.index'))->assertOk();
    }

    // ── 2. Visor de fotos ────────────────────────────────────────────────

    public function test_la_imagen_del_producto_abre_un_visor_y_sin_imagen_ofrece_subirla(): void
    {
        $r = $this->get(route('inventario.productos.index'))->assertOk();
        $r->assertSee('abrirVisorProducto', false)->assertSee('Sin imagen: clic para subirla')->assertSee('Subir la imagen del producto');
        $this->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('Sin imagen · clic para subirla');

        $this->foto();
        $this->get(route('inventario.productos.index'))->assertOk()->assertSee('Ver fotos')->assertSee('variantes\/' . $this->variante->id . '\/imagenes', false);

        // quien no edita ve el visor pero sin el formulario de subida
        $this->actingAs($this->usuario(Role::VENTAS))->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('abrirVisorProducto', false)->assertDontSee('Subir otra foto');
    }

    public function test_los_datos_del_visor_traen_las_fotos_de_cada_variante(): void
    {
        $f = $this->foto();
        $this->producto->load('variantesActivas.imagenes');
        $datos = \App\Support\VisorImagenes::datos($this->producto);
        $this->assertSame($f->url, $datos['variantes'][0]['imagenes'][0]['url']);
        $this->assertSame(\App\Models\ProductoImagen::MAX_POR_VARIANTE - 1, $datos['variantes'][0]['cupo']);
        $this->assertTrue(\App\Support\VisorImagenes::tieneFoto($this->producto));
    }

    // ── 3. Alertas de datos faltantes ────────────────────────────────────

    public function test_el_producto_avisa_los_datos_que_le_faltan(): void
    {
        $this->producto->load('variantesActivas.imagenes');
        $claves = collect(RevisionProducto::pendientes($this->producto, true))->groupBy('nivel')->map->pluck('clave');
        foreach (['imagen', 'marca', 'tipo', 'precio'] as $falta) {
            $this->assertContains($falta, $claves['falta']->all(), $falta);
        }
        $this->assertContains('descripcion', $claves['sugerido']->all());

        $this->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('Faltan datos importantes en este producto')->assertSee('Imagen del producto')->assertSee('Precio de venta')
            ->assertSee('Sin asignar')->assertSee('data-clasificacion', false);
        $this->get(route('inventario.productos.index'))->assertOk()->assertSee('data-alerta-fila', false)->assertSee('Falta Imagen del producto');
    }

    public function test_un_producto_completo_no_muestra_alertas_de_faltantes(): void
    {
        $marca = \App\Models\Catalogo\Marca::create(['nombre' => 'LEDS-C4', 'estado' => 'activo']);
        $tipo = \App\Models\Catalogo\TipoProducto::create(['codigo' => 'LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $this->producto->update(['marca_id' => $marca->id, 'tipo_producto_id' => $tipo->id, 'descripcion' => 'Aro colgante', 'codigo_sunat' => '39111500', 'voltaje' => '220V',
            'estilos' => ['moderno'], 'ambientes' => ['residencial' => ['Sala']]]);
        $this->foto();
        $this->variante->refresh();
        \App\Models\ProductoPrecio::create(['producto_id' => $this->producto->id, 'tipo_precio' => 'venta_regular', 'precio' => 100, 'activo' => true]);

        $this->get(route('inventario.productos.show', $this->producto->fresh()))->assertOk()->assertSee('Producto con todos sus datos completos')->assertDontSee('data-alerta-producto', false);
    }

    // ── 4. Ambientes ─────────────────────────────────────────────────────

    public function test_los_ambientes_con_nombres_abreviados_o_sin_tilde_se_corrigen(): void
    {
        $this->assertSame('Recepción', Ambientes::corregirNombre('Recep'));
        $this->assertSame('Counter', Ambientes::corregirNombre(' count '));
        $this->assertSame('Kitchenette', Ambientes::corregirNombre('Kitchene'));
        $this->assertSame('Jardín', Ambientes::corregirNombre('Jardin'));
        $this->assertSame('Sala', Ambientes::corregirNombre('Sala'));
        $this->assertSame(['hotelero' => ['Recepción', 'Counter'], 'oficina' => ['Directorio']],
            Ambientes::corregir(['hotelero' => ['Recep', 'Count', 'Recepción'], 'oficina' => ['Directorios']]));

        // el catálogo ya no trae los nombres con errores y no repite lugares dentro de un sector
        foreach (config('kyrios.ambientes') as $sector => $lugares) {
            $this->assertSame($lugares, array_values(array_unique($lugares)), $sector);
            foreach ($lugares as $lugar) {
                $this->assertSame($lugar, Ambientes::corregirNombre($lugar), "{$sector}: {$lugar}");
            }
        }
    }

    public function test_la_ficha_cuenta_como_sectores_tambien_los_que_tienen_ambientes(): void
    {
        $this->producto->update(['tipos_proyecto' => ['oficina'], 'ambientes' => ['oficina' => ['Recepción'], 'hotelero' => ['Lobby']]]);
        $this->assertSame(['oficina', 'hotelero'], Ambientes::sectores($this->producto->fresh()));
    }

    // ── 5 y 6. Calendario ────────────────────────────────────────────────

    public function test_el_calendario_ya_trae_los_feriados_del_peru(): void
    {
        $this->get(route('admin.dashboard', ['cumple' => '2026-12']))->assertOk()->assertSee('Inmaculada Concepción')->assertSee('Navidad')->assertSee('data-feriado', false);
        $this->get(route('admin.dashboard', ['cumple' => '2026-07']))->assertOk()->assertSee('Fiestas Patrias');
    }

    // ── 7. Buscador del menú ─────────────────────────────────────────────

    public function test_el_menu_lateral_tiene_buscador_con_todos_los_apartados(): void
    {
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-buscador-menu', false)->assertSee('data-resultados-menu', false)->assertSee('Buscar en el menú');

        $indice = MenuLateral::indice(MenuLateral::para(Role::ADMINISTRACION, $this->admin->id));
        $this->assertNotEmpty($indice);
        foreach ($indice as $i) {
            $this->assertNotSame('', $i['etiqueta']);
            $this->assertStringStartsWith('http', $i['url']);
        }
        // los submódulos traen el módulo al que pertenecen
        $this->assertTrue(collect($indice)->contains(fn ($i) => $i['grupo'] !== ''));
    }

    // ── 8. Buscadores de más listados ────────────────────────────────────

    public function test_proveedores_categorias_y_usuarios_se_buscan_por_varias_palabras(): void
    {
        Proveedor::create(['ruc' => '20606247746', 'razon_social' => 'Luminarias del Sur SAC', 'estado' => 'activo']);
        Proveedor::create(['ruc' => '20100100101', 'razon_social' => 'Cables Andinos', 'estado' => 'activo']);
        $this->get(route('proveedores.index', ['q' => 'sur luminarias']))->assertOk()->assertSee('Luminarias del Sur SAC')->assertDontSee('Cables Andinos');
        $this->get(route('proveedores.index', ['q' => '20-606247746']))->assertOk()->assertSee('Luminarias del Sur SAC');

        Categoria::create(['codigo' => 'CAT-AC', 'nombre' => 'Accesorios de riel', 'estado' => 'activo']);
        $this->get(route('inventario.categorias.index', ['q' => 'riel acc']))->assertOk()->assertSee('Accesorios de riel');
        $this->get(route('inventario.categorias.index', ['q' => 'zzz']))->assertOk()->assertDontSee('Accesorios de riel');

        $this->usuario(Role::VENTAS, ['name' => 'Marta Quispe', 'email' => 'marta@kyrios.pe']);
        $this->get(route('users.index', ['q' => 'quispe marta']))->assertOk()->assertSee('Marta Quispe');
        $this->get(route('users.index', ['q' => 'ventas']))->assertOk()->assertSee('Marta Quispe');
    }

    public function test_movimientos_cuentas_y_solicitudes_tienen_buscador(): void
    {
        $almacen = Almacen::create(['codigo' => 'ALM-A', 'nombre' => 'Local A', 'tipo' => 'principal', 'estado' => 'activo']);
        MovimientoInventario::create(['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'almacen_id' => $almacen->id, 'user_id' => $this->admin->id,
            'tipo_movimiento' => 'ingreso', 'cantidad' => 3, 'stock_anterior' => 0, 'stock_nuevo' => 3, 'motivo' => 'compra', 'numero_guia' => 'IN-0001']);
        foreach (['ring' => 1, 'ky lu2501' => 1, 'in-0001' => 1, 'ring zzz' => 0, 'inexistente' => 0] as $q => $esperados) {
            $this->assertSame($esperados, $this->get(route('inventario.movimientos.index', ['q' => $q]))->assertOk()->viewData('movimientos')->total(), $q);
        }

        Cliente::create(['tipo_documento' => 'RUC', 'numero_documento' => '20606247746', 'nombre' => 'Perez Constructora SAC', 'estado' => 'activo']);
        $this->get(route('cuentas-por-cobrar.index', ['q' => 'perez']))->assertOk();
        $this->get(route('cuentas-por-pagar.index', ['q' => 'lima']))->assertOk();
        $this->get(route('notas-pedido.index', ['q' => 'perez']))->assertOk();
        $this->get(route('traslados.index', ['q' => 'ring']))->assertOk();
        $this->get(route('rrhh.solicitudes.index', ['q' => 'ana']))->assertOk()->assertSee('data-buscar-lista', false);

        // los campos de búsqueda están en las pantallas
        foreach (['proveedores.index', 'inventario.categorias.index', 'users.index', 'traslados.index', 'notas-pedido.index'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertSee('data-buscar-lista', false);
        }
        $this->get(route('cuentas-por-cobrar.index'))->assertOk()->assertSee('name="q"', false);
        $this->get(route('cuentas-por-pagar.index'))->assertOk()->assertSee('name="q"', false);
        $this->get(route('inventario.movimientos.index'))->assertOk()->assertSee('name="q"', false);
    }

    public function test_los_servicios_de_catalogo_y_variantes_buscan_varias_palabras(): void
    {
        $r = app(\App\Services\VarianteService::class)->getProductosConVariantes(['buscar' => 'ring ky-lu2501']);
        $this->assertSame(1, $r->total());
        $this->assertSame(0, app(\App\Services\VarianteService::class)->getProductosConVariantes(['buscar' => 'ring zzz'])->total());
    }

    // ── Tarjeta de datos por completar y descarga de la ficha desde el listado ──

    public function test_la_tarjeta_cuenta_los_productos_con_datos_por_completar_y_filtra_el_listado(): void
    {
        $this->assertContains($this->producto->id, RevisionProducto::idsIncompletos());
        $this->get(route('inventario.productos.index'))->assertOk()->assertSee('data-tarjeta-incompletos', false)->assertSee('Con datos por completar')->assertDontSee('Stock Bajo</p>', false);

        $completo = Producto::create(['codigo' => 'KY-LU2501-0099', 'nombre' => 'Completo', 'categoria_id' => $this->producto->categoria_id, 'tipo_inventario' => 'cantidad',
            'stock_minimo' => 0, 'stock_maximo' => 1, 'estado' => 'activo', 'marca_id' => \App\Models\Catalogo\Marca::create(['nombre' => 'M', 'estado' => 'activo'])->id,
            'tipo_producto_id' => \App\Models\Catalogo\TipoProducto::create(['codigo' => 'LU', 'nombre' => 'Luminaria', 'estado' => 'activo'])->id]);
        $v = ProductoVariante::create(['producto_id' => $completo->id, 'sku' => 'KY-99', 'codigo_kyrios' => 'KY-LU2501-0099', 'estado' => 'activo']);
        ProductoImagen::create(['producto_id' => $completo->id, 'variante_id' => $v->id, 'ruta' => 'productos/z.png', 'orden' => 1, 'es_principal' => true]);
        \Illuminate\Support\Facades\Cache::forget('productos.ids_incompletos');
        $this->assertNotContains($completo->id, RevisionProducto::idsIncompletos());

        $this->get(route('inventario.productos.index', ['incompletos' => 1]))->assertOk()->assertSee('KY-LU2501-0001')->assertDontSee('KY-LU2501-0099');
        $this->get(route('inventario.productos.index'))->assertOk()->assertSee('KY-LU2501-0099');
    }

    public function test_el_listado_tiene_el_boton_para_descargar_la_ficha_tecnica(): void
    {
        $this->get(route('inventario.productos.index'))->assertOk()->assertSee('data-ficha-descargar', false)->assertSee(route('inventario.productos.ficha.descargar', $this->producto), false);
        $this->actingAs($this->usuario(Role::VENTAS))->get(route('inventario.productos.ficha.descargar', $this->producto))->assertOk();
    }
}
