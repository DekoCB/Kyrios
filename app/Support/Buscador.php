<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Búsqueda de listas del sistema (clientes, proveedores, colaboradores, catálogos…), con las mismas reglas que la de productos:
 *  - Varias palabras: «perez sac» exige las dos, en cualquier orden y en cualquiera de las columnas.
 *  - Desde una sola letra: lo que empieza con lo escrito sale primero.
 *  - Los documentos y códigos se encuentran aunque se escriban con otros separadores («20-60624774-6», «ky lu 0001»).
 *  - Sin acentos ni mayúsculas (la colación de la base ya los iguala).
 */
class Buscador
{
    /** @return array<int,string> */
    public static function palabras(?string $texto): array
    {
        return BuscadorProductos::palabras((string) $texto);
    }

    private static function like(string $p): string
    {
        return '%' . addcslashes($p, '%_\\') . '%';
    }

    private static function sinSeparadores(string $p): string
    {
        return preg_replace('/[\s\-_.\/]+/u', '', $p) ?? $p;
    }

    /**
     * Filas que contienen TODAS las palabras en alguna de las columnas de texto o de código.
     *
     * @param  array<int,string>  $columnas  columnas de texto (nombre, correo…)
     * @param  array<int,string>  $codigos   columnas de documento o código: también se comparan sin guiones, puntos ni espacios
     */
    public static function aplicar(Builder|QueryBuilder $consulta, ?string $texto, array $columnas, array $codigos = []): Builder|QueryBuilder
    {
        foreach (self::palabras($texto) as $palabra) {
            $like = self::like($palabra);
            $plano = self::like(self::sinSeparadores($palabra));
            $consulta->where(function ($w) use ($columnas, $codigos, $like, $plano) {
                foreach (array_merge($columnas, $codigos) as $c) {
                    $w->orWhere($c, 'like', $like);
                }
                foreach ($codigos as $c) {
                    $w->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE({$c}, '-', ''), '.', ''), ' ', ''), '/', '') like ?", [$plano]);
                }
            });
        }

        return $consulta;
    }

    /** Los que empiezan con lo escrito, luego los que tienen una palabra que empieza así, y al final el resto. */
    public static function ordenar(Builder|QueryBuilder $consulta, ?string $texto, string $columna): Builder|QueryBuilder
    {
        $texto = trim((string) $texto);
        if ($texto === '') {
            return $consulta;
        }
        $e = addcslashes($texto, '%_\\');

        return $consulta->orderByRaw("CASE WHEN {$columna} LIKE ? THEN 0 WHEN {$columna} LIKE ? THEN 1 ELSE 2 END", [$e . '%', '% ' . $e . '%']);
    }
}
