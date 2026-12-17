<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cantidades de la lista «Stock exacto» del listado de productos (se administra desde ahí). */
class OpcionStock extends Model
{
    protected $table = 'opciones_stock';

    protected $fillable = ['cantidad'];

    /** @return array<int,int> cantidades ordenadas */
    public static function cantidades(): array
    {
        return static::orderBy('cantidad')->pluck('cantidad')->map(fn ($c) => (int) $c)->all();
    }
}
