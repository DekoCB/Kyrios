<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja a ciertos roles solo mirar: bloquea todo lo que no sea consultar (guardar, editar, eliminar) y las
 * pantallas de alta o edición. Uso: ->middleware('consulta:Encargado de proyectos')
 */
class SoloConsulta
{
    /** Pantallas de lectura que en realidad son formularios de edición. */
    private const FORMULARIOS = ['precios.show', 'precios.edit', 'precios.costos.show', 'users.show'];

    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $rol = $request->user()?->role?->nombre;
        if ($rol && in_array($rol, $roles, true)) {
            $nombre = (string) $request->route()?->getName();
            $esFormulario = preg_match('/\.(create|edit)$/', $nombre) || in_array($nombre, self::FORMULARIOS, true);
            if (!$request->isMethodSafe() || $esFormulario) {
                abort(403, 'Tu perfil solo puede consultar esta sección.');
            }
        }

        return $next($request);
    }
}
