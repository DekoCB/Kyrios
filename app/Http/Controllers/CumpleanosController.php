<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\User;
use App\Support\Buscador;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Registrar un cumpleaños desde el calendario del dashboard: se elige la persona y el día pulsado pasa a ser su cumpleaños. */
class CumpleanosController extends Controller
{
    /** Personas del equipo (usuarios y colaboradores sin usuario) para elegir; las que aún no tienen fecha van primero. */
    public static function equipo(): array
    {
        $lista = [];
        foreach (User::where('estado', 'activo')->orderBy('name')->get(['id', 'name', 'fecha_nacimiento']) as $u) {
            $lista[] = ['id' => 'u' . $u->id, 'nombre' => $u->name, 'tiene' => $u->fecha_nacimiento !== null];
        }
        foreach (Empleado::where('estado', '!=', 'cesado')->whereNull('user_id')->orderBy('apellidos')->get(['id', 'nombres', 'apellidos', 'fecha_nacimiento']) as $e) {
            $lista[] = ['id' => 'e' . $e->id, 'nombre' => trim($e->nombres . ' ' . $e->apellidos), 'tiene' => $e->fecha_nacimiento !== null];
        }
        usort($lista, fn ($a, $b) => [$a['tiene'], $a['nombre']] <=> [$b['tiene'], $b['nombre']]);

        return $lista;
    }

    /** Las personas del equipo se piden al abrir la pestaña de cumpleaños (no se imprimen en cada dashboard). */
    public function equipoJson(): JsonResponse
    {
        return response()->json(self::equipo());
    }

    public function clientes(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json([]);
        }

        return response()->json(Buscador::ordenar(Cliente::where('estado', 'activo')->buscar($q), $q, 'nombre')->orderBy('nombre')->limit(8)
            ->get(['id', 'nombre', 'contacto', 'fecha_cumpleanos'])->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->contacto ?: $c->nombre, 'empresa' => $c->contacto ? $c->nombre : null, 'tiene' => $c->fecha_cumpleanos !== null]));
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo'    => 'required|in:equipo,cliente',
            'persona' => 'required|string|max:20',
            'fecha'   => 'required|date_format:Y-m-d',
            'anio'    => 'required|integer|min:1900|max:' . (now()->year - 1),
        ], ['anio.required' => 'Escriba el año de nacimiento.', 'anio.min' => 'Escriba un año de nacimiento válido.', 'anio.max' => 'Escriba un año de nacimiento válido.']);

        $dia = Carbon::createFromFormat('!Y-m-d', $datos['fecha']);
        if ($dia->format('Y-m-d') !== $datos['fecha']) {
            return back()->withErrors(['fecha' => 'Esa fecha no existe.'])->withInput();
        }
        try {
            $nacimiento = Carbon::createSafe((int) $datos['anio'], $dia->month, $dia->day);
        } catch (\Throwable) {
            $nacimiento = null;
        }
        if (!$nacimiento) {
            return back()->withErrors(['anio' => 'El ' . $dia->format('d/m') . ' no existe en el año ' . $datos['anio'] . '.'])->withInput();
        }

        if ($datos['tipo'] === 'cliente') {
            $persona = Cliente::findOrFail((int) $datos['persona']);
            $persona->update(['fecha_cumpleanos' => $nacimiento->toDateString()]);
            $nombre = $persona->contacto ?: $persona->nombre;
        } else {
            $id = (int) substr($datos['persona'], 1);
            if (str_starts_with($datos['persona'], 'u')) {
                $persona = User::where('estado', 'activo')->findOrFail($id);
                $persona->update(['fecha_nacimiento' => $nacimiento->toDateString()]);
                $nombre = $persona->name;
            } else {
                $persona = Empleado::where('estado', '!=', 'cesado')->findOrFail($id);
                $persona->update(['fecha_nacimiento' => $nacimiento->toDateString()]);
                $nombre = trim($persona->nombres . ' ' . $persona->apellidos);
            }
        }

        return back()->with('success', "Cumpleaños de {$nombre} registrado: {$dia->format('d/m')}.");
    }
}
