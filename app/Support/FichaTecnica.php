<?php

namespace App\Support;

use App\Models\Producto;
use App\Models\ProductoImagen;
use App\Models\ProductoVariante;

/**
 * Datos de la ficha técnica en PDF de un producto (una hoja por variante). Una sola fuente para la ficha del producto y para la de
 * una cotización. Lo que manda, de mayor a menor:
 *   1. lo que se editó en esa línea de la proforma (especificaciones e imágenes de la cotización),
 *   2. lo que se editó en la ficha de la variante (o del producto, si no tiene variantes),
 *   3. lo que sale automáticamente de los datos del producto.
 */
class FichaTecnica
{
    public const MAX_FOTOS = 2;

    /** Ficha editada de la variante o, si no tiene variantes, del producto: [aplicaciones, filas => [[k, v]], imagenes => [ids]] o null. */
    public static function personalizada(Producto $producto, ?ProductoVariante $variante): ?array
    {
        $f = $variante ? $variante->ficha_personalizada : $producto->ficha_personalizada;

        return is_array($f) ? $f : null;
    }

    /** @return array{titulo:string, fotos:\Illuminate\Support\Collection, filas:array<string,string>, aplicaciones:string, sello:bool} */
    public static function para(Producto $producto, ?ProductoVariante $variante, $detalle = null): array
    {
        $propia = self::personalizada($producto, $variante);
        $datos = FichaProducto::producto($producto) + ($variante ? FichaProducto::variante($variante) : []);

        // Imágenes
        if ($detalle && is_array($detalle->imagenes ?? null)) {
            $fotos = LineaProforma::fotos($detalle);
        } elseif ($propia && isset($propia['imagenes'])) {
            $fotos = collect($propia['imagenes'])->map(function ($id) use ($producto) {
                $im = ProductoImagen::find($id);

                return $im && $im->producto_id === $producto->id ? FichaProducto::imagenDataUri($im) : null;
            })->filter()->take(self::MAX_FOTOS)->values();
        } else {
            $fotos = self::imagenesAutomaticas($producto, $variante)->map(fn ($im) => FichaProducto::imagenDataUri($im))->filter()->values();
        }

        // Especificaciones
        if ($detalle && is_array($detalle->especificaciones ?? null)) {
            $filas = LineaProforma::especificaciones($detalle);
        } elseif ($propia && isset($propia['filas'])) {
            $filas = self::filasDe($propia['filas']);
        } else {
            $filas = self::filasAutomaticas($datos, $producto, $variante);
        }

        $aplicaciones = ($propia && array_key_exists('aplicaciones', $propia) && $propia['aplicaciones'] !== null)
            ? (string) $propia['aplicaciones'] : self::aplicacionesAutomaticas($producto, $datos);

        return [
            'titulo' => $detalle ? $detalle->nombre_mostrar : EtiquetaProducto::documento($producto, $variante),
            'fotos' => $fotos,
            'filas' => $filas,
            'aplicaciones' => $aplicaciones,
            'sello' => str_contains(mb_strtoupper(($datos['Fuente de luz'] ?? '') . ' ' . ($datos['Tipo de lámpara'] ?? '')), 'LED'),
        ];
    }

    /** Una hoja por producto (y variante) cotizado, en el orden de la proforma; dos líneas iguales (mismo producto y mismas ediciones) comparten hoja. */
    public static function deCotizacion($cotizacion): array
    {
        return SeccionesProforma::ordenar($cotizacion->detalles, $cotizacion->formato)
            ->unique(fn ($d) => $d->producto_id . '-' . ($d->variante_id ?? 0) . '-' . md5(json_encode([$d->especificaciones, $d->imagenes])))
            ->filter(fn ($d) => $d->producto)
            ->map(fn ($d) => self::para($d->producto, $d->variante, $d))->values()->all();
    }

