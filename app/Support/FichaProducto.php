<?php

namespace App\Support;

use App\Models\Producto;
use App\Models\ProductoVariante;

/**
 * Datos técnicos de un producto y de una variante como lista «etiqueta => valor» (solo lo que tiene dato).
 * Los comparten el detalle del producto y la ficha técnica en PDF.
 */
class FichaProducto
{
    private static function n($valor, string $unidad = ''): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $texto = is_numeric($valor) ? rtrim(rtrim(number_format((float) $valor, 4, '.', ''), '0'), '.') : (string) $valor;

        return trim($texto . ' ' . $unidad);
    }

    private static function lista($valor): ?string
    {
        return is_array($valor) && $valor ? implode(', ', $valor) : null;
    }

    private static function limpiar(array $items): array
    {
        return array_filter($items, fn ($v) => filled($v));
    }

    /** Datos generales del producto (comunes a todas sus variantes). */
    public static function producto(Producto $p): array
    {
        return self::limpiar([
            'Tipo de producto'   => $p->tipoProducto?->nombre,
            'Tipo de luminaria'  => $p->tipoLuminaria?->nombre,
            'Línea'              => $p->linea,
            'Procedencia'        => $p->procedencia,
            'Fuente de luz'      => $p->fuente_luz,
            'Uso'                => $p->uso,
            'Aplicación'         => $p->aplicacion_2,
            'Material principal' => $p->material_1,
            'Material secundario' => $p->material_2,
            'Nivel de potencia'  => $p->nivel_potencia,
            'Voltaje'            => $p->voltaje,
            'IP'                 => $p->ip,
            'IK'                 => $p->ik,
            'CRI'                => $p->cri,
            'Ángulo de apertura' => $p->angulo_apertura,
            'UGR'                => $p->ugr,
            'Driver'             => $p->driver,
            'Regulable'          => $p->regulable === null ? null : ($p->regulable ? 'Sí' : 'No'),
            'Protocolo de regulación' => $p->protocolo_regulacion,
            'Estilos'            => self::nombresEstilos($p),
            'Tipos de instalación' => self::lista($p->tipos_instalacion),
            'Tipos de proyecto'  => self::lista($p->tipos_proyecto),
            'Garantía'           => $p->dias_garantia ? $p->dias_garantia . ' días' . ($p->tipo_garantia ? " ({$p->tipo_garantia})" : '') : null,
            'Código SUNAT'       => $p->codigo_sunat,
            'Ficha técnica del fabricante' => $p->ficha_tecnica,
            'Observaciones'      => $p->observaciones,
        ]);
    }

    /** Los estilos del producto con su nombre del catálogo («Clásico-moderno»), no con el identificador. */
    private static function nombresEstilos(Producto $p): ?string
    {
        $slugs = (array) $p->estilos;
        if (!$slugs) {
            return null;
        }
        static $nombres = null;
        $nombres ??= \App\Models\Catalogo\Estilo::nombres();

        return implode(', ', array_map(fn ($s) => $nombres[$s] ?? ucfirst(str_replace('-', ' ', (string) $s)), $slugs));
    }

    /** «39 × 22 × 12 cm» con lo que haya; null si no se registró ninguna medida de la caja. */
    private static function medidasCaja(ProductoVariante $v): ?string
    {
        $medidas = [$v->caja_lado_cm, $v->caja_ancho_cm, $v->caja_alto_cm];
        if (collect($medidas)->every(fn ($x) => $x === null)) {
            return null;
        }

        return collect($medidas)->map(fn ($x) => $x === null ? '—' : self::n($x))->implode(' × ') . ' cm';
    }

    /** Datos propios de una variante: color, medidas, potencia, temperatura, embalaje, etc. */
    public static function variante(ProductoVariante $v): array
    {
        return self::limpiar([
            'Color'              => $v->color?->nombre,
            'Acabado'            => collect([$v->acabado_1, $v->acabado_2])->filter()->implode(' / ') ?: null,
            'Tamaño'             => $v->tamano,
            'Capacidad'          => $v->capacidad,
            'Diámetro'           => self::n($v->diametro, 'mm'),
            'Alto'               => self::n($v->alto, 'mm'),
            'Ancho'              => self::n($v->ancho, 'mm'),
            'Profundidad'        => self::n($v->profundidad, 'mm'),
            'Largo'              => self::n($v->largo, 'mm'),
            'Alto suspendido'    => self::n($v->alto_suspendido, 'mm'),
            'Salida'             => self::n($v->salida, 'mm'),
            'Diámetro de agujero' => self::n($v->diametro_agujero, 'mm'),
            'Socket'             => $v->socket ? trim($v->socket . ($v->num_lamparas ? ' ' . $v->num_lamparas : '')) : null,
            'Incluye lámpara'    => $v->incluye_lampara ? trim($v->incluye_lampara . ($v->lamparas_incluidas ? ' (' . $v->lamparas_incluidas . ')' : '')) : null,
            'Tipo de lámpara'    => $v->tipo_lampara,
            'Potencia'           => self::n($v->potencia_w, 'W'),
            'Lúmenes'            => self::n($v->lumenes, 'lm'),
            'Lúmenes nominales'  => $v->lumenes_nominal,
            'Temperatura de color' => self::n($v->temperatura_color, 'K'),
            'Tonalidad de luz'   => $v->tonalidad_luz,
            'Ángulo del haz'     => $v->angulo_haz,
            'Regulación'         => $v->protocolo_regulacion,
            'Eficiencia'         => self::n($v->eficiencia_luminica, 'lm/W'),
            'IP'                 => $v->ip,
            'CRI'                => $v->cri,
            'Vida útil'          => $v->vida_util_horas !== null ? number_format($v->vida_util_horas, 0, ',', '.') . ' h' : null,
            'Garantía'           => $v->garantia_meses !== null ? $v->garantia_meses . ' meses' : null,
            'Peso'               => self::n($v->peso, 'kg'),
            'Volumen'            => self::n($v->volumen, 'm³'),
            'Embalaje'           => $v->embalado,
            'Medida de embalaje' => $v->medida_embalaje,
            'Caja (lado × ancho × alto)' => self::medidasCaja($v),
            'Estado de registro' => $v->estado_registro,
            'Estado de la imagen' => $v->estado_imagen,
            'Cantidad por caja'  => $v->cantidad_por_caja,
            'Código del fabricante' => $v->codigo_fabricante,
            'Códigos relacionados' => is_array($v->codigos_relacionados) ? self::lista($v->codigos_relacionados) : $v->codigos_relacionados,
            'Otros'              => $v->otros,
        ]);
    }

    /**
     * Todas las columnas del Excel de productos, en los mismos grupos que su cabecera, para el detalle del producto.
     * A diferencia de producto() y variante(), aquí salen también los datos vacíos (valor null) para que se vea que el campo existe.
     *
     * @return array<string, array<string, ?string>>
     */
    public static function completa(Producto $p, ?ProductoVariante $v = null): array
    {
        $si = fn ($x) => $x === null ? null : ($x ? 'Sí' : 'No');
        $n = fn ($x, $u = '') => self::n($x, $u);
        $lista = fn ($x) => self::lista($x);
        $caja = $v ? fn ($c) => $n($v->{$c}, 'cm') : fn ($c) => null;
        $nombreSector = fn ($slug) => config("kyrios.tipos_proyecto.{$slug}", ucfirst(str_replace('-', ' ', $slug)));
        $ambientes = [];
        foreach ((array) $p->ambientes as $sector => $lugares) {
            $ambientes['Ambientes · ' . $nombreSector($sector)] = is_array($lugares) && $lugares ? implode(', ', $lugares) : null;
        }

        return [
            'Identificación y estado' => [
                'Código del fabricante' => $v?->codigo_fabricante,
                '2° código (Excel anterior)' => $v?->codigo_excel,
                'Estado de registro' => $v?->estado_registro,
                'Ficha técnica del fabricante' => $p->ficha_tecnica,
                'Estado de la imagen' => $v?->estado_imagen,
            ],
            'Clasificación comercial' => [
                'Tipo de producto' => $p->tipoProducto?->nombre,
                'Marca' => $p->marca?->nombre,
                'Línea' => $p->linea,
                'Procedencia' => $p->procedencia,
                'Nombre de fábrica' => $v?->nombre_fabrica ?: $p->nombre_fabrica,
                'Nombre Kyrios' => $v?->nombre_kyrios ?: $p->nombre_kyrios,
            ],
            'Tipología y diseño' => [
                'Uso' => $p->uso,
                'Aplicación 1 (tipo de luminaria)' => $p->tipoLuminaria?->nombre,
                'Aplicación 2' => $p->aplicacion_2,
                'Tamaño referencial' => $v?->tamano,
                'Estilos' => self::nombresEstilos($p),
                'Tipos de instalación' => $lista($p->tipos_instalacion),
            ],
            'Acabado y materiales' => [
                'Color / Acabado 1' => $v?->acabado_1,
                'Color / Acabado 2' => $v?->acabado_2,
                'Material 1' => $p->material_1,
                'Material 2' => $p->material_2,
            ],
            'Dimensiones (mm)' => [
                'Diámetro / lado' => $n($v?->diametro, 'mm'),
                'Diámetro de agujero' => $n($v?->diametro_agujero, 'mm'),
                'Ancho' => $n($v?->ancho, 'mm'),
                'Largo' => $n($v?->largo, 'mm'),
                'Alto' => $n($v?->alto, 'mm'),
                'Alto suspendido' => $n($v?->alto_suspendido, 'mm'),
                'Salida' => $n($v?->salida, 'mm'),
                'Profundidad' => $n($v?->profundidad, 'mm'),
            ],
            'Fuente de luz' => [
                'Fuente de luz' => $p->fuente_luz,
                'Tipo de lámpara' => $v?->tipo_lampara,
                'Socket' => $v?->socket,
                'N° de lámparas' => $v?->num_lamparas,
                'Incluye lámpara' => $v?->incluye_lampara ? trim($v->incluye_lampara . ($v->lamparas_incluidas ? ' (' . $v->lamparas_incluidas . ')' : '')) : null,
                'Potencia (W)' => $n($v?->potencia_w, 'W'),
                'Nivel de potencia' => $p->nivel_potencia,
                'Lúmenes (reales)' => $n($v?->lumenes, 'lm'),
                'Lúmenes (nominales)' => $v?->lumenes_nominal,
                'Tonalidad de luz' => $v?->tonalidad_luz,
                'T° de color específica' => $n($v?->temperatura_color, 'K'),
                'CRI' => $v?->cri ?: $p->cri,
                'Ángulo de apertura' => $v?->angulo_haz ?: $p->angulo_apertura,
                'UGR' => $p->ugr,
            ],
            'Sistema eléctrico' => [
                'Voltaje' => $p->voltaje,
                'Driver' => $p->driver,
                'Posibilidad de regulación' => $si($p->regulable),
                'Protocolo de regulación' => $v?->protocolo_regulacion ?: $p->protocolo_regulacion,
                'IP' => $v?->ip ?: $p->ip,
                'IK' => $p->ik,
            ],
            'Dimensiones de la caja' => [
                'Peso' => $n($v?->peso, 'kg'),
                'Volumen' => $n($v?->volumen, 'm³'),
                'Lado' => $caja('caja_lado_cm'),
                'Ancho' => $caja('caja_ancho_cm'),
                'Alto' => $caja('caja_alto_cm'),
                'Unidad por caja' => $v?->cantidad_por_caja !== null ? (string) $v->cantidad_por_caja : null,
                'Embalaje' => $v?->embalado,
                'Medida de embalaje' => $v?->medida_embalaje,
                'Observaciones' => $p->observaciones,
            ],
            'Sectores y ambientes' => ['Tipos de proyecto (sectores)' => $lista(collect(Ambientes::sectores($p))->map($nombreSector)->all())] + $ambientes,
            'Otros datos' => [
                'Garantía' => $v?->garantia_meses !== null ? $v->garantia_meses . ' meses' : ($p->dias_garantia ? $p->dias_garantia . ' días' : null),
                'Vida útil' => $v?->vida_util_horas !== null ? number_format($v->vida_util_horas, 0, ',', '.') . ' h' : null,
                'Eficiencia lumínica' => $n($v?->eficiencia_luminica, 'lm/W'),
                'Código SUNAT' => $p->codigo_sunat,
                'Códigos relacionados' => is_array($v?->codigos_relacionados) ? $lista($v->codigos_relacionados) : $v?->codigos_relacionados,
                'Otros' => $v?->otros,
            ],
        ];
    }

    /** Foto como data URI para incrustarla en un PDF (null si no existe o pesa demasiado). */
    public static function imagenDataUri(?\App\Models\ProductoImagen $imagen): ?string
    {
        if (!$imagen) {
            return null;
        }
        $ruta = \Illuminate\Support\Facades\Storage::disk('public')->path($imagen->ruta);
        if (!is_file($ruta) || filesize($ruta) > 3_000_000) {
            return null;
        }
        $mime = mime_content_type($ruta) ?: 'image/jpeg';
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return null; // dompdf lee con seguridad solo JPG y PNG
        }

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($ruta));
    }
}
