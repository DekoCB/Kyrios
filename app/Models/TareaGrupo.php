<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grupo de pasos del checklist de una tarea (con su fecha si la tarea dura más de un día). */
class TareaGrupo extends Model
{
    protected $table = 'tarea_grupos';

    protected $fillable = ['tarea_id', 'titulo', 'fecha', 'orden'];

    protected $casts = ['fecha' => 'date'];

    public function tarea(): BelongsTo
    {
        return $this->belongsTo(Tarea::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TareaItem::class, 'grupo_id')->orderBy('orden')->orderBy('id');
    }
}
