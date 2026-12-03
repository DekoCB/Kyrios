<?php

namespace App\Models\Marketing;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Resultados de un mes en una red social, cargados a mano por Marketing. */
class ResultadoMensual extends Model
{
    protected $table = 'mkt_resultados_mensuales';

    /** Redes en las que se registran resultados mensuales. */
    public const REDES = ['instagram', 'linkedin', 'tiktok', 'facebook'];

    /** Indicador => etiqueta. */
    public const INDICADORES = [
        'seguidores' => 'Seguidores actuales', 'alcance' => 'Alcance mensual', 'interacciones' => 'Interacciones',
        'reproducciones' => 'Reproducciones', 'publicaciones' => 'Publicaciones realizadas', 'consultas' => 'Consultas recibidas',
    ];

    protected $fillable = ['red', 'mes', 'seguidores', 'alcance', 'interacciones', 'reproducciones', 'publicaciones', 'consultas', 'observaciones', 'user_id'];

    protected $casts = ['mes' => 'date'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
