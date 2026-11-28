<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Vincular a las personas del sistema con su ficha de personal (para que marquen asistencia). */
class RrhhVincularUsuariosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->usuario('Administración', ['name' => 'Piero Alonso Luca Diaz', 'email' => 'piero@kyrios.pe']);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        return User::factory()->create($extra + ['role_id' => Role::firstOrCreate(['nombre' => $rol])->id, 'estado' => 'activo']);
    }

    private function ficha(array $extra = []): Empleado
    {
        return Empleado::create($extra + ['nombres' => 'Valeria', 'apellidos' => 'Mendoza', 'dni' => '12345678', 'cargo' => 'Asesora', 'tipo_contrato' => 'indefinido',
            'fecha_ingreso' => '2025-01-10', 'hora_entrada' => '08:00:00', 'hora_salida' => '18:00:00', 'estado' => 'activo']);
    }

    public function test_administracion_sin_ficha_ve_como_crearla_o_vincularla_desde_mi_asistencia(): void
    {
        $f = $this->ficha();
        $this->actingAs($this->admin)->get(route('rrhh.mi-asistencia'))->assertOk()->assertSee('Crear mi ficha de personal')->assertSee('vincularme a una ficha que ya existe')
            ->assertSee('Valeria Mendoza')->assertSee('usuario=' . $this->admin->id, false);
    }

    public function test_otros_roles_sin_ficha_solo_ven_el_aviso(): void
    {
        $this->actingAs($this->usuario('Logística'))->get(route('rrhh.mi-asistencia'))->assertOk()->assertSee('Pide a Administración')->assertDontSee('Crear mi ficha de personal');
    }

    public function test_la_ficha_nueva_parte_con_los_datos_del_usuario(): void
    {
        $u = $this->usuario('Operaciones', ['name' => 'Carlos Ramos Quispe', 'email' => 'carlos@kyrios.pe', 'dni' => '45678912', 'telefono' => '999111222']);
        $this->actingAs($this->admin);

        $html = $this->get(route('rrhh.empleados.create', ['usuario' => $u->id]))->assertOk()->getContent();

        $this->assertStringContainsString('value="Carlos"', $html);
        $this->assertStringContainsString('value="Ramos Quispe"', $html);
        $this->assertStringContainsString('value="45678912"', $html);
        $this->assertStringContainsString('value="carlos@kyrios.pe"', $html);
        $this->assertStringContainsString('value="Operaciones"', $html, 'el cargo parte con el rol');
        $this->assertMatchesRegularExpression('/<option value="' . $u->id . '"[^>]*selected/', $html, 'el usuario ya viene elegido');
    }

    /** @dataProvider nombres */
    public function test_el_nombre_se_reparte_entre_nombres_y_apellidos(string $nombre, string $nombres, string $apellidos): void
    {
        $u = $this->usuario('Operaciones', ['name' => $nombre]);
        $html = $this->actingAs($this->admin)->get(route('rrhh.empleados.create', ['usuario' => $u->id]))->assertOk()->getContent();

        $this->assertStringContainsString('name="nombres" value="' . $nombres . '"', $html);
        $this->assertStringContainsString('name="apellidos" value="' . $apellidos . '"', $html);
    }

    public static function nombres(): array
    {
        return ['cuatro palabras' => ['Ana Lucia Rojas Vega', 'Ana Lucia', 'Rojas Vega'], 'tres' => ['Ana Rojas Vega', 'Ana', 'Rojas Vega'], 'dos' => ['Ana Rojas', 'Ana', 'Rojas'],
            'una' => ['Ana', 'Ana', '']];
    }

    public function test_un_usuario_que_ya_tiene_ficha_o_es_cliente_no_se_precarga(): void
    {
        $cliente = $this->usuario('Cliente', ['name' => 'Cliente Prueba Uno']);
        $this->actingAs($this->admin)->get(route('rrhh.empleados.create', ['usuario' => $cliente->id]))->assertOk()->assertDontSee('value="Cliente"', false);

        $u = $this->usuario('Operaciones', ['name' => 'Con Ficha Ya']);
        $this->ficha(['user_id' => $u->id]);
        $this->get(route('rrhh.empleados.create', ['usuario' => $u->id]))->assertOk()->assertDontSee('value="Con"', false);
    }

    public function test_guardar_la_ficha_precargada_deja_al_usuario_vinculado(): void
    {
        $u = $this->usuario('Operaciones', ['name' => 'Carlos Ramos Quispe']);
        $this->actingAs($this->admin);

        $this->post(route('rrhh.empleados.store'), ['user_id' => $u->id, 'nombres' => 'Carlos', 'apellidos' => 'Ramos Quispe', 'dni' => '45678912', 'cargo' => 'Operaciones', 'tipo_contrato' => 'indefinido',
            'fecha_ingreso' => '2026-01-05', 'hora_entrada' => '08:00', 'hora_salida' => '18:00', 'estado' => 'activo', 'horas_jornada' => 8, 'tardanza_modo' => 'proporcional', 'falta_modo' => 'dia',
            'extra_modo' => 'factor', 'extra_valor' => 1.25, 'extra_minimo_min' => 30])->assertSessionHasNoErrors();

        $this->assertSame($u->id, Empleado::where('dni', '45678912')->value('user_id'));
        $this->assertNotNull($u->fresh()->empleado);
    }

    public function test_vincular_a_una_ficha_existente(): void
    {
        $f = $this->ficha();
        $this->actingAs($this->admin);

        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $this->admin->id, 'empleado_id' => $f->id])->assertSessionHas('success');

        $this->assertSame($this->admin->id, $f->fresh()->user_id);
        $this->get(route('rrhh.mi-asistencia'))->assertOk()->assertDontSee('Tu usuario todavía no está vinculado');
    }

    public function test_no_se_vincula_un_cliente_un_inactivo_ni_una_ficha_ya_tomada_o_cesada(): void
    {
        $this->actingAs($this->admin);
        $f = $this->ficha();

        $cliente = $this->usuario('Cliente');
        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $cliente->id, 'empleado_id' => $f->id])->assertSessionHas('error');
        $inactivo = $this->usuario('Operaciones', ['estado' => 'inactivo']);
        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $inactivo->id, 'empleado_id' => $f->id])->assertSessionHasErrors('user_id');

        $otro = $this->usuario('Operaciones');
        $tomada = $this->ficha(['dni' => '222', 'user_id' => $otro->id]);
        $libre = $this->usuario('Marketing');
        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $libre->id, 'empleado_id' => $tomada->id])->assertSessionHas('error');
        $cesada = $this->ficha(['dni' => '333', 'estado' => 'cesado']);
        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $libre->id, 'empleado_id' => $cesada->id])->assertSessionHas('error');

        $this->assertNull($f->fresh()->user_id);
        $this->assertNull($cesada->fresh()->user_id);
        $this->post(route('rrhh.empleados.vincular'), [])->assertSessionHasErrors(['user_id', 'empleado_id']);
    }

    public function test_un_usuario_con_ficha_no_se_vincula_a_otra(): void
    {
        $u = $this->usuario('Operaciones');
        $this->ficha(['user_id' => $u->id]);
        $otra = $this->ficha(['dni' => '444']);
        $this->actingAs($this->admin);

        $this->post(route('rrhh.empleados.vincular'), ['user_id' => $u->id, 'empleado_id' => $otra->id])->assertSessionHas('error');

        $this->assertNull($otra->fresh()->user_id);
    }

    public function test_solo_administracion_vincula(): void
    {
        $f = $this->ficha();
        $this->actingAs($this->usuario('Logística'))->post(route('rrhh.empleados.vincular'), ['user_id' => $this->admin->id, 'empleado_id' => $f->id])->assertForbidden();
    }

    public function test_la_lista_de_usuarios_muestra_quien_tiene_ficha_y_quien_no(): void
    {
        $con = $this->usuario('Operaciones', ['name' => 'Usuario Con Ficha']);
        $this->ficha(['user_id' => $con->id]);
        $this->usuario('Marketing', ['name' => 'Usuario Sin Ficha']);
        $this->usuario('Cliente', ['name' => 'Usuario Cliente']);
        $this->ficha(['dni' => '555', 'nombres' => 'Libre', 'apellidos' => 'Disponible']);

        $html = $this->actingAs($this->admin)->get(route('users.index'))->assertOk()->assertSee('Ficha vinculada')->assertSee('Sin ficha de personal')->assertSee('Crear su ficha')
            ->assertSee('Libre Disponible')->getContent();

        $this->assertSame(1, substr_count($html, 'Ficha vinculada</a>'));
        $this->assertStringContainsString('crear_ficha', $html, 'la casilla al crear el usuario');
        // El cliente no ofrece ficha: hay un solo «Sin ficha» por Marketing y otro por el propio administrador
        $this->assertSame(2, substr_count($html, 'Sin ficha de personal</summary>'));
    }

    public function test_al_crear_un_usuario_con_la_casilla_se_abre_su_ficha_precargada(): void
    {
        $rol = Role::firstOrCreate(['nombre' => 'Operaciones']);
        $this->actingAs($this->admin);

        $r = $this->post(route('users.store'), ['name' => 'Nueva Persona Perez', 'email' => 'nueva@kyrios.pe', 'fecha_nacimiento' => '1995-05-05', 'password' => 'Clave12345', 'password_confirmation' => 'Clave12345',
            'role_id' => $rol->id, 'estado' => 'activo', 'crear_ficha' => 1]);

        $nuevo = User::where('email', 'nueva@kyrios.pe')->firstOrFail();
        $r->assertRedirect(route('rrhh.empleados.create', ['usuario' => $nuevo->id]));
        $this->get(route('rrhh.empleados.create', ['usuario' => $nuevo->id]))->assertOk()->assertSee('Nueva')->assertSee('Persona Perez');
    }

    public function test_sin_la_casilla_o_siendo_cliente_el_usuario_se_crea_sin_pedir_ficha(): void
    {
        $this->actingAs($this->admin);
        $datos = ['password' => 'Clave12345', 'password_confirmation' => 'Clave12345', 'estado' => 'activo', 'fecha_nacimiento' => '1995-05-05'];

        $this->post(route('users.store'), $datos + ['name' => 'Sin Casilla', 'email' => 'sin@kyrios.pe', 'role_id' => Role::firstOrCreate(['nombre' => 'Marketing'])->id, 'crear_ficha' => 0])->assertRedirect(route('users.index'));
        $this->post(route('users.store'), $datos + ['name' => 'Un Cliente', 'email' => 'cli@kyrios.pe', 'role_id' => Role::firstOrCreate(['nombre' => 'Cliente'])->id, 'crear_ficha' => 1])->assertRedirect(route('users.index'));
    }
}
