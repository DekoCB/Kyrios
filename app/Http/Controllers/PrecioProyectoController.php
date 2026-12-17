<?php

namespace App\Http\Controllers;

use App\Models\Cotizacion;
use App\Models\PreciosProyectoConfig;
use App\Models\Role;
use App\Services\PrecioProyectoService;
use Illuminate\Http\Request;

/** Precios de proyecto: Administración edita y aplica; el Contador solo consulta. */
class PrecioProyectoController extends Controller
{
    public function __construct(private PrecioProyectoService $service)
    {
    }

    private function esAdmin(): bool
    {
        return auth()->user()?->role?->nombre === Role::ADMINISTRACION;
    }

    private function soloAdmin(): void
    {
        abort_unless($this->esAdmin(), 403, 'Solo Administración puede cambiar los precios de proyecto.');
    }

    /** El Encargado de proyectos solo trabaja con sus propias cotizaciones. */
    private function soloPropias(): bool
    {
        return auth()->user()?->role?->nombre === Role::PROYECTOS;
    }

    public function show(Request $request, Cotizacion $cotizacion)
    {
        abort_if($this->soloPropias() && (int) $cotizacion->user_id !== (int) auth()->id(), 403, 'Solo puedes ver las cotizaciones que registraste.');
        $cotizacion->load(['cliente', 'detalles.producto.proveedores', 'detalles.variante']);

        $enviado = $request->isMethod('post') && $this->esAdmin() && $cotizacion->puede_editarse;
        $p = $this->service->parametros($cotizacion, $enviado ? $request->input('p', []) : null);
        $lineas = $this->service->lineas($cotizacion, $p, $enviado ? $request->input('l', []) : null);
        $tc = $this->service->tipoCambio($cotizacion);
        $calc = $this->service->calcular($lineas, $p, $tc);

        return view('cotizaciones.precios-proyecto', [
            'cotizacion' => $cotizacion, 'p' => $p, 'calc' => $calc, 'tc' => $tc,
            'editable' => $this->esAdmin() && $cotizacion->puede_editarse,
            'esAdmin' => $this->esAdmin(),
            'config' => PreciosProyectoConfig::actual(),
        ]);
    }

    public function aplicar(Request $request, Cotizacion $cotizacion)
    {
        $this->soloAdmin();
        $cotizacion->load(['detalles.producto.proveedores', 'detalles.variante']);
        $p = $this->service->parametros($cotizacion, $request->input('p', []));
        $lineas = $this->service->lineas($cotizacion, $p, $request->input('l', []));
        try {
            $this->service->aplicar($cotizacion, $p, $lineas, $this->service->tipoCambio($cotizacion));
        } catch (\DomainException $e) {
            return redirect()->route('cotizaciones.precios-proyecto', $cotizacion)->with('error', $e->getMessage());
        }

        return redirect()->route('cotizaciones.show', $cotizacion)->with('success', 'Precios de proyecto aplicados a la cotización ' . $cotizacion->codigo . '.');
    }

    public function revertir(Cotizacion $cotizacion)
    {
        $this->soloAdmin();
        try {
            $this->service->revertir($cotizacion);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('cotizaciones.show', $cotizacion)->with('success', 'La cotización volvió a los precios de lista.');
    }

    public function config()
    {
        $cotizaciones = Cotizacion::with('cliente')
            ->where(fn ($q) => $q->where('lista_precios', 'proyecto')->orWhere('estado', 'pendiente'))
            ->when($this->soloPropias(), fn ($q) => $q->where('user_id', auth()->id()))
            ->latest('fecha')->latest('id')->limit(25)->get();

        return view('cotizaciones.precios-proyecto-config', ['config' => PreciosProyectoConfig::actual(), 'editable' => $this->esAdmin(), 'cotizaciones' => $cotizaciones]);
    }

    public function guardarConfig(Request $request)
    {
        $this->soloAdmin();
        $d = $request->validate([
            'factor_euro'         => 'required|numeric|min:1|max:5',
            'factor_margen'       => 'required|numeric|min:1|max:20',
            'descuento'           => 'required|numeric|min:0|max:90',
            'descuento_max'       => 'required|numeric|min:0|max:90',
            'comision'            => 'required|numeric|min:0|max:100',
            'nacionalizacion'     => 'required|numeric|min:0|max:100',
            'nacionalizacion_min' => 'required|numeric|min:0|max:100',
            'nacionalizacion_max' => 'required|numeric|min:0|max:100|gte:nacionalizacion_min',
        ]);
        $d['descuento'] = min($d['descuento'], $d['descuento_max']);
        $d['nacionalizacion'] = min($d['nacionalizacion_max'], max($d['nacionalizacion_min'], $d['nacionalizacion']));
        PreciosProyectoConfig::actual()->update($d);

        return back()->with('success', 'Porcentajes base guardados.');
    }
}
