<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Opciones administrables del módulo de programas: tipos de programa (con color) y orígenes (venta, auspicio…). */
class CronogramaOpcion extends Model
{
    protected $table = 'cronograma_opciones';

    protected $fillable = ['grupo', 'clave', 'nombre', 'color', 'orden', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public const GRUPOS = ['tipo' => 'Tipos de programa', 'origen' => 'Relación (venta, auspicio…)'];

    /** Color de los feriados en el calendario (rosado, como en la leyenda entregada). */
    public const COLOR_FERIADO = '#E6B8B7';

    public const COLOR_NEUTRO = '#D9D9D9';

    public function scopeDeGrupo($q, string $grupo)
    {
        return $q->where('grupo', $grupo)->orderBy('orden')->orderBy('nombre');
    }

    /** Las que se ofrecen al programar. */
    public static function activas(string $grupo)
    {
        return static::deGrupo($grupo)->where('activo', true)->get();
    }

    /** clave => nombre, también de las desactivadas (los programas viejos siguen mostrando su nombre). */
    public static function nombres(string $grupo): array
    {
        return static::deGrupo($grupo)->pluck('nombre', 'clave')->all();
    }

    /** clave => color (#RRGGBB) de los tipos. */
    public static function colores(): array
    {
        return static::deGrupo('tipo')->pluck('color', 'clave')->map(fn ($c) => $c ?: self::COLOR_NEUTRO)->all();
    }

    public static function claveNueva(string $grupo, string $nombre): string
    {
        $base = Str::slug($nombre, '_') ?: 'opcion';
        $base = Str::limit($base, 34, '');
        $clave = $base;
        $n = 2;
        while (static::where('grupo', $grupo)->where('clave', $clave)->exists()) {
            $clave = $base . '_' . $n++;
        }

        return $clave;
    }

    /** Cuántos programas usan esta opción. */
    public function enUso(): int
    {
        return CronogramaEvento::where($this->grupo === 'tipo' ? 'tipo' : 'origen', $this->clave)->count();
    }
}
