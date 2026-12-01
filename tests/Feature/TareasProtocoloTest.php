<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CronogramaEvento;
use App\Models\Role;
use App\Models\Tarea;
use App\Models\TareaEtiqueta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tareas del día según el protocolo: etiquetas, fechas y recordatorios, tiempos, checklist por grupos, cronograma y cambio de día. */
class TareasProtocoloTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $valeria;
    private User $mafer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario('Administración', 'Daniel Admin');
        $this->valeria = $this->usuario('Operaciones', 'Valeria Soto');
        $this->mafer = $this->usuario('Ventas', 'Mafer Quispe');
    }

    private function usuario(string $rol, string $nombre): User
    {
        return User::factory()->create(['name' => $nombre, 'role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function crear(User $para, string $titulo = 'Desarrollo de propuesta', array $extra = []): Tarea
    {
        return Tarea::create($extra + ['titulo' => $titulo, 'asignado_a' => $para->id, 'creado_por' => $para->id, 'fecha' => today(), 'prioridad' => 'media', 'estado' => 'pendiente']);
    }

    private function actualizar(Tarea $t, array $datos)
    {
        return $this->patchJson(route('tareas.update', $t), $datos);
    }

    // ── Etiquetas ─────────────────────────────────────────────────────────

    public function test_vienen_las_etiquetas_del_protocolo(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Proyectos', 'Clientes', 'Visita a obra', 'Reunión con cliente', 'Reunión interna', 'Apoyo externo', 'Sistema de gestión'],
            TareaEtiqueta::pluck('nombre')->all()
        );
    }

    public function test_cualquiera_crea_una_etiqueta_nueva_y_no_se_repite_el_nombre(): void
    {
        $this->actingAs($this->valeria);

        $this->postJson(route('tareas.etiquetas.store'), ['nombre' => 'Capacitación', 'color' => 'turquesa'])->assertCreated()->assertJsonPath('etiqueta.nombre', 'Capacitación');
        $this->postJson(route('tareas.etiquetas.store'), ['nombre' => 'Capacitación', 'color' => 'rojo'])->assertUnprocessable();
        $this->postJson(route('tareas.etiquetas.store'), ['nombre' => 'Otra', 'color' => 'fucsia'])->assertUnprocessable();
    }

    public function test_solo_administracion_cambia_o_elimina_etiquetas(): void
    {
        $e = TareaEtiqueta::first();

        $this->actingAs($this->valeria)->patchJson(route('tareas.etiquetas.update', $e), ['nombre' => 'X'])->assertForbidden();
        $this->deleteJson(route('tareas.etiquetas.destroy', $e))->assertForbidden();

        $this->actingAs($this->admin)->patchJson(route('tareas.etiquetas.update', $e), ['nombre' => 'Renombrada', 'color' => 'gris'])->assertOk()->assertJsonPath('etiqueta.nombre', 'Renombrada');
        $this->deleteJson(route('tareas.etiquetas.destroy', $e))->assertOk();
        $this->assertNull(TareaEtiqueta::find($e->id));
    }

    public function test_una_tarea_lleva_varias_etiquetas_y_al_borrar_la_etiqueta_se_quita_de_las_tareas(): void
    {
        $t = $this->crear($this->valeria);
        $a = TareaEtiqueta::where('nombre', 'Proyectos')->first();
        $b = TareaEtiqueta::where('nombre', 'Clientes')->first();
        $this->actingAs($this->valeria);

        $r = $this->actualizar($t, ['etiquetas' => [$a->id, $b->id]])->assertOk();
        $this->assertCount(2, $r->json('tarea.etiquetas'));

        $this->actualizar($t, ['etiquetas' => [$b->id]]);
        $this->assertSame([$b->id], $t->etiquetas()->pluck('tarea_etiquetas.id')->all());

        $this->actualizar($t, ['etiquetas' => [9999]])->assertUnprocessable();

        $this->actingAs($this->admin)->deleteJson(route('tareas.etiquetas.destroy', $b));
        $this->assertCount(0, $t->fresh()->etiquetas);
    }

    // ── Fechas y recordatorios ────────────────────────────────────────────

    public function test_fecha_de_inicio_vencimiento_periodico_y_recordatorio(): void
    {
        $t = $this->crear($this->valeria);
        $this->actingAs($this->valeria);

        $vence = now()->addDays(5)->format('Y-m-d\TH:i');
        $r = $this->actualizar($t, ['fecha_inicio' => today()->toDateString(), 'vence_en' => $vence, 'repetir' => 'semanal', 'recordar_min' => 1440])->assertOk();

        $r->assertJsonPath('tarea.vence_en', $vence)->assertJsonPath('tarea.repetir', 'semanal')->assertJsonPath('tarea.recordar_min', 1440);
        $this->actualizar($t, ['repetir' => 'cada_rato'])->assertUnprocessable();
        $this->actualizar($t, ['recordar_min' => 7])->assertUnprocessable();
    }

    public function test_sin_fecha_de_vencimiento_no_hay_recordatorio(): void
    {
        $t = $this->crear($this->valeria, 'Con aviso', ['vence_en' => now()->addDay(), 'recordar_min' => 60]);
        $this->actingAs($this->valeria);

        $this->actualizar($t, ['vence_en' => null])->assertJsonPath('tarea.vence_en', null)->assertJsonPath('tarea.recordar_min', null);
    }

    public function test_estado_del_vencimiento(): void
    {
        $vencida = $this->crear($this->valeria, 'v', ['vence_en' => now()->subHour()]);
        $hoy = $this->crear($this->valeria, 'h', ['vence_en' => now()->endOfDay()->subMinute()]);
        $aviso = $this->crear($this->valeria, 'a', ['vence_en' => now()->addDays(2)->setTime(12, 0), 'recordar_min' => 5000]);
        $lejos = $this->crear($this->valeria, 'l', ['vence_en' => now()->addDays(20), 'recordar_min' => 1440]);
        $hecha = $this->crear($this->valeria, 'x', ['vence_en' => now()->subDay(), 'estado' => 'hecha']);
        $sin = $this->crear($this->valeria, 's');

        $this->assertSame('vencida', $vencida->vence_estado);
        $this->assertSame('hoy', $hoy->vence_estado);
        $this->assertSame('recordatorio', $aviso->vence_estado);
        $this->assertNull($lejos->vence_estado);
        $this->assertNull($hecha->vence_estado, 'una tarea hecha ya no vence');
        $this->assertNull($sin->vence_estado);
    }

    public function test_el_dashboard_avisa_de_los_vencimientos(): void
    {
        $this->crear($this->valeria, 'Entregar planos', ['vence_en' => now()->subHours(3)]);
        $this->crear($this->valeria, 'Tarea tranquila', ['vence_en' => now()->addDays(30)]);

        $html = $this->actingAs($this->valeria)->get(route('operaciones.dashboard'))->assertOk()->assertSee('data-tareas-por-vencer', false)->getContent();
        preg_match('/data-tareas-por-vencer.*?<\/ul>/s', $html, $bloque);
        $this->assertStringContainsString('Entregar planos', $bloque[0]);
        $this->assertStringNotContainsString('Tarea tranquila', $bloque[0], 'la que vence en un mes no es un aviso (aunque sí sale en Mis tareas)');
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Entregar planos')->assertSee('Valeria Soto');
        $this->actingAs($this->usuario('Logística', 'Sin Vencimientos'))->get(route('logistica.dashboard'))->assertOk()->assertDontSee('data-tareas-por-vencer', false);
    }

    // ── Tiempos ───────────────────────────────────────────────────────────

    public function test_tiempos_estimados_y_empleado(): void
    {
        $t = $this->crear($this->valeria);
        $this->actingAs($this->valeria);

        $r = $this->actualizar($t, ['horas_total' => 50, 'horas_dia' => 5, 'horas_empleadas' => 6])->assertOk();

        $r->assertJsonPath('tarea.horas_total', 50)->assertJsonPath('tarea.horas_dia', 5)->assertJsonPath('tarea.horas_empleadas', 6);
        $this->actualizar($t, ['horas_dia' => 30])->assertUnprocessable();
        $this->actualizar($t, ['horas_total' => -1])->assertUnprocessable();
        $this->actualizar($t, ['horas_empleadas' => null])->assertJsonPath('tarea.horas_empleadas', 0);
    }

    public function test_el_tablero_trae_la_jornada_de_cada_persona(): void
    {
        \App\Models\Empleado::create(['user_id' => $this->valeria->id, 'nombres' => 'Valeria', 'apellidos' => 'Soto', 'dni' => '12345678', 'cargo' => 'Operaciones', 'tipo_contrato' => 'indefinido',
            'fecha_ingreso' => '2025-01-10', 'hora_entrada' => '08:00:00', 'hora_salida' => '18:00:00', 'estado' => 'activo', 'horas_jornada' => 6]);

        $personas = $this->actingAs($this->admin)->get(route('tareas.index'))->assertOk()->viewData('personas');

        $this->assertSame(6.0, collect($personas)->firstWhere('id', $this->valeria->id)['jornada']);
        $this->assertSame(8.0, collect($personas)->firstWhere('id', $this->mafer->id)['jornada'], 'sin ficha: jornada de 8 horas');
    }

    // ── Cronograma ────────────────────────────────────────────────────────

    private function evento(): CronogramaEvento
    {
        return CronogramaEvento::create(['tipo' => 'instalacion', 'titulo' => 'Instalación Casa Miraflores', 'fecha' => today()->addDays(3), 'estado' => 'programado']);
    }

    public function test_vincular_una_tarea_con_una_actividad_del_cronograma(): void
    {
        $evento = $this->evento();
        $t = $this->crear($this->valeria);
        $this->actingAs($this->valeria);

        $this->actualizar($t, ['cronograma_evento_id' => $evento->id])->assertOk()->assertJsonPath('tarea.evento.titulo', 'Instalación Casa Miraflores');
        $this->assertSame($evento->id, $t->fresh()->cronograma_evento_id);

        $this->actualizar($t, ['cronograma_evento_id' => null])->assertJsonPath('tarea.evento', null);
        $this->actualizar($t, ['cronograma_evento_id' => 9999])->assertUnprocessable();
    }

    public function test_quien_no_ve_el_cronograma_no_puede_vincular(): void
    {
        $evento = $this->evento();
        $t = $this->crear($this->mafer);

        $this->actingAs($this->mafer)->patchJson(route('tareas.update', $t), ['cronograma_evento_id' => $evento->id])->assertForbidden();
        $this->assertSame([], $this->get(route('tareas.index'))->viewData('eventos'));
    }

    public function test_el_cronograma_muestra_las_tareas_vinculadas(): void
    {
        $evento = $this->evento();
        $this->crear($this->valeria, 'Preparar el material de la instalación', ['cronograma_evento_id' => $evento->id]);

        $this->actingAs($this->admin)->get(route('cronograma.index', ['vista' => 'lista']))->assertOk()->assertSee('Preparar el material de la instalación');
    }

    public function test_al_eliminar_la_actividad_la_tarea_se_conserva(): void
    {
        $evento = $this->evento();
        $t = $this->crear($this->valeria, 'Tarea', ['cronograma_evento_id' => $evento->id]);

        $evento->delete();

        $this->assertNull($t->fresh()->cronograma_evento_id);
    }

    // ── Checklist por grupos ──────────────────────────────────────────────

    public function test_grupos_con_sus_pasos_y_fecha(): void
    {
        $t = $this->crear($this->valeria);
        $this->actingAs($this->valeria);

        $g = $this->postJson(route('tareas.grupos.store', $t), ['titulo' => 'Stock de luminarias decorativas', 'fecha' => today()->toDateString()])->assertCreated()->json('tarea.grupos.0.id');
        $this->postJson(route('tareas.items.store', $t), ['texto' => 'Consultar el precio de cada luminaria', 'grupo_id' => $g])->assertCreated();
        $this->postJson(route('tareas.items.store', $t), ['texto' => 'Un paso suelto'])->assertCreated();

        $r = $this->patchJson(route('tareas.grupos.update', $g), ['titulo' => 'Stock decorativas', 'fecha' => today()->addDay()->toDateString()])->assertOk();
        $r->assertJsonPath('tarea.grupos.0.titulo', 'Stock decorativas')->assertJsonPath('tarea.grupos.0.fecha', today()->addDay()->toDateString());
        $this->assertSame($g, collect($r->json('tarea.items'))->firstWhere('texto', 'Consultar el precio de cada luminaria')['grupo_id']);
        $this->assertNull(collect($r->json('tarea.items'))->firstWhere('texto', 'Un paso suelto')['grupo_id']);
    }

    public function test_un_paso_no_va_a_un_grupo_de_otra_tarea(): void
    {
        $t = $this->crear($this->valeria);
        $otra = $this->crear($this->valeria, 'Otra');
        $g = $otra->grupos()->create(['titulo' => 'Ajeno']);
        $this->actingAs($this->valeria);

        $this->postJson(route('tareas.items.store', $t), ['texto' => 'Paso', 'grupo_id' => $g->id])->assertUnprocessable();
        $this->assertSame(0, $t->items()->count());
    }

    public function test_al_quitar_un_grupo_sus_pasos_pasan_a_los_generales(): void
    {
        $t = $this->crear($this->valeria);
        $g = $t->grupos()->create(['titulo' => 'Grupo']);
        $t->items()->create(['texto' => 'Paso del grupo', 'grupo_id' => $g->id]);
        $this->actingAs($this->valeria);

        $r = $this->deleteJson(route('tareas.grupos.destroy', $g))->assertOk();

        $this->assertCount(0, $r->json('tarea.grupos'));
        $this->assertNull($r->json('tarea.items.0.grupo_id'));
        $this->assertSame('Paso del grupo', $r->json('tarea.items.0.texto'));
    }

    public function test_nadie_toca_los_grupos_de_otra_persona(): void
    {
        $t = $this->crear($this->valeria);
        $g = $t->grupos()->create(['titulo' => 'De Valeria']);

        $this->actingAs($this->mafer)->postJson(route('tareas.grupos.store', $t), ['titulo' => 'Intruso'])->assertForbidden();
        $this->patchJson(route('tareas.grupos.update', $g), ['titulo' => 'Cambio'])->assertForbidden();
        $this->deleteJson(route('tareas.grupos.destroy', $g))->assertForbidden();
        $this->actingAs($this->admin)->patchJson(route('tareas.grupos.update', $g), ['titulo' => 'Admin'])->assertOk();
    }

    // ── Tareas periódicas ─────────────────────────────────────────────────

    /** @dataProvider periodos */
    public function test_al_terminar_una_tarea_periodica_se_crea_la_siguiente(string $repetir, string $esperada): void
    {
        $base = now()->setDate(2026, 1, 31)->setTime(9, 0);
        $t = $this->crear($this->valeria, 'Informe', ['fecha' => $base->toDateString(), 'vence_en' => $base, 'repetir' => $repetir, 'recordar_min' => 60, 'horas_dia' => null, 'horas_estimadas_dia' => 2]);
        $et = TareaEtiqueta::first();
        $t->etiquetas()->attach($et->id);
        $g = $t->grupos()->create(['titulo' => 'Grupo', 'fecha' => $base->toDateString()]);
        $t->items()->create(['texto' => 'Paso 1', 'grupo_id' => $g->id, 'hecho' => true]);
        $this->actingAs($this->valeria);

        $this->actualizar($t, ['estado' => 'hecha'])->assertOk();

        $sig = Tarea::where('titulo', 'Informe')->where('id', '!=', $t->id)->first();
        $this->assertNotNull($sig);
        $this->assertSame($esperada, $sig->fecha->toDateString());
        $this->assertSame($esperada, $sig->vence_en->toDateString());
        $this->assertSame('pendiente', $sig->estado);
        $this->assertSame(60, $sig->recordar_min);
        $this->assertSame($repetir, $sig->repetir);
        $this->assertSame([$et->id], $sig->etiquetas()->pluck('tarea_etiquetas.id')->all());
        $this->assertSame(1, $sig->grupos()->count());
        $this->assertFalse((bool) $sig->items()->first()->hecho, 'los pasos se repiten sin marcar');
    }

    public static function periodos(): array
    {
        return ['diaria' => ['diaria', '2026-02-01'], 'semanal' => ['semanal', '2026-02-07'], 'mensual (fin de mes)' => ['mensual', '2026-02-28']];
    }

    public function test_la_siguiente_se_crea_una_sola_vez_aunque_se_reabra(): void
    {
        $t = $this->crear($this->valeria, 'Reporte', ['repetir' => 'diaria']);
        $this->actingAs($this->valeria);

        $this->actualizar($t, ['estado' => 'hecha']);
        $this->actualizar($t, ['estado' => 'pendiente']);
        $this->actualizar($t, ['estado' => 'hecha']);

        $this->assertSame(2, Tarea::where('titulo', 'Reporte')->count());
    }

    public function test_sin_periodo_no_se_crea_nada_y_terminar_por_pasos_tambien_repite(): void
    {
        $sola = $this->crear($this->valeria, 'Única');
        $this->actingAs($this->valeria);
        $this->actualizar($sola, ['estado' => 'hecha']);
        $this->assertSame(1, Tarea::where('titulo', 'Única')->count());

        $t = $this->crear($this->valeria, 'Por pasos', ['repetir' => 'semanal']);
        $paso = $this->postJson(route('tareas.items.store', $t), ['texto' => 'Único paso'])->json('tarea.items.0.id');
        $this->patchJson(route('tareas.items.update', $paso), ['hecho' => true])->assertJsonPath('tarea.estado', 'hecha');

        $this->assertSame(2, Tarea::where('titulo', 'Por pasos')->count());
    }

    // ── Cambio de día ─────────────────────────────────────────────────────

    public function test_ver_los_pendientes_antes_de_confirmar(): void
    {
        $this->crear($this->valeria, 'Pendiente de ayer', ['fecha' => today()->subDay()]);
        $this->crear($this->valeria, 'Ya hecha', ['fecha' => today()->subDay(), 'estado' => 'hecha']);
        $this->crear($this->mafer, 'De Mafer', ['fecha' => today()->subDays(2)]);
        $this->crear($this->valeria, 'De hoy', ['fecha' => today()]);

        $propias = $this->actingAs($this->valeria)->getJson(route('tareas.pendientes', ['hasta' => today()->toDateString()]))->assertOk()->json('tareas');
        $this->assertSame(['Pendiente de ayer'], collect($propias)->pluck('titulo')->all());

        $todas = $this->actingAs($this->admin)->getJson(route('tareas.pendientes', ['hasta' => today()->toDateString()]))->json('tareas');
        $this->assertSame(['De Mafer', 'Pendiente de ayer'], collect($todas)->pluck('titulo')->all(), 'primero las más antiguas');
        $this->assertSame('Mafer Quispe', $todas[0]['persona']);
    }

    public function test_el_boton_del_dia_siguiente_abre_la_vista_previa(): void
    {
        $this->crear($this->valeria, 'Pendiente de ayer', ['fecha' => today()->subDay()]);

        $this->actingAs($this->valeria)->get(route('tareas.index'))->assertOk()->assertSee('Ver 1 pendiente(s) de días anteriores')->assertSee('Pasar ', false);
    }

    public function test_solo_pasan_las_tareas_elegidas(): void
    {
        $a = $this->crear($this->valeria, 'A', ['fecha' => today()->subDay()]);
        $b = $this->crear($this->valeria, 'B', ['fecha' => today()->subDay()]);
        $this->actingAs($this->valeria);

        $this->post(route('tareas.arrastrar'), ['hasta' => today()->toDateString(), 'ids' => [$a->id]])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(today()->toDateString(), $a->fresh()->fecha->toDateString());
        $this->assertSame(today()->subDay()->toDateString(), $b->fresh()->fecha->toDateString(), 'la no elegida se queda en su día');
    }

    public function test_con_la_lista_vacia_no_se_pasa_ninguna_y_nadie_pasa_las_ajenas(): void
    {
        $a = $this->crear($this->valeria, 'A', ['fecha' => today()->subDay()]);
        $ajena = $this->crear($this->mafer, 'Ajena', ['fecha' => today()->subDay()]);
        $this->actingAs($this->valeria);

        $this->post(route('tareas.arrastrar'), ['hasta' => today()->toDateString(), 'ids' => []]);
        $this->assertSame(today()->subDay()->toDateString(), $a->fresh()->fecha->toDateString());

        $this->post(route('tareas.arrastrar'), ['hasta' => today()->toDateString(), 'ids' => [$ajena->id]]);
        $this->assertSame(today()->subDay()->toDateString(), $ajena->fresh()->fecha->toDateString());
    }

    // ── Título según el protocolo ─────────────────────────────────────────

    public function test_la_busqueda_de_clientes_para_el_titulo(): void
    {
        $c = Cliente::create(['tipo_documento' => 'DNI', 'numero_documento' => '12345678', 'nombre' => 'Interior Design', 'contacto' => 'Juan Perez', 'estado' => 'activo']);
        $this->actingAs($this->valeria);

        $r = $this->getJson(route('tareas.clientes', ['q' => 'interior']))->assertOk()->json();

        $this->assertSame('Interior Design', $r[0]['nombre']);
        $this->assertSame('Juan Perez', $r[0]['contacto']);
        $this->assertArrayHasKey('codigo', $r[0]);
        $this->getJson(route('tareas.clientes', ['q' => '']))->assertExactJson([]);
        $this->assertSame($c->id, $r[0]['id']);
    }

    public function test_la_pantalla_trae_las_secciones_del_protocolo(): void
    {
        $this->actingAs($this->valeria)->get(route('tareas.index'))->assertOk()
            ->assertSee('Armar el título según el protocolo')->assertSee('Fecha de vencimiento')->assertSee('Crear recordatorio')
            ->assertSee('Tiempo estimado total')->assertSee('Tiempo empleado')->assertSee('Checklist')->assertSee('Crear una etiqueta nueva');
    }

    // ── Horas por día automáticas ─────────────────────────────────────────

    public function test_las_horas_por_dia_se_calculan_con_el_total_y_los_dias_hasta_el_vencimiento(): void
    {
        // hoy y los 9 días siguientes: 10 días en total
        $t = $this->crear($this->valeria, 'Propuesta', ['horas_estimadas_total' => 50, 'vence_en' => today()->addDays(9)->setTime(18, 0)]);
        $j = $t->refresh()->paraTablero();

        $this->assertSame(10, $j['dias_hasta_vence']);
        $this->assertEquals(5.0, $j['horas_dia_auto']);
        $this->assertEquals(5.0, $j['horas_dia']);
        $this->assertNull($j['horas_dia_manual']);
    }

    public function test_la_cifra_escrita_a_mano_manda_y_se_puede_volver_al_calculo(): void
    {
        $t = $this->crear($this->valeria, 'Propuesta', ['horas_estimadas_total' => 50, 'vence_en' => today()->addDays(9)->setTime(18, 0)]);
        $this->actingAs($this->valeria);

        $r = $this->actualizar($t, ['horas_dia' => 3])->assertOk();
        $this->assertEquals(3.0, $r->json('tarea.horas_dia'));
        $this->assertEquals(3.0, $r->json('tarea.horas_dia_manual'));
        $this->assertEquals(5.0, $r->json('tarea.horas_dia_auto'));

        $r = $this->actualizar($t, ['horas_dia' => null])->assertOk();
        $this->assertEquals(5.0, $r->json('tarea.horas_dia'));
        $this->assertNull($r->json('tarea.horas_dia_manual'));
    }

    public function test_sin_vencimiento_o_sin_total_no_hay_calculo_y_el_mismo_dia_cuenta_un_dia(): void
    {
        $sinVence = $this->crear($this->valeria, 'A', ['horas_estimadas_total' => 8])->refresh()->paraTablero();
        $this->assertNull($sinVence['horas_dia_auto']);
        $this->assertNull($sinVence['horas_dia']);

        $sinTotal = $this->crear($this->valeria, 'B', ['vence_en' => today()->addDays(3)])->refresh()->paraTablero();
        $this->assertNull($sinTotal['horas_dia_auto']);

        $hoy = $this->crear($this->valeria, 'C', ['horas_estimadas_total' => 6, 'vence_en' => today()->setTime(17, 0)])->refresh()->paraTablero();
        $this->assertSame(1, $hoy['dias_hasta_vence']);
        $this->assertEquals(6.0, $hoy['horas_dia_auto']);

        $tope = $this->crear($this->valeria, 'D', ['horas_estimadas_total' => 100, 'vence_en' => today()->setTime(17, 0)])->refresh()->paraTablero();
        $this->assertEquals(24.0, $tope['horas_dia_auto']);
    }

    public function test_la_fecha_de_inicio_ensancha_el_plazo(): void
    {
        $t = $this->crear($this->valeria, 'E', ['horas_estimadas_total' => 20, 'fecha_inicio' => today()->subDays(1), 'vence_en' => today()->addDays(3)->setTime(9, 0)])->refresh()->paraTablero();

        $this->assertSame(5, $t['dias_hasta_vence']);
        $this->assertEquals(4.0, $t['horas_dia_auto']);
    }
}