    /** Lo que saldría sin ninguna edición (para precargar el editor y para «volver a lo automático»). */
    public static function automatica(Producto $producto, ?ProductoVariante $variante): array
    {
        $datos = FichaProducto::producto($producto) + ($variante ? FichaProducto::variante($variante) : []);

        return [
            'filas' => self::filasAutomaticas($datos, $producto, $variante),
            'aplicaciones' => self::aplicacionesAutomaticas($producto, $datos),
            'imagenes' => self::imagenesAutomaticas($producto, $variante)->pluck('id')->all(),
        ];
    }

    /** Todas las imágenes del producto que se pueden elegir: las de la variante y luego las del producto. */
    public static function imagenesDisponibles(Producto $producto, ?ProductoVariante $variante): \Illuminate\Support\Collection
    {
        $lista = collect();
        if ($variante) {
            $lista = $lista->merge($variante->imagenes()->orderByDesc('es_principal')->orderBy('orden')->get());
        }

        return $lista->merge($producto->imagenes()->get())->unique('id')->values();
    }

    private static function imagenesAutomaticas(Producto $producto, ?ProductoVariante $variante): \Illuminate\Support\Collection
    {
        $fotos = collect();
        if ($variante) {
            $fotos = $variante->imagenes()->orderByDesc('es_principal')->orderBy('orden')->limit(self::MAX_FOTOS)->get();
        }
        if ($fotos->isEmpty()) {
            $fotos = $producto->imagenes()->limit(self::MAX_FOTOS)->get();
        }

        return $fotos;
    }

    /** [[k, v], …] → [k => v], sin filas incompletas. */
    private static function filasDe(array $filas): array
    {
        $salida = [];
        foreach ($filas as $f) {
            $k = trim((string) ($f['k'] ?? ''));
            $v = trim((string) ($f['v'] ?? ''));
            if ($k !== '' && $v !== '') {
                $salida[$k] = $v;
            }
        }

        return $salida;
    }

    private static function filasAutomaticas(array $datos, Producto $producto, ?ProductoVariante $variante): array
    {
        $mat = collect([$datos['Material principal'] ?? null, $datos['Material secundario'] ?? null])->filter()->implode(' | ');
        $medidas = collect([
            isset($datos['Diámetro']) ? 'Ø' . str_replace(' mm', '', $datos['Diámetro']) : null,
            isset($datos['Largo']) ? str_replace(' mm', '', $datos['Largo']) : null,
            isset($datos['Ancho']) ? str_replace(' mm', '', $datos['Ancho']) : null,
            isset($datos['Profundidad']) ? str_replace(' mm', '', $datos['Profundidad']) : null,
            isset($datos['Alto']) ? str_replace(' mm', '', $datos['Alto']) : null,
        ])->filter()->implode('*');

        return array_filter([
            'Modelo' => $variante?->codigo_fabricante ?: ($variante?->codigo_kyrios ?: $producto->codigo),
            'Montaje' => $datos['Tipos de instalación'] ?? null,
            'Material' => $mat ?: null,
            'Acabado' => $datos['Acabado'] ?? ($datos['Color'] ?? null),
            'Potencia' => $datos['Potencia'] ?? null,
            'Flujo luminoso' => $datos['Lúmenes'] ?? null,
            'Eficacia' => $datos['Eficiencia'] ?? null,
            'Voltaje' => $datos['Voltaje'] ?? null,
            'Temperatura de color' => $datos['Temperatura de color'] ?? null,
            'IP' => $datos['IP'] ?? null,
            'CRI' => $datos['CRI'] ?? null,
            'Ángulo' => $datos['Ángulo del haz'] ?? ($datos['Ángulo de apertura'] ?? null),
            'Dimensiones (mm)' => $medidas !== '' ? $medidas . ' mm' : null,
            'Vida útil' => $datos['Vida útil'] ?? null,
            'Garantía' => $datos['Garantía'] ?? null,
        ], fn ($x) => filled($x));
    }

    private static function aplicacionesAutomaticas(Producto $producto, array $datos): string
    {
        return filled($producto->descripcion) ? (string) $producto->descripcion
            : collect([$datos['Tipo de luminaria'] ?? null, isset($datos['Uso']) ? 'para uso ' . mb_strtolower($datos['Uso']) : null, $datos['Aplicación'] ?? null])->filter()->implode(' · ');
    }
}
