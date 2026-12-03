<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Marketing\RecursoMarca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Biblioteca de identidad corporativa: manual de marca y logotipos. Solo para Marketing y Administración. */
class RecursoMarcaController extends Controller
{
    private const FORMATOS = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'ai', 'eps', 'psd', 'zip'];

    public function index()
    {
        $recursos = RecursoMarca::with('usuario')->orderByDesc('vigente')->orderByDesc('id')->get()->groupBy('categoria');

        return view('marketing.marca.index', ['recursos' => $recursos]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'categoria' => ['required', Rule::in(array_keys(RecursoMarca::CATEGORIAS))],
            'titulo'    => 'required|string|max:150',
            'version'   => 'nullable|string|max:40',
            'notas'     => 'nullable|string|max:1000',
            'archivo'   => 'required|file|max:51200|mimes:' . implode(',', self::FORMATOS),
        ], [
            'archivo.required' => 'Elija el archivo.',
            'archivo.mimes'    => 'Formatos permitidos: ' . strtoupper(implode(', ', self::FORMATOS)) . '.',
            'archivo.max'      => 'El archivo puede pesar hasta 50 MB.',
        ]);

        $archivo = $request->file('archivo');
        $ruta = $archivo->store('marketing/marca', RecursoMarca::DISCO);

        // La versión nueva pasa a ser la vigente; las anteriores del mismo título quedan en el historial
        RecursoMarca::where('categoria', $datos['categoria'])->where('titulo', $datos['titulo'])->update(['vigente' => false]);
        RecursoMarca::create([
            'categoria' => $datos['categoria'], 'titulo' => $datos['titulo'], 'version' => $datos['version'] ?? null, 'notas' => $datos['notas'] ?? null,
            'formato' => strtolower($archivo->getClientOriginalExtension()), 'ruta' => $ruta, 'nombre_original' => $archivo->getClientOriginalName(),
            'mime' => $archivo->getMimeType(), 'tamano' => $archivo->getSize(), 'vigente' => true, 'user_id' => $request->user()->id,
        ]);

        return redirect()->route('marketing.marca.index')->with('success', 'Archivo guardado en ' . RecursoMarca::CATEGORIAS[$datos['categoria']][0] . '.');
    }

    public function descargar(RecursoMarca $recurso)
    {
        abort_unless(Storage::disk(RecursoMarca::DISCO)->exists($recurso->ruta), 404);

        return Storage::disk(RecursoMarca::DISCO)->download($recurso->ruta, $recurso->nombre_original);
    }

    /** Vista previa en pantalla: solo imágenes JPG, PNG o WEBP (el resto se descarga, para no ejecutar nada subido). */
    public function ver(RecursoMarca $recurso)
    {
        abort_unless($recurso->es_imagen && Storage::disk(RecursoMarca::DISCO)->exists($recurso->ruta), 404);

        return response()->file(Storage::disk(RecursoMarca::DISCO)->path($recurso->ruta), ['Content-Type' => $recurso->mime ?: 'image/png', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(RecursoMarca $recurso)
    {
        Storage::disk(RecursoMarca::DISCO)->delete($recurso->ruta);
        $recurso->delete();

        // Si era la vigente, la más reciente que quede del mismo título la reemplaza
        $quedan = RecursoMarca::where('categoria', $recurso->categoria)->where('titulo', $recurso->titulo)->orderByDesc('id')->get();
        if ($quedan->isNotEmpty() && !$quedan->contains('vigente', true)) {
            $quedan->first()->update(['vigente' => true]);
        }

        return back()->with('success', 'Archivo eliminado.');
    }
}
