<?php

namespace App\Support;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda de productos de todo el sistema.
 *  - Varias palabras: «ring oxy» exige las dos, en cualquier orden y en cualquier campo.
 *  - Una letra o dos ya sirven: lo que empieza con lo escrito sale primero.
 *  - Busca en nombres (K, fábrica), códigos del producto y de sus variantes (también sin guiones), y marca, modelo y categoría (desde 3 letras).
 *  - Sin acentos ni mayúsculas (la colación de la base ya los iguala).
 */
class BuscadorProductos
{
    public const MAX_PALABRAS = 6;

    /** @return array<int,string> las palabras escritas (sin vacíos) */
    public static function palabras(string $texto): array
    {
        $partes = preg_split('/\s+/u', trim($texto)) ?: [];

        return array_slice(array_values(array_filter($partes, fn ($p) => $p !== '')), 0, self::MAX_PALABRAS);
    }

    private static function like(string $p): string
    {
        return '%' . addcslashes($p, '%_\\') . '%';
    }

    /** Un código escrito con otros separadores («ky lu 0001», «KY.LU.0001») debe encontrar «KY-LU-0001». */
    private static function sinSeparadores(string $p): string
    {
        return preg_replace('/[\s\-_.\/]+/u', '', $p) ?? $p;
    }

    private static function columnaSinSeparadores(string $columna): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE({$columna}, '-', ''), '.', ''), ' ', ''), '/', '')";
    }

    /** Condiciones de una palabra sobre las columnas del producto (con o sin los códigos de sus variantes). */
    private static function condicionProducto(Builder $q, string $palabra, bool $conVariantes): void
    {
        $like = self::like($palabra);
        $codigo = self::like(self::sinSeparadores($palabra));

        $q->where('nombre', 'like', $like)
            ->orWhere('nombre_fabrica', 'like', $like)
            ->orWhere('nombre_kyrios', 'like', $like)
            ->orWhere('codigo', 'like', $like)
            ->orWhere('codigo_barras', 'like', $like)
            ->orWhereRaw(self::columnaSinSeparadores('codigo') . ' like ?', [$codigo])
            ->when(mb_strlen($palabra) >= 3, fn ($c) => $c // marca, modelo y categoría desde 3 letras: con menos meten ruido
                ->orWhereIn('marca_id', self::relacionados('marca', $like))
                ->orWhereIn('modelo_id', self::relacionados('modelo', $like))
                ->orWhereIn('categoria_id', self::relacionados('categoria', $like)))
            ->when($conVariantes, fn ($c) => $c->orWhereHas('variantes', fn ($v) => self::condicionVariante($v, $palabra)));
    }

    /** Condiciones de una palabra sobre los códigos y nombres de una variante. */
    private static function condicionVariante(Builder $v, string $palabra): void
    {
        $like = self::like($palabra);
        $codigo = self::like(self::sinSeparadores($palabra));

        $v->where('codigo_kyrios', 'like', $like)
            ->orWhere('codigo_fabricante', 'like', $like)
            ->orWhere('codigo_excel', 'like', $like)
            ->orWhere('sku', 'like', $like)
            ->orWhere('nombre_kyrios', 'like', $like)
            ->orWhere('nombre_fabrica', 'like', $like)
            ->orWhereRaw(self::columnaSinSeparadores('codigo_kyrios') . ' like ?', [$codigo])
            ->orWhereRaw(self::columnaSinSeparadores('codigo_fabricante') . ' like ?', [$codigo]);
    }

    /** Productos que contienen TODAS las palabras. */
    public static function aplicar(Builder $consulta, string $texto): Builder
    {
        foreach (self::palabras($texto) as $palabra) {
            $consulta->where(fn ($q) => self::condicionProducto($q, $palabra, true));
        }

        return $consulta;
    }

    /**
     * Variantes que contienen TODAS las palabras en sus propios códigos y nombres o en los de su producto
     * (no en los códigos de las otras variantes del mismo producto: buscar un código exacto trae solo esa variante).
     */
    public static function aplicarAVariantes(Builder $consulta, string $texto): Builder
    {
        foreach (self::palabras($texto) as $palabra) {
            $consulta->where(function ($q) use ($palabra) {
                self::condicionVariante($q, $palabra);
                $q->orWhereHas('producto', fn ($p) => $p->where(fn ($w) => self::condicionProducto($w, $palabra, false)));
            });
        }

        return $consulta;
    }

    /**
     * Ordena por parecido con lo escrito: código exacto, código que empieza así, nombre que empieza así,
     * palabra del nombre que empieza así y, al final, los que solo lo contienen. Desempata por nombre.
     */
    public static function ordenar(Builder $consulta, string $texto): Builder
    {
        $t = trim($texto);
        if ($t === '') {
            return $consulta->orderBy('nombre');
        }
        $tabla = $consulta->getModel()->getTable();
        $inicio = addcslashes($t, '%_\\') . '%';
        $palabra = '% ' . addcslashes($t, '%_\\') . '%';
        $sinSep = self::sinSeparadores($t) . '%';

        $caso = "CASE
            WHEN {$tabla}.codigo = ? THEN 0
            WHEN EXISTS (SELECT 1 FROM producto_variantes pv WHERE pv.producto_id = {$tabla}.id AND (pv.codigo_kyrios = ? OR pv.codigo_fabricante = ? OR pv.codigo_excel = ? OR pv.sku = ?)) THEN 0
            WHEN {$tabla}.codigo LIKE ? OR " . self::columnaSinSeparadores("{$tabla}.codigo") . " LIKE ? THEN 1
            WHEN {$tabla}.nombre LIKE ? OR {$tabla}.nombre_kyrios LIKE ? OR {$tabla}.nombre_fabrica LIKE ? THEN 2
            WHEN {$tabla}.nombre LIKE ? OR {$tabla}.nombre_kyrios LIKE ? OR {$tabla}.nombre_fabrica LIKE ? THEN 3
            ELSE 4 END";

        return $consulta->orderByRaw($caso, [$t, $t, $t, $t, $t, $inicio, $sinSep, $inicio, $inicio, $inicio, $palabra, $palabra, $palabra])->orderBy("{$tabla}.nombre");
    }

    private static function relacionados(string $relacion, string $like)
    {
        return (new Producto)->{$relacion}()->getRelated()->newQuery()->where('nombre', 'like', $like)->select('id');
    }
}
