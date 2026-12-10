<?php

namespace App\Http\Controllers\Catalogo;

use App\Http\Controllers\Controller;
use App\Models\Catalogo\Estilo;
use App\Models\Producto;
use App\Support\Buscador;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Catálogo de estilos de producto: ver, añadir, editar y eliminar. */
class EstiloController extends Controller
{
    public function index(Request $request)
    {
        $consulta = Estilo::query();
        Buscador::aplicar($consulta, $request->query('buscar'), ['nombre', 'slug']);
        if (in_array($request->query('estado'), ['activo', 'inactivo'], true)) {
            $consulta->where('estado', $request->query('estado'));
        }

        $usos = Producto::whereNotNull('estilos')->pluck('estilos')->flatten()->countBy()->all();

        return view('catalogo.estilos.index', ['estilos' => $consulta->orderBy('nombre')->get(), 'usos' => $usos]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:80', Rule::unique('estilos_producto', 'nombre')],
        ], ['nombre.unique' => 'Ese estilo ya existe.']);

        $slug = $base = Str::slug($datos['nombre']) ?: 'estilo';
        for ($i = 2; Estilo::where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }
        Estilo::create(['slug' => $slug, 'nombre' => trim($datos['nombre']), 'estado' => 'activo']);

        return redirect()->route('catalogo.estilos.index')->with('success', 'Estilo «' . trim($datos['nombre']) . '» añadido.');
    }

    public function update(Request $request, Estilo $estilo)
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:80', Rule::unique('estilos_producto', 'nombre')->ignore($estilo->id)],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
        ], ['nombre.unique' => 'Ya hay otro estilo con ese nombre.']);

        // El slug no cambia: es lo que tienen guardado los productos
        $estilo->update(['nombre' => trim($datos['nombre']), 'estado' => $datos['estado']]);

        return redirect()->route('catalogo.estilos.index')->with('success', 'Estilo actualizado.');
    }

    public function destroy(Estilo $estilo)
    {
        $uso = $estilo->uso;
        if ($uso > 0) {
            return back()->with('error', "No se puede eliminar «{$estilo->nombre}»: lo usan {$uso} producto(s). Desactívelo para que no se ofrezca más, o quítelo primero de esos productos.");
        }
        $estilo->delete();

        return redirect()->route('catalogo.estilos.index')->with('success', 'Estilo eliminado.');
    }
}
