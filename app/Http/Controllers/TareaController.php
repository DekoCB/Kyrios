<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\CronogramaEvento;
use App\Models\Role;
use App\Models\Tarea;
use App\Models\TareaEtiqueta;
use App\Models\TareaGrupo;
use App\Models\TareaItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Tablero de tareas diarias del equipo: una columna por persona, con tareas, prioridad, etiquetas, fechas, tiempos y checklist.
 * Todos los internos ven el tablero; cada quien gestiona las suyas y Administración las de todos.
 */
class TareaController extends Controller
{
    /** Jornada que se usa para medir la carga del día cuando la persona no tiene ficha de personal. */
    private const JORNADA_POR_DEFECTO = 8;

    private function esAdmin(): bool
    {
        return auth()->user()->role?->nombre === Role::ADMINISTRACION;
    }

    /** Solo quienes ven el cronograma pueden vincular tareas con él. */
    private function veCronograma(): bool
    {
        return in_array(auth()->user()->role?->nombre, [Role::ADMINISTRACION, Role::LOGISTICA, Role::OPERACIONES, Role::PROYECTOS], true);
    }

    public function index(Request $request)
    {
        $fecha = $this->fecha($request->query('fecha'));

        $personas = User::with(['role', 'empleado:id,user_id,horas_jornada'])->where('estado', 'activo')
            ->whereHas('role', fn ($q) => $q->whereIn('nombre', Role::INTERNOS))
            ->orderBy('name')->get();

        $tareas = Tarea::with(Tarea::RELACIONES)->whereDate('fecha', $fecha)
            ->orderBy('orden')->orderBy('id')->get();

        // Cada persona: primero la propia, luego las demás por nombre
        $yo = auth()->id();
        $personas = $personas->sortBy(fn ($u) => ($u->id === $yo ? '0' : '1') . mb_strtolower($u->name))->values();

        $eventos = $this->veCronograma()
            ? CronogramaEvento::programados()->whereDate('fecha', '>=', today()->subDays(15))->orderBy('fecha')->limit(80)->get()
                ->map(fn ($e) => ['id' => $e->id, 'titulo' => $e->titulo, 'tipo' => CronogramaEvento::TIPOS[$e->tipo] ?? $e->tipo, 'fecha' => $e->fecha->toDateString()])->all()
            : [];

        return view('tareas.index', [
            'fecha'    => $fecha,
            'personas' => $personas->map(fn ($u) => [
                'id' => $u->id, 'nombre' => $u->name, 'rol' => $u->role?->nombre, 'iniciales' => $this->iniciales($u->name),
                'jornada' => (float) ($u->empleado?->horas_jornada ?: self::JORNADA_POR_DEFECTO),
            ])->all(),
            'tareas'   => $tareas->map->paraTablero()->values()->all(),
            'yo'       => $yo,
            'esAdmin'  => $this->esAdmin(),
            'etiquetas' => TareaEtiqueta::orderBy('orden')->orderBy('nombre')->get()->map->paraTablero()->all(),
            'colores'  => collect(TareaEtiqueta::COLORES)->map(fn ($clases, $k) => ['clave' => $k, 'clases' => $clases])->values()->all(),
            'eventos'  => $eventos,
            'repeticiones' => collect(Tarea::REPETICIONES)->map(fn ($n, $k) => ['clave' => $k, 'nombre' => $n])->values()->all(),
            'recordatorios' => collect(Tarea::RECORDATORIOS)->map(fn ($n, $k) => ['minutos' => $k, 'nombre' => $n])->values()->all(),
            'pendientesAnteriores' => $this->pendientesAnteriores($fecha)->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'titulo'      => 'required|string|max:160',
            'descripcion' => 'nullable|string|max:2000',
            'asignado_a'  => 'nullable|exists:users,id',
            'fecha'       => 'required|date',
            'prioridad'   => ['nullable', Rule::in(array_keys(Tarea::PRIORIDADES))],
        ]);

        $asignado = (int) ($datos['asignado_a'] ?? $request->user()->id);
        abort_unless($this->esAdmin() || $asignado === $request->user()->id, 403, 'Solo Administración asigna tareas a otras personas.');

        $fecha = Carbon::parse($datos['fecha'])->toDateString();
        $tarea = Tarea::create([
            'titulo' => $datos['titulo'], 'descripcion' => $datos['descripcion'] ?? null, 'asignado_a' => $asignado, 'creado_por' => $request->user()->id,
            'fecha' => $fecha, 'prioridad' => $datos['prioridad'] ?? 'media',
            'orden' => (int) Tarea::whereDate('fecha', $fecha)->where('asignado_a', $asignado)->max('orden') + 1,
        ]);

        return response()->json(['tarea' => $tarea->paraTablero()], 201);
    }

