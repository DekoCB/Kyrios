<?php

namespace App\Support;

use App\Models\ProductoImagen;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Lo que sale de cada producto en el anexo de la proforma: sus especificaciones y sus imágenes.
 * Por defecto son las del producto; si la línea se personalizó (especificaciones / imagenes), mandan esas.
 */
class LineaProforma
{
    public const MAX_ESPECIFICACIONES = 30;
    public const MAX_IMAGENES = 3;

    /** Nombre de la línea tal como va en la proforma: producto, código de fábrica y procedencia. */
    public static function descripcion($detalle): string
    {
        $p = $detalle->producto;
        $v = $detalle->variante;
        $nombre = $p ? EtiquetaProducto::documento($p, $v) : 'Producto';
        $codigoFab = $v?->codigo_fabricante;

        return trim($nombre . ($codigoFab ? " ({$codigoFab})" : '') . ($p?->procedencia ? ' ' . mb_strtoupper($p->procedencia) : ''));
    }

    /** Especificaciones automáticas, tal como salían antes de poder editarlas. @return array<string,string> */
    public static function especificacionesAutomaticas($detalle): array
    {
        $p = $detalle->producto;
        $v = $detalle->variante;
        $datos = $p ? (FichaProducto::producto($p) + ($v ? FichaProducto::variante($v) : [])) : [];
        $mat = collect([$datos['Material principal'] ?? null, $datos['Material secundario'] ?? null])->filter()->implode(', ');

        return array_filter([
            'Acabado' => $datos['Acabado'] ?? ($datos['Color'] ?? null),
            'Materiales' => $mat ?: null,
            'Largo' => $datos['Largo'] ?? null,
            'Alto' => $datos['Alto'] ?? null,
            'Ancho' => $datos['Ancho'] ?? null,
            'Profundidad' => $datos['Profundidad'] ?? null,
            'Diámetro' => $datos['Diámetro'] ?? null,
            'Potencia' => $datos['Potencia'] ?? null,
            'Temperatura de color' => $datos['Temperatura de color'] ?? null,
            'IP' => $datos['IP'] ?? null,
        ], fn ($x) => filled($x));
    }

    /** Las que van en la proforma: las editadas de la línea o, si no se tocó, las automáticas. @return array<string,string> */
    public static function especificaciones($detalle): array
    {
        $propias = $detalle->especificaciones ?? null;
        if (!is_array($propias)) {
            return self::especificacionesAutomaticas($detalle);
        }

        $salida = [];
        foreach ($propias as $fila) {
            $k = trim((string) ($fila['k'] ?? ''));
            $v = trim((string) ($fila['v'] ?? ''));
            if ($k !== '' && $v !== '') {
                $salida[$k] = $v;
            }
        }

        return $salida;
    }

    /** Todas las imágenes del producto que se pueden elegir: las de su variante y luego las del producto. */
    public static function imagenesDisponibles($detalle): Collection
    {
        $lista = collect();
        if ($detalle->variante) {
            $lista = $lista->merge($detalle->variante->imagenes()->orderByDesc('es_principal')->orderBy('orden')->get());
        }
        if ($detalle->producto) {
            $lista = $lista->merge($detalle->producto->imagenes()->get());
        }

        return $lista->unique('id')->values();
    }

    /** Imágenes automáticas (las 2 primeras de la variante o, si no tiene, del producto). */
    private static function imagenesAutomaticas($detalle): Collection
    {
        $imagenes = collect();
        if ($detalle->variante) {
            $imagenes = $detalle->variante->imagenes()->orderByDesc('es_principal')->orderBy('orden')->limit(2)->get();
        }
        if ($imagenes->isEmpty() && $detalle->producto) {
            $imagenes = $detalle->producto->imagenes()->limit(2)->get();
        }

        return $imagenes;
    }

    /** Imágenes de la proforma como data-URI, en el orden elegido. @return Collection<int,string> */
    public static function fotos($detalle): Collection
    {
        $propias = $detalle->imagenes ?? null;
        if (!is_array($propias)) {
            return self::imagenesAutomaticas($detalle)->map(fn ($im) => FichaProducto::imagenDataUri($im))->filter()->values();
        }

        return collect($propias)->take(self::MAX_IMAGENES)->map(function ($i) use ($detalle) {
            if (isset($i['ruta'])) {
                return self::dataUriDeRuta((string) $i['ruta']);
            }
            // Solo imágenes del propio producto: un id ajeno no se imprime
            $im = ProductoImagen::find($i['id'] ?? 0);

            return $im && $im->producto_id === $detalle->producto_id ? FichaProducto::imagenDataUri($im) : null;
        })->filter()->values();
    }

    /** Referencias guardadas de las imágenes en uso (para precargar el editor): [{tipo, id|ruta, url}]. */
    public static function imagenesEnUso($detalle): array
    {
        $propias = $detalle->imagenes ?? null;
        $filas = is_array($propias) ? $propias : self::imagenesAutomaticas($detalle)->map(fn ($im) => ['id' => $im->id])->all();

        return collect($filas)->map(function ($i) {
            if (isset($i['ruta'])) {
                return Storage::disk('public')->exists($i['ruta']) ? ['ruta' => $i['ruta'], 'url' => Storage::disk('public')->url($i['ruta'])] : null;
            }
            $im = ProductoImagen::find($i['id'] ?? 0);

            return $im ? ['id' => $im->id, 'url' => $im->url] : null;
        })->filter()->values()->all();
    }

    private static function dataUriDeRuta(string $ruta): ?string
    {
        if (!str_starts_with($ruta, 'cotizaciones/lineas/')) {
            return null;
        }
        $archivo = Storage::disk('public')->path($ruta);
        if (!is_file($archivo) || filesize($archivo) > 3_000_000) {
            return null;
        }
        $mime = mime_content_type($archivo) ?: 'image/jpeg';

        return in_array($mime, ['image/jpeg', 'image/png'], true) ? 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($archivo)) : null;
    }
}
