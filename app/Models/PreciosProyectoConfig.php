<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Porcentajes base de los precios de proyecto (una sola fila). */
class PreciosProyectoConfig extends Model
{
    protected $table = 'precios_proyecto_config';

    protected $fillable = [
        'factor_euro', 'factor_margen', 'descuento', 'descuento_max', 'comision',
        'nacionalizacion', 'nacionalizacion_min', 'nacionalizacion_max',
    ];

    public static function actual(): self
    {
        return self::first() ?? self::create([])->fresh();
    }
}
