<?php

namespace Tests\Feature;

use App\Models\CalendarioRegistro;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\User;
use App\Services\AlertaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Stock mínimo, quitar fotos, códigos editables, observaciones, vista por variante, feriados, cumpleaños y rol de proyectos. */
class CambiosDiciembre14Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Categoria $categoria;
    private Producto $producto;
    private ProductoVariante $variante;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($this->admin);
        $this->categoria = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $this->producto = $this->crearProducto('KY-LU2501-0001', 'Ring');
        $this->variante = $this->crearVariante($this->producto, 'KY-LU2501-0001', 5);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        return User::factory()->create($extra + ['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function crearProducto(string $codigo, string $nombre, array $extra = []): Producto
    {
        return Producto::create($extra + ['codigo' => $codigo, 'nombre' => $nombre, 'categoria_id' => $this->categoria->id,
            'tipo_inventario' => 'cantidad', 'stock_maximo' => 100, 'estado' => 'activo']);
    }

    private function crearVariante(Producto $p, string $codigo, int $stock, array $extra = []): ProductoVariante
    {
        return ProductoVariante::create($extra + ['producto_id' => $p->id, 'sku' => $codigo, 'codigo_kyrios' => $codigo, 'stock_actual' => $stock, 'estado' => 'activo']);
    }

    private function datosEdicion(array $extra = []): array
    {
        $unidad = \App\Models\Catalogo\UnidadMedida::first() ?? \App\Models\Catalogo\UnidadMedida::create(['nombre' => 'Unidad', 'abreviatura' => 'UND']);

        return $extra + ['nombre' => $this->producto->nombre, 'categoria_id' => $this->categoria->id, 'unidad_medida_id' => $unidad->id,
            'stock_minimo' => 2, 'stock_maximo' => 100, 'estado' => 'activo'];
    }

    // ── Stock mínimo ─────────────────────────────────────────────────────

    public function test_stock_bajo_es_de_uno_al_minimo_y_no_incluye_los_que_estan_en_cero(): void
    {
        $this->assertSame(2, $this->producto->stock_minimo);
        $uno = $this->crearProducto('KY-B-1', 'Con una unidad');
        $this->crearVariante($uno, 'KY-B-1', 1);
        $cero = $this->crearProducto('KY-B-0', 'Agotado');
        $this->crearVariante($cero, 'KY-B-0', 0);

        $this->assertSame([$uno->id], Producto::query()->stockBajo()->pluck('id')->all());
        $this->assertSame([$cero->id], Producto::query()->sinStock()->pluck('id')->all());

        // El mínimo se edita en cada producto
        $this->producto->update(['stock_minimo' => 5]);
        $this->assertEqualsCanonicalizing([$uno->id, $this->producto->id], Producto::query()->stockBajo()->pluck('id')->all());

        $this->get(route('inventario.productos.index', ['stock_estado' => 'bajo']))->assertOk()
            ->assertSee('Con una unidad')->assertDontSee('KY-B-0</span>', false);
    }

    // ── Fotos ────────────────────────────────────────────────────────────

    public function test_se_puede_quitar_la_foto_del_producto_y_la_de_una_variante(): void
    {
        Storage::disk('public')->put('productos/vieja.png', 'x');
        Storage::disk('public')->put('productos/nueva.png', 'y');
        $this->producto->update(['imagen' => 'productos/vieja.png']);
        $img = ProductoImagen::create(['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'ruta' => 'productos/nueva.png', 'orden' => 1, 'es_principal' => true]);

        $this->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('Quitar imagen')->assertSee('Quitar esta foto');

        $this->delete(route('inventario.productos.imagen-antigua.destroy', $this->producto))->assertRedirect();
        $this->assertNull($this->producto->fresh()->imagen);
        Storage::disk('public')->assertMissing('productos/vieja.png');

        $this->delete(route('inventario.productos.imagenes.destroy', $img))->assertRedirect();
        $this->assertSame(0, ProductoImagen::count());
        Storage::disk('public')->assertMissing('productos/nueva.png');
    }

    public function test_un_archivo_compartido_no_se_borra_mientras_se_use(): void
    {
        Storage::disk('public')->put('productos/comun.png', 'x');
        $this->producto->update(['imagen' => 'productos/comun.png']);
        ProductoImagen::create(['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'ruta' => 'productos/comun.png', 'orden' => 1, 'es_principal' => true]);

        $this->delete(route('inventario.productos.imagen-antigua.destroy', $this->producto));

        Storage::disk('public')->assertExists('productos/comun.png');
    }

    // ── Códigos ──────────────────────────────────────────────────────────

    public function test_el_codigo_se_edita_y_arrastra_a_la_variante_que_lo_comparte(): void
    {
        $this->get(route('inventario.productos.edit', $this->producto))->assertOk()->assertSee('name="codigo"', false);

        $this->put(route('inventario.productos.update', $this->producto), $this->datosEdicion(['codigo' => 'KY-LU2501-0099']))
            ->assertSessionHasNoErrors();

        $this->assertSame('KY-LU2501-0099', $this->producto->fresh()->codigo);
        $v = $this->variante->fresh();
        $this->assertSame(['KY-LU2501-0099', 'KY-LU2501-0099', 99], [$v->codigo_kyrios, $v->sku, (int) $v->correlativo]);
    }

    public function test_no_se_puede_repetir_el_codigo_de_otro(): void
    {
        $otro = $this->crearProducto('KY-OTRO-1', 'Otro');
        $this->crearVariante($otro, 'KY-OTRO-2', 1);

        foreach (['KY-OTRO-1', 'KY-OTRO-2'] as $ocupado) {
            $this->put(route('inventario.productos.update', $this->producto), $this->datosEdicion(['codigo' => $ocupado]))
                ->assertSessionHasErrors('codigo');
        }
        $this->put(route('inventario.productos.variantes.update', $this->variante), ['codigo_kyrios' => 'KY-OTRO-2'])
            ->assertSessionHasErrors('codigo_kyrios');
        $this->assertSame('KY-LU2501-0001', $this->producto->fresh()->codigo);
    }

    public function test_el_codigo_de_una_variante_se_edita(): void
    {
        $segunda = $this->crearVariante($this->producto, 'KY-LU2501-0002', 0);

        $this->put(route('inventario.productos.variantes.update', $segunda), ['codigo_kyrios' => 'KY-LU2501-0050'])->assertSessionHasNoErrors();

        $this->assertSame('KY-LU2501-0050', $segunda->fresh()->codigo_kyrios);
        $this->assertSame('KY-LU2501-0001', $this->producto->fresh()->codigo);
    }

    // ── Observaciones y datos faltantes ──────────────────────────────────

    public function test_los_datos_faltantes_y_las_observaciones_se_ven_en_el_detalle_y_al_editar(): void
    {
        $this->producto->update(['observaciones' => 'Caja golpeada, revisar antes de entregar']);

        foreach (['show', 'edit'] as $pantalla) {
            $this->get(route("inventario.productos.{$pantalla}", $this->producto))->assertOk()
                ->assertSee('data-alerta-producto', false)
                ->assertSee('data-observaciones-producto', false)
                ->assertSee('Caja golpeada, revisar antes de entregar');
        }
    }

    // ── Vista por variante ───────────────────────────────────────────────

    public function test_el_listado_puede_verse_por_variante_sin_cambiar_lo_registrado(): void
    {
        $this->crearVariante($this->producto, 'KY-LU2501-0002', 0);
        $antes = [Producto::count(), ProductoVariante::count()];

        $this->get(route('inventario.productos.index', ['vista' => 'variantes']))->assertOk()
            ->assertSee('data-fila-variante', false)->assertSee('KY-LU2501-0001')->assertSee('KY-LU2501-0002');

        $this->get(route('inventario.productos.index', ['vista' => 'variantes', 'stock_estado' => 'sin_stock']))->assertOk()
            ->assertSee('KY-LU2501-0002')->assertSee('de 1 variantes');

        $this->get(route('inventario.productos.index', ['vista' => 'variantes', 'buscar' => 'KY-LU2501-0002']))->assertOk()
            ->assertSee('de 1 variantes');

        $this->assertSame($antes, [Producto::count(), ProductoVariante::count()]);
    }

    public function test_los_avisos_de_minimo_de_las_variantes_no_cambian(): void
    {
        $this->assertCount(0, app(AlertaService::class)->variantesBajoMinimo());
    }

    // ── Proforma ─────────────────────────────────────────────────────────

    public function test_la_proforma_cuadra_con_el_precio_acordado_y_no_dice_entorno(): void
    {
        $tc = 3.75;
        $doc = (object) ['numero' => 'IL-00001/26', 'fecha' => now(), 'cliente' => null, 'referencia' => 'PRUEBA', 'asesor' => null, 'formato' => 'simple', 'notas' => null,
            'detalles' => collect([(new \App\Models\CotizacionDetalle(['cantidad' => 1, 'precio_unitario' => 317.7966, 'precio_con_igv' => 375]))
                ->setRelation('producto', $this->producto)->setRelation('variante', $this->variante)])];
        $empresa = new \App\Models\Empresa(['razon_social' => 'KYRIOS LUCES S.A.C']);

        $html = view('pdf.proforma', ['doc' => $doc, 'empresa' => $empresa, 'enDolares' => true, 'tc' => $tc])->render();

        $this->assertStringContainsString('<td class="l">TOTAL:</td><td class="v">US$ 100.00</td>', $html);
        $this->assertStringContainsString('<td class="l">IGV:</td><td class="v">US$ 15.25</td>', $html);
        $this->assertStringNotContainsString('ENTORNO', $html);
    }

    // ── Unidades ─────────────────────────────────────────────────────────

    public function test_ml_es_metro_lineal(): void
    {
        $u = \App\Models\Catalogo\UnidadMedida::create(['nombre' => 'Mililitro', 'abreviatura' => 'ML', 'categoria' => 'volumen', 'permite_decimales' => true]);
        (require database_path('migrations/2026_12_15_100000_ml_es_metro_lineal.php'))->up();

        $u->refresh();
        $this->assertSame(['Metro lineal', 'longitud'], [$u->nombre, $u->categoria]);
    }

    // ── Calendario ───────────────────────────────────────────────────────

    public function test_se_anaden_feriados_y_se_quitan_cumpleanos_que_vienen_de_la_ficha(): void
    {
        $hoy = now();
        $this->post(route('cumpleanos.store'), ['tipo' => 'feriado', 'nombre' => 'Aniversario de la empresa', 'fecha' => $hoy->format('Y-m-d'), 'anual' => 1])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('calendario_registros', ['tipo' => CalendarioRegistro::FERIADO, 'anual' => 1]);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Aniversario de la empresa');

        $persona = $this->usuario(Role::LOGISTICA, ['name' => 'Cumpleañera', 'fecha_nacimiento' => '1990-' . $hoy->format('m-d')]);
        $this->delete(route('cumpleanos.ficha.destroy', 'u' . $persona->id))->assertRedirect()->assertSessionHas('success');
        $this->assertNull($persona->fresh()->fecha_nacimiento);
    }

    // ── Rol de proyectos ─────────────────────────────────────────────────

    public function test_el_encargado_de_proyectos_tiene_su_panel_y_accesos_basicos(): void
    {
        $this->actingAs($this->usuario(Role::PROYECTOS));

        $this->get('/dashboard')->assertRedirect(route('proyectos.dashboard'));
        $this->get(route('proyectos.dashboard'))->assertOk()->assertSee('Panel de Proyectos');
        foreach (['inventario.productos.index', 'catalogos.index', 'cronograma.index', 'tareas.index'] as $ruta) {
            $this->get(route($ruta))->assertOk();
        }
        $this->get(route('inventario.productos.edit', $this->producto))->assertForbidden();
    }
}
