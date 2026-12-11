<?php

namespace App\Support;

/** Cantidad de filas por página de los listados: la elige la persona con «Mostrar» (por_pagina) y se conserva al cambiar de página. */
class Paginacion
{
    public const OPCIONES = [10, 15, 20, 25, 30, 50, 100];

    /** Pagina una colección ya armada (listados agrupados o con totales calculados sobre todo el conjunto). */
    public static function deColeccion(\Illuminate\Support\Collection $filas, int $defecto = 15, string $pagina = 'page'): \Illuminate\Pagination\LengthAwarePaginator
    {
        $por = self::cantidad($defecto);
        $actual = max(1, (int) request()->query($pagina, 1));

        return (new \Illuminate\Pagination\LengthAwarePaginator($filas->forPage($actual, $por), $filas->count(), $por, $actual, ['path' => request()->url(), 'pageName' => $pagina]))
            ->withQueryString();
    }

    public static function cantidad(int $defecto = 15): int
    {
        $pedida = (int) request()->query('por_pagina', 0);

        return in_array($pedida, self::OPCIONES, true) ? $pedida : $defecto;
    }
}
