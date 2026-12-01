<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Etiqueta que dice qué tipo de tarea es (proyectos, visita a obra, reunión con cliente…). */
class TareaEtiqueta extends Model
{
    protected $table = 'tarea_etiquetas';

    protected $fillable = ['nombre', 'color', 'orden'];

    /** color => clases del distintivo */
    public const COLORES = [
        'verde' => 'bg-green-100 text-green-800',
        'amarillo' => 'bg-yellow-100 text-yellow-800',
        'naranja' => 'bg-orange-100 text-orange-800',
        'rojo' => 'bg-red-100 text-red-800',
        'morado' => 'bg-purple-100 text-purple-800',
        'azul' => 'bg-blue-100 text-blue-800',
        'rosa' => 'bg-pink-100 text-pink-800',
        'turquesa' => 'bg-teal-100 text-teal-800',
        'gris' => 'bg-gray-200 text-gray-700',
    ];

    public function tareas(): BelongsToMany
    {
        return $this->belongsToMany(Tarea::class, 'etiqueta_tarea', 'etiqueta_id', 'tarea_id');
    }

    public function paraTablero(): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'color' => $this->color, 'clases' => self::COLORES[$this->color] ?? self::COLORES['gris']];
    }
}
