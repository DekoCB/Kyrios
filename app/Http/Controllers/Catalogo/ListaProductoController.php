<?php

namespace App\Http\Controllers\Catalogo;

use App\Http\Controllers\Controller;
use App\Models\Catalogo\OpcionProducto;
use App\Models\Catalogo\TipoLuminaria;
use App\Models\Catalogo\TipoProducto;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Administración gestiona las opciones de las listas desplegables del producto. */
class ListaProductoController extends Controller
{
    /** Catálogos con código (forman parte del código KY-): se agregan, renombran y desactivan; no se borran. */
    private const TIPOS = [
        'tipo_producto'  => [TipoProducto::class, 'tipos_producto', 'Tipo de producto'],
        'tipo_luminaria' => [TipoLuminaria::class, 'tipos_luminaria', 'Tipo de luminaria (Aplicación 1)'],
    ];

    public function index(Request $request)
    {
        $titulos = array_map(fn ($t) => $t[2], self::TIPOS) + OpcionProducto::titulos();
        $lista = array_key_exists((string) $request->query('lista'), $titulos) ? $request->query('lista') : 'tipo_producto';
        $conCodigo = isset(self::TIPOS[$lista]);

        return view('catalogo.listas.index', [
            'titulos'   => $titulos,
            'lista'     => $lista,
            'conCodigo' => $conCodigo,
            'opciones'  => $conCodigo
                ? self::TIPOS[$lista][0]::orderBy('nombre')->get()
                : OpcionProducto::where('lista', $lista)->orderBy('orden')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'lista' => ['required', Rule::in(array_keys(OpcionProducto::titulos()))],
            'valor' => ['required', 'string', 'max:' . $this->largo($request->input('lista'))],
        ]);
        $valor = trim(preg_replace('/\s+/', ' ', $datos['valor']));
        $this->sinRepetir($datos['lista'], $valor);

        OpcionProducto::create(['lista' => $datos['lista'], 'valor' => $valor, 'estado' => 'activo',
            'orden' => (int) OpcionProducto::where('lista', $datos['lista'])->max('orden') + 1]);

        return $this->volver($datos['lista'], "«{$valor}» añadido.");
    }

    public function update(Request $request, OpcionProducto $opcion)
    {
        $datos = $request->validate([
            'valor'  => ['required', 'string', 'max:' . $this->largo($opcion->lista)],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
        ]);
        $valor = trim(preg_replace('/\s+/', ' ', $datos['valor']));
        $this->sinRepetir($opcion->lista, $valor, $opcion->id);
        $opcion->update(['valor' => $valor, 'estado' => $datos['estado']]);

        return $this->volver($opcion->lista, 'Opción actualizada.');
    }

    public function destroy(OpcionProducto $opcion)
    {
        $opcion->delete();

        return $this->volver($opcion->lista, 'Opción eliminada. Los productos que ya la tenían la conservan.');
    }

    public function storeTipo(Request $request, string $catalogo)
    {
        abort_unless(isset(self::TIPOS[$catalogo]), 404);
        [$modelo, $tabla] = self::TIPOS[$catalogo];
        $request->merge(['codigo' => mb_strtoupper(trim((string) $request->input('codigo')))]);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique($tabla, 'nombre')],
            // En los tipos de luminaria el PDF repite códigos a propósito
            'codigo' => array_merge(['required', 'regex:/^[A-Z0-9]{2}$/'], $catalogo === 'tipo_producto' ? [Rule::unique($tabla, 'codigo')] : []),
            'usa_luminaria' => 'nullable|boolean',
        ], ['codigo.regex' => 'El código son 2 letras o números.', 'codigo.unique' => 'Ese código ya está en uso.', 'nombre.unique' => 'Ese nombre ya existe.']);

        $modelo::create(['codigo' => $datos['codigo'], 'nombre' => trim($datos['nombre']), 'estado' => 'activo']
            + ($catalogo === 'tipo_producto' ? ['caso_codigo' => $request->boolean('usa_luminaria') ? 'con_luminaria' : 'sin_luminaria'] : []));

        return $this->volver($catalogo, 'Tipo añadido.');
    }

    public function updateTipo(Request $request, string $catalogo, int $id)
    {
        abort_unless(isset(self::TIPOS[$catalogo]), 404);
        [$modelo, $tabla] = self::TIPOS[$catalogo];
        $tipo = $modelo::findOrFail($id);
        // El código no cambia: ya está dentro de los códigos de producto
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique($tabla, 'nombre')->ignore($tipo->id)],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
        ], ['nombre.unique' => 'Ese nombre ya existe.']);
        $tipo->update(['nombre' => trim($datos['nombre']), 'estado' => $datos['estado']]);

        return $this->volver($catalogo, 'Tipo actualizado.');
    }

    /** Lo que entra en la columna del producto o la variante donde se guarda el texto. */
    private function largo(?string $lista): int
    {
        return (int) config("kyrios.listas.{$lista}.largo", 60);
    }

    private function sinRepetir(string $lista, string $valor, ?int $salvo = null): void
    {
        $existe = OpcionProducto::where('lista', $lista)->when($salvo, fn ($q) => $q->whereKeyNot($salvo))->pluck('valor')
            ->contains(fn ($v) => OpcionProducto::normalizar($v) === OpcionProducto::normalizar($valor));
        if ($existe) {
            throw ValidationException::withMessages(['valor' => 'Esa opción ya existe.']);
        }
    }

    private function volver(string $lista, string $mensaje)
    {
        return redirect()->route('catalogo.listas.index', ['lista' => $lista])->with('success', $mensaje);
    }
}
