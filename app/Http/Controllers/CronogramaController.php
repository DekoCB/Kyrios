<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\CalendarioRegistro;
use App\Models\CronogramaEvento;
use App\Models\CronogramaOpcion;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\Venta;
use App\Models\User;
use App\Notifications\AvisoSistema;
use App\Services\AlertaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cronograma de instalaciones y entregas. Administración y Logística lo programan;
 * Operaciones ve lo que tiene asignado y marca lo que ya realizó.
 */
class CronogramaController extends Controller
{
    private const PROGRAMAN = [Role::ADMINISTRACION, Role::LOGISTICA];

    private function programa(): bool
    {
        return in_array(auth()->user()->role?->nombre, self::PROGRAMAN, true);
    }

    private function visibles()
    {
        $q = CronogramaEvento::query();

        return $this->programa() ? $q : $q->where(fn ($w) => $w->where('responsable_id', auth()->id())
            ->orWhere('responsable_comercial_id', auth()->id())
            ->orWhereHas('equipo', fn ($e) => $e->where('users.id', auth()->id())));
    }

    private function autorizarVer(CronogramaEvento $evento): void
    {
        abort_unless($this->programa() || in_array(auth()->id(), [$evento->responsable_id, $evento->responsable_comercial_id], true) || $evento->equipo()->where('users.id', auth()->id())->exists(), 403);
    }

    private function reglas(): array
    {
        return [
            // Solo los tipos activos (un programa viejo puede conservar uno desactivado: ver update())
            'tipo'           => ['required', Rule::exists('cronograma_opciones', 'clave')->where(fn ($q) => $q->where('grupo', 'tipo')->where('activo', true))],
            'origen'         => ['nullable', Rule::exists('cronograma_opciones', 'clave')->where(fn ($q) => $q->where('grupo', 'origen')->where('activo', true))],
            'titulo'         => 'required|string|min:3|max:150',
            'cliente_id'     => 'nullable|exists:clientes,id',
            'pedido_id'      => 'nullable|exists:pedidos,id',
            'venta_id'       => 'nullable|exists:ventas,id',
            'direccion'      => 'nullable|string|max:255',
            'distrito'       => 'nullable|string|max:80',
            'provincia'      => 'nullable|string|max:80',
            'equipo'         => 'nullable|array|max:30',
            'equipo.*'       => 'integer|exists:users,id',
            'equipo_otros'   => 'nullable|array|max:20',
            'equipo_otros.*' => 'nullable|string|max:100',
            'fecha'          => 'required|date',
            'hora'           => 'nullable|date_format:H:i',
            'hora_fin'       => 'nullable|date_format:H:i|after:hora',
            // Siempre uno de cada área
            'responsable_id'           => ['required', $this->deRoles(CronogramaEvento::ROLES_OPERATIVA)],
            'responsable_comercial_id' => ['required', $this->deRoles(CronogramaEvento::ROLES_COMERCIAL)],
            'notas'          => 'nullable|string|max:2000',
        ];
    }

    /** Persona activa con alguno de estos roles. */
    private function deRoles(array $roles)
    {
        return Rule::exists('users', 'id')->where(fn ($q) => $q->where('estado', 'activo')->whereIn('role_id', Role::whereIn('nombre', $roles)->pluck('id')));
    }

    public function index(Request $request)
    {
        $mes = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('mes')) ? Carbon::createFromFormat('Y-m-d', $request->query('mes') . '-01') : today()->startOfMonth();

