<?php

namespace Tests\Feature;

use App\Models\Marketing\RecursoMarca;
use App\Models\Marketing\ResultadoMensual;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Resultados mensuales por red (carga manual) y biblioteca de identidad corporativa (manual de marca y logotipos). */
class MarketingResultadosMarcaTest extends TestCase
{
    use RefreshDatabase;

    private User $mkt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->mkt = $this->usuario(Role::MARKETING);
        $this->actingAs($this->mkt);
    }

    protected function usuario(string $rol): User
    {
        return User::factory()->create(['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    protected function datos(array $extra = []): array
    {
        return $extra + ['mes' => now()->format('Y-m'), 'red' => 'instagram', 'seguidores' => 2650, 'alcance' => 18000, 'interacciones' => 1100,
            'reproducciones' => 10500, 'publicaciones' => 18, 'consultas' => 32, 'observaciones' => 'Los Reels de instalaciones tuvieron mayor alcance'];
    }

    // ── Resultados mensuales ──────────────────────────────────────────────

    public function test_la_pantalla_muestra_el_formulario_del_documento_con_las_cuatro_redes(): void
    {
        $this->get(route('marketing.resultados.index'))->assertOk()
            ->assertSee('Registro mensual de resultados')->assertSee('Nuevo registro')->assertSee('Datos del rendimiento')
            ->assertSee('Seguidores actuales')->assertSee('Alcance mensual')->assertSee('Interacciones')->assertSee('Reproducciones')
            ->assertSee('Publicaciones realizadas')->assertSee('Consultas recibidas')->assertSee('Observaciones del mes')
            ->assertSee('Instagram')->assertSee('LinkedIn')->assertSee('TikTok')->assertSee('Facebook');
    }

    public function test_se_guarda_un_registro_por_red_y_mes_y_volver_a_guardar_lo_actualiza(): void
    {
        $this->post(route('marketing.resultados.store'), $this->datos())->assertSessionHasNoErrors();
        $this->assertSame(1, ResultadoMensual::count());
        $r = ResultadoMensual::first();
        $this->assertSame(2650, $r->seguidores);
        $this->assertSame(32, $r->consultas);
        $this->assertSame($this->mkt->id, $r->user_id);
        $this->assertSame(now()->startOfMonth()->toDateString(), $r->mes->toDateString());

        $this->post(route('marketing.resultados.store'), $this->datos(['seguidores' => 2700, 'consultas' => 40]))->assertSessionHasNoErrors();
        $this->assertSame(1, ResultadoMensual::count(), 'no se duplica el mes de la misma red');
        $this->assertSame(2700, $r->fresh()->seguidores);

        $this->post(route('marketing.resultados.store'), $this->datos(['red' => 'tiktok']));
        $this->assertSame(2, ResultadoMensual::count());
    }

    public function test_si_ya_existe_la_pantalla_avisa_que_se_esta_editando_y_carga_los_valores(): void
    {
        $this->post(route('marketing.resultados.store'), $this->datos());

        $this->get(route('marketing.resultados.index', ['mes' => now()->format('Y-m'), 'red' => 'instagram']))->assertOk()
            ->assertSee('Editando registro')->assertSee('value="2650"', false)->assertSee('Los Reels de instalaciones');
        $this->get(route('marketing.resultados.index', ['mes' => now()->format('Y-m'), 'red' => 'facebook']))->assertOk()->assertSee('Nuevo registro');
    }

    public function test_el_historial_calcula_la_variacion_con_el_mes_anterior(): void
    {
        $anterior = now()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        $this->post(route('marketing.resultados.store'), $this->datos(['mes' => $anterior, 'seguidores' => 2000, 'alcance' => null]));
        $this->post(route('marketing.resultados.store'), $this->datos(['seguidores' => 2500]));

        $this->get(route('marketing.resultados.index'))->assertOk()->assertSee('▲ 25.0 %');
    }

    public function test_validaciones(): void
    {
        $this->post(route('marketing.resultados.store'), $this->datos(['red' => 'youtube']))->assertSessionHasErrors('red');
        $this->post(route('marketing.resultados.store'), $this->datos(['seguidores' => -5]))->assertSessionHasErrors('seguidores');
        $this->post(route('marketing.resultados.store'), $this->datos(['alcance' => 'mucho']))->assertSessionHasErrors('alcance');
        $this->post(route('marketing.resultados.store'), $this->datos(['mes' => 'diciembre']))->assertSessionHasErrors('mes');
        $this->post(route('marketing.resultados.store'), $this->datos(['mes' => now()->addMonths(2)->format('Y-m')]))->assertSessionHasErrors('mes');
        $this->post(route('marketing.resultados.store'), ['mes' => now()->format('Y-m'), 'red' => 'instagram'])->assertSessionHasErrors('seguidores');
        $this->assertSame(0, ResultadoMensual::count());
    }

    public function test_se_elimina_un_registro(): void
    {
        $this->post(route('marketing.resultados.store'), $this->datos());
        $this->delete(route('marketing.resultados.destroy', ResultadoMensual::first()))->assertRedirect();
        $this->assertSame(0, ResultadoMensual::count());
    }

    // ── Identidad corporativa ─────────────────────────────────────────────

    public function test_la_biblioteca_muestra_manual_de_marca_y_logotipos(): void
    {
        $this->get(route('marketing.marca.index'))->assertOk()->assertSee('Biblioteca de identidad corporativa')
            ->assertSee('Manual de marca')->assertSee('Normas de identidad visual')->assertSee('Logotipos')->assertSee('Versiones oficiales y formatos disponibles');
    }

    public function test_se_sube_un_archivo_se_guarda_en_disco_privado_y_se_descarga(): void
    {
        $this->post(route('marketing.marca.store'), ['categoria' => 'manual', 'titulo' => 'Manual de marca 2026', 'version' => 'v1',
            'archivo' => UploadedFile::fake()->create('manual.pdf', 200, 'application/pdf')])->assertSessionHasNoErrors();

        $r = RecursoMarca::first();
        $this->assertSame('pdf', $r->formato);
        $this->assertTrue($r->vigente);
        Storage::disk('local')->assertExists($r->ruta);
        $this->get(route('marketing.marca.descargar', $r))->assertOk()->assertDownload('manual.pdf');
        $this->get(route('marketing.marca.ver', $r))->assertNotFound(); // un PDF no se muestra en línea
    }

    public function test_una_imagen_se_puede_ver_en_pantalla(): void
    {
        $this->post(route('marketing.marca.store'), ['categoria' => 'logotipos', 'titulo' => 'Logo principal', 'archivo' => UploadedFile::fake()->image('logo.png', 100, 100)]);

        $this->get(route('marketing.marca.ver', RecursoMarca::first()))->assertOk();
    }

    public function test_una_version_nueva_deja_la_anterior_en_el_historial_y_al_borrar_la_vigente_vuelve_la_anterior(): void
    {
        foreach (['v1', 'v2'] as $v) {
            $this->post(route('marketing.marca.store'), ['categoria' => 'logotipos', 'titulo' => 'Logo principal', 'version' => $v, 'archivo' => UploadedFile::fake()->image("logo-$v.png")]);
        }
        $this->assertSame(['v2'], RecursoMarca::where('vigente', true)->pluck('version')->all());
        $this->assertSame(1, RecursoMarca::where('vigente', false)->count());
        $this->get(route('marketing.marca.index'))->assertSee('Versiones anteriores (1)');

        $this->delete(route('marketing.marca.destroy', RecursoMarca::where('version', 'v2')->first()));
        $this->assertSame(['v1'], RecursoMarca::where('vigente', true)->pluck('version')->all());
    }

    public function test_validaciones_de_archivo(): void
    {
        $this->post(route('marketing.marca.store'), ['categoria' => 'otra', 'titulo' => 'X', 'archivo' => UploadedFile::fake()->create('a.pdf', 10)])->assertSessionHasErrors('categoria');
        $this->post(route('marketing.marca.store'), ['categoria' => 'manual', 'titulo' => 'X', 'archivo' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('archivo');
        $this->post(route('marketing.marca.store'), ['categoria' => 'manual', 'titulo' => 'X', 'archivo' => UploadedFile::fake()->create('grande.pdf', 60000, 'application/pdf')])->assertSessionHasErrors('archivo');
        $this->post(route('marketing.marca.store'), ['categoria' => 'manual', 'archivo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('titulo');
        $this->assertSame(0, RecursoMarca::count());
    }

    // ── Acceso: solo Marketing y Administración ───────────────────────────

    public function test_solo_marketing_y_administracion_entran_a_ambas_pantallas_y_descargan(): void
    {
        $this->post(route('marketing.marca.store'), ['categoria' => 'manual', 'titulo' => 'Manual', 'archivo' => UploadedFile::fake()->create('m.pdf', 10, 'application/pdf')]);
        $r = RecursoMarca::first();
        $rutas = [route('marketing.resultados.index'), route('marketing.marca.index'), route('marketing.marca.descargar', $r)];

        foreach ($rutas as $ruta) {
            $this->actingAs($this->usuario(Role::ADMINISTRACION))->get($ruta)->assertOk();
            foreach ([Role::VENTAS, Role::CONTADOR, Role::LOGISTICA, Role::OPERACIONES, Role::CLIENTE] as $rol) {
                $this->actingAs($this->usuario($rol))->get($ruta)->assertForbidden();
            }
        }
        $this->actingAs($this->usuario(Role::VENTAS))->post(route('marketing.resultados.store'), $this->datos())->assertForbidden();
        $this->assertSame(0, ResultadoMensual::count());
    }

    public function test_el_menu_trae_resultados_mensuales_y_manual_de_marca_y_ya_no_estadisticas(): void
    {
        $this->get(route('marketing.dashboard'))->assertSee('Resultados mensuales')->assertSee('Manual de marca y logos')->assertDontSee('>Estadísticas<', false);
    }
}
