<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Marketing\ResultadoMensual;
use App\Support\Marketing;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Registro mensual de resultados por red social (carga manual). */
class ResultadoMensualController extends Controller
{
    public function index(Request $request)
    {
        $mes = $this->mes($request->query('mes')) ?? now()->startOfMonth();
        $red = in_array($request->query('red'), ResultadoMensual::REDES, true) ? $request->query('red') : ResultadoMensual::REDES[0];

        $registro = ResultadoMensual::where('red', $red)->whereDate('mes', $mes->toDateString())->first();

        // Historial por red, del mes más reciente al más antiguo, con la variación frente al mes anterior
        $historial = [];
        foreach (ResultadoMensual::REDES as $r) {
            $filas = ResultadoMensual::where('red', $r)->orderByDesc('mes')->limit(24)->get();
            $porMes = $filas->keyBy(fn ($f) => $f->mes->format('Y-m'));
            $historial[$r] = $filas->map(function ($f) use ($porMes) {
                $anterior = $porMes->get($f->mes->copy()->subMonthNoOverflow()->format('Y-m'));

                return [
                    'fila' => $f,
                    'variacion' => collect(['seguidores', 'alcance', 'interacciones'])->mapWithKeys(fn ($c) => [$c => $this->variacion($anterior?->{$c}, $f->{$c})])->all(),
                ];
            })->all();
        }

        // Seguidores por mes de los últimos 12 meses, para el gráfico
        $ultimos = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i));
        $grafico = [
            'etiquetas' => $ultimos->map(fn ($m) => $this->nombreMes($m, true))->all(),
            'series' => collect(ResultadoMensual::REDES)->map(function ($r) use ($ultimos) {
                $datos = ResultadoMensual::where('red', $r)->whereBetween('mes', [$ultimos->first()->toDateString(), $ultimos->last()->toDateString()])->get()->keyBy(fn ($f) => $f->mes->format('Y-m'));

                return [
                    'red' => $r, 'nombre' => Marketing::nombreRed($r), 'color' => Marketing::colorRed($r),
                    'datos' => $ultimos->map(fn ($m) => $datos->get($m->format('Y-m'))?->seguidores)->all(),
                ];
            })->all(),
        ];

        return view('marketing.resultados.index', [
            'mes'        => $mes,
            'red'        => $red,
            'registro'   => $registro,
            'meses'      => collect(range(0, 23))->map(fn ($i) => now()->startOfMonth()->subMonthsNoOverflow($i)),
            'historial'  => $historial,
            'grafico'    => $grafico,
            'controller' => $this,
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'mes'            => ['required', 'date_format:Y-m', function ($atributo, $valor, $fallo) {
                if (($m = $this->mes($valor)) && $m->greaterThan(now()->startOfMonth())) {
                    $fallo('No se pueden registrar resultados de un mes que aún no empieza.');
                }
            }],
            'red'            => ['required', Rule::in(ResultadoMensual::REDES)],
            'seguidores'     => 'nullable|integer|min:0|max:1000000000',
            'alcance'        => 'nullable|integer|min:0|max:1000000000',
            'interacciones'  => 'nullable|integer|min:0|max:1000000000',
            'reproducciones' => 'nullable|integer|min:0|max:1000000000',
            'publicaciones'  => 'nullable|integer|min:0|max:100000',
            'consultas'      => 'nullable|integer|min:0|max:1000000',
            'observaciones'  => 'nullable|string|max:2000',
        ], [
            'mes.date_format' => 'Elija un mes válido.',
            '*.integer'       => 'Escriba solo números enteros.',
            '*.min'           => 'El valor no puede ser negativo.',
        ]);

        $valores = collect(array_keys(ResultadoMensual::INDICADORES))->mapWithKeys(fn ($c) => [$c => $datos[$c] ?? null])->all();
        if (collect($valores)->every(fn ($v) => $v === null) && blank($datos['observaciones'] ?? null)) {
            return back()->withInput()->withErrors(['seguidores' => 'Escriba al menos un indicador o una observación.']);
        }

        $mes = $this->mes($datos['mes']);
        $existia = ResultadoMensual::where('red', $datos['red'])->whereDate('mes', $mes->toDateString())->exists();
        ResultadoMensual::updateOrCreate(
            ['red' => $datos['red'], 'mes' => $mes->toDateString()],
            $valores + ['observaciones' => $datos['observaciones'] ?? null, 'user_id' => $request->user()->id]
        );

        return redirect()->route('marketing.resultados.index', ['mes' => $datos['mes'], 'red' => $datos['red']])
            ->with('success', ($existia ? 'Registro actualizado: ' : 'Registro guardado: ') . Marketing::nombreRed($datos['red']) . ', ' . $this->nombreMes($mes) . '.');
    }

    public function destroy(ResultadoMensual $resultado)
    {
        $resultado->delete();

        return back()->with('success', 'Registro eliminado.');
    }

    private function mes($valor): ?Carbon
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $valor)) {
            return null;
        }

        return Carbon::createFromFormat('!Y-m', $valor)->startOfMonth();
    }

    /** «Diciembre 2026» (o «Dic 2026» en corto). */
    public function nombreMes(Carbon $mes, bool $corto = false): string
    {
        return ucfirst($mes->copy()->locale('es')->translatedFormat($corto ? 'M Y' : 'F Y'));
    }

    /** Variación porcentual entre dos valores; null si falta alguno o el anterior es cero. */
    private function variacion(?int $anterior, ?int $actual): ?float
    {
        return ($anterior === null || $actual === null || $anterior === 0) ? null : round(($actual - $anterior) / $anterior * 100, 1);
    }
}