        $consulta = $this->visibles()->with(['cliente', 'responsable', 'responsableComercial', 'equipo:id,name', 'pedido', 'venta', 'tareas.asignado:id,name'])->whereBetween('fecha', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()]);
        if (array_key_exists((string) $request->tipo, CronogramaEvento::tipos())) {
            $consulta->where('tipo', $request->tipo);
        }
        if (in_array($request->estado, ['programado', 'realizado', 'cancelado'], true)) {
            $consulta->where('estado', $request->estado);
        }

        $base = $this->visibles()->programados();

        return view('cronograma.index', [
            'mes'          => $mes,
            'porDia'       => $consulta->orderBy('fecha')->orderBy('hora')->get()->groupBy(fn ($e) => $e->fecha->format('Y-m-d')),
            'atrasados'    => (clone $base)->whereDate('fecha', '<', today())->count(),
            'estaSemana'   => (clone $base)->whereBetween('fecha', [today(), today()->addDays(7)])->count(),
            'programa'     => $this->programa(),
            'vista'        => $request->query('vista') === 'lista' ? 'lista' : 'calendario',
            'tipos'        => CronogramaOpcion::deGrupo('tipo')->get(),
            'colores'      => CronogramaOpcion::colores(),
            'feriados'     => CalendarioRegistro::where('tipo', CalendarioRegistro::FERIADO)->whereBetween('fecha', [$mes->copy()->startOfMonth(), $mes->copy()->endOfMonth()])->get()->groupBy(fn ($f) => $f->fecha->format('Y-m-d')),
            'ventasPorProgramar' => $this->programa() ? $this->ventasPorProgramar() : collect(),
        ]);
    }

    /** Ventas vigentes que todavía no tienen una instalación programada (o realizada). */
    private function ventasPorProgramar()
    {
        return Venta::with('cliente:id,nombre')
            ->where('estado_pago', '!=', 'anulado')
            ->whereNotExists(fn ($q) => $q->from('cronograma_eventos')->whereColumn('cronograma_eventos.venta_id', 'ventas.id')
                ->where('cronograma_eventos.tipo', 'instalacion')->where('cronograma_eventos.estado', '!=', 'cancelado'))
            ->latest('id')->limit(50)->get(['id', 'codigo', 'cliente_id', 'fecha', 'total']);
    }

    private function formulario(?CronogramaEvento $evento = null, ?Venta $venta = null, ?string $fecha = null)
    {
        // Al programar desde una venta, el formulario ya llega con sus datos
        $defectos = $venta ? [
            'venta_id'   => $venta->id,
            'origen'     => 'venta',
            'cliente_id' => $venta->cliente_id,
            'titulo'     => 'Instalación ' . $venta->codigo . ($venta->cliente ? ' — ' . $venta->cliente->nombre : ''),
            'direccion'  => $venta->cliente?->direccion,
        ] : [];
        if ($fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $defectos['fecha'] = $fecha;
        }

        return view('cronograma.form', [
            'evento'       => $evento,
            'defectos'     => $defectos,
            'ventas'       => Venta::with('cliente:id,nombre')->where('estado_pago', '!=', 'anulado')->latest('id')->limit(100)->get(['id', 'codigo', 'cliente_id']),
            'cliente'      => ($defectos['cliente_id'] ?? null) || $evento?->cliente_id ? Cliente::find(old('cliente_id', $evento?->cliente_id ?? $defectos['cliente_id'] ?? null), ['id', 'nombre', 'tipo_documento', 'numero_documento']) : null,
            'tipos'        => CronogramaOpcion::activas('tipo'),
            'origenes'     => CronogramaOpcion::activas('origen'),
            'operativos'   => $this->usuariosDe(CronogramaEvento::ROLES_OPERATIVA),
            'comerciales'  => $this->usuariosDe(CronogramaEvento::ROLES_COMERCIAL),
            'personal'     => User::with('role:id,nombre')->where('estado', 'activo')->whereHas('role', fn ($q) => $q->where('nombre', '!=', Role::CLIENTE))->orderBy('name')->get(['id', 'name', 'role_id']),
            'ordenes'      => Pedido::whereIn('estado', ['pendiente', 'aprobado'])->latest('id')->limit(100)->get(['id', 'codigo']),
        ]);
    }

    private function usuariosDe(array $roles)
    {
        return User::with('role:id,nombre')->where('estado', 'activo')->whereHas('role', fn ($q) => $q->whereIn('nombre', $roles))->orderBy('name')->get(['id', 'name', 'role_id']);
    }

    /** Una venta u orden solo van con la relación «Venta relacionada» (que se asume si llegan sin relación). */
    private function normalizarRelacion(array $datos): array
    {
        if (empty($datos['origen']) && (!empty($datos['venta_id']) || !empty($datos['pedido_id']))) {
            $datos['origen'] = 'venta';
        }
        if (($datos['origen'] ?? null) !== 'venta') {
            $datos['venta_id'] = null;
            $datos['pedido_id'] = null;
        }

        return $datos;
    }

    /** Búsqueda de clientes al escribir (la misma que usa la cotización). */
    public function clientes(Request $request)
    {
        abort_unless($this->programa(), 403);
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        return response()->json(
            \App\Support\Buscador::ordenar(Cliente::where('estado', 'activo')->buscar($q), $q, 'nombre')
                ->orderBy('nombre')->limit(15)->get(['id', 'nombre', 'tipo_documento', 'numero_documento'])
        );
    }

    public function create(Request $request)
    {
        $venta = $request->filled('venta_id') ? Venta::with('cliente')->find($request->integer('venta_id')) : null;

        return $this->formulario(null, $venta, $request->query('fecha'));
    }

    public function store(Request $request)
    {
        $datos = $this->normalizarRelacion($request->validate($this->reglas()));
        $equipo = $this->equipoValido($datos);
        $datos['equipo_otros'] = $this->otrosValidos($datos);
        unset($datos['equipo']);
        $evento = CronogramaEvento::create($datos + ['estado' => 'programado', 'creado_por' => $request->user()->id]);
        $evento->equipo()->sync($equipo);
        $this->avisarEquipo($evento, $equipo);

        // Quien va a instalar o entregar se entera apenas se le asigna
        $this->avisarAsignacion($evento);

        // Desde el calendario del dashboard se vuelve a la misma pantalla (solo a rutas propias)
        $volver = (string) $request->input('volver', '');
        if ($volver !== '' && str_starts_with($volver, '/') && !str_starts_with($volver, '//') && !str_contains($volver, '\\')) {
            return redirect($volver)->with('success', 'Programado: ' . $evento->titulo);
        }

        return redirect()->route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')])->with('success', 'Programado: ' . $evento->titulo);
    }

    public function edit(CronogramaEvento $evento)
    {
        return $this->formulario($evento);
    }

    public function update(Request $request, CronogramaEvento $evento)
    {
        $anteriores = [$evento->responsable_id, $evento->responsable_comercial_id];
        $reglas = $this->reglas();
        // Un programa que ya tenía un tipo u origen que luego se desactivó puede conservarlo
        $reglas['tipo'] = ['required', Rule::exists('cronograma_opciones', 'clave')->where(fn ($q) => $q->where('grupo', 'tipo')->where(fn ($w) => $w->where('activo', true)->orWhere('clave', $evento->tipo)))];
        if ($evento->origen) {
            $reglas['origen'] = ['nullable', Rule::exists('cronograma_opciones', 'clave')->where(fn ($q) => $q->where('grupo', 'origen')->where(fn ($w) => $w->where('activo', true)->orWhere('clave', $evento->origen)))];
        }
        $datos = $request->validate($reglas);
        $datos = $this->normalizarRelacion($datos);
        $equipo = $this->equipoValido($datos);
        $datos['equipo_otros'] = $this->otrosValidos($datos);
        unset($datos['equipo']);
        $evento->update($datos);
        $nuevos = array_diff($equipo, $evento->equipo()->pluck('users.id')->all());
        $evento->equipo()->sync($equipo);
        $this->avisarEquipo($evento, $nuevos);

        $this->avisarAsignacion($evento, $anteriores);

        return redirect()->route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')])->with('success', 'Actualizado: ' . $evento->titulo);
    }

    /** Marca como realizado: lo puede hacer quien lo programa o el responsable asignado. */
    public function realizar(CronogramaEvento $evento)
    {
        $this->autorizarVer($evento);

        $filas = CronogramaEvento::whereKey($evento->id)->where('estado', 'programado')->update(['estado' => 'realizado', 'updated_at' => now()]);

        return back()->with($filas ? 'success' : 'error', $filas ? 'Marcado como realizado.' : 'Solo se pueden marcar los eventos programados.');
    }

    /** Cuando no se pudo terminar: se pasa a otro día (y opcionalmente otro horario) y queda anotado. Avisa al responsable. */
    public function reagendar(Request $request, CronogramaEvento $evento)
    {
        $this->autorizarVer($evento);
        $datos = $request->validate([
            'fecha'    => 'required|date|after_or_equal:today',
            'hora'     => 'nullable|date_format:H:i',
            'hora_fin' => 'nullable|date_format:H:i|after:hora',
            'motivo'   => 'nullable|string|max:255',
        ], ['fecha.after_or_equal' => 'Elija una fecha de hoy en adelante.']);

        if ($evento->estado !== 'programado') {
            return back()->with('error', 'Solo se pueden reagendar los programas pendientes.');
        }

        $evento->update([
            'fecha_original'  => $evento->fecha_original ?? $evento->fecha,
            'fecha'           => $datos['fecha'],
            'hora'            => $datos['hora'] ?? $evento->hora,
            'hora_fin'        => array_key_exists('hora', $datos) && $datos['hora'] ? ($datos['hora_fin'] ?? null) : $evento->hora_fin,
            'reagendaciones'  => $evento->reagendaciones + 1,
            'motivo_reagenda' => $datos['motivo'] ?? null,
        ]);

        // Si lo reagenda otra persona, los responsables se enteran
        foreach ($evento->responsables()->where('id', '!=', auth()->id()) as $persona) {
            app(AlertaService::class)->avisar([], new AvisoSistema(
                "cron-reagendado:{$evento->id}:{$evento->reagendaciones}",
                'Programa reagendado',
                "{$evento->titulo} pasó al {$evento->fecha->format('d/m/Y')}" . ($evento->hora_corta ? " a las {$evento->hora_corta}" : '') . '.',
                route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')], false),
                'info'
            ), [$persona], unaVez: true);
        }

        return redirect()->route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')])->with('success', 'Reagendado para el ' . $evento->fecha->format('d/m/Y') . '.');
    }

    // ── Tipos de programa y relaciones (administrables) ───────────────────

    public function opciones()
    {
        $opciones = CronogramaOpcion::orderBy('grupo')->orderBy('orden')->orderBy('nombre')->get()->groupBy('grupo');
        $usos = [
            'tipo'   => CronogramaEvento::selectRaw('tipo as clave, count(*) as n')->groupBy('tipo')->pluck('n', 'clave'),
            'origen' => CronogramaEvento::whereNotNull('origen')->selectRaw('origen as clave, count(*) as n')->groupBy('origen')->pluck('n', 'clave'),
        ];

        return view('cronograma.opciones', ['opciones' => $opciones, 'usos' => $usos, 'grupos' => CronogramaOpcion::GRUPOS]);
    }

    public function guardarOpcion(Request $request)
    {
        $datos = $request->validate([
            'grupo'  => ['required', Rule::in(array_keys(CronogramaOpcion::GRUPOS))],
            'nombre' => 'required|string|max:80',
            'color'  => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $nombre = trim($datos['nombre']);
        if (CronogramaOpcion::where('grupo', $datos['grupo'])->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->exists()) {
            return back()->withErrors(['nombre' => 'Esa opción ya existe.'])->withInput();
        }

        CronogramaOpcion::create([
            'grupo'  => $datos['grupo'],
            'clave'  => CronogramaOpcion::claveNueva($datos['grupo'], $nombre),
            'nombre' => $nombre,
            'color'  => $datos['grupo'] === 'tipo' ? ($datos['color'] ?? CronogramaOpcion::COLOR_NEUTRO) : null,
            'orden'  => (int) CronogramaOpcion::where('grupo', $datos['grupo'])->max('orden') + 1,
            'activo' => true,
        ]);

        return back()->with('success', 'Opción agregada.');
    }

    public function actualizarOpcion(Request $request, CronogramaOpcion $opcion)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:80',
            'color'  => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $nombre = trim($datos['nombre']);
        if (CronogramaOpcion::where('grupo', $opcion->grupo)->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->whereKeyNot($opcion->id)->exists()) {
            return back()->withErrors(['nombre' => 'Ya hay otra opción con ese nombre.']);
        }

        $opcion->update([
            'nombre' => $nombre,
            'color'  => $opcion->grupo === 'tipo' ? ($datos['color'] ?? $opcion->color) : null,
            'activo' => $request->boolean('activo'),
        ]);

        return back()->with('success', 'Opción actualizada.');
    }

    /** Si algún programa la usa no se borra (se desactiva): así no se pierde el dato de los programas ya hechos. */
    public function eliminarOpcion(CronogramaOpcion $opcion)
    {
        if (($n = $opcion->enUso()) > 0) {
            return back()->with('error', "«{$opcion->nombre}» está en {$n} programa(s). Desactívela para que ya no se ofrezca; no se puede borrar.");
        }
        $opcion->delete();

        return back()->with('success', 'Opción eliminada.');
    }

    public function cancelar(CronogramaEvento $evento)
    {
        $filas = CronogramaEvento::whereKey($evento->id)->where('estado', 'programado')->update(['estado' => 'cancelado', 'updated_at' => now()]);

        return back()->with($filas ? 'success' : 'error', $filas ? 'Cancelado.' : 'Solo se pueden cancelar los eventos programados.');
    }

    /** Ids del equipo: personas activas, sin repetir y sin los propios responsables. */
    private function equipoValido(array $datos): array
    {
        $ids = array_map('intval', (array) ($datos['equipo'] ?? []));
        if (!$ids) {
            return [];
        }

        return User::where('estado', 'activo')->whereIn('id', $ids)
            ->whereNotIn('id', array_filter([(int) ($datos['responsable_id'] ?? 0), (int) ($datos['responsable_comercial_id'] ?? 0)]))
            ->pluck('id')->all();
    }

    /** Nombres de trabajadores que no están en el sistema: limpios, sin repetir y con inicial en mayúscula. */
    private function otrosValidos(array $datos): ?array
    {
        $n = collect($datos['equipo_otros'] ?? [])->map(fn ($x) => \App\Support\NombrePropio::formatear(trim((string) $x)))->filter()->unique()->values()->all();

        return $n ?: null;
    }

    /** Los trabajadores que se suman a una actividad reciben el aviso. */
    private function avisarEquipo(CronogramaEvento $evento, array $ids): void
    {
        $ids = array_values(array_diff($ids, [auth()->id()]));
        if (!$ids) {
            return;
        }
        foreach (User::whereIn('id', $ids)->get() as $u) {
            app(AlertaService::class)->avisar([], new AvisoSistema(
                "cron-equipo:{$evento->id}:{$u->id}",
                'Te sumaron a una actividad: ' . $evento->tipo_nombre,
                "{$evento->titulo}: {$evento->fecha->format('d/m/Y')}" . ($evento->horario ? " · {$evento->horario}" : '') . ($evento->responsables()->isNotEmpty() ? '. Responsables: ' . $evento->responsables()->pluck('name')->implode(' y ') . '.' : '.'),
                route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')], false),
                'info'
            ), [$u], unaVez: true);
        }
    }

    /** Avisa a los responsables recién asignados (no a quien se está asignando a sí mismo). */
    private function avisarAsignacion(CronogramaEvento $evento, array $anteriores = []): void
    {
        foreach ($evento->responsables() as $persona) {
            if ($persona->id === auth()->id() || in_array($persona->id, $anteriores, true)) {
                continue;
            }

            app(AlertaService::class)->avisar([], new AvisoSistema(
                "cron-asignado:{$evento->id}:{$persona->id}",
                'Tienes una asignación: ' . $evento->tipo_nombre,
                "{$evento->titulo}: {$evento->fecha->format('d/m/Y')}" . ($evento->horario ? " · {$evento->horario}" : '') . '.',
                route('cronograma.index', ['mes' => $evento->fecha->format('Y-m')], false),
                'info'
            ), [$persona], unaVez: true);
        }
    }
}
