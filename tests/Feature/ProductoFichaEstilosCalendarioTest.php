<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\Catalogo\Estilo;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\CronogramaEvento;
use App\Models\Empleado;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\CotizacionService;
use App\Support\Buscador;
use App\Support\FichaTecnica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Búsqueda en listas, catálogo de estilos, ambientes del producto, ficha técnica del producto y calendario del dashboard. */
class ProductoFichaEstilosCalendarioTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Producto $producto;
    protected ProductoVariante $variante;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($this->admin);
        $cat = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $this->producto = Producto::create(['codigo' => 'KY-LU2501-0001', 'nombre' => 'Ring', 'nombre_kyrios' => 'Ring', 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad',
            'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo', 'uso' => 'interior', 'material_1' => 'aluminio']);
        $this->variante = ProductoVariante::create(['producto_id' => $this->producto->id, 'sku' => 'KY-1', 'codigo_kyrios' => 'KY-LU2501-0001', 'codigo_fabricante' => '25-0573-N3-B8',
            'estado' => 'activo', 'alto' => 1800, 'potencia_w' => 75, 'acabado_1' => 'gris']);
    }

    protected function usuario(string $rol, array $extra = []): User
    {
        return User::factory()->create($extra + ['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    protected function foto(string $nombre = 'a.png'): ProductoImagen
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('public')->put("productos/{$nombre}", $png);

        return ProductoImagen::create(['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'ruta' => "productos/{$nombre}",
            'orden' => ProductoImagen::where('variante_id', $this->variante->id)->count() + 1, 'es_principal' => !ProductoImagen::where('variante_id', $this->variante->id)->exists()]);
    }

    // ── 4. Búsqueda mejorada en las demás listas ───────────────────────────

    public function test_los_clientes_se_buscan_desde_una_letra_con_varias_palabras_y_sin_guiones(): void
    {
        Cliente::create(['tipo_documento' => 'RUC', 'numero_documento' => '20606247746', 'nombre' => 'Perez Constructora SAC', 'contacto' => 'Ana Lopez', 'estado' => 'activo']);
        Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Zeta Diseño', 'contacto' => 'Pedro Gil', 'estado' => 'activo']);

        $this->getJson(route('cotizaciones.clientes', ['q' => 'p']))->assertJsonCount(2);
        $this->getJson(route('cotizaciones.clientes', ['q' => 'perez sac']))->assertJsonCount(1)->assertJsonPath('0.numero_documento', '20606247746');
        $this->getJson(route('cotizaciones.clientes', ['q' => 'sac perez']))->assertJsonCount(1);
        $this->getJson(route('cotizaciones.clientes', ['q' => '20-606247746']))->assertJsonCount(1);
        $this->getJson(route('cotizaciones.clientes', ['q' => 'ana perez']))->assertJsonCount(1);
        $this->getJson(route('cotizaciones.clientes', ['q' => 'nada']))->assertExactJson([]);
        // los que empiezan con lo escrito, primero
        Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '99999999', 'nombre' => 'Los Pedro', 'estado' => 'activo']);
        $this->getJson(route('cotizaciones.clientes', ['q' => 'pe']))->assertJsonPath('0.nombre', 'Perez Constructora SAC');
    }

    public function test_proveedores_colaboradores_y_catalogos_usan_la_misma_busqueda(): void
    {
        Proveedor::create(['ruc' => '20100000001', 'razon_social' => 'Leds Barcelona SA', 'estado' => 'activo']);
        Proveedor::create(['ruc' => '20100000002', 'razon_social' => 'Faro Iluminacion', 'estado' => 'activo']);
        $this->assertSame(['Leds Barcelona SA'], Proveedor::buscar('barc leds')->pluck('razon_social')->all());
        $this->assertCount(1, Proveedor::buscar('20-1000000-02')->get());

        Empleado::create(['nombres' => 'Ana María', 'apellidos' => 'Pérez Soto', 'dni' => '45678912', 'cargo' => 'Diseñadora', 'estado' => 'activo', 'fecha_ingreso' => '2026-01-01']);
        $this->assertCount(1, Empleado::buscar('ana perez')->get());
        $this->assertCount(1, Empleado::buscar('4567')->get());
        $this->assertCount(0, Empleado::buscar('ana zzz')->get());

        $q = \DB::table('estilos_producto');
        $this->assertSame(2, Buscador::aplicar($q, 'clasico', ['nombre', 'slug'])->count(), 'Clásico y Clásico-moderno');
        $this->assertSame(1, Buscador::aplicar(\DB::table('estilos_producto'), 'clasico mod', ['nombre', 'slug'])->count());
        $this->assertSame([], Buscador::palabras('   '));
    }

    public function test_las_sugerencias_de_productos_las_usan_tambien_ventas_marketing_y_contador(): void
    {
        foreach ([Role::VENTAS, Role::MARKETING, Role::CONTADOR, Role::OPERACIONES] as $rol) {
            $this->actingAs($this->usuario($rol))->getJson(route('inventario.productos.sugerencias', ['q' => 'ring']))->assertOk();
        }
    }

    // ── 3. Estilos gestionables ────────────────────────────────────────────

    public function test_los_estilos_del_excel_vienen_cargados_y_se_ven_en_el_catalogo(): void
    {
        $this->assertGreaterThanOrEqual(12, Estilo::count());
        $this->get(route('catalogo.estilos.index'))->assertOk()->assertSee('Clásico-moderno')->assertSee('Industrial')->assertSee('Añadir estilo');
        $this->get(route('catalogo.estilos.index', ['buscar' => 'nord']))->assertOk()->assertSee('Nórdico')->assertDontSee('Industrial');
    }

    public function test_se_anade_edita_desactiva_y_elimina_un_estilo(): void
    {
        $this->post(route('catalogo.estilos.store'), ['nombre' => 'Art déco'])->assertSessionHasNoErrors();
        $e = Estilo::where('nombre', 'Art déco')->firstOrFail();
        $this->assertSame('art-deco', $e->slug);
        $this->post(route('catalogo.estilos.store'), ['nombre' => 'Art déco'])->assertSessionHasErrors('nombre');

        $this->put(route('catalogo.estilos.update', $e), ['nombre' => 'Art decó', 'estado' => 'inactivo'])->assertSessionHasNoErrors();
        $this->assertSame('art-deco', $e->fresh()->slug, 'el identificador no cambia al renombrar');
        $this->assertSame('Art decó', $e->fresh()->nombre);
        $this->assertArrayNotHasKey('art-deco', Estilo::opciones());

        $this->delete(route('catalogo.estilos.destroy', $e))->assertRedirect();
        $this->assertNull(Estilo::find($e->id));
    }

    public function test_un_estilo_en_uso_no_se_elimina(): void
    {
        $this->producto->update(['estilos' => ['moderno']]);
        $moderno = Estilo::where('slug', 'moderno')->firstOrFail();

        $this->delete(route('catalogo.estilos.destroy', $moderno))->assertSessionHas('error');
        $this->assertNotNull(Estilo::where('slug', 'moderno')->first());
    }

    public function test_el_producto_marca_estilos_del_catalogo_y_la_ficha_muestra_su_nombre(): void
    {
        $this->put(route('inventario.productos.update', $this->producto), $this->datosProducto(['estilos' => ['clasico-moderno', 'tech'], 'listas_enviadas' => 1]))->assertSessionHasNoErrors();
        $this->assertSame(['clasico-moderno', 'tech'], $this->producto->fresh()->estilos);
        $this->assertSame('Clásico-moderno, Tech', \App\Support\FichaProducto::producto($this->producto->fresh())['Estilos']);

        // un estilo que no existe en el catálogo se rechaza
        $this->put(route('inventario.productos.update', $this->producto), $this->datosProducto(['estilos' => ['inventado']]))->assertSessionHasErrors('estilos.0');

        // si el formulario se envía sin casillas marcadas, quedan vacías
        $this->put(route('inventario.productos.update', $this->producto), $this->datosProducto(['listas_enviadas' => 1]))->assertSessionHasNoErrors();
        $this->assertNull($this->producto->fresh()->estilos);
    }

    // ── 2. Ambientes ───────────────────────────────────────────────────────

    public function test_el_producto_guarda_ambientes_por_sector_y_los_muestra_en_su_detalle(): void
    {
        $this->put(route('inventario.productos.update', $this->producto), $this->datosProducto([
            'tipos_proyecto' => ['residencial', 'oficina'], 'listas_enviadas' => 1,
            'ambientes' => ['residencial' => ['Sala', 'Dormitorio', 'Inventado'], 'sectorfalso' => ['Sala'], 'oficina' => ['Recepción']],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['residencial' => ['Sala', 'Dormitorio'], 'oficina' => ['Recepción']], $this->producto->fresh()->ambientes, 'solo sectores y ambientes del catálogo');
        $this->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('data-sectores-ambientes', false)
            ->assertSee('Sectores y ambientes')->assertSee('Residencial')->assertSee('Dormitorio')->assertSee('Recepción');
        $this->get(route('inventario.productos.edit', $this->producto))->assertOk()->assertSee('según el tipo de proyecto marcado')->assertSee('ambientes[residencial][]', false);
    }

    // ── 1. Ficha técnica del producto ──────────────────────────────────────

    public function test_se_ve_y_se_descarga_la_ficha_del_producto_en_pdf(): void
    {
        $this->get(route('inventario.productos.show', $this->producto))->assertOk()->assertSee('Ficha técnica')
            ->assertSee(route('inventario.productos.ficha.ver', $this->producto), false)->assertSee(route('inventario.productos.ficha.editar', $this->producto), false);

        $ver = $this->get(route('inventario.productos.ficha.ver', $this->producto))->assertOk();
        $this->assertSame('application/pdf', $ver->headers->get('Content-Type'));
        $this->get(route('inventario.productos.ficha.descargar', $this->producto))->assertOk()->assertDownload();
        $this->get(route('inventario.productos.ficha.ver', [$this->producto, 'variante' => $this->variante->id]))->assertOk();
        $this->get(route('inventario.productos.ficha.ver', [$this->producto, 'variante' => 999999]))->assertNotFound();
    }

    public function test_la_ficha_se_edita_y_se_usa_en_el_pdf_y_en_las_cotizaciones(): void
    {
        $f1 = $this->foto('a.png');
        $f2 = $this->foto('b.png');
        $this->get(route('inventario.productos.ficha.editar', $this->producto))->assertOk()->assertSee('Aplicaciones')->assertSee('Especificaciones técnicas')->assertSee('Imágenes de la ficha');

        $this->put(route('inventario.productos.ficha.guardar', $this->producto), [
            'variante_id' => $this->variante->id, 'aplicaciones' => 'Pasillos y recepciones', 'imagenes' => [$f2->id],
            'filas' => [['k' => 'Acabado', 'v' => 'oro cepillado'], ['k' => 'Garantía', 'v' => '5 años'], ['k' => '', 'v' => 'se descarta']],
        ])->assertSessionHasNoErrors();

        $propia = $this->variante->fresh()->ficha_personalizada;
        $this->assertSame('Pasillos y recepciones', $propia['aplicaciones']);
        $this->assertSame([['k' => 'Acabado', 'v' => 'oro cepillado'], ['k' => 'Garantía', 'v' => '5 años']], $propia['filas']);
        $this->assertSame([$f2->id], $propia['imagenes']);

        $ficha = FichaTecnica::para($this->producto->fresh(), $this->variante->fresh());
        $this->assertSame(['Acabado' => 'oro cepillado', 'Garantía' => '5 años'], $ficha['filas']);
        $this->assertSame('Pasillos y recepciones', $ficha['aplicaciones']);
        $this->assertCount(1, $ficha['fotos']);
        $this->get(route('inventario.productos.ficha.ver', $this->producto))->assertOk();

        // La cotización con ese producto usa la ficha editada
        $c = $this->cotizacion();
        $html = view('pdf.ficha-tecnica-cotizacion', ['cotizacion' => $c->load('detalles.producto', 'detalles.variante'), 'empresa' => new \App\Models\Empresa(['razon_social' => 'K', 'ruc' => '1', 'email' => 'a@b.pe', 'web' => 'www.kyrios.com.pe'])])->render();
        $this->assertStringContainsString('oro cepillado', $html);
        $this->assertStringContainsString('Pasillos y recepciones', $html);
        $this->assertStringNotContainsString('1800', $html);

        // …pero lo editado en la línea de la proforma manda sobre la ficha del producto
        $c->detalles->first()->update(['especificaciones' => [['k' => 'Acabado', 'v' => 'solo en esta proforma']]]);
        $html = view('pdf.ficha-tecnica-cotizacion', ['cotizacion' => $c->fresh()->load('detalles.producto', 'detalles.variante'), 'empresa' => new \App\Models\Empresa(['razon_social' => 'K', 'ruc' => '1', 'email' => 'a@b.pe', 'web' => 'www.kyrios.com.pe'])])->render();
        $this->assertStringContainsString('solo en esta proforma', $html);
        $this->assertStringNotContainsString('oro cepillado', $html);
    }

    public function test_se_vuelve_a_la_ficha_automatica(): void
    {
        $this->put(route('inventario.productos.ficha.guardar', $this->producto), ['variante_id' => $this->variante->id, 'aplicaciones' => 'X', 'filas' => [['k' => 'A', 'v' => 'B']]]);
        $this->assertNotNull($this->variante->fresh()->ficha_personalizada);

        $this->put(route('inventario.productos.ficha.guardar', $this->producto), ['variante_id' => $this->variante->id, 'restablecer' => 1])->assertSessionHasNoErrors();
        $this->assertNull($this->variante->fresh()->ficha_personalizada);
        $this->assertSame('1800 mm', explode('*', FichaTecnica::para($this->producto->fresh(), $this->variante->fresh())['filas']['Dimensiones (mm)'])[0] ?? '', 'vuelve a salir el alto automático');
    }

    public function test_imagenes_ajenas_no_entran_y_solo_administracion_y_logistica_editan_la_ficha(): void
    {
        $otro = Producto::create(['codigo' => 'KY-OTRO', 'nombre' => 'Otro', 'categoria_id' => $this->producto->categoria_id, 'tipo_inventario' => 'cantidad', 'stock_minimo' => 0, 'stock_maximo' => 1, 'estado' => 'activo']);
        $vOtro = ProductoVariante::create(['producto_id' => $otro->id, 'sku' => 'KY-OTRO', 'codigo_kyrios' => 'KY-LU2501-0002', 'estado' => 'activo']);
        $ajena = ProductoImagen::create(['producto_id' => $otro->id, 'variante_id' => $vOtro->id, 'ruta' => 'productos/x.png', 'orden' => 1, 'es_principal' => true]);
        $this->put(route('inventario.productos.ficha.guardar', $this->producto), ['variante_id' => $this->variante->id, 'imagenes' => [$ajena->id], 'filas' => []]);
        $this->assertSame([], $this->variante->fresh()->ficha_personalizada['imagenes']);

        foreach ([Role::VENTAS, Role::MARKETING, Role::OPERACIONES] as $rol) {
            $u = $this->usuario($rol);
            $this->actingAs($u)->get(route('inventario.productos.ficha.editar', $this->producto))->assertForbidden();
            $this->actingAs($u)->put(route('inventario.productos.ficha.guardar', $this->producto), ['aplicaciones' => 'x'])->assertForbidden();
            $this->actingAs($u)->get(route('inventario.productos.ficha.ver', $this->producto))->assertOk(); // pero sí la ven y la descargan
        }
        $this->actingAs($this->usuario(Role::LOGISTICA))->get(route('inventario.productos.ficha.editar', $this->producto))->assertOk();
        $this->actingAs($this->usuario(Role::CONTADOR))->get(route('inventario.productos.ficha.ver', $this->producto))->assertForbidden();
    }

    // ── 6. Calendario del dashboard ────────────────────────────────────────

    public function test_el_calendario_deja_pulsar_un_dia_para_anotar_cumpleanos_o_eventos_solo_a_administracion(): void
    {
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-cumpleanos', false)->assertSee('Pulse un día para anotar un cumpleaños, un evento o un feriado')
            ->assertSee('Anotar cumpleaños')->assertSee('Anotar evento')->assertDontSee('Programar actividad');

        $this->actingAs($this->usuario(Role::LOGISTICA))->get(route('logistica.dashboard'))->assertOk()->assertDontSee('Pulse un día')->assertDontSee('Anotar evento');
        $this->actingAs($this->usuario(Role::CONTADOR))->get(route('contador.dashboard'))->assertOk()->assertDontSee('Pulse un día');
        $this->actingAs($this->usuario(Role::OPERACIONES))->get(route('operaciones.dashboard'))->assertOk()->assertDontSee('Pulse un día');
    }

    public function test_el_calendario_trae_los_feriados_del_peru(): void
    {
        $this->assertSame('2026-04-05', \App\Support\FeriadosPeru::pascua(2026)->toDateString());
        $f2026 = \App\Support\FeriadosPeru::delAnio(2026);
        $this->assertCount(16, $f2026);
        foreach (['2026-01-01' => 'Año Nuevo', '2026-04-02' => 'Jueves Santo', '2026-04-03' => 'Viernes Santo', '2026-05-01' => 'Día del Trabajo', '2026-07-28' => 'Fiestas Patrias', '2026-12-08' => 'Inmaculada Concepción', '2026-12-25' => 'Navidad'] as $fecha => $nombre) {
            $this->assertSame($nombre, $f2026[$fecha] ?? null, $fecha);
        }
        $this->assertSame('2027-03-26', array_search('Viernes Santo', \App\Support\FeriadosPeru::delAnio(2027)));

        // Se ven en el calendario de cualquier rol que lo muestre
        $this->get(route('admin.dashboard', ['cumple' => '2026-12']))->assertOk()->assertSee('Inmaculada Concepción')->assertSee('Navidad')->assertSee('data-feriado', false);
        $this->actingAs($this->usuario(Role::LOGISTICA))->get(route('logistica.dashboard', ['cumple' => '2026-04']))->assertOk()->assertSee('Jueves Santo')->assertSee('Viernes Santo');
    }

    public function test_una_actividad_programada_desde_el_calendario_vuelve_al_dashboard_y_se_ve_en_el_dia(): void
    {
        $dia = now()->startOfMonth()->addDays(9);
        $this->post(route('cronograma.store'), ['tipo' => 'instalacion', 'titulo' => 'Instalación casa Miraflores', 'fecha' => $dia->toDateString(), 'volver' => '/admin/dashboard'] + $this->responsablesPrograma())
            ->assertRedirect('/admin/dashboard')->assertSessionHas('success');
        $this->assertSame(1, CronogramaEvento::count());

        $this->get(route('admin.dashboard'))->assertSee('Instalación casa Miraflores');

        // solo vuelve a rutas propias
        $this->post(route('cronograma.store'), ['tipo' => 'entrega', 'titulo' => 'Entrega externa', 'fecha' => $dia->toDateString(), 'volver' => 'https://malo.example/x'] + $this->responsablesPrograma())
            ->assertRedirect(route('cronograma.index', ['mes' => $dia->format('Y-m')]));
        $this->post(route('cronograma.store'), ['tipo' => 'entrega', 'titulo' => 'Entrega externa 2', 'fecha' => $dia->toDateString(), 'volver' => '//malo.example'] + $this->responsablesPrograma())
            ->assertRedirect(route('cronograma.index', ['mes' => $dia->format('Y-m')]));
    }

    public function test_se_anota_un_cumpleanos_con_el_nombre_libre_del_equipo_o_de_un_cliente(): void
    {
        $this->post(route('cumpleanos.store'), ['tipo' => 'equipo', 'nombre' => '  Rosa   Quispe ', 'fecha' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->post(route('cumpleanos.store'), ['tipo' => 'cliente', 'nombre' => 'Constructora Lima', 'fecha' => '2026-12-20']);

        $this->assertDatabaseHas('calendario_registros', ['tipo' => 'cumple_equipo', 'nombre' => 'Rosa Quispe', 'fecha' => '2026-12-14 00:00:00']);
        $this->assertDatabaseHas('calendario_registros', ['tipo' => 'cumple_cliente', 'nombre' => 'Constructora Lima']);

        // Sale en el calendario de diciembre (cualquier año) y en el de otro año se repite
        $this->get(route('admin.dashboard', ['cumple' => '2026-12']))->assertOk()->assertSee('Rosa')->assertSee('Constructora');
        $svc = app(\App\Services\CumpleanosService::class);
        $this->assertArrayHasKey(14, $svc->delMes(2031, 12));
        $this->assertSame('Rosa Quispe', $svc->delMes(2031, 12)[14][0]['nombre']);
        // el cumpleaños de un cliente no sale al filtrar solo equipo
        $this->assertArrayNotHasKey(20, $svc->delMes(2026, 12, 'equipo'));
        $this->assertArrayHasKey(20, $svc->delMes(2026, 12, 'clientes'));

        // si la persona ya tiene su ficha con fecha, el nombre escrito no la duplica
        $u = $this->usuario(Role::VENTAS, ['fecha_nacimiento' => '1990-03-03']);
        $this->post(route('cumpleanos.store'), ['tipo' => 'equipo', 'nombre' => $u->name, 'fecha' => '2026-12-14']);
        $nombres = collect($svc->delMes(2026, 12)[14] ?? [])->pluck('nombre')->all();
        $this->assertSame(1, count(array_keys($nombres, 'Rosa Quispe')));
        $this->assertCount(1, collect($svc->personas())->where('nombre', $u->name));
    }

    public function test_se_anotan_y_se_quitan_eventos_importantes_de_la_empresa(): void
    {
        $dia = now()->startOfMonth()->addDays(11);
        $this->post(route('cumpleanos.store'), ['tipo' => 'evento', 'nombre' => 'Cena de fin de año', 'fecha' => $dia->toDateString(), 'hora' => '20:30'])->assertSessionHasNoErrors();
        $evento = \App\Models\CalendarioRegistro::firstWhere('nombre', 'Cena de fin de año');
        $this->assertSame('evento', $evento->tipo);
        $this->assertSame('20:30', $evento->hora_corta);

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Cena de fin de año')->assertSee('data-evento-empresa', false);
        // lo ven también los demás roles del calendario
        $this->actingAs($this->usuario(Role::CONTADOR))->get(route('contador.dashboard'))->assertOk()->assertSee('Cena de fin de año');

        $this->actingAs($this->admin)->delete(route('cumpleanos.destroy', $evento))->assertSessionHas('success');
        $this->assertDatabaseCount('calendario_registros', 0);
    }

    public function test_el_calendario_valida_los_datos_y_solo_administracion_anota(): void
    {
        $this->post(route('cumpleanos.store'), ['tipo' => 'equipo', 'nombre' => 'Ana', 'fecha' => '2026-02-29'])->assertSessionHasErrors('fecha');
        $this->post(route('cumpleanos.store'), ['tipo' => 'otro', 'nombre' => 'Ana', 'fecha' => '2026-12-14'])->assertSessionHasErrors('tipo');
        $this->post(route('cumpleanos.store'), ['tipo' => 'evento', 'nombre' => '', 'fecha' => '2026-12-14'])->assertSessionHasErrors('nombre');
        $this->post(route('cumpleanos.store'), ['tipo' => 'evento', 'nombre' => 'Fiesta', 'fecha' => '2026-12-14', 'hora' => '25:99'])->assertSessionHasErrors('hora');
        $this->post(route('cumpleanos.store'), ['tipo' => 'equipo', 'nombre' => 'Ana', 'fecha' => '2028-02-29'])->assertSessionHasNoErrors(); // 29 de febrero
        $this->assertDatabaseCount('calendario_registros', 1);

        $registro = \App\Models\CalendarioRegistro::first();
        foreach ([Role::LOGISTICA, Role::VENTAS, Role::CONTADOR, Role::MARKETING] as $rol) {
            $u = $this->usuario($rol);
            $this->actingAs($u)->post(route('cumpleanos.store'), ['tipo' => 'evento', 'nombre' => 'Fiesta', 'fecha' => '2026-12-14'])->assertForbidden();
            $this->actingAs($u)->delete(route('cumpleanos.destroy', $registro))->assertForbidden();
        }
        $this->assertDatabaseCount('calendario_registros', 1);

        // las sugerencias de nombres siguen disponibles solo para Administración
        $this->actingAs($this->admin)->getJson(route('cumpleanos.equipo'))->assertOk();
        $this->actingAs($this->usuario(Role::LOGISTICA))->getJson(route('cumpleanos.equipo'))->assertForbidden();
    }

    // ── Apoyos ─────────────────────────────────────────────────────────────

    /** Datos mínimos para guardar el producto (el formulario real manda estos campos). */
    private function datosProducto(array $extra = []): array
    {
        return $extra + [
            'nombre' => 'Ring', 'categoria_id' => $this->producto->categoria_id, 'unidad_medida_id' => $this->unidad()->id, 'tipo_inventario' => 'cantidad',
            'stock_minimo' => 0, 'stock_maximo' => 10, 'estado' => 'activo',
        ];
    }

    private function unidad(): \App\Models\Catalogo\UnidadMedida
    {
        return \App\Models\Catalogo\UnidadMedida::firstOrCreate(['nombre' => 'Unidad'], ['abreviatura' => 'UND', 'estado' => 'activo']);
    }

    private function cotizacion()
    {
        $almacen = Almacen::create(['codigo' => 'ALM-A', 'nombre' => 'Local A', 'tipo' => 'tienda', 'estado' => 'activo']);
        Sucursal::create(['codigo' => 'SUC-A', 'nombre' => 'Sucursal A', 'tipo' => 'tienda', 'almacen_id' => $almacen->id, 'estado' => 'activo']);
        $cliente = Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Estudio Tanaka', 'estado' => 'activo']);

        return app(CotizacionService::class)->crear(['user_id' => $this->admin->id, 'cliente_id' => $cliente->id, 'almacen_id' => $almacen->id, 'formato' => 'simple', 'referencia' => 'X'], [
            ['producto_id' => $this->producto->id, 'variante_id' => $this->variante->id, 'cantidad' => 1, 'precio_unitario' => 118, 'incluye_igv' => true],
        ]);
    }
}