    public function update(Request $request, Tarea $tarea): JsonResponse
    {
        $this->exigirEditable($tarea);
        $datos = $request->validate([
            'titulo'      => 'sometimes|required|string|max:160',
            'descripcion' => 'sometimes|nullable|string|max:2000',
            'fecha'       => 'sometimes|date',
            'prioridad'   => ['sometimes', Rule::in(array_keys(Tarea::PRIORIDADES))],
            'estado'      => ['sometimes', Rule::in(array_keys(Tarea::ESTADOS))],
            'asignado_a'  => 'sometimes|exists:users,id',
            'fecha_inicio' => 'sometimes|nullable|date',
            'vence_en'    => 'sometimes|nullable|date',
            'repetir'     => ['sometimes', Rule::in(array_keys(Tarea::REPETICIONES))],
            'recordar_min' => ['sometimes', 'nullable', Rule::in(array_keys(Tarea::RECORDATORIOS))],
            'horas_total' => 'sometimes|nullable|numeric|min:0|max:9999',
            'horas_dia'   => 'sometimes|nullable|numeric|min:0|max:24',
            'horas_empleadas' => 'sometimes|nullable|numeric|min:0|max:9999',
            'cronograma_evento_id' => ['sometimes', 'nullable', Rule::exists('cronograma_eventos', 'id')],
            'etiquetas'   => 'sometimes|array',
            'etiquetas.*' => 'integer|exists:tarea_etiquetas,id',
        ]);

        if (isset($datos['asignado_a']) && (int) $datos['asignado_a'] !== $tarea->asignado_a) {
            abort_unless($this->esAdmin(), 403, 'Solo Administración reasigna tareas.');
        }
        if (array_key_exists('cronograma_evento_id', $datos) && $datos['cronograma_evento_id'] !== null) {
            abort_unless($this->veCronograma(), 403, 'Tu rol no puede vincular tareas con el cronograma.');
        }
        if (isset($datos['estado'])) {
            $datos['completada_en'] = $datos['estado'] === 'hecha' ? now() : null;
        }
        // Un recordatorio sin fecha de vencimiento no tiene a qué referirse
        if (array_key_exists('vence_en', $datos) && $datos['vence_en'] === null) {
            $datos['recordar_min'] = null;
        }

        $etiquetas = $datos['etiquetas'] ?? null;
        unset($datos['etiquetas']);
        foreach (['horas_total' => 'horas_estimadas_total', 'horas_dia' => 'horas_estimadas_dia'] as $campo => $columna) {
            if (array_key_exists($campo, $datos)) {
                $datos[$columna] = $datos[$campo];
                unset($datos[$campo]);
            }
        }
        if (array_key_exists('horas_empleadas', $datos) && $datos['horas_empleadas'] === null) {
            $datos['horas_empleadas'] = 0;
        }

        $estabaHecha = $tarea->estado === 'hecha';
        $tarea->update($datos);
        $etiquetas !== null && $tarea->etiquetas()->sync($etiquetas);
        if (!$estabaHecha && $tarea->estado === 'hecha') {
            $this->alCompletar($tarea);
        }

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()]);
    }

    public function destroy(Tarea $tarea): JsonResponse
    {
        $this->exigirEditable($tarea);
        $tarea->delete();

        return response()->json(['ok' => true]);
    }

    // ── Pasos y grupos del checklist ──────────────────────────────────────

    public function agregarItem(Request $request, Tarea $tarea): JsonResponse
    {
        $this->exigirEditable($tarea);
        $datos = $request->validate(['texto' => 'required|string|max:200', 'grupo_id' => 'nullable|integer']);
        $grupoId = $datos['grupo_id'] ?? null;
        abort_if($grupoId !== null && !$tarea->grupos()->whereKey($grupoId)->exists(), 422, 'Ese grupo no es de esta tarea.');

        $tarea->items()->create(['texto' => $datos['texto'], 'grupo_id' => $grupoId, 'orden' => (int) $tarea->items()->max('orden') + 1]);
        // Un paso nuevo reabre una tarea que ya estaba terminada
        $this->sincronizar($tarea->refresh());

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()], 201);
    }

    public function actualizarItem(Request $request, TareaItem $item): JsonResponse
    {
        $tarea = $item->tarea;
        $this->exigirEditable($tarea);
        $datos = $request->validate(['hecho' => 'sometimes|boolean', 'texto' => 'sometimes|required|string|max:200']);
        $item->update($datos);
        $this->sincronizar($tarea->refresh());

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()]);
    }

    public function eliminarItem(TareaItem $item): JsonResponse
    {
        $tarea = $item->tarea;
        $this->exigirEditable($tarea);
        $item->delete();
        $this->sincronizar($tarea->refresh());

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()]);
    }

    public function agregarGrupo(Request $request, Tarea $tarea): JsonResponse
    {
        $this->exigirEditable($tarea);
        $datos = $request->validate(['titulo' => 'required|string|max:120', 'fecha' => 'nullable|date']);

        $tarea->grupos()->create(['titulo' => $datos['titulo'], 'fecha' => $datos['fecha'] ?? null, 'orden' => (int) $tarea->grupos()->max('orden') + 1]);

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()], 201);
    }

    public function actualizarGrupo(Request $request, TareaGrupo $grupo): JsonResponse
    {
        $tarea = $grupo->tarea;
        $this->exigirEditable($tarea);
        $datos = $request->validate(['titulo' => 'sometimes|required|string|max:120', 'fecha' => 'sometimes|nullable|date']);
        $grupo->update($datos);

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()]);
    }

    /** Al quitar un grupo sus pasos no se pierden: pasan a la lista general. */
    public function eliminarGrupo(TareaGrupo $grupo): JsonResponse
    {
        $tarea = $grupo->tarea;
        $this->exigirEditable($tarea);
        $grupo->delete();

        return response()->json(['tarea' => $tarea->refresh()->paraTablero()]);
    }

    // ── Etiquetas ─────────────────────────────────────────────────────────

    public function crearEtiqueta(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:60', Rule::unique('tarea_etiquetas', 'nombre')],
            'color'  => ['required', Rule::in(array_keys(TareaEtiqueta::COLORES))],
        ], ['nombre.unique' => 'Ya existe una etiqueta con ese nombre.']);

        $etiqueta = TareaEtiqueta::create($datos + ['orden' => (int) TareaEtiqueta::max('orden') + 1]);

        return response()->json(['etiqueta' => $etiqueta->paraTablero()], 201);
    }

    public function actualizarEtiqueta(Request $request, TareaEtiqueta $etiqueta): JsonResponse
    {
        abort_unless($this->esAdmin(), 403, 'Solo Administración cambia las etiquetas.');
        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:60', Rule::unique('tarea_etiquetas', 'nombre')->ignore($etiqueta->id)],
            'color'  => ['sometimes', Rule::in(array_keys(TareaEtiqueta::COLORES))],
        ], ['nombre.unique' => 'Ya existe una etiqueta con ese nombre.']);
        $etiqueta->update($datos);

        return response()->json(['etiqueta' => $etiqueta->paraTablero()]);
    }

    public function eliminarEtiqueta(TareaEtiqueta $etiqueta): JsonResponse
    {
        abort_unless($this->esAdmin(), 403, 'Solo Administración elimina etiquetas.');
        $etiqueta->delete();

        return response()->json(['ok' => true]);
    }

    // ── Cambio de día ─────────────────────────────────────────────────────

    /** Las tareas sin terminar de días anteriores a $fecha (las propias; todas si es administrador). */
    private function pendientesAnteriores(Carbon $fecha)
    {
        return Tarea::where('estado', '!=', 'hecha')->whereDate('fecha', '<', $fecha)
            ->when(!$this->esAdmin(), fn ($q) => $q->where('asignado_a', auth()->id()));
    }

    /** Vista previa para el cambio de día: qué tareas quedaron pendientes, para elegir cuáles pasan antes de confirmar. */
    public function pendientes(Request $request): JsonResponse
    {
        $hasta = $this->fecha($request->query('hasta'));
        $lista = $this->pendientesAnteriores($hasta)->with(['asignado:id,name', 'etiquetas'])->orderBy('fecha')->orderBy('asignado_a')->orderBy('id')->limit(300)->get();

        return response()->json(['tareas' => $lista->map(fn ($t) => [
            'id' => $t->id, 'titulo' => $t->titulo, 'fecha' => $t->fecha->toDateString(), 'persona' => $t->asignado?->name, 'prioridad' => $t->prioridad,
            'vence_estado' => $t->vence_estado, 'etiquetas' => $t->etiquetas->map->paraTablero()->values()->all(),
            'avance' => $t->items()->count() ? round($t->items()->where('hecho', true)->count() * 100 / $t->items()->count()) : null,
        ])->values()->all()]);
    }

    /** Pasa al día indicado las tareas elegidas (sin lista, todas las pendientes de días anteriores). */
    public function arrastrar(Request $request)
    {
        $datos = $request->validate(['hasta' => 'required|date', 'ids' => 'sometimes|array', 'ids.*' => 'integer']);
        $hasta = Carbon::parse($datos['hasta'])->startOfDay();

        $consulta = $this->pendientesAnteriores($hasta);
        if (array_key_exists('ids', $datos)) {
            $consulta->whereIn('id', $datos['ids']);
        }
        $n = $consulta->update(['fecha' => $hasta->toDateString()]);

        return redirect()->route('tareas.index', ['fecha' => $hasta->toDateString()])
            ->with('success', $n ? "{$n} tarea(s) pendiente(s) pasaron a este día." : 'No se pasó ninguna tarea.');
    }

    /** Clientes para armar el título según el protocolo (código, nombre y contacto). */
    public function clientes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        return response()->json(\App\Support\Buscador::ordenar(Cliente::where('estado', 'activo')->buscar($q), $q, 'nombre')->orderBy('nombre')->limit(8)->get(['id', 'codigo', 'nombre', 'contacto']));
    }

    // ── Internos ──────────────────────────────────────────────────────────

    /** Con todos los pasos marcados la tarea queda hecha; si se desmarca alguno, vuelve a estar en progreso. */
    private function sincronizar(Tarea $tarea): void
    {
        $items = $tarea->items()->get();
        if ($items->isEmpty()) {
            return;
        }

        if ($items->every->hecho) {
            if ($tarea->estado !== 'hecha') {
                $tarea->update(['estado' => 'hecha', 'completada_en' => $tarea->completada_en ?? now()]);
                $this->alCompletar($tarea);
            }
        } elseif ($tarea->estado === 'hecha') {
            $tarea->update(['estado' => 'en_progreso', 'completada_en' => null]);
        } elseif ($items->contains->hecho && $tarea->estado === 'pendiente') {
            $tarea->update(['estado' => 'en_progreso']);
        }
    }

    /** Una tarea periódica que se termina deja ya creada la siguiente (una sola vez por tarea). */
    private function alCompletar(Tarea $tarea): void
    {
        if (($tarea->repetir ?: 'nunca') === 'nunca' || $tarea->repeticion_creada_en) {
            return;
        }
        $desplazar = fn (?Carbon $c) => $c ? match ($tarea->repetir) {
            'diaria' => $c->copy()->addDay(),
            'semanal' => $c->copy()->addWeek(),
            default => $c->copy()->addMonthNoOverflow(),
        } : null;

        $siguiente = Tarea::create([
            'titulo' => $tarea->titulo, 'descripcion' => $tarea->descripcion, 'asignado_a' => $tarea->asignado_a, 'creado_por' => $tarea->creado_por,
            'fecha' => $desplazar($tarea->fecha)->toDateString(), 'fecha_inicio' => $desplazar($tarea->fecha_inicio)?->toDateString(),
            'vence_en' => $desplazar($tarea->vence_en), 'repetir' => $tarea->repetir, 'recordar_min' => $tarea->recordar_min, 'prioridad' => $tarea->prioridad,
            'horas_estimadas_total' => $tarea->horas_estimadas_total, 'horas_estimadas_dia' => $tarea->horas_estimadas_dia,
            'orden' => (int) Tarea::whereDate('fecha', $desplazar($tarea->fecha))->where('asignado_a', $tarea->asignado_a)->max('orden') + 1,
        ]);
        $siguiente->etiquetas()->sync($tarea->etiquetas()->pluck('tarea_etiquetas.id')->all());

        // Los grupos y pasos se repiten sin marcar
        foreach ($tarea->grupos()->get() as $grupo) {
            $nuevo = $siguiente->grupos()->create(['titulo' => $grupo->titulo, 'fecha' => $desplazar($grupo->fecha)?->toDateString(), 'orden' => $grupo->orden]);
            foreach ($grupo->items()->get() as $paso) {
                $siguiente->items()->create(['texto' => $paso->texto, 'grupo_id' => $nuevo->id, 'orden' => $paso->orden]);
            }
        }
        foreach ($tarea->items()->whereNull('grupo_id')->get() as $paso) {
            $siguiente->items()->create(['texto' => $paso->texto, 'orden' => $paso->orden]);
        }

        $tarea->update(['repeticion_creada_en' => now()]);
    }

    private function exigirEditable(Tarea $tarea): void
    {
        abort_unless($tarea->editablePor(auth()->user()), 403, 'Esta tarea es de otra persona.');
    }

    private function fecha(?string $valor): Carbon
    {
        try {
            return $valor ? Carbon::parse($valor)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }
    }

    private function iniciales(string $nombre): string
    {
        $partes = preg_split('/\s+/', trim($nombre));

        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1) . (isset($partes[1]) ? mb_substr($partes[1], 0, 1) : ''));
    }
}
