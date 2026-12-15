<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\PreciosProyectoConfig;
use App\Models\TipoCambio;
use Illuminate\Support\Facades\DB;

/**
 * Precios de proyecto (solo Administración y Contador los ven):
 *   precio (USD, sin IGV) = costo de fábrica sin IGV × 1,3 (solo proveedor europeo) × factor de margen ÷ (1 − descuento/comisión)
 * El costo de fábrica y el flete ya incluyen IGV; el IGV se suma una sola vez, a la venta.
 */
class PrecioProyectoService
{
    public const IGV = 1.18;

    private const PAISES_EUROPEOS = [
        'españa', 'italia', 'portugal', 'alemania', 'francia', 'holanda', 'países bajos', 'paises bajos', 'bélgica', 'belgica',
        'austria', 'suiza', 'grecia', 'polonia', 'república checa', 'republica checa', 'dinamarca', 'suecia', 'finlandia',
        'irlanda', 'reino unido', 'hungría', 'hungria', 'rumania', 'eslovenia', 'croacia', 'eslovaquia', 'europa', 'noruega',
    ];

    public function esPaisEuropeo(?string $pais): bool
    {
        return $pais !== null && in_array(mb_strtolower(trim($pais)), self::PAISES_EUROPEOS, true);
    }

    /** Parámetros efectivos: lo guardado en la cotización o, si no hay, los porcentajes base. */
    public function parametros(Cotizacion $cotizacion, ?array $enviados = null): array
    {
        $c = PreciosProyectoConfig::actual();
        $guardado = $cotizacion->proyecto_calculo['parametros'] ?? [];
        $p = array_merge([
            'factor_euro'     => (float) $c->factor_euro,
            'factor_margen'   => (float) $c->factor_margen,
            'descuento'       => (float) $c->descuento,
            'comision'        => (float) $c->comision,
            'nacionalizacion' => (float) $c->nacionalizacion,
        ], $guardado, array_filter($enviados ?? [], fn ($v) => $v !== null && $v !== ''));

        $p['factor_margen']   = max(1.0, (float) $p['factor_margen']);
        $p['descuento']       = min((float) $c->descuento_max, max(0.0, (float) $p['descuento']));
        $p['comision']        = min(100.0, max(0.0, (float) $p['comision']));
        $p['nacionalizacion'] = min((float) $c->nacionalizacion_max, max((float) $c->nacionalizacion_min, (float) $p['nacionalizacion']));
        $p['factor_euro']     = max(1.0, (float) $p['factor_euro']);

        return $p;
    }

    /** Líneas de la cotización con su costo, flete y marca de proveedor europeo (lo enviado por la persona manda). */
    public function lineas(Cotizacion $cotizacion, array $p, ?array $enviadas = null): array
    {
        $cotizacion->loadMissing('detalles.producto.proveedores', 'detalles.variante');
        $guardadas = collect($cotizacion->proyecto_calculo['lineas'] ?? [])->keyBy('clave');
        $originales = collect($cotizacion->proyecto_calculo['originales'] ?? []);

        $lineas = [];
        foreach ($cotizacion->detalles as $d) {
            $clave = $d->producto_id . '-' . ($d->variante_id ?? 0);
            $g = $guardadas->get($clave, []);
            $e = $enviadas[$clave] ?? [];
            $costoBase = (float) ($d->variante?->precio_fabrica ?? 0);
            $europeo = $d->producto?->proveedores->contains(fn ($pv) => $this->esPaisEuropeo($pv->pais)) ?? false;

            $pick = fn (string $k, $def) => array_key_exists($k, $e) && $e[$k] !== '' && $e[$k] !== null ? $e[$k] : ($g[$k] ?? $def);

            $lineas[] = [
                'clave'       => $clave,
                'detalle_id'  => $d->id,
                'codigo'      => $d->codigo,
                'descripcion' => $d->descripcion,
                'cantidad'    => (int) $d->cantidad,
                'costo'       => (float) $pick('costo', $costoBase),
                'flete'       => (float) $pick('flete', 0),
                'europeo'     => $enviadas !== null ? !empty($e['europeo']) : (bool) ($g['europeo'] ?? $europeo),
                'margen'      => max(1.0, (float) ($e['margen'] ?? $g['margen'] ?? $p['factor_margen'])),
                // precio de lista que tenía la línea antes de aplicar (sin IGV, en soles)
                'precio_lista' => (float) ($originales->firstWhere('clave', $clave)['precio_unitario'] ?? $d->precio_unitario),
            ];
        }

        return $lineas;
    }

    /** Cálculo puro. Todo en dólares, salvo lo marcado «_pen». */
    public function calcular(array $lineas, array $p, float $tc): array
    {
        $d = $p['descuento'] / 100;
        $out = [];
        $venta = $compra = 0.0;
        $sinCosto = 0;

        foreach ($lineas as $l) {
            $costoSinIgv = $l['costo'] / self::IGV;
            $base = $costoSinIgv * ($l['europeo'] ? $p['factor_euro'] : 1.0);
            $precio = $l['costo'] > 0 ? round($base * $l['margen'] / (1 - $d), 4) : 0.0;
            $sinCosto += $l['costo'] > 0 ? 0 : 1;
            $venta += $precio * $l['cantidad'];
            $compra += ($l['costo'] + $l['flete']) / self::IGV * $l['cantidad'];

            $out[] = $l + [
                'precio_usd'     => $precio,
                'precio_pen'     => round($precio * $tc, 4),
                'precio_pen_igv' => round(round($precio * $tc, 4) * self::IGV, 4),
                'sin_costo'      => $l['costo'] <= 0,
            ];
        }

        $nacionalizacion = $compra * $p['nacionalizacion'] / 100;
        $comision = $venta * $p['comision'] / 100;

        return [
            'lineas'  => $out,
            'totales' => [
                'venta_sin_igv'   => round($venta, 2),
                'igv'             => round($venta * 0.18, 2),
                'venta'           => round($venta * self::IGV, 2),
                'compra'          => round($compra, 2),           // costo + flete, sin IGV
                'nacionalizacion' => round($nacionalizacion, 2),
                'comision'        => round($comision, 2),
                'ganancia'        => round($venta - $compra - $nacionalizacion - $comision, 2),
                'margen_pct'      => $venta > 0 ? round(($venta - $compra - $nacionalizacion - $comision) / $venta * 100, 1) : 0.0,
                'sin_costo'       => $sinCosto,
                'tc'              => $tc,
            ],
        ];
    }

