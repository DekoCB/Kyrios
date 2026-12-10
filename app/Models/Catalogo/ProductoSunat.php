<?php
// app/Models/Catalogo/ProductoSunat.php

namespace App\Models\Catalogo;

use Illuminate\Database\Eloquent\Model;

class ProductoSunat extends Model
{
    protected $table = 'catalogo_productos_sunat';

    protected $fillable = [
        'codigo', 'producto',
        'codigo_clase', 'clase',
        'codigo_familia', 'familia',
        'codigo_segmento', 'segmento',
    ];

    public function scopeBuscar($query, string $termino)
    {
        $termino = trim($termino);

        // Varias palabras («lampara led») exigen todas, en cualquier orden; el código también se encuentra escrito sin separadores
        \App\Support\Buscador::aplicar($query, $termino, ['producto', 'clase', 'familia'], ['codigo']);

        return $query->orderByRaw("CASE WHEN codigo = ? THEN 0 WHEN codigo LIKE ? THEN 1 ELSE 2 END", [$termino, "{$termino}%"]);
    }
}
