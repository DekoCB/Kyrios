<?php

namespace Tests\Feature;

use App\Models\Almacen;
use App\Models\CajaChica;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\CronogramaEvento;
use App\Models\CronogramaOpcion;
use App\Models\Producto;
use App\Models\ProductoVariante;
use App\Models\Role;
use App\Models\StockAlmacen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Stock total al cotizar, proforma en soles/dólares, caja chica reabrible y con encargado, módulo de programas y datos confirmados. */
class CambiosDiciembre16Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario(Role::ADMINISTRACION);
        $this->actingAs($this->admin);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        return User::factory()->create($extra + ['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    // ── 1. Stock al cotizar ──────────────────────────────────────────────

    public function test_buscar_productos_al_cotizar_muestra_el_stock_del_almacen_y_el_total(): void
    {
        $categoria = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $principal = Almacen::create(['codigo' => 'ALM-P', 'nombre' => 'Principal', 'tipo' => 'deposito', 'estado' => 'activo']);
        $sala = Almacen::create(['codigo' => 'ALM-S6', 'nombre' => 'Sala 6', 'tipo' => 'deposito', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-ZZ-1', 'nombre' => 'Aplique Zeta', 'categoria_id' => $categoria->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 100, 'estado' => 'activo']);
        $v = ProductoVariante::create(['producto_id' => $p->id, 'sku' => 'KY-ZZ-1', 'codigo_kyrios' => 'KY-ZZ-1', 'stock_actual' => 7, 'estado' => 'activo']);
        StockAlmacen::fila($p->id, $sala->id, $v->id)->update(['cantidad' => 7]);

        $r = $this->getJson(route('cotizaciones.productos', ['q' => 'Zeta', 'almacen_id' => $principal->id]))->assertOk();
        $this->assertSame(0, $r->json('0.stock'));
        $this->assertSame(7, $r->json('0.stock_total'));
    }

    // ── 2. Proforma: símbolo y cuenta según la moneda ────────────────────

    public function test_proforma_en_dolares_lleva_el_simbolo_y_la_cuenta_en_dolares(): void
    {
        $html = $this->htmlProforma(true);
        $this->assertStringContainsString('US$ ', $html);
        $this->assertStringContainsString('2003007861610', $html);
    }

    public function test_proforma_en_soles_trae_la_cuenta_interbank_en_soles(): void
    {
        $html = $this->htmlProforma(false);
        $this->assertStringContainsString('S/ 2003007861603', $html);
        $this->assertStringNotContainsString('INTERBANK US$ 2003007861610', $html);
    }

    private function htmlProforma(bool $dolares): string
    {
        $cliente = Cliente::create(['nombre' => 'Cliente Demo', 'tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'estado' => 'activo']);

        return view('pdf.proforma', [
            'doc' => (object) ['numero' => 'P-1', 'fecha' => now(), 'cliente' => $cliente, 'referencia' => 'X', 'asesor' => 'Ana', 'formato' => 'simple', 'detalles' => collect(), 'notas' => null],
            'enDolares' => $dolares, 'tc' => 3.75, 'empresa' => (new \App\Models\Empresa())->forceFill(['web' => 'www.kyrios.com.pe']),
        ])->render();
    }

    public function test_condiciones_muestran_solo_la_cuenta_de_la_moneda_elegida(): void
    {
        $c = \App\Support\CondicionesCotizacion::class;
        $soles = $c::conCuenta(config('kyrios.cotizacion.condiciones'), 'PEN');
        $dolares = $c::conCuenta(config('kyrios.cotizacion.condiciones'), 'USD');
        $this->assertStringContainsString('2003007861603', $soles);
        $this->assertStringNotContainsString('2003007861610', $soles);
        $this->assertStringContainsString('2003007861610', $dolares);
        $this->assertStringNotContainsString('2003007861603', $dolares);
        // Un texto personalizado no se toca, y el viejo sin cuenta la recibe
        $this->assertSame('Pago a 30 días', $c::conCuenta('Pago a 30 días', 'USD'));
        $this->assertStringContainsString('2003007861610', $c::conCuenta($c::BASE, 'USD'));
        $this->assertContains($dolares, $c::defectos());
    }

    // ── 3. Caja chica ────────────────────────────────────────────────────

    public function test_una_caja_cerrada_se_puede_reactivar(): void
    {
        $tecnico = $this->usuario(Role::OPERACIONES);
        $this->post(route('caja-chica.store'), ['tipo' => 'asignada', 'nombre' => 'Caja técnico', 'responsable_id' => $tecnico->id, 'monto_inicial' => 100])->assertRedirect();
        $caja = CajaChica::firstOrFail();
        $this->assertSame($tecnico->id, $caja->responsable_id);

        $this->post(route('caja-chica.cerrar', $caja));
        $this->assertSame('cerrada', $caja->fresh()->estado);
        $this->get(route('caja-chica.show', $caja))->assertSee('Reactivar caja');

        // Solo Administración la reabre
        $this->actingAs($tecnico)->post(route('caja-chica.reabrir', $caja))->assertForbidden();
        $this->actingAs($this->admin)->post(route('caja-chica.reabrir', $caja))->assertRedirect();
        $this->assertSame('activa', $caja->fresh()->estado);
        $this->assertNull($caja->fresh()->cerrada_en);
    }

    public function test_la_caja_asignada_la_ve_solo_el_usuario_elegido(): void
    {
        $uno = $this->usuario(Role::OPERACIONES);
        $otro = $this->usuario(Role::OPERACIONES);
        $this->post(route('caja-chica.store'), ['tipo' => 'asignada', 'nombre' => 'Caja de uno', 'responsable_id' => $uno->id]);
        $caja = CajaChica::firstOrFail();

        $this->actingAs($uno)->get(route('caja-chica.show', $caja))->assertOk();
        $this->actingAs($otro)->get(route('caja-chica.show', $caja))->assertForbidden();
        $this->actingAs($this->admin)->get(route('caja-chica.create'))->assertOk()->assertSee('Primero elija el rol');
    }

    // ── 4-7. Programas ───────────────────────────────────────────────────

    public function test_los_tipos_de_programa_vienen_con_sus_colores_y_se_administran(): void
    {
        $this->assertSame(['instalacion', 'entrega', 'mantenimiento', 'tarea'], CronogramaOpcion::deGrupo('tipo')->pluck('clave')->all());
        $this->assertSame('#9DC3E6', CronogramaOpcion::colores()['instalacion']);

        $this->post(route('cronograma.opciones.store'), ['grupo' => 'tipo', 'nombre' => 'Capacitación', 'color' => '#aabbcc'])->assertRedirect();
        $nuevo = CronogramaOpcion::where('nombre', 'Capacitación')->firstOrFail();
        $this->assertSame('#aabbcc', $nuevo->color);

        // Se puede usar al programar y, mientras se use, no se borra
        $this->post(route('cronograma.store'), ['tipo' => $nuevo->clave, 'titulo' => 'Curso de iluminación', 'fecha' => today()->addDay()->toDateString()] + $this->responsablesPrograma())->assertRedirect();
        $this->delete(route('cronograma.opciones.destroy', $nuevo))->assertRedirect()->assertSessionHas('error');
        $this->assertTrue(CronogramaOpcion::whereKey($nuevo->id)->exists());

        $sin = CronogramaOpcion::create(['grupo' => 'tipo', 'clave' => 'otro_x', 'nombre' => 'Sin uso', 'color' => '#111111', 'orden' => 9, 'activo' => true]);
        $this->delete(route('cronograma.opciones.destroy', $sin))->assertSessionHas('success');
        $this->assertFalse(CronogramaOpcion::whereKey($sin->id)->exists());

        // Un tipo desactivado ya no se acepta para programar
        $this->put(route('cronograma.opciones.update', $nuevo), ['nombre' => 'Capacitación', 'color' => '#aabbcc']);
        $this->post(route('cronograma.store'), ['tipo' => $nuevo->clave, 'titulo' => 'Otro curso', 'fecha' => today()->toDateString()] + $this->responsablesPrograma())->assertSessionHasErrors('tipo');
    }

    public function test_las_relaciones_son_venta_auspicio_consignacion_y_donacion(): void
    {
        $this->assertSame(['Venta relacionada', 'Auspicio', 'Consignación', 'Donación'], CronogramaOpcion::deGrupo('origen')->pluck('nombre')->all());

        $this->post(route('cronograma.store'), ['tipo' => 'entrega', 'origen' => 'auspicio', 'titulo' => 'Entrega auspicio', 'fecha' => today()->toDateString()] + $this->responsablesPrograma())->assertRedirect();
        $this->assertSame('auspicio', CronogramaEvento::firstOrFail()->origen);
        $this->post(route('cronograma.store'), ['tipo' => 'entrega', 'origen' => 'inexistente', 'titulo' => 'Mala', 'fecha' => today()->toDateString()] + $this->responsablesPrograma())->assertSessionHasErrors('origen');
    }

    public function test_el_programa_tiene_hora_de_inicio_y_fin(): void
    {
        $this->post(route('cronograma.store'), ['tipo' => 'instalacion', 'titulo' => 'Con horario', 'fecha' => today()->addDay()->toDateString(), 'hora' => '09:00', 'hora_fin' => '11:30'] + $this->responsablesPrograma())->assertRedirect();
        $e = CronogramaEvento::firstOrFail();
        $this->assertSame('09:00 – 11:30', $e->horario);

        $this->post(route('cronograma.store'), ['tipo' => 'instalacion', 'titulo' => 'Mal horario', 'fecha' => today()->toDateString(), 'hora' => '10:00', 'hora_fin' => '09:00'] + $this->responsablesPrograma())->assertSessionHasErrors('hora_fin');
    }

    public function test_un_programa_se_reagenda_a_otro_dia_y_avisa_al_responsable(): void
    {
        $tecnico = $this->usuario(Role::OPERACIONES);
        $this->post(route('cronograma.store'), ['tipo' => 'instalacion', 'titulo' => 'Instalar', 'fecha' => today()->addDay()->toDateString(), 'hora' => '09:00', 'responsable_id' => $tecnico->id] + $this->responsablesPrograma());
        $e = CronogramaEvento::firstOrFail();
        $nueva = today()->addDays(5);

        $this->post(route('cronograma.reagendar', $e), ['fecha' => $nueva->toDateString(), 'hora' => '14:00', 'hora_fin' => '16:00', 'motivo' => 'Lluvia'])->assertRedirect();
        $e->refresh();
        $this->assertSame($nueva->toDateString(), $e->fecha->toDateString());
        $this->assertSame(today()->addDay()->toDateString(), $e->fecha_original->toDateString());
        $this->assertSame(1, $e->reagendaciones);
        $this->assertSame('14:00 – 16:00', $e->horario);
        $this->assertSame('programado', $e->estado);

        // El responsable también puede reagendar lo suyo; no una fecha pasada
        $this->actingAs($tecnico)->post(route('cronograma.reagendar', $e), ['fecha' => today()->subDay()->toDateString()])->assertSessionHasErrors('fecha');
        $this->post(route('cronograma.reagendar', $e), ['fecha' => today()->addDays(8)->toDateString()])->assertRedirect();
        $this->assertSame(2, $e->fresh()->reagendaciones);
        // Quien no es responsable ni programa, no
        $otro = $this->usuario(Role::OPERACIONES);
        $this->actingAs($otro)->post(route('cronograma.reagendar', $e), ['fecha' => today()->addDays(9)->toDateString()])->assertForbidden();
    }

    public function test_el_calendario_de_programas_muestra_el_detalle_y_la_leyenda(): void
    {
        $c = Cliente::create(['nombre' => 'Hotel Sol', 'tipo_documento' => 'RUC', 'numero_documento' => '20123456789', 'estado' => 'activo']);
        $this->post(route('cronograma.store'), ['tipo' => 'mantenimiento', 'titulo' => 'Revisión en almacén', 'fecha' => today()->toDateString(), 'hora' => '08:00', 'hora_fin' => '10:00', 'cliente_id' => $c->id] + $this->responsablesPrograma());

        $this->get(route('cronograma.index'))->assertOk()
            ->assertSee('data-leyenda', false)->assertSee('Mantenimiento o servicios a clientes en almacén')
            ->assertSee('08:00 – 10:00')->assertSee('Hotel Sol')->assertSee('data-detalle-programa', false);
    }

    public function test_el_formulario_de_programa_busca_clientes_y_elige_responsable_por_rol(): void
    {
        Cliente::create(['nombre' => 'Constructora Andina', 'tipo_documento' => 'RUC', 'numero_documento' => '20999999999', 'estado' => 'activo']);
        $this->getJson(route('cronograma.clientes', ['q' => 'Andina']))->assertOk()->assertJsonFragment(['nombre' => 'Constructora Andina']);
        $this->get(route('cronograma.create'))->assertOk()->assertSee('Primero elija el rol')->assertSee('Hora de fin')->assertSee('Relación');
        $this->actingAs($this->usuario(Role::OPERACIONES))->getJson(route('cronograma.clientes', ['q' => 'Andina']))->assertForbidden();
    }

    // ── 9. Datos confirmados a mano ──────────────────────────────────────

    public function test_un_dato_pendiente_se_confirma_a_mano_en_dos_pasos(): void
    {
        $categoria = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-C-1', 'nombre' => 'Sin SUNAT', 'categoria_id' => $categoria->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 100, 'estado' => 'activo']);

        $abiertos = fn () => collect(\App\Support\RevisionProducto::resumen(\App\Support\RevisionProducto::pendientes($p->fresh(), true))['sugeridos'])->pluck('clave');
        $this->assertContains('sunat', $abiertos());
        $this->get(route('inventario.productos.show', $p))->assertSee('data-validar-producto', false);

        // Sin la segunda confirmación no se guarda
        $this->post(route('inventario.productos.confirmar-dato', $p), ['clave' => '_todo', 'accion' => 'confirmar'])->assertSessionHas('error');
        $this->assertContains('sunat', $abiertos());

        $this->post(route('inventario.productos.confirmar-dato', $p), ['clave' => '_todo', 'accion' => 'confirmar', 'confirmo' => 1])->assertSessionHas('success');
        $this->assertNotContains('sunat', $abiertos());
        $this->get(route('inventario.productos.show', $p))->assertSee('data-datos-confirmados', false)->assertSee($this->admin->name);

        // Se puede volver a dejar pendiente
        $this->post(route('inventario.productos.confirmar-dato', $p), ['clave' => '_todo', 'accion' => 'retirar']);
        $this->assertContains('sunat', $abiertos());

        // Quien no completa productos no puede confirmar
        $this->actingAs($this->usuario(Role::VENTAS))->post(route('inventario.productos.confirmar-dato', $p), ['clave' => '_todo', 'accion' => 'confirmar', 'confirmo' => 1])->assertForbidden();
    }

    public function test_un_dato_que_falta_confirmado_saca_al_producto_de_incompletos(): void
    {
        $categoria = Categoria::create(['codigo' => 'CAT-LU', 'nombre' => 'Luminaria', 'estado' => 'activo']);
        $p = Producto::create(['codigo' => 'KY-C-2', 'nombre' => 'Sin marca', 'categoria_id' => $categoria->id, 'tipo_inventario' => 'cantidad', 'stock_maximo' => 100, 'estado' => 'activo']);
        \Illuminate\Support\Facades\Cache::forget('productos.ids_incompletos');
        $this->assertContains($p->id, \App\Support\RevisionProducto::idsIncompletos());

        foreach (\App\Support\RevisionProducto::clavesConfirmables($p) as $clave) {
            $this->post(route('inventario.productos.confirmar-dato', $p), ['clave' => $clave, 'accion' => 'confirmar', 'confirmo' => 1]);
        }
        $this->assertNotContains($p->id, \App\Support\RevisionProducto::idsIncompletos());
    }
}