    /** Congela los precios de proyecto en la cotización (solo pendientes). Guarda los de lista para poder volver. */
    public function aplicar(Cotizacion $cotizacion, array $p, array $lineas, float $tc): Cotizacion
    {
        return DB::transaction(function () use ($cotizacion, $p, $lineas, $tc) {
            $cotizacion = Cotizacion::lockForUpdate()->findOrFail($cotizacion->id);
            if (!$cotizacion->puede_editarse) {
                throw new \DomainException('Solo se pueden cambiar los precios de una cotización pendiente.');
            }
            $calc = $this->calcular($lineas, $p, $tc);
            if ($calc['totales']['sin_costo'] > 0) {
                throw new \DomainException('Hay ' . $calc['totales']['sin_costo'] . ' producto(s) sin costo de fábrica: complete el costo en esa línea antes de aplicar.');
            }

            $cotizacion->loadMissing('detalles');
            $originales = $cotizacion->lista_precios === 'proyecto'
                ? ($cotizacion->proyecto_calculo['originales'] ?? [])
                : $cotizacion->detalles->map(fn ($d) => ['clave' => $d->producto_id . '-' . ($d->variante_id ?? 0), 'precio_unitario' => (float) $d->precio_unitario])->all();

            $porClave = collect($calc['lineas'])->keyBy('clave');
            $subtotal = 0.0;
            $total = 0.0;
            foreach ($cotizacion->detalles as $d) {
                $l = $porClave->get($d->producto_id . '-' . ($d->variante_id ?? 0));
                if (!$l) {
                    continue;
                }
                $sin = $l['precio_pen'];
                $con = $l['precio_pen_igv'];
                $d->update([
                    'precio_unitario'  => $sin,
                    'precio_con_igv'   => $con,
                    'subtotal'         => round($sin * $d->cantidad, 2),
                    'subtotal_con_igv' => round($con * $d->cantidad, 2),
                ]);
                $subtotal += round($sin * $d->cantidad, 2);
                $total += round($con * $d->cantidad, 4);
            }
            $subtotal = round($subtotal, 2);
            $total = round($total, 2);

            $cotizacion->update([
                'subtotal' => $subtotal, 'igv' => round($total - $subtotal, 2), 'total' => $total,
                'lista_precios'    => 'proyecto',
                'proyecto_calculo' => [
                    'parametros' => $p,
                    'lineas'     => collect($lineas)->map(fn ($l) => collect($l)->only(['clave', 'costo', 'flete', 'europeo', 'margen'])->all())->all(),
                    'originales' => $originales,
                    'totales'    => $calc['totales'],
                    'aplicado_por' => auth()->id(),
                    'aplicado_en'  => now()->toDateTimeString(),
                ],
            ]);

            return $cotizacion;
        });
    }

    /** Vuelve a los precios de lista que tenía la cotización antes de aplicar los de proyecto. */
    public function revertir(Cotizacion $cotizacion): Cotizacion
    {
        return DB::transaction(function () use ($cotizacion) {
            $cotizacion = Cotizacion::lockForUpdate()->findOrFail($cotizacion->id);
            if (!$cotizacion->puede_editarse) {
                throw new \DomainException('Solo se pueden cambiar los precios de una cotización pendiente.');
            }
            if ($cotizacion->lista_precios !== 'proyecto') {
                return $cotizacion;
            }
            $originales = collect($cotizacion->proyecto_calculo['originales'] ?? [])->keyBy('clave');
            $subtotal = $total = 0.0;
            foreach ($cotizacion->detalles as $d) {
                $o = $originales->get($d->producto_id . '-' . ($d->variante_id ?? 0));
                if (!$o) {
                    $subtotal += (float) $d->subtotal;
                    $total += (float) $d->subtotal_con_igv;
                    continue;
                }
                $sin = (float) $o['precio_unitario'];
                $con = round($sin * self::IGV, 4);
                $d->update(['precio_unitario' => $sin, 'precio_con_igv' => $con, 'subtotal' => round($sin * $d->cantidad, 2), 'subtotal_con_igv' => round($con * $d->cantidad, 2)]);
                $subtotal += round($sin * $d->cantidad, 2);
                $total += round($con * $d->cantidad, 4);
            }
            $subtotal = round($subtotal, 2);
            $total = round($total, 2);
            $cotizacion->update(['subtotal' => $subtotal, 'igv' => round($total - $subtotal, 2), 'total' => $total, 'lista_precios' => 'lista', 'proyecto_calculo' => null]);

            return $cotizacion;
        });
    }

    public function tipoCambio(Cotizacion $cotizacion): float
    {
        return TipoCambio::ventaDelDia($cotizacion->fecha);
    }
}
