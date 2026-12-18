<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\CajaChica;
use App\Models\CajaChicaMovimiento;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\CronogramaEvento;
use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\User;
use App\Services\CajaChicaService;
use App\Support\CondicionesCotizacion;
use App\Support\NombrePropio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Cambio de código con confirmación, caja chica sin restricciones para Administración, Pendientes, nombres, equipo/ubicación en programas, moneda en condiciones, guardado de producto, orden de fotos y stock exacto. */
class CambiosDiciembre17Test extends TestCase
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

    private function producto(string $codigo = 'KY-T-1', int $stock = 0): array
    {
        $cat = Categoria::firstOrCreate(['codigo' => 'CAT-T'], ['nombre' => 'Cat', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => $codigo, 'nombre' => 'Producto ' . $codigo, 'categoria_id' => $cat->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 100, 'estado' => 'activo']);
        $v = ProductoVariante::create(['producto_id' => $p->id, 'sku' => $codigo, 'codigo_kyrios' => $codigo, 'stock_actual' => $stock, 'estado' => 'activo']);

        return [$p, $v];
    }

    // ── 1 y 8. Edición de producto ───────────────────────────────────────

    public function test_la_edicion_del_producto_tiene_el_boton_guardar_dentro_de_su_formulario_y_pide_confirmar_el_codigo(): void
    {
        [$p] = $this->producto();
        $html = $this->get(route('inventario.productos.edit', $p))->assertOk()->getContent();
        $this->assertStringContainsString('data-confirmar-cambio', $html);

        $doc = new \DOMDocument();
        @$doc->loadHTML($html);
        $form = null;
        foreach ($doc->getElementsByTagName('form') as $f) {
            if (str_contains($f->getAttribute('action'), '/productos/' . $p->id) && strtoupper($f->getAttribute('method')) === 'POST'
                && $f->getElementsByTagName('input')->length > 5) {
                $form = $f;
            }
        }
        $this->assertNotNull($form, 'no se encontró el formulario principal');
        $this->assertSame(0, $form->getElementsByTagName('form')->length, 'no debe haber formularios anidados');
        $botones = array_filter(iterator_to_array($form->getElementsByTagName('button')), fn ($b) => str_contains($b->textContent, 'Guardar'));
        $this->assertNotEmpty($botones, 'el botón Guardar debe estar dentro del formulario');
    }

    // ── 2. Caja chica ────────────────────────────────────────────────────

    public function test_administracion_edita_cualquier_gasto_aunque_este_aprobado_o_la_caja_cerrada(): void
    {
        Storage::fake(CajaChicaService::DISCO);
        $tecnico = $this->usuario(Role::OPERACIONES);
        $svc = app(CajaChicaService::class);
        $caja = $svc->abrir(['tipo' => 'asignada', 'nombre' => 'Caja', 'responsable_id' => $tecnico->id, 'monto_inicial' => 100], $this->admin);
        $mov = $svc->registrarGasto($caja, ['fecha' => today()->toDateString(), 'monto' => 30, 'categoria' => 'otros', 'concepto' => 'Taxi', 'tipo_comprobante' => 'sin_comprobante'], [], $tecnico);
        $svc->revisar($mov, 'aprobar', null, $this->admin);
        $svc->cerrar($caja->fresh());

        $this->get(route('caja-chica.gasto.edit', $mov))->assertOk();
        // monto mayor al saldo: Administración igual puede corregirlo
        $this->put(route('caja-chica.gasto.update', $mov), ['fecha' => today()->toDateString(), 'monto' => 500, 'categoria' => 'otros', 'concepto' => 'Taxi corregido', 'tipo_comprobante' => 'sin_comprobante'])->assertSessionHasNoErrors();
        $mov = $mov->fresh();
        $this->assertSame('Taxi corregido', $mov->concepto);
        $this->assertSame('aprobado', $mov->estado);

        // el técnico no puede en ese estado
        $this->actingAs($tecnico)->get(route('caja-chica.gasto.edit', $mov))->assertRedirect();
    }

    // ── 3. Pendientes ────────────────────────────────────────────────────

    public function test_el_dashboard_muestra_pendientes_de_clientes_y_productos(): void
    {
        Cliente::create(['nombre' => 'Sin Documento', 'tipo_cliente' => 'empresa', 'estado' => 'activo']);
        $this->producto('KY-P-1', 3);
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('data-pendientes', false)->assertSee('Clientes con datos por completar')->assertSee('Variantes con stock y sin precio de venta');

        // Ventas/Operaciones no ven datos que no pueden completar
        $this->actingAs($this->usuario(Role::OPERACIONES))->get(route('operaciones.dashboard'))->assertOk()->assertDontSee('Clientes con datos por completar');
    }

    // ── 4. Nombres con iniciales en mayúscula ────────────────────────────

    public function test_los_nombres_de_clientes_se_guardan_con_iniciales_en_mayuscula(): void
    {
        $this->assertSame('Juan Pérez De La Cruz', NombrePropio::formatear('JUAN PÉREZ DE LA CRUZ'));
        $this->assertSame('Kyrios Luces S.A.C.', NombrePropio::formatear('kyrios luces s.a.c.'));
        $c = Cliente::create(['nombre' => 'MARÍA LÓPEZ', 'contacto' => 'pedro gómez', 'tipo_cliente' => 'persona', 'estado' => 'activo']);
        $this->assertSame('María López', $c->fresh()->nombre);
        // razón social: se deja tal cual
        $this->assertSame('KYRIOS LUCES S.A.C.', Cliente::create(['nombre' => 'KYRIOS LUCES S.A.C.', 'estado' => 'activo'])->fresh()->nombre);
        $this->assertSame('ACME CONSTRUCTORES', Cliente::create(['nombre' => 'ACME CONSTRUCTORES', 'tipo_documento' => 'RUC', 'numero_documento' => '20100000002', 'estado' => 'activo'])->fresh()->nombre);
        $this->assertSame('Carlos Ruiz', Cliente::create(['nombre' => 'CARLOS RUIZ', 'tipo_documento' => 'RUC', 'numero_documento' => '10412345678', 'estado' => 'activo'])->fresh()->nombre);
        $this->assertSame('Pedro Gómez', $c->fresh()->contacto);
    }

    public function test_el_comando_de_normalizar_solo_cambia_con_aplicar(): void
    {
        $id = \DB::table('clientes')->insertGetId(['nombre' => 'ACME PERU', 'estado' => 'activo', 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('clientes:normalizar-nombres')->assertSuccessful();
        $this->assertSame('ACME PERU', \DB::table('clientes')->where('id', $id)->value('nombre'));
        $this->artisan('clientes:normalizar-nombres', ['--aplicar' => true])->assertSuccessful();
        $this->assertSame('Acme Peru', \DB::table('clientes')->where('id', $id)->value('nombre'));
    }

    // ── 5 y 6. Programas: equipo, distrito y provincia ───────────────────

    public function test_un_programa_guarda_equipo_distrito_y_provincia_y_el_equipo_lo_ve(): void
    {
        $jefe = $this->usuario(Role::OPERACIONES);
        $ayudante = $this->usuario(Role::OPERACIONES);
        $ajeno = $this->usuario(Role::OPERACIONES);

        $this->post(route('cronograma.store'), [
            'tipo' => 'instalacion', 'titulo' => 'Instalar torre', 'fecha' => today()->addDay()->toDateString(),
            'responsable_id' => $jefe->id, 'equipo' => [$ayudante->id, $jefe->id],
            'direccion' => 'Av. Perú 123', 'distrito' => 'Surco', 'provincia' => 'Lima',
        ] + $this->responsablesPrograma())->assertSessionHasNoErrors();

        $e = CronogramaEvento::firstOrFail();
        $this->assertSame('Surco', $e->distrito);
        $this->assertSame('Lima', $e->provincia);
        $this->assertSame('Av. Perú 123, Surco, Lima', $e->ubicacion);
        $this->assertSame([$ayudante->id], $e->equipo()->pluck('users.id')->all(), 'el responsable no entra en su propio equipo');

        $this->actingAs($ayudante)->get(route('cronograma.index', ['mes' => $e->fecha->format('Y-m')]))->assertOk()->assertSee('Instalar torre');
        $this->actingAs($ajeno)->get(route('cronograma.index', ['mes' => $e->fecha->format('Y-m')]))->assertOk()->assertDontSee('Instalar torre');
        $this->assertSame(1, $ayudante->notifications()->count(), 'el trabajador recibe aviso');

        // al editar se puede quitar al equipo
        $this->actingAs($this->admin)->put(route('cronograma.update', $e), ['tipo' => 'instalacion', 'titulo' => 'Instalar torre', 'fecha' => $e->fecha->toDateString(), 'responsable_id' => $jefe->id] + $this->responsablesPrograma())->assertSessionHasNoErrors();
        $this->assertSame(0, $e->equipo()->count());
    }

    // ── 7. Moneda en condiciones comerciales ─────────────────────────────

    public function test_las_condiciones_dicen_la_moneda_correcta(): void
    {
        $c = CondicionesCotizacion::class;
        $soles = $c::conCuenta($c::porDefecto('PEN'), 'PEN');
        $dolares = $c::conCuenta($c::porDefecto('PEN'), 'USD');
        $this->assertStringContainsString('Precios en soles (PEN) e incluyen IGV.', $soles);
        $this->assertStringContainsString('Precios en dólares (US$) e incluyen IGV.', $dolares);
        $this->assertStringNotContainsString('Precios en soles', $dolares);
        $this->assertSame('Pago a 30 días', $c::conCuenta('Pago a 30 días', 'USD'));
    }

    // ── 9. Orden de fotos ────────────────────────────────────────────────

    public function test_se_puede_cambiar_el_orden_de_las_fotos_de_una_variante(): void
    {
        [, $v] = $this->producto('KY-F-1');
        $ids = [];
        foreach ([1, 2, 3] as $n) {
            $ids[$n] = $v->imagenes()->create(['producto_id' => $v->producto_id, 'ruta' => "x/{$n}.jpg", 'orden' => $n, 'es_principal' => $n === 1])->id;
        }
        $this->postJson(route('inventario.productos.variantes.imagenes.orden', $v), ['ids' => [$ids[3], $ids[1], $ids[2]]])->assertOk();
        $this->assertSame([$ids[3], $ids[1], $ids[2]], $v->imagenes()->orderBy('orden')->pluck('id')->all());
        $this->assertSame([1, 2, 3], $v->imagenes()->orderBy('orden')->pluck('orden')->all());
        $this->assertSame($ids[3], $v->imagenes()->where('es_principal', true)->value('id'), 'la primera pasa a ser la principal');

        // fotos de otra variante: rechazado
        [, $otra] = $this->producto('KY-F-2');
        $ajena = $otra->imagenes()->create(['producto_id' => $otra->producto_id, 'ruta' => 'x/a.jpg', 'orden' => 1])->id;
        $this->postJson(route('inventario.productos.variantes.imagenes.orden', $v), ['ids' => [$ajena]])->assertStatus(422);
    }

    public function test_pegar_una_imagen_la_sube_y_responde_json(): void
    {
        Storage::fake('public');
        [, $v] = $this->producto('KY-F-3');
        $this->postJson(route('inventario.productos.variantes.imagenes.store', $v), ['imagenes' => [UploadedFile::fake()->image('pegada.png', 200, 200)]])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(1, $v->imagenes()->count());
        $r = $this->postJson(route('inventario.productos.variantes.imagenes.store', $v), ['imagenes' => [UploadedFile::fake()->image('otra.png', 200, 200)]])->assertOk();
        $this->assertCount(2, $r->json('imagenes'));
        $this->assertSame(\App\Models\ProductoImagen::MAX_POR_VARIANTE - 2, $r->json('cupo'));
        $this->get(route('inventario.productos.fotos', $v->producto_id))->assertOk()->assertSee('data-fotos-lista', false);
    }

    // ── 10. Rango de stock ───────────────────────────────────────────────

    public function test_filtrar_productos_por_rango_de_stock(): void
    {
        $this->producto('KY-S-2', 2);
        $this->producto('KY-S-5', 5);
        $this->producto('KY-S-9', 9);

        foreach ([[], ['vista' => 'variantes']] as $vista) {
            $this->get(route('inventario.productos.index', $vista + ['stock_min' => 3, 'stock_max' => 8]))->assertOk()
                ->assertSee('KY-S-5')->assertDontSee('KY-S-2')->assertDontSee('KY-S-9');
            $this->get(route('inventario.productos.index', $vista + ['stock_min' => 5]))->assertSee('KY-S-9')->assertDontSee('KY-S-2');
            $this->get(route('inventario.productos.index', $vista + ['stock_max' => 5]))->assertSee('KY-S-2')->assertDontSee('KY-S-9');
        }
        $this->get(route('inventario.productos.index'))->assertSee('name="stock_min"', false)->assertDontSee('name="precio_min"', false);
    }

    // ── Códigos solo para Administración ─────────────────────────────────

    public function test_solo_administracion_cambia_el_codigo_del_producto(): void
    {
        [$p] = $this->producto('KY-C-1');
        $logistica = $this->usuario(Role::LOGISTICA);
        $this->actingAs($logistica)->get(route('inventario.productos.edit', $p))->assertOk()->assertSee('readonly', false)->assertDontSee('regenerar_codigo');
        $this->actingAs($this->admin)->get(route('inventario.productos.edit', $p))->assertOk()->assertSee('regenerar_codigo', false);
    }

    // ── Perfil del Encargado de proyectos ────────────────────────────────

    public function test_el_encargado_de_proyectos_tiene_su_perfil_de_accesos(): void
    {
        $e = $this->usuario(Role::PROYECTOS);
        $this->actingAs($e);

        // Puede ver
        foreach (['cotizaciones.index', 'cotizaciones.create', 'notas-pedido.index', 'cotizaciones.ubicaciones.index', 'pedidos-internos.index', 'clientes.index', 'clientes.create',
                  'precios.index', 'precios.costos.index', 'cotizaciones.precios-proyecto.config', 'tipo-cambio.index', 'inventario.categorias.index', 'inventario.almacenes.index',
                  'inventario.productos.index', 'traslados.index', 'traslados.stock', 'cronograma.index', 'herramientas.index', 'rrhh.mi-asistencia', 'catalogos.index',
                  'catalogo.colores.index', 'catalogo.marcas.index', 'users.consulta', 'admin.empresa.consulta', 'admin.dashboard'] as $ruta) {
            $r = $this->get(route($ruta));
            if ($ruta === 'admin.dashboard') {
                $r->assertForbidden();
            } else {
                $this->assertContains($r->getStatusCode(), [200], "debe poder entrar a {$ruta} (dio {$r->getStatusCode()})");
            }
        }

        // No puede cambiar ni eliminar
        $this->post(route('tipo-cambio.store'), ['fecha' => today()->toDateString(), 'compra' => 3.7, 'venta' => 3.8])->assertForbidden();
        $this->get(route('inventario.categorias.create'))->assertForbidden();
        $this->get(route('catalogo.colores.create'))->assertForbidden();
        $this->post(route('catalogo.colores.store'), ['nombre' => 'X'])->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('admin.empresa.edit'))->assertForbidden();
        $this->get(route('traslados.create'))->assertForbidden();

        // Registra clientes pero no los edita ni elimina
        $c = Cliente::create(['nombre' => 'Cliente Uno', 'estado' => 'activo']);
        $this->get(route('clientes.edit', $c))->assertForbidden();
        $this->delete(route('clientes.destroy', $c))->assertForbidden();
    }

    public function test_el_encargado_de_proyectos_solo_ve_sus_cotizaciones(): void
    {
        $e = $this->usuario(Role::PROYECTOS);
        $cli = Cliente::create(['nombre' => 'Cliente Dos', 'estado' => 'activo']);
        $ajena = \App\Models\Cotizacion::forceCreate(['codigo' => 'COT-AJ', 'cliente_id' => $cli->id, 'user_id' => $this->admin->id, 'fecha' => today(), 'fecha_vencimiento' => today()->addDays(7), 'estado' => 'pendiente', 'subtotal' => 0, 'igv' => 0, 'total' => 0, 'almacen_id' => Almacen::create(['codigo' => 'ALM-X', 'nombre' => 'X', 'tipo' => 'deposito', 'estado' => 'activo'])->id]);
        $this->actingAs($e)->get(route('cotizaciones.show', $ajena))->assertForbidden();
        $this->actingAs($e)->post(route('cotizaciones.convertir', $ajena), ['tipo_comprobante' => 'nota_venta'])->assertForbidden();
    }

    public function test_el_menu_del_encargado_de_proyectos_sigue_su_perfil(): void
    {
        $e = $this->usuario(Role::PROYECTOS);
        $html = $this->actingAs($e)->get(route('proyectos.dashboard'))->assertOk()->getContent();
        foreach (['Notas de pedido', 'Pisos y ambientes', 'Pedidos internos', 'Precios de proyecto', 'Tipo de cambio', 'Locales y stock', 'Cronograma', 'Herramientas', 'Mi asistencia', 'Usuarios (consulta)'] as $t) {
            $this->assertStringContainsString($t, $html, "falta {$t} en el menú");
        }
    }

    public function test_solo_el_encargado_de_proyectos_recibe_el_ocultador_de_acciones_de_consulta(): void
    {
        $this->actingAs($this->usuario(Role::PROYECTOS))->get(route('precios.index'))->assertOk()->assertSee('data-solo-consulta', false);
        $this->actingAs($this->admin)->get(route('precios.index'))->assertOk()->assertDontSee('data-solo-consulta', false);
    }

    public function test_el_programa_acepta_varios_trabajadores_y_otros_que_no_estan_en_el_sistema(): void
    {
        $jefe = $this->usuario(Role::OPERACIONES);
        $a = $this->usuario(Role::OPERACIONES);
        $b = $this->usuario(Role::LOGISTICA);
        $this->post(route('cronograma.store'), ['tipo' => 'instalacion', 'titulo' => 'Con externos', 'fecha' => today()->addDay()->toDateString(), 'responsable_id' => $jefe->id,
            'equipo' => [$a->id, $b->id], 'equipo_otros' => ['pedro  gómez', 'PEDRO GÓMEZ', 'maría luna']] + $this->responsablesPrograma())->assertSessionHasNoErrors();
        $e = CronogramaEvento::firstOrFail();
        $this->assertCount(2, $e->equipo);
        $this->assertSame(['Pedro Gómez', 'María Luna'], $e->equipo_otros);
        $this->get(route('cronograma.edit', $e))->assertOk()->assertSee('Otro (no está en el sistema)')->assertSee('Pedro G');
    }

    public function test_el_filtro_de_clientes_con_datos_por_completar(): void
    {
        Cliente::create(['nombre' => 'Completo Uno', 'tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'telefono' => '999', 'estado' => 'activo']);
        Cliente::create(['nombre' => 'Sin Documento Dos', 'telefono' => '999', 'estado' => 'activo']);
        Cliente::create(['nombre' => 'Sin Contacto Tres', 'tipo_documento' => 'DNI', 'numero_documento' => '87654321', 'estado' => 'activo']);
        $this->get(route('clientes.index', ['incompletos' => 1, 'base' => 'completa']))->assertOk()->assertSee('Sin Documento Dos')->assertSee('Sin Contacto Tres')->assertDontSee('Completo Uno');
    }

    public function test_cada_programa_exige_un_responsable_de_cada_area(): void
    {
        $operativo = $this->usuario(Role::OPERACIONES);
        $comercial = $this->usuario(Role::PROYECTOS);
        $base = ['tipo' => 'instalacion', 'titulo' => 'Dos responsables', 'fecha' => today()->addDay()->toDateString()];

        $this->post(route('cronograma.store'), $base)->assertSessionHasErrors(['responsable_id', 'responsable_comercial_id']);
        $this->post(route('cronograma.store'), $base + ['responsable_id' => $operativo->id])->assertSessionHasErrors('responsable_comercial_id');
        // cada lista solo admite gente de su área
        $this->post(route('cronograma.store'), $base + ['responsable_id' => $comercial->id, 'responsable_comercial_id' => $operativo->id])
            ->assertSessionHasErrors(['responsable_id', 'responsable_comercial_id']);
        $this->assertSame(0, CronogramaEvento::count());

        $this->post(route('cronograma.store'), $base + ['responsable_id' => $operativo->id, 'responsable_comercial_id' => $comercial->id])->assertSessionHasNoErrors();
        $e = CronogramaEvento::firstOrFail();
        $this->assertSame($comercial->id, $e->responsable_comercial_id);
        $this->assertSame(1, $operativo->notifications()->count());
        $this->assertSame(1, $comercial->notifications()->count());
        $this->actingAs($comercial)->get(route('cronograma.index', ['mes' => $e->fecha->format('Y-m')]))->assertOk()->assertSee('Dos responsables');
        $this->post(route('cronograma.realizar', $e))->assertSessionHas('success');
    }
}
