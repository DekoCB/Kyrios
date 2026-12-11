<?php

namespace App\Support;

/**
 * Nombres de los ambientes por sector. El Excel traía cabeceras abreviadas o sin tilde («Recep», «Count», «Kitchene», «Jardin»…):
 * aquí se corrigen para que el catálogo, los productos y la ficha técnica usen el mismo texto.
 */
class Ambientes
{
    /** nombre antiguo (en minúsculas) => nombre correcto */
    public const CORRECCIONES = [
        'jardin' => 'Jardín',
        'walking closeth' => 'Walk-in closet',
        'sala de tv' => 'Sala de TV',
        'area de servicio' => 'Área de servicio',
        'ingreso /hall' => 'Ingreso / hall',
        'mesa atención' => 'Mesa de atención',
        'kitchene' => 'Kitchenette',
        'recep' => 'Recepción',
        'count' => 'Counter',
        'bussines center' => 'Business center',
        'deposito' => 'Depósito',
        'oficinas cerrada' => 'Oficinas cerradas',
        'directorios' => 'Directorio',
        'laboratorios' => 'Laboratorio',
        'quirofano' => 'Quirófano',
        'sala reuniones' => 'Sala de reuniones',
        'islas de atencion' => 'Islas de atención',
        'perimetros' => 'Perímetros',
        'macisos' => 'Macizos',
        'arboles y plantas altas' => 'Árboles y plantas altas',
        'cercos vivos / jardin vertical' => 'Cercos vivos / jardín vertical',
        'pergola' => 'Pérgola',
        'pergolas' => 'Pérgolas',
    ];

    /**
     * Sectores donde se usa el producto: los marcados y también los que tienen ambientes (el Excel marcaba ambientes sin marcar su sector),
     * en el orden del catálogo.
     *
     * @return array<int,string>
     */
    public static function sectores(\App\Models\Producto $p): array
    {
        $todos = array_unique(array_merge((array) $p->tipos_proyecto, array_keys(array_filter((array) $p->ambientes))));
        $orden = array_keys((array) config('kyrios.tipos_proyecto'));

        usort($todos, fn ($a, $b) => (array_search($a, $orden, true) === false ? 99 : array_search($a, $orden, true)) <=> (array_search($b, $orden, true) === false ? 99 : array_search($b, $orden, true)));

        return array_values($todos);
    }

    public static function corregirNombre(string $nombre): string
    {
        $limpio = trim(preg_replace('/\s+/', ' ', $nombre));

        return self::CORRECCIONES[mb_strtolower($limpio)] ?? $limpio;
    }

    /**
     * Corrige los nombres de un mapa «sector => [ambientes]» sin repetir y respetando el orden.
     *
     * @param  array<string,array<int,string>>  $porSector
     * @return array<string,array<int,string>>
     */
    public static function corregir(array $porSector): array
    {
        $r = [];
        foreach ($porSector as $sector => $lugares) {
            $r[$sector] = array_values(array_unique(array_map(fn ($l) => self::corregirNombre((string) $l), (array) $lugares)));
        }

        return $r;
    }
}
