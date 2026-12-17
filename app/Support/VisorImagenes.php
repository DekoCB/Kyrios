<?php

namespace App\Support;

use App\Models\Producto;

/** Datos del visor ampliado de fotos: las fotos de cada variante activa del producto y a qué variante se puede subir una nueva. */
class VisorImagenes
{
    public static function datos(Producto $producto): array
    {
        $variantes = $producto->variantesActivas->map(fn ($v) => [
            'id' => $v->id,
            'etiqueta' => trim((EtiquetaProducto::nombreVariante($v) ?: '') . ' ' . ($v->codigo_kyrios ?? $v->sku)),
            'subir' => route('inventario.productos.variantes.imagenes.store', $v),
            'cupo' => max(0, \App\Models\ProductoImagen::MAX_POR_VARIANTE - $v->imagenes->count()),
            'orden_url' => route('inventario.productos.variantes.imagenes.orden', $v),
            'imagenes' => $v->imagenes->map(fn ($i) => self::imagen($i))->values()->all(),
        ])->values()->all();

        // Foto del propio producto (campo imagen), la que se ve en el listado
        $antigua = $producto->imagen_url;

        return [
            'nombre' => EtiquetaProducto::nombrePrincipal($producto),
            'codigo' => $producto->codigo,
            'variantes' => $variantes,
            'antigua' => $antigua,
            'antigua_quitar' => $antigua ? route('inventario.productos.imagen-antigua.destroy', $producto) : null,
        ];
    }

    /** Datos de una foto para el visor. */
    public static function imagen(\App\Models\ProductoImagen $i): array
    {
        return [
            'id' => $i->id, 'url' => $i->url, 'principal' => (bool) $i->es_principal,
            'principal_url' => route('inventario.productos.imagenes.principal', $i),
            'quitar_url' => route('inventario.productos.imagenes.destroy', $i),
        ];
    }

    /** ¿El producto tiene al menos una foto (de variante o antigua)? */
    public static function tieneFoto(Producto $producto): bool
    {
        return $producto->variantesActivas->contains(fn ($v) => $v->imagenes->isNotEmpty()) || filled($producto->imagen);
    }
}
