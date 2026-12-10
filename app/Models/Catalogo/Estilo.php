<?php

namespace App\Models\Catalogo;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Model;

/** Estilo de un producto (clásico, moderno, industrial…). Cada producto guarda el slug en productos.estilos. */
class Estilo extends Model
{
    protected $table = 'estilos_producto';

    protected $fillable = ['slug', 'nombre', 'estado'];

    public function scopeActivos($q)
    {
        return $q->where('estado', 'activo');
    }

    /** slug => nombre de los estilos activos, ordenados por nombre; con $incluir también esos slugs aunque estén inactivos. */
    public static function opciones(array $incluir = []): array
    {
        return static::query()->where(fn ($q) => $q->where('estado', 'activo')->orWhereIn('slug', $incluir))
            ->orderBy('nombre')->pluck('nombre', 'slug')->all();
    }

    /** slug => nombre de todos los estilos (para mostrar los de un producto). */
    public static function nombres(): array
    {
        return static::query()->pluck('nombre', 'slug')->all();
    }

    /** Cuántos productos usan este estilo. */
    public function getUsoAttribute(): int
    {
        return Producto::whereJsonContains('estilos', $this->slug)->count();
    }
}
