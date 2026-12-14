<?php

namespace App\Http\Controllers;

use App\Models\CalendarioRegistro;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\User;
use App\Support\Buscador;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Calendario del dashboard: anotar un cumpleaños o un evento de la empresa en el día pulsado, y quitarlos. */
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

    /** Apunta en el calendario un cumpleaños (equipo o cliente, con el nombre escrito libremente) o un evento importante de la empresa. */
    public function store(Request $request)
    {
        $datos = $request->validate([
            'tipo'   => 'required|in:equipo,cliente,evento,feriado',
            'anual'  => 'nullable|boolean',
            'nombre' => 'required|string|min:2|max:150',
            'fecha'  => 'required|date_format:Y-m-d',
            'hora'   => 'nullable|date_format:H:i',
        ], ['nombre.required' => 'Escriba el nombre.', 'nombre.min' => 'Escriba el nombre.']);

        $dia = Carbon::createFromFormat('!Y-m-d', $datos['fecha']);
        if ($dia->format('Y-m-d') !== $datos['fecha']) {
            return back()->withErrors(['fecha' => 'Esa fecha no existe.'])->withInput();
        }

        $tipo = ['equipo' => CalendarioRegistro::CUMPLE_EQUIPO, 'cliente' => CalendarioRegistro::CUMPLE_CLIENTE, 'evento' => CalendarioRegistro::EVENTO, 'feriado' => CalendarioRegistro::FERIADO][$datos['tipo']];
        $nombre = trim(preg_replace('/\s+/', ' ', $datos['nombre']));

        CalendarioRegistro::create([
            'tipo'       => $tipo,
            'nombre'     => $nombre,
            'fecha'      => $datos['fecha'],
            'hora'       => $tipo === CalendarioRegistro::EVENTO ? ($datos['hora'] ?? null) : null,
            'anual'      => $tipo === CalendarioRegistro::FERIADO && $request->boolean('anual'),
            'creado_por' => $request->user()->id,
        ]);

        return back()->with('success', match ($tipo) {
            CalendarioRegistro::EVENTO => "Evento «{$nombre}» anotado el {$dia->format('d/m')}.",
            CalendarioRegistro::FERIADO => "Feriado «{$nombre}» añadido el {$dia->format('d/m')}.",
            default => "Cumpleaños de {$nombre} anotado: {$dia->format('d/m')}.",
        });
    }

    /** Quita un cumpleaños que viene de la ficha de un usuario, colaborador o cliente (borra su fecha de nacimiento). */
    public function quitarFicha(string $persona, \App\Services\CumpleanosService $servicio)
    {
        $nombre = $servicio->quitarDeFicha($persona);

        return $nombre === null
            ? back()->with('error', 'Ese cumpleaños ya no está en el calendario.')
            : back()->with('success', 'Se quitó el cumpleaños de ' . $nombre . ' (se borró la fecha de su ficha).');
    }

    public function destroy(CalendarioRegistro $registro)
    {
        $registro->delete();

        return back()->with('success', 'Se quitó «' . $registro->nombre . '» del calendario.');
    }
}
