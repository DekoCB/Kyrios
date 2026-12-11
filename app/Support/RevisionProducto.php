<?php

namespace App\Support;

use App\Models\Producto;

/**
 * Qué datos le faltan a un producto. Cada pendiente trae el texto, su nivel («falta»: afecta ventas o documentos;
 * «sugerido»: mejora la ficha) y, si se puede, a dónde ir a completarlo.
 */
class RevisionProducto
{
    /** @return array<int,array{clave:string,texto:string,nivel:string,enlace:?string}> */
    public static function pendientes(Producto $p, bool $conPrecio = false): array
    {
        $editar = route('inventario.productos.edit', $p);
        $ficha = route('inventario.productos.ficha.editar', $p);
        $variantes = $p->variantesActivas;
        $r = [];
        $falta = function (string $clave, string $texto, ?string $enlace = null) use (&$r) {
            $r[] = ['clave' => $clave, 'texto' => $texto, 'nivel' => 'falta', 'enlace' => $enlace];
        };
        $sugerido = function (string $clave, string $texto, ?string $enlace = null) use (&$r) {
            $r[] = ['clave' => $clave, 'texto' => $texto, 'nivel' => 'sugerido', 'enlace' => $enlace];
        };

        if (!EtiquetaProducto::tieneNombre($p)) {
            $falta('nombre', 'Nombre del producto', $editar);
        }
        if (!VisorImagenes::tieneFoto($p)) {
            $falta('imagen', 'Imagen del producto');
        } else {
            $sinFoto = $variantes->filter(fn ($v) => $v->imagenes->isEmpty())->count();
            if ($variantes->count() > 1 && $sinFoto > 0 && $sinFoto < $variantes->count()) {
                $sugerido('imagen_variantes', "{$sinFoto} de {$variantes->count()} variantes sin foto");
            }
        }
        if (!$p->categoria_id) {
            $falta('categoria', 'Categoría', $editar);
        }
        if (!$p->marca_id) {
            $falta('marca', 'Marca', $editar);
        }
        if (!$p->tipo_producto_id) {
            $falta('tipo', 'Tipo de producto', $editar);
        }
        if ($variantes->isEmpty()) {
            $falta('variantes', 'Ninguna variante activa');
        }
        if ($conPrecio && $p->precio_venta <= 0) {
            $falta('precio', 'Precio de venta');
        }
        if (blank($p->codigo_sunat)) {
            $sugerido('sunat', 'Código SUNAT', $editar);
        }
        if (blank($p->descripcion)) {
            $sugerido('descripcion', 'Descripción', $editar);
        }
        if (!array_filter([$p->voltaje, $p->ip, $p->cri, $p->angulo_apertura, $p->material_1, $p->fuente_luz])) {
            $sugerido('tecnicos', 'Datos técnicos (voltaje, IP, CRI, material…)', $ficha);
        }
        if (!(array) $p->estilos) {
            $sugerido('estilos', 'Estilos', $ficha);
        }
        if (!(array) $p->ambientes && !(array) $p->tipos_proyecto) {
            $sugerido('ambientes', 'Sectores y ambientes', $editar . '#ambientes');
        }

        return $r;
    }

    /** @return array{faltan:array,sugeridos:array} */
    public static function resumen(array $pendientes): array
    {
        return [
            'faltan' => array_values(array_filter($pendientes, fn ($x) => $x['nivel'] === 'falta')),
            'sugeridos' => array_values(array_filter($pendientes, fn ($x) => $x['nivel'] === 'sugerido')),
        ];
    }
}
